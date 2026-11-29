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
    ev.add_argument("gold", nargs="?", default="eval/gold/seed_v0.jsonl")
    sub.add_parser("sources")
    a = p.parse_args(argv)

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
