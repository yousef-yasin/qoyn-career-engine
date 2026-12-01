"""Offline cascade benchmark (no LLM calls). Seeded, reproducible.

    python scripts/bench_cascade.py

Measures on PUBLIC TechWolf data:
  * agreement signal: P@1 when BM25 and e5-small top-1 agree vs disagree
  * calibration: rank-only vs rank+agreement (fit on validation, ECE on test)
  * trigger rate (= share of segments the cascade would send to Claude)
  * ORACLE CEILING: MRR if the LLM picked a gold candidate from the top-K whenever
    one exists, on triggered segments only. This is an UPPER BOUND, not a result.
  * ESTIMATED tokens/cost per triggered segment from the real prompts (chars/3.5).
Real LLM accuracy/latency/cost: NOT measured unless --live (needs credentials, billed).
-> eval/results/cascade.json
"""
from __future__ import annotations

import json
import statistics
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import bench_linking as B  # noqa: E402

from qoyn_career.evaluation.skill_linking import mrr  # noqa: E402
from qoyn_career.linking import calibration  # noqa: E402
from qoyn_career.linking.cascade import (DEFAULT_MODEL, PRICES, AgreementLinker, ClaudeVerifier,  # noqa: E402
                                         estimate_cost_usd, estimate_tokens, fit_agreement_calibration)
from qoyn_career.linking.linkers import BM25Linker, e5  # noqa: E402
from qoyn_career.runtime.resources import check_model  # noqa: E402

K = 10
EST_OUTPUT_TOKENS = 60   # assumption: <=3 picks of {candidate, quote}; replaced by response.usage in --live


def runs(linker, cases):
    out = linker.rank_with_signal([c["text"] for c in cases], K)
    return [([u for u, _ in r], a) for r, a in out]


def main() -> int:
    size = sys.argv[1] if len(sys.argv) > 1 else "base"      # default linker since M3: rrf:e5-base
    gate = check_model(f"intfloat/multilingual-e5-{size}")
    if not gate["ok"]:
        print("SKIPPED", gate)
        return 2
    store = B.load_esco_store()
    docs = store.documents("labels", langs=("en",))
    linker = AgreementLinker(BM25Linker(docs), e5(docs, size))
    val = sum((B.dataset(d, "validation", store)["cases"] for d in ("tech", "house")), [])
    vr = runs(linker, val)
    rank_only = calibration.fit([r for r, _ in vr], [c["gold"] for c in val], K)
    agree_tab = fit_agreement_calibration(vr, [c["gold"] for c in val], K)
    verifier = ClaudeVerifier({u: s["label"].get("en", u) for u, s in store.skills.items()})

    res = {"_meta": {"kind": "PUBLIC benchmark (TechWolf, CC BY 4.0), offline", "k": K, "dense": f"multilingual-e5-{size}",
                     "fit_on": f"validation tech+house n={len(val)}", "model_priced": DEFAULT_MODEL,
                     "prices_usd_per_mtok": PRICES, "token_estimate": "chars/3.5 (NOT measured)",
                     "llm_accuracy": "NOT MEASURED (no API credentials in this session)"},
           "calibration_tables": {"rank_only": rank_only, **agree_tab}}
    for d in ("tech", "house", "techwolf"):
        cases = B.dataset(d, "test", store)["cases"]
        tr = runs(linker, cases)
        golds = [c["gold"] for c in cases]
        p1 = lambda flag: [r[0] in g for (r, a), g in zip(tr, golds) if a == flag and r]  # noqa: E731
        conf_r, conf_a, ok = [], [], []
        for (r, a), g in zip(tr, golds):
            for i, u in enumerate(r, 1):
                conf_r.append(calibration.apply(rank_only, i))
                conf_a.append(calibration.apply(agree_tab["agree" if a else "disagree"], i))
                ok.append(u in g)
        from qoyn_career.evaluation.metrics import expected_calibration_error as ece
        base = [mrr(r, g) for (r, _), g in zip(tr, golds)]
        oracle = [(1.0 if (not a and set(r) & g) else m) for (r, a), g, m in zip(tr, golds, base)]
        trig = [(c, r) for c, (r, a) in zip(cases, tr) if not a]
        toks = [estimate_tokens(verifier.build_prompt(c["text"], r)) for c, r in trig]
        res[d] = {
            "n": len(cases), "trigger_rate": round(len(trig) / len(cases), 4),
            "p@1_agree": round(statistics.mean(p1(True)), 4) if p1(True) else None,
            "p@1_disagree": round(statistics.mean(p1(False)), 4) if p1(False) else None,
            "n_agree": len(p1(True)), "n_disagree": len(p1(False)),
            "ece_rank_only": ece(conf_r, ok), "ece_rank_agreement": ece(conf_a, ok),
            "mrr_stage1": round(100 * statistics.mean(base), 2),
            "mrr_oracle_ceiling": round(100 * statistics.mean(oracle), 2),
            "gold_in_topk_when_triggered": round(sum(1 for c, r in trig if set(r) & c["gold"]) / max(1, len(trig)), 4),
            "est_input_tokens_per_triggered_segment": round(statistics.mean(toks)) if toks else 0,
            "est_cost_usd_per_triggered_segment": {m: estimate_cost_usd(round(statistics.mean(toks)), EST_OUTPUT_TOKENS, m)
                                                    for m in PRICES} if toks else {},
        }
        print(d, json.dumps(res[d]), flush=True)
    out = B.ROOT / "eval" / "results" / "cascade.json"
    out.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
