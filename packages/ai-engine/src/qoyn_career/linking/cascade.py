"""Confidence-triggered LLM cascade for ESCO skill linking. DISABLED BY DEFAULT.

Stage 1 (always): hybrid RRF linker (BM25 + dense).
Trigger: per-segment confidence signal = do BM25 and the dense retriever agree on
         their top-1 ESCO skill? (rank-only calibration gives every segment the
         same top-1 probability, so it cannot trigger selectively).
Stage 2 (only if enabled AND triggered): Claude chooses among the stage-1
         top-K candidates ONLY (closed set) and must quote the supporting span.
         Output is verified: URI must be a candidate, quote must occur in the
         segment; anything else is dropped and logged. Fails closed to stage 1.

Enabling requires evidence (docs/ai-engine/STACK.md -> M3 cascade): a measured MRR/precision
gain on the public benchmark at an acceptable cost per CV.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from typing import Callable, Dict, List, Optional, Sequence, Tuple

Ranked = List[Tuple[str, float]]

# Claude Opus 5.5 list prices (claude-api skill table, cached 2026-11-03), USD per 1M tokens.
PRICES = {"claude-opus-5-5": (4.00, 20.00), "claude-sonnet-5-5": (2.00, 10.00), "claude-haiku-5-5": (0.10, 0.50)}
DEFAULT_MODEL = "claude-opus-5-5"


@dataclass
class AgreementLinker:
    """RRF of BM25 + dense that also reports whether their top-1 agree."""
    bm25: object
    dense: object
    rrf_k: int = 60
    depth: int = 50
    name: str = "rrf+agreement"

    def rank_with_signal(self, texts: Sequence[str], k: int = 20) -> List[Tuple[Ranked, bool]]:
        a = self.bm25.rank(texts, self.depth)
        b = self.dense.rank(texts, self.depth)
        out = []
        for ra, rb in zip(a, b):
            acc: Dict[str, float] = {}
            for run in (ra, rb):
                for r, (u, _) in enumerate(run, start=1):
                    acc[u] = acc.get(u, 0.0) + 1.0 / (self.rrf_k + r)
            fused = sorted(acc.items(), key=lambda x: (-x[1], x[0]))[:k]
            agree = bool(ra and rb and ra[0][0] == rb[0][0])
            out.append((fused, agree))
        return out

    def rank(self, texts: Sequence[str], k: int = 20) -> List[Ranked]:
        return [r for r, _ in self.rank_with_signal(texts, k)]


def fit_agreement_calibration(runs: Sequence[Tuple[Sequence[str], bool]], golds: Sequence[set],
                              max_rank: int = 10) -> Dict[str, Dict[int, float]]:
    """P(correct | rank, agree) with Laplace smoothing; keys 'agree' / 'disagree'."""
    from .calibration import fit
    out = {}
    for flag, key in ((True, "agree"), (False, "disagree")):
        sub = [(r, g) for (r, a), g in zip(runs, golds) if a == flag]
        out[key] = fit([r for r, _ in sub], [g for _, g in sub], max_rank) if sub else {}
    return out


# ------------------------------------------------------------------ stage 2: Claude verifier
PROMPT = """You map one sentence from a CV or job ad to ESCO skills.
Choose ONLY from the numbered candidates. Select a candidate only if the sentence
gives evidence for it, and copy the exact supporting words from the sentence as the quote.
Select nothing if no candidate is supported.

Sentence: {segment}

Candidates:
{candidates}"""


@dataclass
class VerifierResult:
    selected: List[Tuple[str, str]] = field(default_factory=list)   # (uri, quote)
    rejected: List[dict] = field(default_factory=list)
    input_tokens: int = 0
    output_tokens: int = 0
    latency_s: float = 0.0


class ClaudeVerifier:
    """Closed-set, span-verified LLM selection. ``call`` is injectable for tests/replay."""

    def __init__(self, labels: Dict[str, str], model: str = DEFAULT_MODEL,
                 call: Optional[Callable[[str], Tuple[List[dict], int, int]]] = None):
        self.labels, self.model = labels, model
        self._call = call or self._anthropic_call

    def _anthropic_call(self, prompt: str):  # pragma: no cover - needs credentials, billed
        import anthropic
        from pydantic import BaseModel

        class Pick(BaseModel):
            candidate: int
            quote: str

        class Picks(BaseModel):
            picks: List[Pick]

        client = anthropic.Anthropic()
        resp = client.messages.parse(model=self.model, max_tokens=2000,
                                     output_config={"effort": "low"},
                                     messages=[{"role": "user", "content": prompt}], output_format=Picks)
        picks = [p.model_dump() for p in (resp.parsed_output.picks if resp.parsed_output else [])]
        return picks, resp.usage.input_tokens, resp.usage.output_tokens

    def build_prompt(self, segment: str, candidates: Sequence[str]) -> str:
        lines = "\n".join(f"{i}. {self.labels.get(u, u)}" for i, u in enumerate(candidates, start=1))
        return PROMPT.format(segment=segment, candidates=lines)

    def verify(self, segment: str, candidates: Sequence[str]) -> VerifierResult:
        import time
        res = VerifierResult()
        t0 = time.perf_counter()
        try:
            picks, res.input_tokens, res.output_tokens = self._call(self.build_prompt(segment, candidates))
        except Exception as e:  # fail closed: stage-1 result stands
            res.rejected.append({"reason": f"call_failed:{type(e).__name__}"})
            return res
        finally:
            res.latency_s = round(time.perf_counter() - t0, 3)
        for p in picks:
            idx, quote = p.get("candidate"), str(p.get("quote", ""))
            if not isinstance(idx, int) or not 1 <= idx <= len(candidates):
                res.rejected.append({"pick": p, "reason": "not_a_candidate"})
            elif not quote or quote not in segment:
                res.rejected.append({"pick": p, "reason": "quote_not_in_segment"})
            else:
                res.selected.append((candidates[idx - 1], quote))
        return res


def estimate_tokens(text: str) -> int:
    """Rough estimate (chars/3.5, includes Arabic) - ONLY for planning; real runs read response.usage."""
    return int(len(text) / 3.5) + 1


def estimate_cost_usd(input_tokens: int, output_tokens: int, model: str = DEFAULT_MODEL) -> float:
    pin, pout = PRICES[model]
    return round(input_tokens / 1e6 * pin + output_tokens / 1e6 * pout, 6)


def cascade_rerank(stage1: Ranked, result: VerifierResult) -> Ranked:
    """LLM-selected candidates move to the top (in stage-1 order); the rest keep their order."""
    chosen = {u for u, _ in result.selected}
    top = [x for x in stage1 if x[0] in chosen]
    return top + [x for x in stage1 if x[0] not in chosen]
