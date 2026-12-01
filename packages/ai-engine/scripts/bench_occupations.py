"""Occupation-ranking benchmark: compares scoring functions end-to-end.

    python scripts/bench_occupations.py [--n 300] [--k 5]

1. occ-synth (SYNTHETIC, seeded): profile = k sentences built from k random
   essential skills of an occupation (alternative label when available, else
   preferred). Gold = that occupation; lenient = same ISCO 4-digit group.
   Optimistic in absolute terms (labels come from ESCO itself) - use for
   *relative* comparison of scorers only.
2. seed-authored: the 5 seed_v0 profiles with a gold occupation. These were WRITTEN BY
   THE DEVELOPER (Claude) in M1 as illustrative cases - NOT real or consented CVs.
   n=5: exploratory only; no tuning on them.

Results -> eval/results/occupations.json
"""
from __future__ import annotations

import argparse
import json
import os
import random
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "src"))
os.environ.setdefault("HF_HOME", str(ROOT.parents[2] / ".hf-cache"))

from qoyn_career.analysis.esco_engine import EscoCareerEngine, build_default_engine  # noqa: E402
from qoyn_career.kg.graph import load_esco_graph  # noqa: E402

SEED = 13
TEMPLATES = ["Experience with {}.", "Skilled in {}.", "I have worked on {}.", "Responsible for {}.", "Knowledge of {}."]


def synth(engine: EscoCareerEngine, n: int, k: int):
    rng = random.Random(SEED)
    occs = sorted(u for u, o in engine.store.occupations.items() if len(o["essential_skills"]) >= k + 1)
    cases = []
    for uri in rng.sample(occs, n):
        skills = rng.sample(engine.store.occupations[uri]["essential_skills"], k)
        parts = []
        for s in skills:
            rec = engine.store.skills.get(s, {})
            alts = rec.get("alt", {}).get("en") or [rec.get("label", {}).get("en", "")]
            parts.append(rng.choice(TEMPLATES).format(rng.choice(alts)))
        cases.append({"text": " ".join(parts), "gold": uri})
    return cases


def seed_real():
    g = load_esco_graph()
    rows = [json.loads(l) for l in (ROOT / "eval/authored/seed_v0.jsonl").read_text("utf-8").splitlines() if l.strip()]
    return [{"text": r["text"], "gold": g.occupation(r["gold_occupation"]).uri, "id": r["id"]}
            for r in rows if r.get("gold_occupation")]


def isco4(engine, uri):
    return (engine.store.occupations[uri].get("isco_group") or "")[:4]


def score(engine, cases, scoring, evs):
    m = {"recall@1": 0, "recall@10": 0, "mrr": 0.0, "isco4_recall@10": 0, "abstained": 0}
    ranks = []
    for c, ev in zip(cases, evs):
        recs = engine.recommend(c["text"], top_k=50, scoring=scoring, _ev=ev)
        if not recs:
            m["abstained"] += 1
            ranks.append(None)
            continue
        ids = [r["occupation_uri"] for r in recs]
        rank = ids.index(c["gold"]) + 1 if c["gold"] in ids else None
        ranks.append(rank)
        m["recall@1"] += rank == 1
        m["recall@10"] += bool(rank and rank <= 10)
        m["mrr"] += 1 / rank if rank else 0
        m["isco4_recall@10"] += isco4(engine, c["gold"]) in {isco4(engine, u) for u in ids[:10]}
    n = len(cases)
    out = {k: round(100 * v / n, 2) for k, v in m.items()}
    out["n"] = n
    return out, ranks


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--n", type=int, default=300)
    ap.add_argument("--k", type=int, default=5)
    a = ap.parse_args()
    eng = build_default_engine()
    from qoyn_career.kg import onet
    eng.attach_onet(onet.build(eng.store.occupations, eng.lexical.tax.resolve))
    sets = {"occ-synth": synth(eng, a.n, a.k), "seed-authored(n=5,exploratory)": seed_real()}
    res = {"_meta": {"seed": SEED, "n": a.n, "k": a.k, "linker": getattr(eng.linker, "system", None),
                     "esco_version": eng.store.version}}
    for name, cases in sets.items():
        evs = [eng.profile_evidence(c["text"]) for c in cases]   # link once, score many ways
        for sc in EscoCareerEngine.SCORERS:
            r, ranks = score(eng, cases, sc, evs)
            res.setdefault(sc, {})[name] = r
            if name.startswith("seed-authored"):
                r["ranks"] = {c["id"]: rk for c, rk in zip(cases, ranks)}
            print(sc, name, json.dumps(r), flush=True)
    out = ROOT / "eval" / "results" / "occupations.json"
    out.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
