"""ESCO skill-linking benchmark (TechWolf / Decorte et al., CC BY 4.0).

Task: given a job-ad sentence, rank ESCO skills; gold = the sentence's ESCO
labels (``LABEL NOT PRESENT`` rows dropped). Gold labels are ESCO v1.1.0
preferred labels; they are resolved against the pinned v1.2.1 store and any
that no longer resolve are counted and excluded (reported, never hidden).

Metrics follow the literature (MRR, RP@k) plus Recall@k.
"""
from __future__ import annotations

import csv
import time
from collections import OrderedDict
from pathlib import Path
from typing import Dict, List, Sequence

NOT_PRESENT = "LABEL NOT PRESENT"
HF = "https://huggingface.co/datasets/TechWolf/skill-extraction-{name}/resolve/main/{split}.csv"


def load_cases(csv_path: Path, store) -> dict:
    """-> {'cases': [{'text', 'gold': set(uri)}], 'unresolved_labels': [...]}."""
    by_sentence: "OrderedDict[str, set]" = OrderedDict()
    unresolved = set()
    with open(csv_path, encoding="utf-8") as f:
        for row in csv.DictReader(f):
            lab = (row.get("label") or "").strip()
            by_sentence.setdefault(row["sentence"], set())
            if not lab or lab == NOT_PRESENT:
                continue
            uri = store.uri_for_label(lab)
            if uri:
                by_sentence[row["sentence"]].add(uri)
            else:
                unresolved.add(lab)
    cases = [{"text": s, "gold": g} for s, g in by_sentence.items() if g]
    return {"cases": cases, "unresolved_labels": sorted(unresolved)}


def rp_at_k(ranked: Sequence[str], gold: set, k: int) -> float:
    return len(set(ranked[:k]) & gold) / min(k, len(gold))


def recall_at_k(ranked: Sequence[str], gold: set, k: int) -> float:
    return len(set(ranked[:k]) & gold) / len(gold)


def mrr(ranked: Sequence[str], gold: set) -> float:
    return next((1.0 / i for i, u in enumerate(ranked, 1) if u in gold), 0.0)


def evaluate(linker, cases: List[dict], k: int = 20) -> Dict[str, float]:
    t0 = time.perf_counter()
    runs = linker.rank([c["text"] for c in cases], k)
    secs = time.perf_counter() - t0
    n = len(cases)
    agg = {"mrr": 0.0, "rp@5": 0.0, "rp@10": 0.0, "recall@5": 0.0, "recall@20": 0.0}
    per_q = []
    for c, run in zip(cases, runs):
        ids = [u for u, _ in run]
        per_q.append(round(mrr(ids, c["gold"]), 4))
        agg["mrr"] += per_q[-1]
        agg["rp@5"] += rp_at_k(ids, c["gold"], 5)
        agg["rp@10"] += rp_at_k(ids, c["gold"], 10)
        agg["recall@5"] += recall_at_k(ids, c["gold"], 5)
        agg["recall@20"] += recall_at_k(ids, c["gold"], 20)
    out = {m: round(100 * v / n, 2) for m, v in agg.items()}
    out.update(n=n, ms_per_query=round(1000 * secs / n, 2), per_query_mrr=per_q)
    return out


def paired_bootstrap(a: Sequence[float], b: Sequence[float], iters: int = 2000, seed: int = 13) -> dict:
    """95% CI of mean(a - b) over paired queries (percentile bootstrap)."""
    import random
    rng = random.Random(seed)
    n = len(a)
    d = [x - y for x, y in zip(a, b)]
    means = sorted(sum(d[rng.randrange(n)] for _ in range(n)) / n for _ in range(iters))
    return {"delta": round(100 * sum(d) / n, 2), "ci95": [round(100 * means[int(0.025 * iters)], 2),
                                                          round(100 * means[int(0.975 * iters)], 2)]}
