"""Command-line entry point: ``qoyn-skills`` (or ``python -m qoyn_skill_intelligence``)."""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path
from typing import List, Optional

from .extraction import SkillExtractor
from .gap import SkillGapAnalyzer


def _read_text(args) -> Optional[str]:
    if getattr(args, "file", None):
        return Path(args.file).read_text(encoding="utf-8")
    return getattr(args, "text", None)


def main(argv: Optional[List[str]] = None) -> int:
    p = argparse.ArgumentParser(prog="qoyn-skills", description="QOYN Skill Intelligence")
    sub = p.add_subparsers(dest="cmd", required=True)

    ex = sub.add_parser("extract", help="extract skills from free text")
    ex.add_argument("text", nargs="?")
    ex.add_argument("--file", help="read text from a UTF-8 file")

    gp = sub.add_parser("gap", help="skill-gap analysis against a target role")
    gp.add_argument("--role", required=True)
    gp.add_argument("--skills", default="", help="comma-separated declared skills")
    gp.add_argument("--text", help="free-text profile / CV text")
    gp.add_argument("--file", help="read profile text from a UTF-8 file")

    rk = sub.add_parser("rank", help="rank all roles by fit")
    rk.add_argument("--skills", default="")
    rk.add_argument("--text")
    rk.add_argument("--file")
    rk.add_argument("--top", type=int, default=5)

    sub.add_parser("roles", help="list available role keys")

    args = p.parse_args(argv)
    analyzer = SkillGapAnalyzer()

    if args.cmd == "extract":
        text = _read_text(args)
        if not text:
            p.error("provide text or --file")
        out = [m.to_dict() for m in SkillExtractor(analyzer.taxonomy).extract(text)]
    elif args.cmd == "gap":
        out = analyzer.analyze(args.role, args.skills, _read_text(args))
    elif args.cmd == "rank":
        out = analyzer.rank_roles(args.skills, _read_text(args), args.top)
    else:
        out = [{"key": r.key, "title": r.title} for r in analyzer.roles]

    json.dump(out, sys.stdout, indent=2, ensure_ascii=False)
    sys.stdout.write("\n")
    return 0 if not (isinstance(out, dict) and out.get("ok") is False) else 1


if __name__ == "__main__":  # pragma: no cover
    raise SystemExit(main())
