"""Per-link calibrated probabilities (M4): lets the linker say "no ESCO skill here".

Rank-only calibration gives every segment's top-1 the same probability, so it cannot
filter weak links. Here each candidate gets features already produced by the two
retrievers, and a small L2-regularised logistic regression (numpy, no new dependency)
maps them to P(link is correct). Fitted on VALIDATION only; evaluated on test.
"""
from __future__ import annotations

import json
import math
from pathlib import Path
from typing import Dict, List, Sequence, Tuple

FEATURES = ("bias", "cos", "cos_rel_top1", "dense_gap12", "agree", "rank1", "rank2", "in_bm25_top10", "bm25_rank1")


class FeatureLinker:
    """RRF(BM25 + dense) that also returns per-candidate features."""

    def __init__(self, bm25, dense, rrf_k: int = 60, depth: int = 50):
        self.bm25, self.dense, self.rrf_k, self.depth = bm25, dense, rrf_k, depth
        self.name = f"feat-rrf({bm25.name}+{dense.name})"

    def rank_features(self, texts: Sequence[str], k: int = 3) -> List[List[Tuple[str, Dict[str, float]]]]:
        A = self.bm25.rank(texts, self.depth)
        B = self.dense.rank(texts, self.depth)
        out = []
        for ra, rb in zip(A, B):
            acc: Dict[str, float] = {}
            for run in (ra, rb):
                for r, (u, _) in enumerate(run, 1):
                    acc[u] = acc.get(u, 0.0) + 1.0 / (self.rrf_k + r)
            fused = sorted(acc.items(), key=lambda x: (-x[1], x[0]))[:k]
            cos = {u: s for u, s in rb}
            floor = rb[-1][1] if rb else 0.0
            top1 = rb[0][1] if rb else 0.0
            gap = (rb[0][1] - rb[1][1]) if len(rb) > 1 else 0.0
            b_rank = {u: i for i, (u, _) in enumerate(ra, 1)}
            agree = float(bool(ra and rb and ra[0][0] == rb[0][0]))
            row = []
            for r, (u, _) in enumerate(fused, 1):
                c = cos.get(u, floor)
                row.append((u, {"bias": 1.0, "cos": c, "cos_rel_top1": c - top1, "dense_gap12": gap, "agree": agree,
                                "rank1": float(r == 1), "rank2": float(r == 2),
                                "in_bm25_top10": float(b_rank.get(u, 99) <= 10), "bm25_rank1": float(b_rank.get(u) == 1)}))
            out.append(row)
        return out

    def rank(self, texts: Sequence[str], k: int = 20):
        return [[(u, 0.0) for u, _ in row] for row in self.rank_features(texts, k)]


def _vec(f: Dict[str, float]) -> List[float]:
    return [f[n] for n in FEATURES]


def fit_logistic(X: List[List[float]], y: List[int], l2: float = 1.0, iters: int = 3000, lr: float = 0.5) -> List[float]:
    import numpy as np
    Xa, ya = np.asarray(X, dtype="float64"), np.asarray(y, dtype="float64")
    mu, sd = Xa.mean(0), Xa.std(0)
    mu[0], sd[0] = 0.0, 1.0
    sd[sd == 0] = 1.0
    Z = (Xa - mu) / sd
    w = np.zeros(Z.shape[1])
    for _ in range(iters):
        p = 1 / (1 + np.exp(-Z @ w))
        g = Z.T @ (p - ya) / len(ya) + l2 * np.r_[0.0, w[1:]] / len(ya)
        w -= lr * g
    # fold standardisation back into raw-feature weights
    raw = w / sd
    raw[0] = w[0] - float(np.sum(w[1:] * mu[1:] / sd[1:]))
    return [float(x) for x in raw]


class LinkCalibrator:
    def __init__(self, weights: Sequence[float]):
        self.w = list(weights)

    def prob(self, feats: Dict[str, float]) -> float:
        z = sum(a * b for a, b in zip(self.w, _vec(feats)))
        return 1 / (1 + math.exp(-max(-30.0, min(30.0, z))))

    def save(self, path: Path, meta: dict) -> None:
        Path(path).write_text(json.dumps({"features": FEATURES, "weights": self.w, **meta}, indent=1) + "\n", "utf-8")

    @classmethod
    def load(cls, path) -> "LinkCalibrator":
        d = json.loads(Path(path).read_text("utf-8"))
        assert tuple(d["features"]) == FEATURES, "feature schema changed; refit"
        return cls(d["weights"])


def auroc(scores: Sequence[float], labels: Sequence[bool]) -> float:
    pos = [s for s, l in zip(scores, labels) if l]
    neg = [s for s, l in zip(scores, labels) if not l]
    if not pos or not neg:
        return float("nan")
    ranked = sorted([(s, 1) for s in pos] + [(s, 0) for s in neg])
    rsum, i = 0.0, 0
    while i < len(ranked):          # average ranks for ties
        j = i
        while j < len(ranked) and ranked[j][0] == ranked[i][0]:
            j += 1
        avg = (i + 1 + j) / 2
        rsum += avg * sum(1 for t in ranked[i:j] if t[1])
        i = j
    return round((rsum - len(pos) * (len(pos) + 1) / 2) / (len(pos) * len(neg)), 4)
