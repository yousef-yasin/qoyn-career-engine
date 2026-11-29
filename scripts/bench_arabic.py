"""Arabic skill-retrieval benchmark (SYNTHETIC, held-out protocol). Seeded, reproducible.

    python scripts/bench_arabic.py --systems bm25,bm25+arstem,rrf-small

ar-heldout: skills with an Arabic preferred label are split 50/50 (seed 13).
Arabic labels of the 'known' half are indexed; queries are the Arabic labels of
1,000 skills from the 'held-out' half, whose Arabic label is NOT in the index
(no answer leakage). Gold = that skill.
Index variants: 'en' (English labels only, the M2 default) vs 'en+ar'.
Also re-runs the English public test sets on 'en+ar' to check for regressions.
-> eval/results/arabic.json
"""
from __future__ import annotations

import argparse
import json
import random
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import bench_linking as B  # noqa: E402

from qoyn_career.evaluation.skill_linking import evaluate, paired_bootstrap  # noqa: E402
from qoyn_career.linking import linkers as L  # noqa: E402
from qoyn_career.runtime.resources import check_model  # noqa: E402

SEED, N = 13, 1000


def split(store):
    uris = sorted(u for u, s in store.skills.items() if s["label"].get("ar"))
    rng = random.Random(SEED)
    rng.shuffle(uris)
    half = len(uris) // 2
    known, held = uris[:half], uris[half:]
    q = random.Random(SEED + 1).sample(held, N)
    return frozenset(held), [{"text": store.skills[u]["label"]["ar"], "gold": {u}} for u in q]


def make(system: str, docs):
    if system == "bm25":
        return L.BM25Linker(docs)
    if system == "bm25+arstem":
        return L.BM25Linker(docs, arabic_stem=True)
    if system == "rrf-small":
        return L.RRFLinker([L.BM25Linker(docs), L.e5(docs, "small")])
    if system == "rrf-base":
        return L.RRFLinker([L.BM25Linker(docs), L.e5(docs, "base")])
    if system == "rrf-small+arstem":
        return L.RRFLinker([L.BM25Linker(docs, arabic_stem=True), L.e5(docs, "small")])
    raise SystemExit(system)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--systems", default="bm25,bm25+arstem")
    ap.add_argument("--english", action="store_true", help="also run English test sets on en+ar index")
    a = ap.parse_args()
    store = B.load_esco_store()
    held, cases = split(store)
    out = B.ROOT / "eval" / "results" / "arabic.json"
    res = json.loads(out.read_text("utf-8")) if out.exists() else {}
    res["_meta"] = {"seed": SEED, "n_queries": N, "esco_version": store.version, "kind": "SYNTHETIC held-out",
                    "skills_with_ar_label": sum(1 for s in store.skills.values() if s["label"].get("ar")),
                    "heldout_skills": len(held)}
    eng_sets = {d: B.dataset(d, "test", store)["cases"] for d in ("tech", "house", "techwolf")} if a.english else {}
    for system in a.systems.split(","):
        model = "intfloat/multilingual-e5-base" if "base" in system else "intfloat/multilingual-e5-small"
        if "rrf" in system and not check_model(model)["ok"]:
            res[system] = {"status": "skipped_insufficient_memory", "gate": check_model(model)}
            continue
        for variant, langs in (("en", ("en",)), ("en+ar", ("en", "ar"))):
            docs = store.documents("labels", langs=langs, drop_ar=held)
            r = evaluate(make(system, docs), cases)
            res.setdefault(system, {})[variant] = {"ar-heldout": r}
            print(system, variant, "ar-heldout", r["mrr"], r["rp@5"], flush=True)
        res[system]["en+ar_vs_en"] = paired_bootstrap(res[system]["en+ar"]["ar-heldout"]["per_query_mrr"],
                                                       res[system]["en"]["ar-heldout"]["per_query_mrr"])
        if eng_sets:  # regression check: full Arabic labels indexed, English queries
            full = make(system, store.documents("labels", langs=("en", "ar")))
            res[system]["english_on_en+ar_index"] = {d: evaluate(full, c) for d, c in eng_sets.items()}
            print(system, "english on en+ar", {d: v["mrr"] for d, v in res[system]["english_on_en+ar_index"].items()})
        out.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
