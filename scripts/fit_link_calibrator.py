"""Fit the per-link calibrator on VALIDATION; report test once. Public TechWolf data (CC BY 4.0).

    python scripts/fit_link_calibrator.py [small|base]

Validation includes sentences whose spans have no ESCO label (all candidates negative),
so the model learns to abstain. Threshold for keeping a link is chosen on validation
(max link-level F1) and then frozen. Test: ECE, AUROC, link P/R/F1 at the frozen
threshold, vs the M3 rank-only table (+ its min_p=0.15 rule).
-> src/qoyn_career/data/link_calibrator_<system>.json, eval/results/link_calibration_<system>.json
"""
from __future__ import annotations

import csv
import json
import sys
from collections import defaultdict
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import bench_linking as B  # noqa: E402

from qoyn_career.evaluation.datasets import bootstrap_ci, norm_sentence, validation_sentences, verified_path  # noqa: E402
from qoyn_career.evaluation.metrics import expected_calibration_error as ece  # noqa: E402
from qoyn_career.linking import calibration  # noqa: E402
from qoyn_career.linking.linkers import BM25Linker, e5  # noqa: E402
from qoyn_career.linking.scored import FeatureLinker, LinkCalibrator, _vec, auroc, fit_logistic  # noqa: E402
from qoyn_career.runtime.resources import check_model  # noqa: E402

K = 3


def sentences(dataset_id, store, deleak):
    """All sentences, gold = resolved ESCO URIs (may be EMPTY = no-ESCO-skill negative)."""
    gold = defaultdict(set)
    with open(verified_path(dataset_id), encoding="utf-8") as f:
        for r in csv.DictReader(f):
            gold[r["sentence"]]
            u = store.uri_for_label(r["label"]) if r["label"] != "LABEL NOT PRESENT" else None
            if u:
                gold[r["sentence"]].add(u)
    val = validation_sentences() if deleak else set()
    return [(s, g) for s, g in gold.items() if norm_sentence(s) not in val]


def rows(linker, data):
    feats = linker.rank_features([s for s, _ in data], K)
    return [(f, u in g, r) for (s, g), row in zip(data, feats) for r, (u, f) in enumerate(row, 1)]


def link_prf(items, keep):
    """items: (prob, correct, n_gold_in_sentence-weight) ; link-level precision/recall over gold links."""
    tp = sum(1 for p, c in items if keep(p) and c)
    fp = sum(1 for p, c in items if keep(p) and not c)
    return tp, fp


def main() -> int:
    size = sys.argv[1] if len(sys.argv) > 1 else "small"
    model = f"intfloat/multilingual-e5-{size}"
    if not check_model(model)["ok"]:
        print("SKIPPED", check_model(model))
        return 2
    store = B.load_esco_store()
    docs = store.documents("labels", langs=("en",))
    linker = FeatureLinker(BM25Linker(docs), e5(docs, size))
    val = sum((sentences(f"techwolf-{d}-validation", store, False) for d in ("tech", "house")), [])
    tr = rows(linker, val)
    w = fit_logistic([_vec(f) for f, _, _ in tr], [int(c) for _, c, _ in tr])
    cal = LinkCalibrator(w)
    rank_tab = calibration.load(B.ROOT / "src" / "qoyn_career" / "data" /
                                ("calibration_rrf-small.json" if size == "small" else "calibration_rrf_e5-base.json"))
    # threshold on validation: maximise link F1 (gold links counted from validation sentences)
    n_gold_val = sum(len(g) for _, g in val)
    vp = [(cal.prob(f), c) for f, c, _ in tr]
    best = max((t / 100 for t in range(5, 95)), key=lambda t: _f1(*link_prf(vp, lambda p: p >= t), n_gold_val))
    res = {"_meta": {"kind": "PUBLIC (TechWolf, CC BY 4.0)", "dense": model, "k": K, "fit_on": f"validation n={len(val)} sentences",
                     "threshold_chosen_on_validation": best, "features": list(cal.w and __import__('qoyn_career.linking.scored', fromlist=['FEATURES']).FEATURES)}}
    for d in ("tech", "house", "techwolf"):
        data = sentences(f"techwolf-{d}-test", store, True)
        te = rows(linker, data)
        n_gold = sum(len(g) for _, g in data)
        p_new = [cal.prob(f) for f, _, _ in te]
        p_old = [calibration.apply(rank_tab, r) for _, _, r in te]
        y = [c for _, c, _ in te]
        neg_sent = [i for i, (_, g) in enumerate(data) if not g]
        out = {"n_sentences": len(data), "n_no_esco_skill_sentences": len(neg_sent), "n_gold_links": n_gold,
               "ece_rank_only": ece(p_old, y), "ece_feature": ece(p_new, y),
               "auroc_rank_only": auroc(p_old, y), "auroc_feature": auroc(p_new, y)}
        for name, probs, thr in (("m3_rank_min_p_0.15", p_old, 0.15), ("feature_threshold", p_new, best)):
            tp, fp = link_prf(list(zip(probs, y)), lambda p: p >= thr)
            prec = tp / (tp + fp) if tp + fp else 0.0
            rec = tp / n_gold if n_gold else 0.0
            # per-sentence precision for CI
            per = []
            i = 0
            for (s, g), row in zip(data, [None] * len(data)):
                kept = [(probs[i + j], y[i + j]) for j in range(K) if i + j < len(y)]
                i += K
                kk = [c for p, c in kept if p >= thr]
                if kk:
                    per.append(sum(kk) / len(kk))
            negs_with_link = sum(1 for si in neg_sent if any(probs[si * K + j] >= thr for j in range(K) if si * K + j < len(probs)))
            out[name] = {"link_precision": round(100 * prec, 2), "precision_ci95": bootstrap_ci(per),
                         "link_recall": round(100 * rec, 2), "f1": round(100 * _f1(tp, fp, n_gold), 2),
                         "links_kept": tp + fp,
                         "no_esco_sentences_with_a_link_pct": round(100 * negs_with_link / max(1, len(neg_sent)), 1)}
        res[d] = out
        print(d, json.dumps(out), flush=True)
    sysname = "rrf-small" if size == "small" else "rrf_e5-base"
    cal.save(B.ROOT / "src" / "qoyn_career" / "data" / f"link_calibrator_{sysname}.json",
             {"threshold": best, "fit_on": res["_meta"]["fit_on"], "dense": model})
    out = B.ROOT / "eval" / "results" / f"link_calibration_{sysname}.json"
    out.write_text(json.dumps(res, indent=1) + "\n", "utf-8")
    print("->", out)
    return 0


def _f1(tp, fp, n_gold):
    p = tp / (tp + fp) if tp + fp else 0.0
    r = tp / n_gold if n_gold else 0.0
    return 2 * p * r / (p + r) if p + r else 0.0


if __name__ == "__main__":
    sys.exit(main())
