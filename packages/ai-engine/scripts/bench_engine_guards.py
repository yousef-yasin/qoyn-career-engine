"""Engine-level validation of the external-eval guards (finding 1: acronym pairs; finding 3:
generic evidence) on the SAME inputs: "off" = both guards disabled (pre-fix behaviour), "on" = the
engine's DEFAULT configuration (ACRONYM_PAIR_GUARD=True, GENERIC_EVIDENCE_GUARD=False - the generic
guard is experimental and disabled by default). VALIDATION splits only.

1. TechWolf validation (tech, house - the only validation splits; public, CC BY 4.0): per sentence, engine
   profile_evidence -> concepts with confidence >= SHOW ("demonstrated") vs gold ESCO skills.
   Micro precision / recall / F1, and how many links each guard changed.
2. Synthetic occupation validation (bench_occupations_m4 cases, seed 1001): bm25 ranking metrics
   and answer levels, guards OFF vs ON.

    python scripts/bench_engine_guards.py   -> eval/results/engine_guards_validation.json
"""
from __future__ import annotations

import json
import os
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "src"))
sys.path.insert(0, str(ROOT / "scripts"))
os.environ.setdefault("HF_HOME", str(ROOT.parents[2] / ".hf-cache"))

import qoyn_career.analysis.esco_engine as EE  # noqa: E402
from qoyn_career.analysis.esco_engine import SHOW, build_default_engine  # noqa: E402
from qoyn_career.evaluation.datasets import bootstrap_ci, load_public  # noqa: E402


DEFAULTS = {"ACRONYM_PAIR_GUARD": EE.ACRONYM_PAIR_GUARD, "GENERIC_EVIDENCE_GUARD": EE.GENERIC_EVIDENCE_GUARD}
ONLY = None   # --only NAME: compare NAME False vs True, every other guard at its engine default


def set_guards(on: bool):
    """on -> the engine defaults; off -> both guards disabled. With --only, just that guard toggles."""
    if ONLY:
        setattr(EE, ONLY, on)
        return
    for k, v in DEFAULTS.items():
        setattr(EE, k, v if on else False)


def conf_map(eng, text):
    ev = eng.profile_evidence(text)
    return {u: eng._requirement_conf(u, ev)[0] for u in ev}


def linking(eng):
    out = {}
    for name in ("tech", "house"):   # techwolf has no validation split
        cases = load_public(f"techwolf-{name}-validation", eng.store)["cases"]
        res = {}
        for on in (False, True):
            set_guards(on)
            tp = fp = fn = 0
            per = []
            for c in cases:
                dem = {u for u, p in conf_map(eng, c["text"]).items() if p >= SHOW}
                t, f, n = len(dem & c["gold"]), len(dem - c["gold"]), len(c["gold"] - dem)
                tp, fp, fn = tp + t, fp + f, fn + n
                per.append(dem)
            p = tp / (tp + fp) if tp + fp else 0.0
            r = tp / (tp + fn) if tp + fn else 0.0
            res["on" if on else "off"] = {"precision": round(100 * p, 2), "recall": round(100 * r, 2),
                                          "f1": round(100 * 2 * p * r / (p + r), 2) if p + r else 0.0,
                                          "tp": tp, "fp": fp, "fn": fn}
            res.setdefault("_sets", []).append(per)
        off, on = res.pop("_sets")
        changed = [(a ^ b, c["gold"]) for a, b, c in zip(off, on, cases) if a != b]
        res["sentences_changed"] = len(changed)
        res["removed_demonstrations_that_were_gold"] = sum(len(d & g) for d, g in changed)
        res["removed_demonstrations_not_gold"] = sum(len(d - g) for d, g in changed)
        res["n"] = len(cases)
        out[name] = res
        print(name, json.dumps(res), flush=True)
    return out


def occupations(eng):
    import bench_occupations_m4 as B
    pools = B.occ_split(eng)
    sets = B.build_cases(eng, pools["validation"], sorted(eng.store.occupations), B.SEEDS["validation"])
    out = {}
    for name, cases in sets.items():
        out[name] = {}
        for on in (False, True):
            set_guards(on)
            evs = [eng.profile_evidence(c["text"]) for c in cases]
            r, _, _ = B.evaluate(eng, cases, evs, "bm25")
            out[name]["on" if on else "off"] = {**{m: r[m]["value"] for m in ("exact@1", "exact@10", "mrr", "family@1")},
                                                "answer_levels": {k: (v["share_pct"], v["precision_pct"])
                                                                  for k, v in r["answer_levels"].items()}}
        print(name, json.dumps(out[name]), flush=True)
    return out


def main() -> int:
    global ONLY
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument("--only", default=None, help="toggle one engine guard (e.g. VENDOR_PRODUCT_GUARD); "
                                                  "writes engine_guards_validation_<name>.json")
    ONLY = ap.parse_args().only
    if ONLY and not isinstance(getattr(EE, ONLY, None), bool):
        ap.error(f"unknown guard {ONLY!r}")
    default = getattr(EE, ONLY) if ONLY else None
    eng = build_default_engine()
    system = getattr(eng.linker, "system", None)
    print("linker", system, flush=True)
    others = {k: getattr(EE, k) for k in ("ACRONYM_PAIR_GUARD", "GENERIC_EVIDENCE_GUARD", "VENDOR_PRODUCT_GUARD")
              if k != ONLY}
    meta = ({"config_off": {ONLY: False, **others}, "config_on": {ONLY: True, **others}} if ONLY else
            {"config_off": {k: False for k in DEFAULTS}, "config_on": dict(DEFAULTS)})
    res = {"_meta": {"split": "validation", "linker": system, "show": SHOW, **meta},
           "techwolf_validation_engine_links": linking(eng), "synthetic_occupations_validation": occupations(eng)}
    if ONLY:
        setattr(EE, ONLY, default)
    else:
        set_guards(True)
    name = f"engine_guards_validation_{ONLY.lower()}.json" if ONLY else "engine_guards_validation.json"
    p = ROOT / "eval" / "results" / name
    p.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", p)
    return 0


if __name__ == "__main__":
    sys.exit(main())
