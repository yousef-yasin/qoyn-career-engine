"""CareerCorpus annotation workflow (human gold labels; see docs/ai-engine/annotation/CAREERCORPUS.md).
Every output that holds CV text, labels or engine output goes to a folder OUTSIDE any git work tree.

    python scripts/careercorpus_annotation.py sample   --xlsx <CareerCorpus.xlsx> --out <private_dir> [--annotators A1,A2]
    python scripts/careercorpus_annotation.py validate --manifest <dir>/sample_manifest.json --records <a.jsonl> [<b.jsonl> ...]
    python scripts/careercorpus_annotation.py agreement --manifest ... --records ...
    python scripts/careercorpus_annotation.py predict  --xlsx ... --manifest ... --out <private>/predictions_dev.json [--split dev]
    python scripts/careercorpus_annotation.py evaluate --manifest ... --records ... --predictions <private>/predictions_dev.json [--split dev]

The test split is reported ONCE, after every decision is final: predict/evaluate on it require
--final-test. Nothing here creates labels; validate/evaluate read labels written by people.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "src"))
os.environ.setdefault("HF_HOME", str(ROOT.parents[2] / ".hf-cache"))

from qoyn_career.annotation import careercorpus as CC  # noqa: E402
from qoyn_career.annotation.core import private_path  # noqa: E402


def read_jsonl(paths):
    out = []
    for p in paths:
        for n, line in enumerate(Path(p).read_text("utf-8").splitlines(), start=1):
            if line.strip():
                try:
                    out.append(json.loads(line))
                except json.JSONDecodeError as e:
                    raise SystemExit(f"{p}:{n}: not valid JSON ({e.msg})")
    return out


def load_manifest(path):
    m = json.loads(Path(path).read_text("utf-8"))
    errs = CC.validate_manifest(m)
    if errs:
        raise SystemExit("invalid manifest:\n  " + "\n  ".join(errs))
    return m


def write(path, obj):
    p = private_path(path)
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_text(obj if isinstance(obj, str) else json.dumps(obj, indent=1, ensure_ascii=False) + "\n", "utf-8")
    return p


def guard_split(a):
    if a.split == "test" and not a.final_test:
        raise SystemExit("the test split is reported once, after all decisions; pass --final-test to confirm")


def esco_store(a):
    if a.no_esco:
        return None
    from qoyn_career.kg.esco_store import load_esco_store
    return load_esco_store()


def cmd_sample(a):
    out = private_path(a.out)
    docs = CC.load_corpus(a.xlsx)
    m = CC.sample(docs, seed=a.seed, dataset_sha256=CC.file_sha256(a.xlsx))
    errs = CC.validate_manifest(m)
    if errs:
        raise SystemExit("sample failed its own checks:\n  " + "\n  ".join(errs))
    write(out / "sample_manifest.json", m)
    text = {d["doc_id"]: d["text"] for d in docs}
    for it in m["items"]:
        write(out / "texts" / it["split"] / f"{it['doc_id']}.txt", text[it["doc_id"]])
    people = [x.strip() for x in a.annotators.split(",") if x.strip()]
    if len(people) < 2:
        raise SystemExit("--annotators needs two ids (double-annotated CVs go to both)")
    rows = {p: [] for p in people}
    single = 0
    for it in m["items"]:
        who = people[:2] if it["annotators_required"] == 2 else [people[single % len(people)]]
        single += it["annotators_required"] == 1
        for p in who:
            rows[p].append({"schema_version": CC.SCHEMA_VERSION, "doc_id": it["doc_id"], "annotator_id": p,
                            "split": it["split"], "text_sha256": it["text_sha256"], "status": "in_progress",
                            "skills": [], "no_skills": False, "occupations": [], "notes": ""})
    for p, rs in rows.items():
        write(out / "templates" / f"{p}.jsonl", "".join(json.dumps(r, ensure_ascii=False) + "\n" for r in rs))
    split = {s: sum(it["split"] == s for it in m["items"]) for s in CC.SPLITS}
    print(f"{m['n']} CVs -> {out} | splits {split} | double-annotated "
          f"{sum(it['annotators_required'] == 2 for it in m['items'])} | excluded {len(m['excluded_doc_ids'])} | "
          f"templates: " + ", ".join(f"{p} {len(rs)}" for p, rs in rows.items()))
    return 0


def cmd_validate(a):
    m = load_manifest(a.manifest)
    rep = CC.validate_collection(read_jsonl(a.records), m, esco_store(a))
    for k in ("errors", "missing", "pending_adjudication"):
        print(f"{k}: {len(rep[k])}")
        for x in rep[k][: a.show]:
            print("  ", x)
    print(f"complete docs: {rep['complete_docs']} / {rep['n_docs']}")
    return 1 if rep["errors"] else 0


def cmd_agreement(a):
    m = load_manifest(a.manifest)
    recs = read_jsonl(a.records)
    rep = CC.validate_collection(recs, m, esco_store(a))
    if rep["errors"]:
        raise SystemExit(f"{len(rep['errors'])} validation errors; run validate first")
    print(json.dumps(CC.agreement(recs, m), indent=1))
    return 0


def cmd_predict(a):
    guard_split(a)
    from qoyn_career.analysis.esco_engine import build_default_engine
    from qoyn_career.linking.profile_linker import linkable_segments
    m = load_manifest(a.manifest)
    docs = {d["doc_id"]: d for d in CC.load_corpus(a.xlsx)}
    eng = build_default_engine()
    preds = {}
    for it in (x for x in m["items"] if x["split"] == a.split):
        d = docs.get(it["doc_id"])
        if d is None or d["text_sha256"] != it["text_sha256"]:
            raise SystemExit(f"{it['doc_id']}: text not found or changed since sampling")
        text = d["text"]
        ev = eng.profile_evidence(text)
        groups = {u: g for g in eng.skill_groups(ev) for u in g}
        links = []
        for s in eng.profile_skills(text)["skills"]:
            if not s["demonstrated"]:
                continue
            spans = {(int(mm.group(1)), int(mm.group(2))) for e in s["evidence"] if e["strength"] > 0
                     for mm in [re.match(r"(\d+)-(\d+)", e["locator"] or "")] if mm}   # "start-end[|...]"
            eq = sorted(set(groups.get(s["esco_uri"], [])) - {s["esco_uri"]})
            links += [{"esco_uri": s["esco_uri"], "start": b, "end": e, "equivalent": eq} for b, e in sorted(spans)]
        recs = eng.recommend(text, top_k=10, _ev=ev)
        preds[it["doc_id"]] = {"segments": [[s.start, s.end] for s in linkable_segments(text)], "links": links,
                               "occupations": [{"esco_uri": r["occupation_uri"], "isco_group": r["isco_group"]} for r in recs],
                               "answer_level": recs[0].get("answer_level") if recs else "abstain"}
    p = write(a.out, {"_meta": {"split": a.split, "linker": getattr(eng.linker, "system", None),
                                "manifest_dataset_sha256": m["dataset_sha256"]}, "predictions": preds})
    print(f"{len(preds)} {a.split} predictions ({getattr(eng.linker, 'system', None)}) -> {p}")
    return 0


def cmd_evaluate(a):
    guard_split(a)
    m = load_manifest(a.manifest)
    recs = read_jsonl(a.records)
    rep = CC.validate_collection(recs, m, esco_store(a))
    if rep["errors"]:
        raise SystemExit(f"{len(rep['errors'])} validation errors; run validate first")
    split_docs = {it["doc_id"] for it in m["items"] if it["split"] == a.split}
    gold = {d: r for d, r in CC.gold_by_doc(recs, m).items() if d in split_docs}
    pred = json.loads(Path(a.predictions).read_text("utf-8"))
    if pred["_meta"]["split"] != a.split:
        raise SystemExit(f"predictions are for {pred['_meta']['split']}, not {a.split}")
    res = {"_meta": {"split": a.split, "linker": pred["_meta"].get("linker"), "docs_in_split": len(split_docs),
                     "missing_annotation": len(rep["missing"]), "pending_adjudication": len(rep["pending_adjudication"])},
           **CC.evaluate(gold, pred["predictions"])}
    print(json.dumps(res, indent=1))
    if a.out:
        print("->", write(a.out, res))
    return 0


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    sub = ap.add_subparsers(dest="cmd", required=True)
    s = sub.add_parser("sample")
    s.add_argument("--xlsx", required=True)
    s.add_argument("--out", required=True, help="private folder outside git")
    s.add_argument("--seed", type=int, default=CC.SEED)
    s.add_argument("--annotators", default="A1,A2")
    for name in ("validate", "agreement", "evaluate"):
        p = sub.add_parser(name)
        p.add_argument("--manifest", required=True)
        p.add_argument("--records", nargs="+", required=True)
        p.add_argument("--no-esco", action="store_true", help="skip checking ids against the ESCO dump")
        if name == "validate":
            p.add_argument("--show", type=int, default=50)
        if name == "evaluate":
            p.add_argument("--predictions", required=True)
            p.add_argument("--split", default="dev", choices=CC.SPLITS)
            p.add_argument("--final-test", action="store_true")
            p.add_argument("--out", default=None, help="optional private output file")
    p = sub.add_parser("predict")
    p.add_argument("--xlsx", required=True)
    p.add_argument("--manifest", required=True)
    p.add_argument("--out", required=True, help="private output file")
    p.add_argument("--split", default="dev", choices=CC.SPLITS)
    p.add_argument("--final-test", action="store_true")
    a = ap.parse_args(argv)
    return {"sample": cmd_sample, "validate": cmd_validate, "agreement": cmd_agreement,
            "predict": cmd_predict, "evaluate": cmd_evaluate}[a.cmd](a)


if __name__ == "__main__":
    sys.exit(main())
