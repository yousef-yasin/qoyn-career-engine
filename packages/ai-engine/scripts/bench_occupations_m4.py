"""Occupation-matching benchmark (M4). SYNTHETIC, seeded; validation/test on DISJOINT occupations.

    python scripts/bench_occupations_m4.py --split validation   # tune lambda / margin here
    python scripts/bench_occupations_m4.py --split test --lam <v> --margin <m>   # report once

Profiles: 'clean' = 5 essential skills of the target (alt labels, sentence templates);
'noisy' = 3 essential + 2 essential skills of a random OTHER occupation (distractors).
Metrics (separately): exact R@1/R@5/R@10, MRR; ISCO-4 family R@1/R@5; bootstrap 95% CIs.
Selective prediction: answer exact top-1 only if relative score margin (s1-s2)/s1 >= margin,
otherwise fall back to family level; reports coverage and exact precision when answering.
The authored seed profiles (n=5) are reported separately and never used for tuning.
-> eval/results/occupations_m4_<split>.json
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
from qoyn_career.evaluation.datasets import bootstrap_ci  # noqa: E402

TEMPLATES = ["Experience with {}.", "Skilled in {}.", "I have worked on {}.", "Responsible for {}.", "Knowledge of {}."]
SEEDS = {"validation": 1001, "test": 2002}
# post-fix issue 4 variants: (EXACT_REQUIRES_DISTINCT, EXACT_REQUIRES_FAMILY_LEAD)
RULES = {"margin_only": (False, False), "fix7": (False, True), "distinct": (True, True),
         "distinct_nolead": (True, False)}
N = 200


def occ_split(eng):
    occs = sorted(u for u, o in eng.store.occupations.items() if len(o["essential_skills"]) >= 6)
    random.Random(17).shuffle(occs)
    h = len(occs) // 2
    return {"validation": occs[:h], "test": occs[h:]}


def phrase(eng, rng, s):
    rec = eng.store.skills.get(s, {})
    alts = rec.get("alt", {}).get("en") or [rec.get("label", {}).get("en", "")]
    return rng.choice(TEMPLATES).format(rng.choice(alts))


def build_cases(eng, pool, all_occ, seed):
    rng = random.Random(seed)
    out = {"clean": [], "noisy": []}
    for uri in rng.sample(pool, N):
        ess = eng.store.occupations[uri]["essential_skills"]
        out["clean"].append({"text": " ".join(phrase(eng, rng, s) for s in rng.sample(ess, 5)), "gold": uri})
        other = rng.choice([o for o in all_occ if o != uri])
        distract = rng.sample(eng.store.occupations[other]["essential_skills"], 2)
        parts = [phrase(eng, rng, s) for s in rng.sample(ess, 3) + distract]
        rng.shuffle(parts)
        out["noisy"].append({"text": " ".join(parts), "gold": uri})
    return out


def isco4(eng, u):
    return (eng.store.occupations[u].get("isco_group") or "")[:4]


def evaluate(eng, cases, evs, scoring, lam=None):
    if lam is not None:
        eng.ONET_LAMBDA = lam
    per = {k: [] for k in ("exact@1", "exact@5", "exact@10", "mrr", "family@1", "family@5")}
    margins, correct1, abstained, levels = [], [], 0, {}
    for c, ev in zip(cases, evs):
        recs = eng.recommend(c["text"], top_k=50, scoring=scoring, _ev=ev)
        if not recs:
            abstained += 1
            for k in per:
                per[k].append(0.0)
            margins.append(0.0)
            correct1.append(False)
            continue
        ids = [r["occupation_uri"] for r in recs]
        rank = ids.index(c["gold"]) + 1 if c["gold"] in ids else None
        fam = isco4(eng, c["gold"])
        per["exact@1"].append(float(rank == 1))
        per["exact@5"].append(float(bool(rank and rank <= 5)))
        per["exact@10"].append(float(bool(rank and rank <= 10)))
        per["mrr"].append(1 / rank if rank else 0.0)
        per["family@1"].append(float(isco4(eng, ids[0]) == fam))
        per["family@5"].append(float(fam in {isco4(eng, u) for u in ids[:5]}))
        s1, s2 = recs[0]["score"], (recs[1]["score"] if len(recs) > 1 else 0.0)
        margins.append((s1 - s2) / s1 if s1 else 0.0)
        correct1.append(rank == 1)
        # the engine's OWN answer level (M4 margin rule; + family consensus after the CV-audit fix 7)
        lvl = recs[0].get("answer_level")
        levels.setdefault(lvl, []).append(
            float(rank == 1) if lvl == "exact" else float(recs[0].get("family_isco4") == fam) if lvl == "family" else 0.0)
    out = {k: {"value": round(100 * sum(v) / len(v), 2), "ci95": bootstrap_ci(v)} for k, v in per.items()}
    out["abstained_pct"] = round(100 * abstained / len(cases), 2)
    n = len(cases)
    out["answer_levels"] = {lvl: {"share_pct": round(100 * len(v) / n, 2),
                                  "precision_pct": round(100 * sum(v) / len(v), 2) if lvl != "abstain" else None,
                                  "precision_ci95": bootstrap_ci(v) if lvl != "abstain" else None}
                            for lvl, v in levels.items()}
    return out, margins, correct1


def selective(margins, correct1, m):
    ans = [c for g, c in zip(margins, correct1) if g >= m]
    return {"margin": m, "coverage_pct": round(100 * len(ans) / len(margins), 2),
            "exact_precision_when_answering": round(100 * sum(ans) / len(ans), 2) if ans else None,
            "precision_ci95": bootstrap_ci([float(x) for x in ans]) if ans else None}


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--split", default="validation", choices=["validation", "test"])
    ap.add_argument("--lam", type=float, default=None, help="O*NET lambda (test: value chosen on validation)")
    ap.add_argument("--margin", type=float, default=None, help="selective margin (test: chosen on validation)")
    ap.add_argument("--family-majority", type=float, default=None,
                    help="override esco_engine.FAMILY_MAJORITY (fix-7 variant selection on validation only)")
    ap.add_argument("--tag", default="", help="result-file suffix")
    ap.add_argument("--exact-rules", default="fix7,distinct,distinct_nolead",
                    help="answer-level rule variants compared on the SAME evidence (post-fix issue 4)")
    a = ap.parse_args()
    import qoyn_career.analysis.esco_engine as EE
    if a.family_majority is not None:
        EE.FAMILY_MAJORITY = a.family_majority
    default_rule = (EE.EXACT_REQUIRES_DISTINCT, EE.EXACT_REQUIRES_FAMILY_LEAD)
    eng = build_default_engine()
    from qoyn_career.kg import onet
    eng.attach_onet(onet.build(eng.store.occupations, eng.lexical.tax.resolve))
    pools = occ_split(eng)
    sets = build_cases(eng, pools[a.split], sorted(eng.store.occupations), SEEDS[a.split])
    res = {"_meta": {"kind": "SYNTHETIC", "split": a.split, "n_per_set": N, "seed": SEEDS[a.split],
                     "occupation_pool": f"disjoint 50/50 split (seed 17), {len(pools[a.split])} occupations",
                     "linker": getattr(eng.linker, "system", None) or "lexical-only",
                     "link_calibrator": bool(getattr(eng.linker, "calibrator", None)),
                     "family_majority": EE.FAMILY_MAJORITY,
                     "exact_requires_distinct": EE.EXACT_REQUIRES_DISTINCT,
                     "exact_requires_family_lead": EE.EXACT_REQUIRES_FAMILY_LEAD}}
    lams = [0.25, 0.5, 1.0] if a.split == "validation" else [a.lam if a.lam is not None else 0.5]
    for name, cases in sets.items():
        evs = [eng.profile_evidence(c["text"]) for c in cases]
        res[name] = {}
        for sc in ("coverage", "idf_coverage", "bm25"):
            r, mg, c1 = evaluate(eng, cases, evs, sc)
            res[name][sc] = r
            if sc == "bm25":
                res[name]["bm25_answer_levels_by_rule"] = {}
                for rule in [x for x in a.exact_rules.split(",") if x]:
                    EE.EXACT_REQUIRES_DISTINCT, EE.EXACT_REQUIRES_FAMILY_LEAD = RULES[rule]
                    rr, _, _ = evaluate(eng, cases, evs, "bm25")
                    res[name]["bm25_answer_levels_by_rule"][rule] = rr["answer_levels"]
                    print(name, "rule", rule, {k: (v["share_pct"], v["precision_pct"]) for k, v in rr["answer_levels"].items()},
                          flush=True)
                EE.EXACT_REQUIRES_DISTINCT, EE.EXACT_REQUIRES_FAMILY_LEAD = default_rule
                grid = [0.0, 0.05, 0.1, 0.15, 0.2, 0.3] if a.split == "validation" else [a.margin or 0.0]
                res[name]["bm25_selective"] = [selective(mg, c1, m) for m in grid]
        for lam in lams:
            r, _, _ = evaluate(eng, cases, evs, "bm25+onet", lam)
            res[name][f"bm25+onet(lam={lam})"] = r
        for k, v in res[name].items():
            if isinstance(v, dict) and "exact@1" in v:
                print(name, k, {m: v[m]["value"] for m in ("exact@1", "exact@10", "mrr", "family@1", "family@5")}, flush=True)
        print(name, "selective", res[name]["bm25_selective"], flush=True)
    out = ROOT / "eval" / "results" / f"occupations_m4_{a.split}{a.tag}.json"
    out.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
