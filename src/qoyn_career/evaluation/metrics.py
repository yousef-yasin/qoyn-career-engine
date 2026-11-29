"""Evaluation metrics. All pure functions, all tested."""
from __future__ import annotations

import math
from typing import Iterable, List, Optional, Sequence, Set, Tuple


def prf(predicted: Iterable[str], gold: Iterable[str]) -> Tuple[float, float, float]:
    p, g = set(predicted), set(gold)
    tp = len(p & g)
    prec = tp / len(p) if p else (1.0 if not g else 0.0)
    rec = tp / len(g) if g else 1.0
    f1 = 2 * prec * rec / (prec + rec) if prec + rec else 0.0
    return round(prec, 4), round(rec, 4), round(f1, 4)


def micro_prf(pairs: Sequence[Tuple[Set[str], Set[str]]]) -> Tuple[float, float, float]:
    tp = sum(len(p & g) for p, g in pairs)
    np_ = sum(len(p) for p, _ in pairs)
    ng = sum(len(g) for _, g in pairs)
    prec = tp / np_ if np_ else 0.0
    rec = tp / ng if ng else 0.0
    f1 = 2 * prec * rec / (prec + rec) if prec + rec else 0.0
    return round(prec, 4), round(rec, 4), round(f1, 4)


def recall_at_k(ranked: Sequence[str], relevant: Set[str], k: int) -> float:
    return len(set(ranked[:k]) & relevant) / len(relevant) if relevant else 0.0


def mrr(ranked: Sequence[str], relevant: Set[str]) -> float:
    for i, r in enumerate(ranked, start=1):
        if r in relevant:
            return 1.0 / i
    return 0.0


def ndcg_at_k(ranked: Sequence[str], gains: dict, k: int) -> float:
    dcg = sum(gains.get(r, 0) / math.log2(i + 1) for i, r in enumerate(ranked[:k], start=1))
    ideal = sorted(gains.values(), reverse=True)[:k]
    idcg = sum(g / math.log2(i + 1) for i, g in enumerate(ideal, start=1))
    return round(dcg / idcg, 4) if idcg else 0.0


def expected_calibration_error(confidences: Sequence[float], correct: Sequence[bool],
                               bins: int = 10) -> Optional[float]:
    """ECE over equal-width bins. None when there is nothing to calibrate."""
    if not confidences:
        return None
    n, ece = len(confidences), 0.0
    for b in range(bins):
        lo, hi = b / bins, (b + 1) / bins
        idx = [i for i, c in enumerate(confidences) if lo <= c < hi or (b == bins - 1 and c == 1.0)]
        if idx:
            acc = sum(correct[i] for i in idx) / len(idx)
            conf = sum(confidences[i] for i in idx) / len(idx)
            ece += len(idx) / n * abs(acc - conf)
    return round(ece, 4)


def citation_validity(claims: List[dict], registry) -> float:
    """Share of claims whose every evidence item cites a usable, registered source with a locator."""
    if not claims:
        return 1.0
    ok = sum(1 for c in claims
             if c["evidence"] and all(registry.usable(e["source_id"]) and e["locator"] for e in c["evidence"]))
    return round(ok / len(claims), 4)
