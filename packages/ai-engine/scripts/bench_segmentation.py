"""Segmentation benchmark (SYNTHETIC, seeded): Arabic / mixed / English skill-list profiles.

    python scripts/bench_segmentation.py --split validation   # choose the mode here
    python scripts/bench_segmentation.py --split test         # report once

Profiles join K=4 ESCO labels with realistic connectors (" و", " و ", "، " / ", ", " and ").
Validation and test draw from DISJOINT skill pools (seeded 50/50 split of skills that have
an Arabic label), so a mode chosen on validation is never tuned on test skills.
Metric per profile: recall and precision of linked ESCO skills (p >= min_p), bootstrap CI.
Also reports over-segmentation: share of ALL single ESCO Arabic labels a mode cuts apart.
-> eval/results/segmentation_<split>.json
"""
from __future__ import annotations

import argparse
import json
import random
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import bench_linking as B  # noqa: E402

from qoyn_career.evaluation.datasets import bootstrap_ci  # noqa: E402
from qoyn_career.linking import calibration  # noqa: E402
from qoyn_career.linking.linkers import BM25Linker, RRFLinker, e5  # noqa: E402
from qoyn_career.linking.profile_linker import SEGMENT_MODES, ProfileLinker, segment  # noqa: E402
from qoyn_career.runtime.resources import check_model  # noqa: E402

K, N = 4, 300
SPLIT_SEED = {"validation": 101, "test": 202}


def pools(store):
    uris = sorted(u for u, s in store.skills.items() if s["label"].get("ar") and s["label"].get("en"))
    random.Random(7).shuffle(uris)
    h = len(uris) // 2
    return {"validation": uris[:h], "test": uris[h:]}


def profiles(store, pool, seed):
    rng = random.Random(seed)
    out = {"ar": [], "mixed": [], "en": []}
    for lang in out:
        for _ in range(N):
            us = rng.sample(pool, K)
            if lang == "en":
                labs = [store.skills[u]["label"]["en"] for u in us]
                text = "I have experience in " + "".join(
                    (l if i == 0 else rng.choice([", ", " and "]) + l) for i, l in enumerate(labs))
            else:
                labs = [store.skills[u]["label"]["ar" if (lang == "ar" or i % 2 == 0) else "en"]
                        for i, u in enumerate(us)]
                parts = [labs[0]]
                for l in labs[1:]:
                    c = rng.choice([" و", " و ", "، "])
                    parts.append(c + l)
                text = "لدي خبرة في " + "".join(parts)
            out[lang].append({"text": text, "gold": set(us)})
    return out


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--split", default="validation", choices=["validation", "test"])
    ap.add_argument("--system", default="rrf-small", choices=["rrf-small", "rrf-base"])
    ap.add_argument("--calibrated", action="store_true", help="M4 per-link calibrator + frozen threshold")
    ap.add_argument("--modes", default=",".join(SEGMENT_MODES))
    a = ap.parse_args()
    size = a.system.split("-")[1]
    model = f"intfloat/multilingual-e5-{size}"
    gate = check_model(model)
    if not gate["ok"]:
        print("SKIPPED", gate)
        return 2
    store = B.load_esco_store()
    docs = store.documents("labels", langs=("en",))
    cal_file = "calibration_rrf-small.json" if size == "small" else "calibration_rrf_e5-base.json"
    cal = calibration.load(B.ROOT / "src" / "qoyn_career" / "data" / cal_file)
    linker = RRFLinker([BM25Linker(docs), e5(docs, size)])
    lcal = thr = None
    if a.calibrated:
        from qoyn_career.linking.scored import FeatureLinker, LinkCalibrator
        lc_path = B.ROOT / "src" / "qoyn_career" / "data" / ("link_calibrator_rrf-small.json" if size == "small"
                                                             else "link_calibrator_rrf_e5-base.json")
        linker = FeatureLinker(BM25Linker(docs), e5(docs, size))
        lcal, thr = LinkCalibrator.load(lc_path), json.loads(lc_path.read_text("utf-8"))["threshold"]
    sets = profiles(store, pools(store)[a.split], SPLIT_SEED[a.split])
    res = {"_meta": {"kind": "SYNTHETIC", "split": a.split, "system": a.system, "k": K, "n_per_lang": N,
                     "seed": SPLIT_SEED[a.split], "pool": "disjoint 50/50 skill pools (seed 7)"}}
    ar_labels = [s["label"]["ar"] for s in store.skills.values() if s["label"].get("ar")]
    res["_meta"]["calibrated"] = a.calibrated
    for mode in a.modes.split(","):
        res[mode] = {"over_segmentation_ar_labels": round(sum(1 for l in ar_labels
                                                               if len(segment(l, mode=mode)) > 1) / len(ar_labels), 4)}
        for lang, cases in sets.items():
            seg_texts, idx = [], []
            for i, c in enumerate(cases):
                segs = segment(c["text"], mode=mode)
                seg_texts += [s.text for s in segs]
                idx += [i] * len(segs)
            found = [set() for _ in cases]
            if lcal is not None:
                for i, row in zip(idx, linker.rank_features(seg_texts, 3)):
                    for u, f in row:
                        if lcal.prob(f) >= thr:
                            found[i].add(u)
            else:
                for i, run in zip(idx, linker.rank(seg_texts, 3)):
                    for r, (u, _) in enumerate(run, 1):
                        if calibration.apply(cal, r) >= 0.15:
                            found[i].add(u)
            rec = [len(f & c["gold"]) / len(c["gold"]) for f, c in zip(found, cases)]
            prec = [len(f & c["gold"]) / len(f) if f else 0.0 for f, c in zip(found, cases)]
            res[mode][lang] = {"recall": round(100 * sum(rec) / len(rec), 2), "recall_ci95": bootstrap_ci(rec),
                               "precision": round(100 * sum(prec) / len(prec), 2), "precision_ci95": bootstrap_ci(prec),
                               "segments_per_profile": round(len(seg_texts) / len(cases), 2),
                               "per_profile_recall": [round(x, 4) for x in rec]}
            print(mode, lang, res[mode][lang]["recall"], res[mode][lang]["recall_ci95"],
                  res[mode][lang]["precision"], res[mode][lang]["segments_per_profile"], flush=True)
        print(mode, "over-segmentation of single AR labels:", res[mode]["over_segmentation_ar_labels"])
    out = B.ROOT / "eval" / "results" / f"segmentation_{a.split}_{a.system}{'_calibrated' if a.calibrated else ''}.json"
    out.write_text(json.dumps(res, indent=1, ensure_ascii=False) + "\n", "utf-8")
    print("->", out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
