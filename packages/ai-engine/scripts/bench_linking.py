"""Reproducible ESCO skill-linking benchmark.

    python scripts/bench_linking.py --systems bm25,e5-small,rrf-small --split test
    python scripts/bench_linking.py --systems rerank-small --split test --sample 300

Datasets (auto-downloaded, CC BY 4.0): TechWolf skill-extraction-{tech,house,techwolf}.
Plus 'ar-xling': SYNTHETIC Arabic->ESCO test (query = ESCO Arabic preferred label,
index = English-only labels; gold = that skill). Seeded, so reproducible.

Results -> eval/results/linking_<split>[_sample].json (merged per system).
"""
from __future__ import annotations

import argparse
import json
import os
import random
import sys
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "src"))
os.environ.setdefault("HF_HOME", str(ROOT.parents[2] / ".hf-cache"))   # keep models off C:

from qoyn_career.evaluation.datasets import BENCH_DIR  # noqa: E402
from qoyn_career.evaluation.skill_linking import HF, evaluate, load_cases, paired_bootstrap  # noqa: E402
from qoyn_career.kg.esco_store import load_esco_store  # noqa: E402
from qoyn_career.linking import linkers as L  # noqa: E402
from qoyn_career.runtime.resources import check_model, peak_rss_bytes, GiB  # noqa: E402

MODEL_OF = {"e5-small": "intfloat/multilingual-e5-small", "e5-base": "intfloat/multilingual-e5-base",
            "bge-m3": "BAAI/bge-m3", "minilm-ml": "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2"}


def models_needed(name: str) -> list:
    if name.startswith("rrf:"):
        return models_needed(name[4:])
    if name.startswith("rrf-"):
        return [MODEL_OF["e5-" + name.split("-")[1]]]
    if name.startswith("rerank:"):
        return models_needed(name[7:]) + ["BAAI/bge-reranker-v2-m3"]
    return [MODEL_OF[name]] if name in MODEL_OF else []

DATA = BENCH_DIR   # outside the repo; QOYN_BENCH_DIR overrides (same default as evaluation.datasets)
LOADED: set = set()
SEED = 13


def dataset(name: str, split: str, store) -> dict:
    """Checksum-verified load; test splits are de-leaked against every validation split (M4)."""
    from qoyn_career.evaluation.datasets import load_public
    p = DATA / f"{name}_{split}.csv"
    if not p.exists():
        p.parent.mkdir(parents=True, exist_ok=True)
        urllib.request.urlretrieve(HF.format(name=name, split=split), p)
    return load_public(f"techwolf-{name}-{split}", store)


def ar_xling(store, n: int = 1000) -> dict:
    uris = sorted(u for u, s in store.skills.items() if s["label"].get("ar"))
    rng = random.Random(SEED)
    pick = rng.sample(uris, min(n, len(uris)))
    return {"cases": [{"text": store.skills[u]["label"]["ar"], "gold": {u}} for u in pick],
            "unresolved_labels": []}


def build(name: str, store, cache: dict):
    """System factory. ar-xling uses an English-only index (cross-lingual test)."""
    key = name
    if key in cache:
        return cache[key]
    docs = store.documents("labels", langs=("en",))
    if name == "bm25":
        sysm = L.BM25Linker(docs)
    elif name.startswith("e5-"):
        sysm = L.e5(docs, name.split("-")[1])
    elif name == "bge-m3":
        sysm = L.DenseLinker(docs, "BAAI/bge-m3")
    elif name == "minilm-ml":
        sysm = L.DenseLinker(docs, "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2")
    elif name.startswith("rrf-"):   # rrf-small == rrf:e5-small
        sysm = build("rrf:e5-" + name.split("-")[1], store, cache)
    elif name.startswith("rrf:"):   # rrf:<dense system>  = BM25 + that system
        sysm = L.RRFLinker([build("bm25", store, cache), build(name[4:], store, cache)])
    elif name.startswith("rerank:"):  # rerank:<first-stage system>
        sysm = L.RerankLinker(build(name[7:], store, cache), docs)
    else:
        raise SystemExit(f"unknown system {name}")
    cache[key] = sysm
    return sysm


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--systems", default="bm25,e5-small")
    ap.add_argument("--datasets", default="tech,house,techwolf,ar-xling")
    ap.add_argument("--split", default="test", choices=["test", "validation"])
    ap.add_argument("--suffix", default="", help="result-file suffix, e.g. _m4")
    ap.add_argument("--baseline", default="bm25", help="system for paired-bootstrap deltas")
    ap.add_argument("--sample", type=int, default=0, help="seeded subsample per dataset (0 = all)")
    a = ap.parse_args()

    store = load_esco_store()
    sets = {}
    for d in a.datasets.split(","):
        if d == "ar-xling":
            sets[d] = ar_xling(store)
        elif not (d == "techwolf" and a.split == "validation"):
            sets[d] = dataset(d, a.split, store)
        if d in sets and a.sample and len(sets[d]["cases"]) > a.sample:
            sets[d]["cases"] = random.Random(SEED).sample(sets[d]["cases"], a.sample)

    out_path = ROOT / "eval" / "results" / f"linking_{a.split}{'_s' + str(a.sample) if a.sample else ''}{a.suffix}.json"
    results = json.loads(out_path.read_text("utf-8")) if out_path.exists() else {}
    results["_meta"] = {"esco_version": store.version, "seed": SEED, "split": a.split,
                        "sample": a.sample, "deleaked": True, "datasets": {k: {"n": len(v["cases"]),
                        "unresolved_labels": len(v["unresolved_labels"]),
                        "removed_for_leakage": v.get("removed_for_leakage", 0)} for k, v in sets.items()}}
    cache: dict = {}
    for s in a.systems.split(","):
        gates = [check_model(m) for m in models_needed(s) if m not in LOADED]   # already-loaded models cost nothing extra
        if not all(g["ok"] for g in gates):
            results[s] = {"status": "skipped_insufficient_memory", "memory_gate": gates}
            print(s, "SKIPPED", json.dumps(gates), flush=True)
            out_path.write_text(json.dumps(results, indent=1) + "\n", "utf-8")
            continue
        linker = build(s, store, cache)
        LOADED.update(models_needed(s))
        results[s] = {d: evaluate(linker, v["cases"]) for d, v in sets.items()}
        from qoyn_career.evaluation.datasets import bootstrap_ci
        for d in sets:
            results[s][d]["mrr_ci95"] = bootstrap_ci(results[s][d]["per_query_mrr"])
        results[s]["_peak_rss_gib"] = round((peak_rss_bytes() or 0) / GiB, 2)
        print(s, json.dumps({d: (r["mrr"], r["rp@5"], r["ms_per_query"]) for d, r in results[s].items()
                             if not d.startswith("_")}), flush=True)
    base = a.baseline if a.baseline in results else None
    if base:  # paired bootstrap of MRR delta vs baseline, per dataset
        for s in results:
            if s.startswith("_") or s == base or "status" in results[s]:
                continue
            results[s]["_vs_" + base] = {d: paired_bootstrap(results[s][d]["per_query_mrr"], results[base][d]["per_query_mrr"])
                                         for d in sets if "per_query_mrr" in results[s].get(d, {})
                                         and "per_query_mrr" in results[base].get(d, {})}
            print(s, "vs", base, json.dumps(results[s]["_vs_" + base]))
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(json.dumps(results, indent=1) + "\n", "utf-8")
    print(f"-> {out_path}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
