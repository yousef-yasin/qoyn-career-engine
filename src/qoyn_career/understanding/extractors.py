"""Skill understanding: turn a profile into evidenced skill mentions.

* ``LexicalExtractor`` reuses the tested qoyn-skill-intelligence engine
  (pinned dependency) - high precision, limited recall.
* ``LLMExtractor`` is the slot for LLM-based understanding. Any LLM is
  accepted as a plain callable ``(prompt) -> str`` returning JSON. Its output
  is **span-verified**: a mention is kept only if its quoted text occurs in
  the input and resolves to a known canonical skill. This blocks
  hallucinated skills by construction.
"""
from __future__ import annotations

import json
import re
from dataclasses import dataclass
from typing import Callable, Iterable, List, Optional, Protocol

from qoyn_skill_intelligence import SkillExtractor, load_default_taxonomy

from ..evidence.model import STRENGTH, Evidence


@dataclass
class SkillEvidence:
    canonical_id: str
    evidence: List[Evidence]


class Extractor(Protocol):
    def extract(self, text: str, declared: Iterable[str] = ()) -> List[SkillEvidence]: ...


def _merge(items: List[SkillEvidence]) -> List[SkillEvidence]:
    out: dict = {}
    for it in items:
        out.setdefault(it.canonical_id, SkillEvidence(it.canonical_id, []))
        out[it.canonical_id].evidence.extend(it.evidence)
    return list(out.values())


# M4: everyday English words that are also skill aliases. Fixed a priori from an authored
# hard-negative set; checked for zero recall loss on public validation before adoption.
AMBIGUOUS_WORDS = frozenset({"excel", "react", "node", "flask", "security"})
_PARTICLES = re.compile(r"^\s+(at|to|of|in|on|with|quickly|fast|well|against|guard|guards|officer)\b", re.I)


def ambiguous_mention_ok(text: str, start: int, end: int) -> bool:
    """Keep a bare ambiguous-word mention only with skill-like context."""
    word = text[start:end]
    if word.lower() not in AMBIGUOUS_WORDS:
        return True
    line_start = max(text.rfind(c, 0, start) for c in "\n.;")
    line_end = min([i for i in (text.find(c, end) for c in "\n.;") if i >= 0] or [len(text)])
    segment = text[line_start + 1:line_end]
    if ":" in segment[: start - line_start] or segment.count(",") + segment.count("،") >= 2:
        return True                      # list-like segment ("Skills: Excel, React, Node")
    if not word[:1].isupper():
        return False                     # "I excel at", "react quickly", "each node", "security guard"
    return not _PARTICLES.match(text[end:])


class LexicalExtractor:
    def __init__(self):
        self.tax = load_default_taxonomy()
        self._ex = SkillExtractor(self.tax)

    def extract(self, text: str, declared: Iterable[str] = ()) -> List[SkillEvidence]:
        items: List[SkillEvidence] = []
        text = text or ""
        for m in self._ex.extract(text):
            ev = [Evidence("profile_span", "profile", f"{e['start']}-{e['end']}", e["text"],
                           STRENGTH["profile_span"]) for e in m.evidence
                  if ambiguous_mention_ok(text, e["start"], e["end"])]
            if ev:
                items.append(SkillEvidence(m.skill_id, ev))
        known, _ = self.tax.split_and_resolve(list(declared))
        for sid in known:
            items.append(SkillEvidence(sid, [Evidence("declared", "profile", "declared_skills", sid,
                                                      STRENGTH["declared"])]))
        return _merge(items)


PROMPT = """Extract professional skills the person demonstrably has from the text.
Return JSON: {"mentions": [{"skill": "<skill name>", "quote": "<exact substring of the text>"}]}.
Only include skills supported by an exact quote. Text:
<<<
{text}
>>>"""


class LLMExtractor:
    def __init__(self, llm: Callable[[str], str]):
        self.llm = llm
        self.tax = load_default_taxonomy()
        self.rejected: List[dict] = []  # audit trail of dropped (unsupported) mentions

    def extract(self, text: str, declared: Iterable[str] = ()) -> List[SkillEvidence]:
        self.rejected = []
        try:
            payload = json.loads(self.llm(PROMPT.replace("{text}", text or "")))
            mentions = payload.get("mentions", [])
        except (ValueError, AttributeError, TypeError):
            self.rejected.append({"reason": "invalid_json"})
            return []
        items: List[SkillEvidence] = []
        for m in mentions:
            quote, skill = str(m.get("quote", "")), m.get("skill")
            start = text.find(quote) if quote else -1
            sid: Optional[str] = self.tax.resolve(skill)
            if start < 0:
                self.rejected.append({"mention": m, "reason": "quote_not_in_text"})
            elif sid is None:
                self.rejected.append({"mention": m, "reason": "unknown_skill"})
            else:
                items.append(SkillEvidence(sid, [Evidence(
                    "llm_span", "profile", f"{start}-{start + len(quote)}", quote, STRENGTH["llm_span"])]))
        return _merge(items)


class EnsembleExtractor:
    """Union of extractors; evidence from each is kept separately (confidence combines it)."""

    def __init__(self, *extractors: Extractor):
        self.extractors = extractors

    def extract(self, text: str, declared: Iterable[str] = ()) -> List[SkillEvidence]:
        items: List[SkillEvidence] = []
        for i, ex in enumerate(self.extractors):
            items.extend(ex.extract(text, declared if i == 0 else ()))
        return _merge(items)
