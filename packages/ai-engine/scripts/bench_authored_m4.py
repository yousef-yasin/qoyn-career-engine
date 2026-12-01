"""Developer-AUTHORED seed profiles (n=5, NOT real CVs): rank of the gold occupation and the
engine's own answer level. Exploratory only - never used for tuning.

    python scripts/bench_authored_m4.py [--tag _x]   -> eval/results/occupations_m4_authored<tag>.json
"""
from __future__ import annotations

import argparse
import json
import os
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "src"))
os.environ.setdefault("HF_HOME", str(ROOT.parents[2] / ".hf-cache"))

from qoyn_career.analysis.esco_engine import build_default_engine  # noqa: E402
from qoyn_career.kg.graph import load_esco_graph  # noqa: E402


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--tag", default="")
    a = ap.parse_args()
    eng = build_default_engine()
    from qoyn_career.kg import onet
    eng.attach_onet(onet.build(eng.store.occupations, eng.lexical.tax.resolve))
    g = load_esco_graph()
    rows = [json.loads(l) for l in (ROOT / "eval/authored/seed_v0.jsonl").read_text("utf-8").splitlines() if l.strip()]
    res = {"_meta": {"kind": "AUTHORED (developer-written, NOT real CVs), n=5, exploratory",
                     "linker": getattr(eng.linker, "system", None)}}
    fam = lambda u: (eng.store.occupations[u].get("isco_group") or "")[:4]   # noqa: E731
    for r in rows:
        if not r.get("gold_occupation"):
            continue
        gold = g.occupation(r["gold_occupation"]).uri
        ev = eng.profile_evidence(r["text"])
        row = {"linked_concepts": len(ev), "distinct_skills": eng.distinct_skill_count(ev)}
        for sc in ("bm25", "bm25+onet"):
            recs = eng.recommend(r["text"], top_k=3039, scoring=sc, _ev=ev)
            if not recs:
                row[sc] = {"rank": "abstain"}
                continue
            ids = [x["occupation_uri"] for x in recs]
            top = recs[0]
            row[sc] = {"rank": ids.index(gold) + 1 if gold in ids else None,
                       "family_top5": fam(gold) in {fam(u) for u in ids[:5]},
                       "top1": top["label"], "top1_family_correct": fam(ids[0]) == fam(gold),
                       "level": top.get("answer_level"), "answer_family": top.get("family_isco4"),
                       "answer_family_correct": top.get("family_isco4") == fam(gold),
                       "margin": top.get("top1_margin"), "reason": top.get("answer_reason")}
        res[r["id"]] = row
        print(r["id"], json.dumps(row), flush=True)
    out = ROOT / "eval" / "results" / f"occupations_m4_authored{a.tag}.json"
    out.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
