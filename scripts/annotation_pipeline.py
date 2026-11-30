"""Annotation pipeline for the consented CV gold set. All paths MUST be outside git.

    python scripts/annotation_pipeline.py scrub    --in <raw_dir> --out <scrubbed_dir>
    python scripts/annotation_pipeline.py validate --ann <annotations_dir>
    python scripts/annotation_pipeline.py agree    --ann <annotations_dir> [--out <report.json>]

<raw_dir>: one UTF-8 .txt per CV named <doc_id>.txt (raw CVs; encrypted storage).
<annotations_dir>: <doc_id>.<annotator_id>.json records (eval/annotation/schema.json).
Only aggregate agreement numbers may be copied into the repository.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import sys
from collections import defaultdict
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "src"))
from qoyn_career.annotation.core import agreement_report, private_path, scrub, validate_record  # noqa: E402


def cmd_scrub(a) -> int:
    src, dst = private_path(a.inp), private_path(a.out)
    dst.mkdir(parents=True, exist_ok=True)
    total = defaultdict(int)
    for f in sorted(src.glob("*.txt")):
        text, counts = scrub(f.read_text("utf-8"))
        (dst / f.name).write_text(text, "utf-8")
        (dst / (f.stem + ".sha256")).write_text(hashlib.sha256(text.encode("utf-8")).hexdigest(), "utf-8")
        for k, v in counts.items():
            total[k] += v
    print(json.dumps({"files": len(list(src.glob('*.txt'))), "replacements": total,
                      "next": "MANUAL review of every scrubbed file (names, addresses, employers) before annotation"}))
    return 0


def _records(ann_dir: Path):
    return [json.loads(f.read_text("utf-8")) for f in sorted(ann_dir.glob("*.json"))]


def cmd_validate(a) -> int:
    bad = 0
    for rec in _records(private_path(a.ann)):
        errs = validate_record(rec)
        if errs:
            bad += 1
            print(rec.get("doc_id"), rec.get("annotator_id"), errs)
    print("invalid records:", bad)
    return 1 if bad else 0


def cmd_agree(a) -> int:
    by_doc = defaultdict(list)
    for rec in _records(private_path(a.ann)):
        by_doc[rec["doc_id"]].append(rec)
    pairs = [(v[0], v[1]) for v in by_doc.values() if len(v) >= 2]
    report = {"overall": agreement_report(pairs)} if pairs else {"overall": None}
    for lang in ("ar", "en", "mixed"):
        sub = [(x, y) for x, y in pairs if x["language"] == lang]
        report[lang] = agreement_report(sub) if sub else None
    print(json.dumps(report, indent=1))
    if a.out:
        private_path(a.out).write_text(json.dumps(report, indent=1), "utf-8")
    return 0


def main() -> int:
    ap = argparse.ArgumentParser()
    sub = ap.add_subparsers(dest="cmd", required=True)
    s = sub.add_parser("scrub")
    s.add_argument("--in", dest="inp", required=True)
    s.add_argument("--out", required=True)
    v = sub.add_parser("validate")
    v.add_argument("--ann", required=True)
    g = sub.add_parser("agree")
    g.add_argument("--ann", required=True)
    g.add_argument("--out")
    a = ap.parse_args()
    return {"scrub": cmd_scrub, "validate": cmd_validate, "agree": cmd_agree}[a.cmd](a)


if __name__ == "__main__":
    sys.exit(main())
