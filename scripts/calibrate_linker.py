"""Fit rank calibration on VALIDATION (tech+house), measure ECE on TEST.

    python scripts/calibrate_linker.py rrf-small

Writes src/qoyn_career/data/calibration_<system>.json (used at runtime).
Baseline for comparison: the previous fixed prior (0.60 for every link).
"""
from __future__ import annotations

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import bench_linking as B  # noqa: E402

from qoyn_career.linking import calibration  # noqa: E402

MAX_RANK = 10


def runs_for(linker, cases):
    return [[u for u, _ in r] for r in linker.rank([c["text"] for c in cases], MAX_RANK)], [c["gold"] for c in cases]


def main(system: str) -> int:
    store = B.load_esco_store()
    linker = B.build(system, store, {})
    val = sum((B.dataset(d, "validation", store)["cases"] for d in ("tech", "house")), [])
    runs, golds = runs_for(linker, val)
    table = calibration.fit(runs, golds, MAX_RANK)
    report = {"fit_on": f"validation tech+house (n={len(val)})", "test": {}}
    for d in ("tech", "house", "techwolf"):
        cases = B.dataset(d, "test", store)["cases"]
        r, g = runs_for(linker, cases)
        report["test"][d] = {"n": len(cases),
                             "ece_calibrated": calibration.ece_of(table, r, g, MAX_RANK),
                             "ece_fixed_prior_0.6": calibration.ece_of({1: 0.6}, r, g, MAX_RANK)}
    out = B.ROOT / "src" / "qoyn_career" / "data" / f"calibration_{system.replace(':', '_')}.json"
    calibration.save(out, system, table, {"esco_version": store.version, **report})
    print(json.dumps({"table": table, **report}, indent=1))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "rrf-small"))
