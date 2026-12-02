"""Build eval/datasets.json: provenance + licence + kind + split + sha256 for every eval dataset.

    python scripts/build_eval_manifest.py

Public files live outside git (../.bench next to the repository, or QOYN_BENCH_DIR;
re-downloadable); in-repo files are
checksummed in place. Human data is never listed with a path inside the repository.
"""
import csv
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "src"))
from qoyn_career.evaluation.datasets import BENCH_DIR, MANIFEST, sha256_file  # noqa: E402

HF = "https://huggingface.co/datasets/TechWolf/skill-extraction-{}/resolve/main/{}.csv"
rows = []
for name in ("tech", "house", "techwolf"):
    for split in ("validation", "test"):
        f = BENCH_DIR / f"{name}_{split}.csv"
        if not f.exists():
            continue
        with open(f, encoding="utf-8") as fh:
            n_rows = sum(1 for _ in csv.DictReader(fh))
        rows.append({"id": f"techwolf-{name}-{split}", "kind": "public", "split": split, "language": "en",
                     "file": f.name, "location": "bench_dir", "url": HF.format(name, split),
                     "licence": "CC BY 4.0", "licence_verified": "2026-11-29",
                     "version": "HF main (labels: ESCO v1.1.0)", "rows": n_rows, "sha256": sha256_file(f),
                     "provenance": "Decorte et al. / TechWolf; English job-ad sentences annotated with ESCO skills"})
seed = ROOT / "eval" / "authored" / "seed_v0.jsonl"
rows.append({"id": "authored-seed-v0", "kind": "authored", "split": "test", "language": "en+ar",
             "file": str(seed.relative_to(ROOT)).replace("\\", "/"), "location": "repo",
             "licence": "project-internal", "licence_verified": "n/a", "version": "v0 (M1)",
             "rows": sum(1 for l in seed.read_text("utf-8").splitlines() if l.strip()), "sha256": sha256_file(seed),
             "provenance": "Hand-written by the developer (Claude) in M1 as illustrative profiles. NOT real CVs. "
                           "Exploratory only; never used for tuning."})
hn = ROOT / "eval" / "authored" / "hard_negatives_v1.jsonl"
rows.append({"id": "authored-hard-negatives-v1", "kind": "authored", "split": "test", "language": "en+ar",
             "file": str(hn.relative_to(ROOT)).replace("\\", "/"), "location": "repo",
             "licence": "project-internal", "licence_verified": "n/a", "version": "v1 (M4)",
             "rows": sum(1 for l in hn.read_text("utf-8").splitlines() if l.strip()), "sha256": sha256_file(hn),
             "provenance": "Hand-written by the developer (Claude) in M4: common-word alias traps and "
                           "ambiguous positives. NOT real CVs. Regression test only; not an accuracy claim."})
rows.append({"id": "synthetic-esco", "kind": "synthetic", "split": "generated", "language": "en/ar",
             "file": None, "location": "generated", "licence": "derived from ESCO v1.2.1 (Decision 2011/833/EU)",
             "licence_verified": "2026-11-29", "version": "seeded generators in scripts/bench_*.py",
             "rows": None, "sha256": None,
             "provenance": "Generated from ESCO labels by seeded code; validation and test use disjoint seeds/skills."})
MANIFEST.write_text(json.dumps({"schema": 1, "datasets": rows}, indent=1, ensure_ascii=False) + "\n", "utf-8")
print(len(rows), "datasets ->", MANIFEST)
