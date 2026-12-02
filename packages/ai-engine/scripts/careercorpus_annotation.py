"""CareerCorpus annotation workflow (human gold labels; see docs/ai-engine/annotation/CAREERCORPUS.md).
Every output that holds CV text, labels or engine output goes to a folder OUTSIDE any git work tree.

    python scripts/careercorpus_annotation.py sample   --xlsx <CareerCorpus.xlsx> --out <private_dir> [--annotators A1,A2]
    python scripts/careercorpus_annotation.py validate --manifest <dir>/sample_manifest.json --records <a.jsonl> [<b.jsonl> ...]
    python scripts/careercorpus_annotation.py agreement --manifest ... --records ...
    python scripts/careercorpus_annotation.py predict  --xlsx ... --manifest ... --out <private>/predictions_dev.json [--split dev]
    python scripts/careercorpus_annotation.py evaluate --manifest ... --records ... --predictions <private>/predictions_dev.json [--split dev]
    python scripts/careercorpus_annotation.py propose  --manifest ... --out <private>/engine/proposals_dev.json
    python scripts/careercorpus_annotation.py serve    --manifest ...   # review page; saves every click
    python scripts/careercorpus_annotation.py status | finish-dev | freeze | final-test --manifest ...

The test split is reported ONCE, after every decision is final: it needs a `freeze` of the engine,
and `final-test` refuses a second run. Nothing here creates labels: engine output is only ever a
PROPOSAL that a person accepts or rejects; validate/evaluate read labels written by people.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
import time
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
    # newline="": write "\n" as-is on every OS - annotation offsets index the exact text
    p.write_text(obj if isinstance(obj, str) else json.dumps(obj, indent=1, ensure_ascii=False) + "\n", "utf-8",
                 newline="")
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


def split_texts(manifest_path, m, split, xlsx=None):
    """{doc_id: text} for one split, from the .xlsx or from the private texts/ folder; every text
    must match the manifest hash (the frozen sample)."""
    docs = {d["doc_id"]: d["text"] for d in CC.load_corpus(xlsx)} if xlsx else None
    out = {}
    for it in (x for x in m["items"] if x["split"] == split):
        if docs is not None:
            text = docs.get(it["doc_id"])
        else:
            f = Path(manifest_path).parent / "texts" / split / f"{it['doc_id']}.txt"
            text = f.read_bytes().decode("utf-8") if f.exists() else None
        if text is None or CC.sha256(text) != it["text_sha256"]:
            raise SystemExit(f"{it['doc_id']}: text not found or changed since sampling")
        out[it["doc_id"]] = text
    return out


def cmd_predict(a):
    guard_split(a)
    if a.split == "test":
        check_freeze(a.manifest)
    from qoyn_career.analysis.esco_engine import build_default_engine
    from qoyn_career.linking.profile_linker import linkable_segments
    m = load_manifest(a.manifest)
    texts = split_texts(a.manifest, m, a.split, a.xlsx)
    eng = build_default_engine()
    preds = {}
    for it in (x for x in m["items"] if x["split"] == a.split):
        text = texts[it["doc_id"]]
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


def run_evaluate(m, recs, P, split, store=None, single_annotator=False, linker=None):
    """Metrics on one split's gold CVs: all, blind-only and assisted-only, agreement (or why it is
    unavailable) and an error breakdown. ``P`` = predictions[doc_id]."""
    rep = CC.validate_collection(recs, m, store)
    if rep["errors"]:
        raise SystemExit(f"{len(rep['errors'])} validation errors; run validate first")
    split_docs = {it["doc_id"] for it in m["items"] if it["split"] == split}
    gold = {d: r for d, r in CC.gold_by_doc(recs, m, allow_single=single_annotator).items() if d in split_docs}
    blind = {d: r for d, r in gold.items() if not CC.is_assisted(r)}
    assisted = {d: r for d, r in gold.items() if CC.is_assisted(r)}
    agr = CC.agreement([r for r in recs if r["doc_id"] in split_docs], m)
    label = (lambda u: store.label(u) if u in store.skills else u) if store else (lambda u: u)
    people = {}
    for r in recs:
        if r.get("status") == "complete" and r["annotator_id"] != CC.ADJUDICATOR:
            people.setdefault(r["doc_id"], set()).add(r["annotator_id"])
    double = {it["doc_id"] for it in m["items"] if it["split"] == split and it["annotators_required"] == 2}
    in_split = lambda xs: [x for x in xs if x in split_docs]   # noqa: E731
    return {"_meta": {"split": split, "linker": linker, "docs_in_split": len(split_docs),
                      "gold_docs": len(gold), "blind_docs": len(blind), "assisted_docs": len(assisted),
                      "missing_annotation": sum(1 for d in split_docs if not people.get(d)),
                      "awaiting_second_annotator": sum(1 for d in double if len(people.get(d, ())) == 1),
                      "pending_adjudication": len(in_split(rep["pending_adjudication"])),
                      "gold_policy": "single annotator (no second annotator)" if single_annotator else "adjudicated / single-assigned"},
            "agreement": agr if agr.get("docs") else "unavailable: no CV has two independent complete annotations",
            "all": CC.evaluate(gold, P), "blind": CC.evaluate(blind, P), "assisted": CC.evaluate(assisted, P),
            "errors": CC.error_analysis(gold, P, label)}


def cmd_evaluate(a):
    guard_split(a)
    if a.split == "test":
        check_freeze(a.manifest)
    m = load_manifest(a.manifest)
    pred = json.loads(Path(a.predictions).read_text("utf-8"))
    if pred["_meta"]["split"] != a.split:
        raise SystemExit(f"predictions are for {pred['_meta']['split']}, not {a.split}")
    res = run_evaluate(m, read_jsonl(a.records), pred["predictions"], a.split, esco_store(a), a.single_annotator,
                       pred["_meta"].get("linker"))
    print(json.dumps(res, indent=1))
    if a.out:
        print("->", write(a.out, res))
    return 0


PROPOSE_FLOOR = 0.25      # proposals below this engine confidence are not shown (noise)
STRONG = 0.8              # "strong" = the text names the ESCO label, or confidence >= STRONG without ambiguity


def cmd_propose(a):
    """PROPOSED (never gold) labels for review: every skill the engine links with confidence >=
    PROPOSE_FLOOR, with spans, confidence, evidence type and flags; unlinked text; top-10
    occupations. Flags: uncertain (< SHOW, the engine itself would not claim it), inferred (the text
    does not name the skill), ambiguous (another skill is proposed on an overlapping span)."""
    guard_split(a)
    if a.split == "test":
        check_freeze(a.manifest)
    from qoyn_career.analysis.esco_engine import SHOW, build_default_engine
    from qoyn_career.linking.profile_linker import linkable_segments
    m = load_manifest(a.manifest)
    texts = Path(a.manifest).parent / "texts" / a.split
    eng = build_default_engine()
    linker = getattr(eng.linker, "system", None)
    if linker != "rrf:e5-base" and not a.allow_fallback:
        raise SystemExit(f"STOP: the engine loaded {linker!r}, not rrf:e5-base (free memory?); --allow-fallback to override")
    out = {}
    for it in (x for x in m["items"] if x["split"] == a.split):
        text = (texts / f"{it['doc_id']}.txt").read_bytes().decode("utf-8")
        if CC.sha256(text) != it["text_sha256"]:
            raise SystemExit(f"{it['doc_id']}: text file does not match the manifest hash")
        ps = eng.profile_skills(text)
        props = []
        for s in ps["skills"]:
            if s["confidence"] < PROPOSE_FLOOR:
                continue
            spans = {}
            for e in s["evidence"]:
                mm = re.match(r"(\d+)-(\d+)", e["locator"] or "")
                if mm and e["strength"] > 0:
                    sp = (int(mm.group(1)), int(mm.group(2)))
                    spans[sp] = e.get("evidence_type") or spans.get(sp) or "explicit_list"
            if not spans:
                continue
            named = s["explicit"] or any(eng.supported_by(s["esco_uri"], text[b:e]) for b, e in spans)
            props.append({"esco_uri": s["esco_uri"], "label": s["label"], "confidence": s["confidence"],
                          "explicit": s["explicit"], "also_matches": s["also_matches"], "cautions": s["cautions"],
                          "spans": [{"start": b, "end": e, "evidence_type": t if t in CC.EVIDENCE_TYPES else "explicit_list"}
                                    for (b, e), t in sorted(spans.items())],
                          "flags": (["uncertain"] if s["confidence"] < SHOW else []) + ([] if named else ["inferred"])})
        for p in props:
            others = [q["label"] for q in props if q is not p and any(x["start"] < y["end"] and y["start"] < x["end"]
                                                                      for x in p["spans"] for y in q["spans"])]
            if others:
                p["flags"].append("ambiguous")
                p["alternatives"] = sorted(set(others))[:4]
            p["tier"] = ("strong" if (p["explicit"] or p["confidence"] >= STRONG) and "ambiguous" not in p["flags"]
                         else "uncertain" if "uncertain" in p["flags"] else "likely")
        props.sort(key=lambda p: p["spans"][0]["start"])
        covered = [(x["start"], x["end"]) for p in props for x in p["spans"]]
        unlinked = [[s.start, s.end] for s in linkable_segments(text)
                    if not any(b < s.end and s.start < e for b, e in covered) and len(s.text.split()) >= 1]
        recs = eng.recommend(text, top_k=10)
        occ = [{"esco_uri": r["occupation_uri"], "label": r["label"], "isco4": (r["isco_group"] or "")[:4],
                "score": r["score"], "essential_demonstrated": r["essential_demonstrated"],
                "essential_total": r["essential_total"]} for r in recs]
        out[it["doc_id"]] = {"skills": props, "unlinked_segments": unlinked, "occupations": occ,
                             "answer_level": recs[0].get("answer_level") if recs else "abstain",
                             "answer_reason": recs[0].get("answer_reason") if recs else "too little evidence"}
    p = write(a.out, {"_meta": {"status": "PROPOSED - machine-generated, NOT gold", "split": a.split, "linker": linker,
                                "floor": PROPOSE_FLOOR, "show": SHOW, "manifest_dataset_sha256": m["dataset_sha256"]},
                      "proposals": out})
    n = sum(len(v["skills"]) for v in out.values())
    print(f"{len(out)} {a.split} CVs, {n} proposed skills ({linker}) -> {p}")
    return 0


def esco_index_js(store) -> str:
    """Public ESCO v1.2.1 labels for the review page's search (no CV data)."""
    sk = [[u.replace(CC.SKILL_PREFIX, ""), store.label(u), " | ".join(store.alt_labels(u, "en"))[:300]]
          for u in store.skills if u.startswith(CC.SKILL_PREFIX)]
    oc = [[u.replace(CC.OCC_PREFIX, ""), o["label"].get("en") or "", (o.get("isco_group") or "")[:4],
           " | ".join((o.get("alt") or {}).get("en", []))[:300]] for u, o in store.occupations.items()]
    return "const ESCO = " + json.dumps({"skills": sk, "occupations": oc}, ensure_ascii=False, separators=(",", ":")) + ";\n"


def _review_docs(a, m, store):
    """Page data per mode. assisted: PROPOSED engine labels, double-annotated CVs blind;
    blind: no proposals (second annotator: double-annotated CVs only);
    adjudicate: the two annotators' complete labels as proposals, tagged by who chose them."""
    texts = Path(a.manifest).parent / "texts" / a.split
    items = [it for it in m["items"] if it["split"] == a.split]
    if a.mode != "assisted":
        items = [it for it in items if it["annotators_required"] == 2]
    props = json.loads(Path(a.proposals).read_text("utf-8")) if a.mode == "assisted" else None
    if props is not None and props["_meta"]["split"] != a.split:
        raise SystemExit(f"proposals are for {props['_meta']['split']}, not {a.split}")
    recs = {}
    if a.mode == "adjudicate":
        for r in read_jsonl(sorted(private_path(a.records_dir).glob("*.jsonl"))):
            if r["status"] == "complete" and r["annotator_id"] != CC.ADJUDICATOR:
                recs.setdefault(r["doc_id"], []).append(r)
        items = [it for it in items if len(recs.get(it["doc_id"], [])) >= 2]
    occ_label = lambda u: (store.occupations.get(u) or {}).get("label", {}).get("en", u)   # noqa: E731
    docs = []
    for it in items:
        text = (texts / f"{it['doc_id']}.txt").read_bytes().decode("utf-8")
        if CC.sha256(text) != it["text_sha256"]:
            raise SystemExit(f"{it['doc_id']}: text file does not match the manifest hash")
        d = {"doc_id": it["doc_id"], "domain": it["domain"], "split": it["split"], "text": text,
             "blind": a.mode == "blind" or (a.mode == "assisted" and it["annotators_required"] == 2),
             "skills": [], "unlinked": [], "occupations": [], "answer_level": "", "answer_reason": ""}
        if a.mode == "assisted" and not d["blind"]:
            p = props["proposals"][it["doc_id"]]
            d.update(skills=p["skills"], unlinked=p["unlinked_segments"], answer_level=p["answer_level"],
                     answer_reason=p["answer_reason"],
                     occupations=[{**o, "why": f"{o['essential_demonstrated']}/{o['essential_total']} essential skills shown"}
                                  for o in p["occupations"]])
        elif a.mode == "adjudicate":
            rs = sorted(recs[it["doc_id"]], key=lambda r: r["annotator_id"])
            by = {}
            for r in rs:
                for s in r["skills"]:
                    by.setdefault((s["esco_uri"], s["start"], s["end"]), {"who": [], "et": s["evidence_type"]})["who"].append(r["annotator_id"])
            for (u, b, e), v in sorted(by.items(), key=lambda kv: kv[0][1]):
                agree = len(v["who"]) == len(rs)
                d["skills"].append({"esco_uri": u, "label": store.label(u) if u in store.skills else u,
                                    "confidence": len(v["who"]) / len(rs), "tier": "strong" if agree else "likely",
                                    "flags": [] if agree else [" + ".join(v["who"]) + " only"],
                                    "also_matches": [], "cautions": [], "spans": [{"start": b, "end": e, "evidence_type": v["et"]}]})
            occ = {}
            for r in rs:
                for o in r["occupations"]:
                    occ.setdefault((o["esco_uri"], o["isco4"]), []).append(r["annotator_id"])
            d["occupations"] = [{"esco_uri": u, "isco4": i, "label": occ_label(u) if u != CC.ISCO_ONLY else "ISCO-4 group only",
                                 "why": "chosen by " + " + ".join(w)} for (u, i), w in occ.items()]
            d["answer_reason"] = "annotators: " + ", ".join(r["annotator_id"] for r in rs)
        docs.append(d)
    return docs


# ------------------------------------------------------------------ review server, status, freeze, final test
FREEZE = "freeze.json"
TEST_RESULT = "reports/test_final.json"
DEV_RESULT = "reports/dev_eval.json"


def work_dir(manifest_path) -> Path:
    return private_path(Path(manifest_path).resolve().parent)


def engine_fingerprint() -> dict:
    """sha256 over every engine source and data file (the annotation/evaluation tooling itself is
    excluded: fixing a report does not change what the engine predicts) plus key package versions."""
    import hashlib
    from importlib import metadata
    h, n = hashlib.sha256(), 0
    files = [f for base in (ROOT / "src", ROOT / "data") if base.exists() for f in base.rglob("*")
             if f.is_file() and "__pycache__" not in f.parts and f.suffix != ".pyc"
             and "annotation" not in f.relative_to(ROOT).parts[:3]]
    for f in sorted(files, key=lambda f: f.relative_to(ROOT).as_posix()):
        h.update(f.relative_to(ROOT).as_posix().encode() + b"\0" + hashlib.sha256(f.read_bytes()).digest())
        n += 1
    vers = {}
    for pkg in ("qoyn-skill-intelligence", "sentence-transformers", "torch", "transformers"):
        try:
            vers[pkg] = metadata.version(pkg)
        except metadata.PackageNotFoundError:
            vers[pkg] = None
    return {"sha256": h.hexdigest(), "files": n, "versions": vers}


def check_freeze(manifest_path) -> dict:
    """The test split may only be touched by the frozen engine."""
    f = work_dir(manifest_path) / FREEZE
    if not f.exists():
        raise SystemExit("STOP: the engine is not frozen. Finish dev, then run `freeze` before touching the test split.")
    fr = json.loads(f.read_text("utf-8"))
    now = engine_fingerprint()
    if now["sha256"] != fr["engine"]["sha256"] or now["versions"] != fr["engine"]["versions"]:
        raise SystemExit("STOP: the engine changed since it was frozen (source, data or package versions). "
                         "The test result would not describe the frozen engine.")
    return fr


def _git(*args) -> str:
    import subprocess
    try:
        return subprocess.run(["git", *args], cwd=ROOT, capture_output=True, text=True, timeout=30).stdout.strip()
    except Exception:          # noqa: BLE001 - git is optional metadata
        return ""


def _records(W: Path):
    return read_jsonl(sorted((W / "records").glob("*.jsonl"))) if (W / "records").exists() else []


def finish_dev(manifest_path, predictions=None) -> str:
    """Dev metrics on the gold labels that exist (single-annotator policy if no second annotator),
    then the report. Called automatically when the last dev CV is completed."""
    W = work_dir(manifest_path)
    m = load_manifest(manifest_path)
    from qoyn_career.kg.esco_store import load_esco_store
    pf = Path(predictions) if predictions else W / "engine" / "predictions_dev_baseline.json"
    pred = json.loads(pf.read_text("utf-8"))
    res = run_evaluate(m, _records(W), pred["predictions"], "dev", load_esco_store(), single_annotator=True,
                       linker=pred["_meta"].get("linker"))
    res["_meta"]["predictions"] = pf.name
    write(W / DEV_RESULT, res)
    return str(write_report(W))


def _fmt(x) -> str:
    if not isinstance(x, dict) or x.get("value") is None:
        return "n/a"
    ci = x.get("ci95")
    n = f"{x['num']}/{x['den']}" if "num" in x else f"n={x.get('n')}"
    return f"{x['value']:.1f} [{ci[0]:.1f}, {ci[1]:.1f}] ({n})" if ci else f"{x['value']:.1f} ({n})"


METRICS = ("extraction_recall", "linking_precision", "linking_recall", "exact@1", "exact@3", "exact@5",
           "family@1", "family@3", "family@5")


def write_report(W: Path) -> Path:
    """Private Markdown report from whatever results exist; aggregates only (no CV text or labels)."""
    L = ["# CareerCorpus evaluation report", ""]
    fr = json.loads((W / FREEZE).read_text("utf-8")) if (W / FREEZE).exists() else None
    for name, rel in (("Dev (analysis split)", DEV_RESULT), ("Test (scored once, frozen engine)", TEST_RESULT)):
        L += [f"## {name}", ""]
        if not (W / rel).exists():
            L += ["Not run yet.", ""]
            continue
        r = json.loads((W / rel).read_text("utf-8"))
        mt = r["_meta"]
        L += [f"Linker `{mt.get('linker')}` · gold CVs {mt['gold_docs']}/{mt['docs_in_split']} "
              f"(blind {mt['blind_docs']}, assisted {mt['assisted_docs']}) · unlabelled {mt['missing_annotation']} · "
              f"awaiting 2nd annotator {mt.get('awaiting_second_annotator', 0)} · pending adjudication {mt['pending_adjudication']} · gold policy: {mt['gold_policy']}", "",
              "Values in %, 95% bootstrap CI over CVs.", "",
              "| Metric | All | Blind (unbiased) | Assisted |", "|---|---|---|---|"]
        for k in METRICS:
            L.append(f"| {k} | {_fmt(r['all'].get(k))} | {_fmt(r['blind'].get(k))} | {_fmt(r['assisted'].get(k))} |")
        agr = r["agreement"]
        L += ["", "**Inter-annotator agreement:** " + (agr if isinstance(agr, str) else
              f"{agr['docs']} CVs; span F1 (overlap) {agr['skill_span_f1_overlap']}, top-1 ISCO-4 kappa "
              f"{agr['occupation_top1_isco4_kappa']} (targets 0.70 / 0.60)"), ""]
        e = r["errors"]
        L += ["**Where errors are:** "
              f"extraction misses {e['extraction_misses']['total']}, linking misses {e['linking_misses']['total']}, "
              f"false-positive links {e['false_positive_links']['total']}, top-1 occupation family misses "
              f"{e['occupation_family_misses_top1']['total']}.", ""]
        for k in ("extraction_misses", "linking_misses", "false_positive_links", "occupation_family_misses_top1"):
            if e[k]["top"]:
                L.append(f"- {k}: " + "; ".join(f"{a} ({b})" for a, b in e[k]["top"][:8]))
        L.append("")
    L += ["## Engine freeze", "", (f"Frozen {fr['frozen_at']} at git `{fr['git_head'][:10]}`, engine sha256 "
                                   f"`{fr['engine']['sha256'][:16]}` ({fr['engine']['files']} files)." if fr else "Not frozen yet."), "",
          "## Limitations", "",
          "- One annotator unless a second one completes the blind subset: agreement is then unavailable and "
          "no number here is an accuracy claim (protocol: agreement targets first).",
          "- Assisted labels are anchored to the engine (accepted proposals); the blind column is the unbiased "
          "estimate, but it rests on few CVs - read its CI.",
          "- 40 CVs per split, 6 domains, English only; CIs are wide.",
          "- Gold follows ESCO v1.2.1 granularity; near-synonym skills count as misses unless the engine folded them.", ""]
    return write(W / "reports" / "REPORT.md", "\n".join(L) + "\n")


def build_session(a):
    """The review session for serve (separate so tests can drive it without a socket)."""
    from qoyn_career.annotation import review_server as RV
    from qoyn_career.kg.esco_store import load_esco_store
    m = load_manifest(a.manifest)
    W = work_dir(a.manifest)
    if a.split == "test":
        check_freeze(a.manifest)        # test labels are made only for the frozen engine's final run
    a.proposals = a.proposals or str(W / "engine" / f"proposals_{a.split}.json")
    a.records_dir = a.records_dir or str(W / "records")
    if a.mode == "assisted" and not Path(a.proposals).exists():
        raise SystemExit(f"no proposals at {a.proposals}; run propose first")
    store = load_esco_store()
    docs = _review_docs(a, m, store)
    if not docs:
        raise SystemExit("nothing to review in this mode (adjudication needs two complete annotations)")
    esco_js = W / "review" / "esco_index.js"
    if not esco_js.exists():
        write(esco_js, esco_index_js(store))
    annotator = CC.ADJUDICATOR if a.mode == "adjudicate" else a.annotator
    props = json.loads(Path(a.proposals).read_text("utf-8"))["proposals"] if Path(a.proposals).exists() else {}
    title = {"assisted": "Review", "blind": "Blind second annotation", "adjudicate": "Adjudication"}[a.mode]
    sess = RV.ReviewSession(W, m, docs, annotator, f"{a.split}_{a.mode}_{annotator}",
                            source="annotators" if a.mode == "adjudicate" else "engine", store=store, proposals=props,
                            on_all_complete=(lambda: finish_dev(a.manifest)) if a.split == "dev" else None,
                            title=f"{title} · {a.split} · {annotator}")
    return sess, esco_js


def cmd_serve(a):
    """The review page on http://127.0.0.1:<port>; every click is saved to the private folder."""
    import webbrowser
    from qoyn_career.annotation import review_server as RV
    sess, esco_js = build_session(a)
    html = Path(__file__).with_name("careercorpus_review.html").read_text("utf-8")
    srv = RV.serve(sess, html, esco_js, a.port)
    url = f"http://127.0.0.1:{a.port}/"
    opener = write(sess.work / "review" / "OPEN_REVIEW.html", RV.opener_html(url))
    pr = sess.progress()
    print(f"{sess.title}: {pr['total']} CVs ({pr['blind_total']} blind, shown first), {pr['done']} done.\n"
          f"  page:  {url}  (opened via {opener})\n  saves: {sess.records_file}\n"
          f"  Ctrl+C stops the server; every click is already saved.", flush=True)
    if not a.no_browser:
        webbrowser.open(opener.as_uri())
    try:
        srv.serve_forever()
    except KeyboardInterrupt:
        pass
    return 0


def cmd_finish_dev(a):
    print("report ->", finish_dev(a.manifest, a.predictions))
    res = json.loads((work_dir(a.manifest) / DEV_RESULT).read_text("utf-8"))
    print(json.dumps({k: res["all"].get(k) for k in METRICS}, indent=1))
    return 0


def cmd_status(a):
    """Where the evaluation stands and the single next action."""
    m = load_manifest(a.manifest)
    W = work_dir(a.manifest)
    recs = _records(W)
    gold = CC.gold_by_doc(recs, m, allow_single=True)
    by = {}
    for r in recs:
        if r["status"] == "complete":
            by.setdefault(r["doc_id"], set()).add(r["annotator_id"])
    lines, nxt = [], None
    for sp in CC.SPLITS:
        items = [it for it in m["items"] if it["split"] == sp]
        dbl = [it for it in items if it["annotators_required"] == 2]
        g = sum(it["doc_id"] in gold for it in items)
        two = sum(len(by.get(it["doc_id"], set()) - {CC.ADJUDICATOR}) >= 2 for it in dbl)
        lines.append(f"{sp}: gold {g}/{len(items)} | double-annotated CVs with two independent annotations {two}/{len(dbl)}")
        if nxt is None and g < len(items):
            if sp == "test" and not (W / FREEZE).exists():
                nxt = f"analyse dev and fix, then: python scripts/careercorpus_annotation.py freeze --manifest {a.manifest}"
            else:
                nxt = (f"python scripts/careercorpus_annotation.py serve --manifest {a.manifest}"
                       + (" --split test" if sp == "test" else ""))
        if sp == "dev" and g == len(items) and not (W / DEV_RESULT).exists() and nxt is None:
            nxt = f"python scripts/careercorpus_annotation.py finish-dev --manifest {a.manifest}"
    lines.append("freeze: " + ("yes" if (W / FREEZE).exists() else "no") + " | test scored: " +
                 ("yes (once)" if (W / TEST_RESULT).exists() else "no"))
    if nxt is None and not (W / TEST_RESULT).exists():
        nxt = f"python scripts/careercorpus_annotation.py final-test --manifest {a.manifest}"
    print("\n".join(lines))
    print("agreement: " + ("available" if any(len(v - {CC.ADJUDICATOR}) >= 2 for v in by.values())
                           else "unavailable (no second annotator yet)"))
    print("next: " + (nxt or "done - see reports/REPORT.md"))
    return 0


def cmd_freeze(a):
    """Record the exact engine that will be scored on test. Allowed once dev is fully labelled."""
    m = load_manifest(a.manifest)
    W = work_dir(a.manifest)
    for done in (TEST_RESULT, "reports/diagnostic_test.json", "reports/test_run.lock"):
        if (W / done).exists():
            raise SystemExit("the test split was already run with the frozen engine; the freeze is final")
    gold = CC.gold_by_doc(_records(W), m, allow_single=True)
    dev = [it["doc_id"] for it in m["items"] if it["split"] == "dev"]
    complete = all(d in gold for d in dev)
    if not complete and not a.diagnostic_only:
        raise SystemExit(f"dev is not fully labelled ({sum(d in gold for d in dev)}/{len(dev)}); freeze after the dev decisions "
                         "(or --diagnostic-only when no human labels will exist)")
    fr = {"frozen_at": time.strftime("%Y-%m-%dT%H:%M:%S"), "git_head": _git("rev-parse", "HEAD"),
          "basis": "human dev labels" if complete else "automated diagnostics on dev (no human gold)",
          "git_dirty_engine": bool(_git("status", "--porcelain", "--", "src", "data")),
          "engine": engine_fingerprint(), "manifest_dataset_sha256": m["dataset_sha256"]}
    if (W / FREEZE).exists():           # an earlier freeze (still before any test run) is kept, not lost
        hist = W / "reports" / "freeze_history.jsonl"
        old = hist.read_text("utf-8") if hist.exists() else ""
        write(hist, old + json.dumps(json.loads((W / FREEZE).read_text("utf-8"))) + "\n")
    print("frozen ->", write(W / FREEZE, fr), "| engine sha256", fr["engine"]["sha256"][:16])
    if fr["git_dirty_engine"]:
        print("note: engine files have uncommitted changes; the fingerprint covers them, but commit before reporting")
    return 0


def cmd_final_test(a):
    """Predict and score the test split ONCE with the frozen engine. Refuses a second run."""
    m = load_manifest(a.manifest)
    W = work_dir(a.manifest)
    if (W / TEST_RESULT).exists():
        raise SystemExit(f"the test split was already scored once ({W / TEST_RESULT}); it is never re-run")
    fr = check_freeze(a.manifest)
    recs = _records(W)
    gold = CC.gold_by_doc(recs, m, allow_single=True)
    test = [it["doc_id"] for it in m["items"] if it["split"] == "test"]
    if not all(d in gold for d in test):
        raise SystemExit(f"test labels incomplete ({sum(d in gold for d in test)}/{len(test)}); finish the test review first")
    pf = W / "engine" / "predictions_test_final.json"
    cmd_predict(argparse.Namespace(manifest=a.manifest, xlsx=None, out=str(pf), split="test", final_test=True))
    pred = json.loads(pf.read_text("utf-8"))
    from qoyn_career.kg.esco_store import load_esco_store
    res = run_evaluate(m, recs, pred["predictions"], "test", load_esco_store(), single_annotator=True,
                       linker=pred["_meta"].get("linker"))
    res["_meta"].update(engine_sha256=fr["engine"]["sha256"], scored_at=time.strftime("%Y-%m-%dT%H:%M:%S"))
    write(W / TEST_RESULT, res)
    print("test scored once ->", W / TEST_RESULT, "| report ->", write_report(W))
    return 0


def cmd_import_review(a):
    """Exported review JSONL -> schema records (only accepted or human-added items), validated,
    merged into <records_dir>/<annotator>.jsonl. Never writes an invalid or undecided record."""
    m = load_manifest(a.manifest)
    items = {it["doc_id"]: it for it in m["items"]}
    store = esco_store(a)
    rd = private_path(a.records_dir)
    new, bad = {}, []
    for r in read_jsonl(a.review):
        it = items.get(r.get("doc_id"))
        if it is None:
            bad.append(f"{r.get('doc_id')}: not in the manifest")
            continue
        if r["status"] == "complete" and r.get("undecided"):
            bad.append(f"{r['doc_id']}: complete but has undecided suggestions")
            continue
        src = r.get("source", "engine")
        acc = len({(s["esco_uri"], s["start"]) for s in r["skills"] if s.get("source") == src})
        tag = "" if r.get("blind") or src != "engine" or not r.get("suggestions_total") else \
            f"[assisted: engine proposals accepted for {acc} mentions; {r['suggestions_total']} skills proposed]"
        rec = {"schema_version": CC.SCHEMA_VERSION, "doc_id": it["doc_id"], "annotator_id": r["annotator_id"],
               "split": it["split"], "text_sha256": it["text_sha256"], "status": r["status"], "no_skills": r["no_skills"],
               "skills": [{k: s[k] for k in ("start", "end", "esco_uri", "evidence_type")} |
                          ({"note": {"engine": "engine-suggested, accepted", "annotators": "from annotator labels"}[s["source"]]}
                           if s.get("source") in ("engine", "annotators") else {}) for s in r["skills"]],
               "occupations": r["occupations"], "notes": " ".join(x for x in (tag, r.get("notes", "").strip()) if x)}
        errs = CC.validate_record(rec, it, store)
        if errs:
            bad += [f"{it['doc_id']}: {e}" for e in errs]
            continue
        new[(rec["annotator_id"], rec["doc_id"])] = rec
    for ann in sorted({k[0] for k in new}):
        f = rd / f"{ann}.jsonl"
        old = read_jsonl([f]) if f.exists() else []
        for r in old:
            n = new.get((ann, r["doc_id"]))
            if n is not None and r["status"] == "complete" and n != r and not a.replace:
                bad.append(f"{r['doc_id']}: a different complete record by {ann} exists; kept it (use --replace to overwrite)")
                del new[(ann, r["doc_id"])]
        keep = [r for r in old if (ann, r["doc_id"]) not in new] + [r for k, r in new.items() if k[0] == ann]
        write(f, "".join(json.dumps(r, ensure_ascii=False) + "\n" for r in sorted(keep, key=lambda r: r["doc_id"])))
    print(f"imported {len(new)} records ({sum(r['status'] == 'complete' for r in new.values())} complete); rejected {len(bad)}")
    for x in bad:
        print("  ", x)
    all_recs = read_jsonl(sorted(rd.glob("*.jsonl")))
    rep = CC.validate_collection(all_recs, m, store)
    done = {it for it, x in items.items() if x["split"] == "dev"} & {r["doc_id"] for r in all_recs if r["status"] == "complete"}
    print(f"all records: errors {len(rep['errors'])} | complete dev CVs {len(done)}/40 | "
          f"missing {len(rep['missing'])} | pending adjudication {len(rep['pending_adjudication'])}")
    return 1 if bad or rep["errors"] else 0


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
            p.add_argument("--single-annotator", action="store_true",
                           help="no second annotator: use the one complete record of double-annotated CVs as gold")
    p = sub.add_parser("predict")
    p.add_argument("--xlsx", help="CareerCorpus .xlsx (default: the private texts/ next to the manifest)")
    p.add_argument("--manifest", required=True)
    p.add_argument("--out", required=True, help="private output file")
    p.add_argument("--split", default="dev", choices=CC.SPLITS)
    p.add_argument("--final-test", action="store_true")
    p = sub.add_parser("propose", help="PROPOSED labels (never gold) from the real engine, for review")
    p.add_argument("--manifest", required=True)
    p.add_argument("--out", required=True, help="private output file")
    p.add_argument("--split", default="dev", choices=CC.SPLITS)
    p.add_argument("--final-test", action="store_true")
    p.add_argument("--allow-fallback", action="store_true", help="accept a smaller linker than rrf:e5-base")
    p = sub.add_parser("serve", help="the review page on 127.0.0.1; every click saved to the private folder")
    p.add_argument("--manifest", required=True)
    p.add_argument("--mode", default="assisted", choices=("assisted", "blind", "adjudicate"),
                   help="assisted: all CVs of the split, double-annotated ones blind; blind: second annotator, "
                        "double-annotated CVs only; adjudicate: resolve two annotations")
    p.add_argument("--proposals", help="default: <work>/engine/proposals_<split>.json")
    p.add_argument("--records-dir", help="default: <work>/records")
    p.add_argument("--annotator", default="A1")
    p.add_argument("--split", default="dev", choices=CC.SPLITS)
    p.add_argument("--port", type=int, default=8765)
    p.add_argument("--no-browser", action="store_true")
    for name in ("status", "freeze", "final-test", "finish-dev"):
        p = sub.add_parser(name)
        p.add_argument("--manifest", required=True)
        if name == "freeze":
            p.add_argument("--diagnostic-only", action="store_true",
                           help="freeze without human dev labels (automated diagnostic track)")
        if name == "finish-dev":
            p.add_argument("--predictions", help="default: <work>/engine/predictions_dev_baseline.json")
    p = sub.add_parser("import-review", help="exported review batch -> validated records")
    p.add_argument("--manifest", required=True)
    p.add_argument("--review", nargs="+", required=True)
    p.add_argument("--records-dir", required=True, help="private folder outside git")
    p.add_argument("--no-esco", action="store_true")
    p.add_argument("--replace", action="store_true", help="overwrite an existing different complete record")
    a = ap.parse_args(argv)
    return {"sample": cmd_sample, "validate": cmd_validate, "agreement": cmd_agreement, "predict": cmd_predict,
            "evaluate": cmd_evaluate, "serve": cmd_serve, "import-review": cmd_import_review,
            "propose": cmd_propose, "status": cmd_status, "freeze": cmd_freeze, "final-test": cmd_final_test,
            "finish-dev": cmd_finish_dev}[a.cmd](a)


if __name__ == "__main__":
    sys.exit(main())
