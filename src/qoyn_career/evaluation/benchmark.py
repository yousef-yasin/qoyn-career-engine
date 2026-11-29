"""Benchmark runner over a JSONL gold set.

Case schema:
  {"id": str, "text": str, "declared": [str]?, "gold_skills": [canonical ids],
   "gold_occupation": occupation key | null, "tags": [str]}
"""
from __future__ import annotations

import json
from pathlib import Path
from typing import List

from ..analysis.engine import CareerEngine
from .metrics import citation_validity, expected_calibration_error, micro_prf, mrr, recall_at_k


def load_cases(path) -> List[dict]:
    return [json.loads(line) for line in Path(path).read_text(encoding="utf-8").splitlines() if line.strip()]


def run(path, engine: CareerEngine | None = None) -> dict:
    engine = engine or CareerEngine()
    cases = load_cases(path)
    pairs, confs, correct, failures = [], [], [], []
    rr, r_at_1, r_at_3, cit, n_occ, abstained = [], [], [], [], 0, 0

    for c in cases:
        have = engine.profile_skills(c["text"], c.get("declared", []))
        pred, gold = set(have), set(c["gold_skills"])
        pairs.append((pred, gold))
        for sid, ev in have.items():
            from ..evidence.model import combine
            confs.append(combine([e.strength for e in ev]))
            correct.append(sid in gold)
        fp, fn = sorted(pred - gold), sorted(gold - pred)
        if fp or fn:
            failures.append({"id": c["id"], "false_positives": fp, "false_negatives": fn, "tags": c.get("tags", [])})

        if c.get("gold_occupation"):
            n_occ += 1
            ranked = [r["occupation"] for r in engine.recommend(c["text"], c.get("declared", []), top_k=10)]
            rel = {c["gold_occupation"]}
            rr.append(mrr(ranked, rel))
            r_at_1.append(recall_at_k(ranked, rel, 1))
            r_at_3.append(recall_at_k(ranked, rel, 3))
            a = engine.analyze(c["gold_occupation"], c["text"], c.get("declared", []))
            abstained += a["verdict"] == "insufficient_evidence"
            cit.append(citation_validity(a["claims"], engine.registry))

    p, r, f1 = micro_prf(pairs)
    avg = lambda xs: round(sum(xs) / len(xs), 4) if xs else None  # noqa: E731
    return {
        "cases": len(cases),
        "skill_extraction": {"micro_precision": p, "micro_recall": r, "micro_f1": f1},
        "skill_confidence_ece": expected_calibration_error(confs, correct),
        "occupation_ranking": {"cases": n_occ, "mrr": avg(rr), "recall@1": avg(r_at_1), "recall@3": avg(r_at_3)},
        "abstention_rate": round(abstained / n_occ, 4) if n_occ else None,
        "citation_validity": avg(cit),
        "failures": failures,
    }
