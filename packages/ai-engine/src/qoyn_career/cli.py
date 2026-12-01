"""`qoyn-career` command: analyze | recommend | suggest | eval | sources."""
from __future__ import annotations

import argparse
import json
import sys
from typing import List, Optional


def main(argv: Optional[List[str]] = None) -> int:
    p = argparse.ArgumentParser(prog="qoyn-career")
    sub = p.add_subparsers(dest="cmd", required=True)
    for name in ("analyze", "recommend"):
        s = sub.add_parser(name)
        s.add_argument("--text", default="")
        s.add_argument("--skills", default="", help="comma-separated declared skills")
        if name == "analyze":
            s.add_argument("--occupation", required=True)
            s.add_argument("--lang", default="en", choices=["en", "ar"])
    sg = sub.add_parser("suggest")
    sg.add_argument("term")
    ev = sub.add_parser("eval")
    ev.add_argument("gold", nargs="?", default="eval/authored/seed_v0.jsonl")
    sub.add_parser("sources")
    ea = sub.add_parser("esco-analyze", help="full-ESCO analysis (occupation URI)")
    ea.add_argument("--occupation", required=True)
    ea.add_argument("--text", default="")
    ea.add_argument("--lang", default="en", choices=["en", "ar"])
    er = sub.add_parser("esco-recommend", help="rank all 3,039 ESCO occupations")
    er.add_argument("--text", required=True)
    er.add_argument("--lang", default="en", choices=["en", "ar"])
    er.add_argument("--top", type=int, default=10)
    er.add_argument("--scoring", default="bm25", choices=["bm25", "bm25+onet", "coverage", "idf_coverage"],
                    help="bm25+onet is opt-in: benefit seen only on 3 developer-authored profiles (M3)")
    a = p.parse_args(argv)

    sys.stdout.reconfigure(encoding="utf-8")
    if a.cmd.startswith("esco-"):
        from .analysis.esco_engine import build_default_engine
        ee = build_default_engine()
        if a.cmd == "esco-recommend" and a.scoring == "bm25+onet":
            from .kg import onet
            ee.attach_onet(onet.build(ee.store.occupations, ee.lexical.tax.resolve))
        out = (ee.analyze(a.occupation, a.text, lang=a.lang) if a.cmd == "esco-analyze"
               else ee.recommend(a.text, top_k=a.top, lang=a.lang, scoring=a.scoring))
        json.dump(out, sys.stdout, indent=2, ensure_ascii=False)
        sys.stdout.write("\n")
        return 1 if isinstance(out, dict) and out.get("ok") is False else 0

    from .analysis.engine import CareerEngine
    eng = CareerEngine()
    declared = [s for s in getattr(a, "skills", "").split(",") if s.strip()]
    if a.cmd == "analyze":
        out = eng.analyze(a.occupation, a.text, declared, a.lang)
    elif a.cmd == "recommend":
        out = eng.recommend(a.text, declared)
    elif a.cmd == "suggest":
        out = eng.suggest_esco_skills(a.term)
    elif a.cmd == "eval":
        from .evaluation.benchmark import run
        out = run(a.gold, eng)
    else:
        out = [{"id": s.id, "status": s.status, "license": s.license} for s in eng.registry.all()]
    sys.stdout.reconfigure(encoding="utf-8")
    json.dump(out, sys.stdout, indent=2, ensure_ascii=False)
    sys.stdout.write("\n")
    return 1 if isinstance(out, dict) and out.get("ok") is False else 0


if __name__ == "__main__":  # pragma: no cover
    raise SystemExit(main())
