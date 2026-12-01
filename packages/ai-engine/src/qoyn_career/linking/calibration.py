"""Rank-based calibration: P(link is correct | rank) fitted on held-out data.

Rank is used rather than raw score because fused (RRF) scores are not
comparable across queries. Estimates use Laplace smoothing; ranks beyond the
table get the last bucket's value. Fit on the *validation* split, measure ECE
on *test* - never on the data it was fitted on.
"""
from __future__ import annotations

import json
from pathlib import Path
from typing import Dict, List, Sequence


def fit(runs: Sequence[Sequence[str]], golds: Sequence[set], max_rank: int = 10) -> Dict[int, float]:
    hits = [0] * max_rank
    tot = [0] * max_rank
    for ranked, gold in zip(runs, golds):
        for r, uri in enumerate(ranked[:max_rank]):
            tot[r] += 1
            hits[r] += uri in gold
    return {r + 1: round((hits[r] + 1) / (tot[r] + 2), 4) for r in range(max_rank)}


def apply(table: Dict[int, float], rank: int) -> float:
    if rank in table:
        return table[rank]
    return table[max(table)]


def ece_of(table: Dict[int, float], runs, golds, max_rank: int = 10, bins: int = 10) -> float:
    from ..evaluation.metrics import expected_calibration_error
    conf, ok = [], []
    for ranked, gold in zip(runs, golds):
        for r, uri in enumerate(ranked[:max_rank], start=1):
            conf.append(apply(table, r))
            ok.append(uri in gold)
    return expected_calibration_error(conf, ok, bins)


def save(path: Path, system: str, table: Dict[int, float], meta: dict) -> None:
    path.write_text(json.dumps({"system": system, "p_correct_by_rank": table, **meta}, indent=1) + "\n", "utf-8")


def load(path: Path) -> Dict[int, float]:
    d = json.loads(Path(path).read_text("utf-8"))
    return {int(k): float(v) for k, v in d["p_correct_by_rank"].items()}
