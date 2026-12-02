"""CareerCorpus annotation workflow (format version 1): sampling, validation, agreement, metrics.

CareerCorpus v1 (Mendeley Data, DOI 10.17632/wzzwn37gmd.1, CC BY 4.0) is a public set of English
résumés with domain labels only. This module prepares HUMAN gold labels for it; it never produces
labels itself. Plan and rationale: docs/ai-engine/EXTERNAL_EVAL.md; annotator instructions and the
workflow: docs/ai-engine/annotation/CAREERCORPUS.md; JSON schema:
eval/annotation/careercorpus.schema.json.

* ``load_corpus``        - reads the .xlsx (stdlib only) into documents with stable, text-derived ids
* ``sample``             - the 80-CV stratified sample; dev/test assigned per CV BEFORE annotation
* ``validate_manifest``  - duplicates and split leakage in a sample manifest
* ``validate_record`` / ``validate_collection`` - one annotation record / all records vs the manifest
* ``agreement``          - two-annotator agreement (span F1, occupation kappa)
* ``gold_by_doc``        - the record used as gold per document (adjudicated record wins)
* ``evaluate``           - extraction recall, linking precision/recall, occupation exact/family@k

Manifests and annotation records hold offsets, ids and hashes only - never CV text.
"""
from __future__ import annotations

import hashlib
import random
import re
import zipfile
import xml.etree.ElementTree as ET
from collections import Counter, defaultdict
from typing import Dict, Iterable, List, Optional, Sequence, Tuple

from .core import EVIDENCE_TYPES, cohen_kappa, span_f1

SCHEMA_VERSION = "qoyn-careercorpus-annotation/1"
MANIFEST_VERSION = "qoyn-careercorpus-sample/1"
CORPUS = "CareerCorpus v1 (Mendeley Data, DOI 10.17632/wzzwn37gmd.1, CC BY 4.0)"
TEXT_FIELDS = ("Education", "Skills and Achievements", "Experience")   # joined by a blank line
SEED = 20261202
# 80 CVs: Apparel and Banking oversampled (weakest domains in the diagnostic), 10 per other domain.
QUOTAS = {"Apparel": 20, "Banking": 20, "ACCOUNTANT": 10, "Finance": 10, "TEACHER": 10, "Research Assistant": 10}
DOUBLE = {"Apparel": 4, "Banking": 4, "ACCOUNTANT": 3, "Finance": 3, "TEACHER": 3, "Research Assistant": 3}   # 20
SPLITS = ("dev", "test")
STATUSES = ("in_progress", "complete")
NO_ESCO = "NO_ESCO_MATCH"          # a skill span with no fitting ESCO skill
ISCO_ONLY = "ISCO4_ONLY"           # no single ESCO occupation fits; the ISCO-4 group is the label
ADJUDICATOR = "adjudicated"        # annotator_id of the record that resolves a double annotation
SKILL_PREFIX = "http://data.europa.eu/esco/skill/"
OCC_PREFIX = "http://data.europa.eu/esco/occupation/"
RECORD_FIELDS = ("schema_version", "doc_id", "annotator_id", "split", "text_sha256", "status",
                 "skills", "no_skills", "occupations")


# ------------------------------------------------------------------ corpus
def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def doc_id_for(text: str) -> str:
    """Stable id from the annotated text (the dataset's own IDs are float-formatted and not unique)."""
    return "cc-" + sha256(text)[:12]


def corpus_text(row: Dict[str, Optional[str]]) -> str:
    """The exact text that is annotated and given to the engine; all offsets index this string."""
    return "\n\n".join(str(row[k]).strip() for k in TEXT_FIELDS if row.get(k) and str(row[k]).strip())


def _xlsx_rows(path: str) -> List[List[Optional[str]]]:
    """First worksheet of an .xlsx as rows of cell strings (stdlib only)."""
    ns = {"m": "http://schemas.openxmlformats.org/spreadsheetml/2006/main",
          "r": "http://schemas.openxmlformats.org/officeDocument/2006/relationships"}
    m = "{%s}" % ns["m"]
    with zipfile.ZipFile(path) as z:
        shared = []
        if "xl/sharedStrings.xml" in z.namelist():
            for si in ET.fromstring(z.read("xl/sharedStrings.xml")).findall("m:si", ns):
                shared.append("".join(t.text or "" for t in si.iter(m + "t")))
        rels = {r.get("Id"): r.get("Target") for r in ET.fromstring(z.read("xl/_rels/workbook.xml.rels"))}
        first = ET.fromstring(z.read("xl/workbook.xml")).find("m:sheets", ns)[0]
        target = rels[first.get("{%s}id" % ns["r"])].lstrip("/")
        sheet = ET.fromstring(z.read(target if target.startswith("xl/") else "xl/" + target))
    rows = []
    for row in sheet.iter(m + "row"):
        vals = {}
        for c in row.findall("m:c", ns):
            col = 0
            for ch in re.match(r"[A-Z]+", c.get("r")).group(0):
                col = col * 26 + ord(ch) - 64
            v, t = c.find("m:v", ns), c.get("t")
            if t == "s" and v is not None:
                vals[col - 1] = shared[int(v.text)]
            elif t == "inlineStr":
                vals[col - 1] = "".join(x.text or "" for x in c.iter(m + "t"))
            else:
                vals[col - 1] = v.text if v is not None else None
        rows.append([vals.get(i) for i in range(max(vals) + 1)] if vals else [])
    return rows


def load_corpus(path: str) -> List[dict]:
    """Documents: doc_id, source_id (dataset ID, traceability only), row, domain, text, text_sha256, chars."""
    rows = _xlsx_rows(path)
    hdr = rows[0]
    out = []
    for i, r in enumerate(rows[1:], start=2):
        d = dict(zip(hdr, r + [None] * (len(hdr) - len(r))))
        if not d.get("Domain"):
            continue
        text = corpus_text(d)
        if not text:
            continue
        out.append({"doc_id": doc_id_for(text), "source_id": str(d.get("ID")), "row": i,
                    "domain": str(d["Domain"]).strip(), "text": text, "text_sha256": sha256(text), "chars": len(text)})
    return out


def file_sha256(path: str) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for block in iter(lambda: f.read(1 << 20), b""):
            h.update(block)
    return h.hexdigest()


# ------------------------------------------------------------------ sampling
def sample(docs: Sequence[dict], seed: int = SEED, quotas: Dict[str, int] = QUOTAS,
           double: Dict[str, int] = DOUBLE, dataset_sha256: str = "") -> dict:
    """Stratified sample with a CV-level dev/test split fixed before annotation. Deterministic in
    (seed, document texts): independent of row order. Documents whose dataset ID is shared with a
    different text, and exact duplicate texts, are excluded so no CV can appear in both splits."""
    by_text = Counter(d["text_sha256"] for d in docs)
    by_src = defaultdict(set)
    for d in docs:
        by_src[d["source_id"]].add(d["text_sha256"])
    excluded = sorted({d["doc_id"] for d in docs if by_text[d["text_sha256"]] > 1 or len(by_src[d["source_id"]]) > 1})
    pool = defaultdict(dict)
    for d in docs:
        if d["doc_id"] not in excluded:
            pool[d["domain"]][d["doc_id"]] = d
    items = []
    for dom in sorted(quotas):
        cand = sorted(pool.get(dom, {}).values(), key=lambda d: sha256(f"{seed}:{d['doc_id']}"))
        if len(cand) < quotas[dom]:
            raise ValueError(f"domain {dom!r}: {len(cand)} eligible documents, quota {quotas[dom]}")
        for k, d in enumerate(cand[:quotas[dom]]):
            items.append({"doc_id": d["doc_id"], "source_id": d["source_id"], "domain": dom,
                          "split": SPLITS[k % 2], "text_sha256": d["text_sha256"], "chars": d["chars"],
                          "annotators_required": 2 if k < double.get(dom, 0) else 1})
    rng = random.Random(seed)           # annotation order: domains interleaved, not grouped
    rng.shuffle(items)
    return {"manifest_version": MANIFEST_VERSION, "schema_version": SCHEMA_VERSION, "corpus": CORPUS,
            "dataset_sha256": dataset_sha256, "seed": seed, "quotas": dict(quotas), "double": dict(double),
            "excluded_doc_ids": excluded, "n": len(items), "items": items}


def validate_manifest(manifest: dict) -> List[str]:
    """Duplicates and leakage: each doc, text and dataset ID in exactly one split, quotas met."""
    errs = []
    if manifest.get("manifest_version") != MANIFEST_VERSION:
        errs.append(f"manifest_version must be {MANIFEST_VERSION}")
    items = manifest.get("items", [])
    for key in ("doc_id", "text_sha256", "source_id"):
        seen: Dict[str, str] = {}
        for it in items:
            v = it.get(key)
            if v in seen:
                kind = "split leakage" if seen[v] != it.get("split") else "duplicate"
                errs.append(f"{kind}: {key} {v} appears more than once")
            seen[v] = it.get("split")
    for it in items:
        if it.get("split") not in SPLITS:
            errs.append(f"{it.get('doc_id')}: split must be one of {SPLITS}")
        if "text" in it:
            errs.append(f"{it.get('doc_id')}: manifests must not contain CV text")
    counts = Counter(it.get("domain") for it in items)
    for dom, q in (manifest.get("quotas") or {}).items():
        if counts[dom] != q:
            errs.append(f"domain {dom}: {counts[dom]} items, quota {q}")
    return errs


# ------------------------------------------------------------------ records
def _overlap(a: dict, b: dict) -> bool:
    return a["start"] < b["end"] and b["start"] < a["end"]


def validate_record(rec: dict, item: Optional[dict] = None, store=None) -> List[str]:
    """Problems in one annotation record (empty list = valid). ``item`` is its manifest entry
    (split, hash and length checks); ``store`` an EscoStore (ESCO ids must exist)."""
    errs = [f"missing {k}" for k in RECORD_FIELDS if k not in rec]
    if errs:
        return errs
    if "text" in rec:
        errs.append("records must not contain CV text")
    unknown = sorted(set(rec) - set(RECORD_FIELDS) - {"notes", "text"})
    if unknown:
        errs.append(f"unknown fields {unknown}")
    for i, s in enumerate(rec["skills"] if isinstance(rec["skills"], list) else []):
        extra = sorted(set(s) - {"start", "end", "esco_uri", "evidence_type", "note"})
        if extra:
            errs.append(f"skills[{i}] unknown fields {extra}")
    for k in ("skills", "occupations"):
        if not isinstance(rec[k], list):
            errs.append(f"{k} must be a list")
    if not isinstance(rec["no_skills"], bool):
        errs.append("no_skills must be true or false")
    if rec["schema_version"] != SCHEMA_VERSION:
        errs.append(f"schema_version must be {SCHEMA_VERSION}")
    if not str(rec["annotator_id"]).strip():
        errs.append("annotator_id is empty")
    if rec["split"] not in SPLITS:
        errs.append(f"split must be one of {SPLITS}")
    if not re.fullmatch(r"[0-9a-f]{64}", str(rec["text_sha256"])):
        errs.append("text_sha256 must be the sha256 hex digest of the annotated text")
    if rec["status"] not in STATUSES:
        errs.append(f"status must be one of {STATUSES}")
    if item is not None:
        if rec["split"] != item["split"]:
            errs.append(f"split leakage: record says {rec['split']}, manifest says {item['split']}")
        if rec["text_sha256"] != item["text_sha256"]:
            errs.append("text_sha256 differs from the manifest: annotated a different text")
    chars = item.get("chars") if item else None
    skills = rec["skills"] if isinstance(rec["skills"], list) else []
    for i, s in enumerate(skills):
        miss = [k for k in ("start", "end", "esco_uri", "evidence_type") if k not in s]
        if miss:
            errs.append(f"skills[{i}] missing {', '.join(miss)}")
            continue
        if not (isinstance(s["start"], int) and isinstance(s["end"], int) and 0 <= s["start"] < s["end"]):
            errs.append(f"skills[{i}] bad span {s['start']}-{s['end']}")
        elif chars is not None and s["end"] > chars:
            errs.append(f"skills[{i}] span ends at {s['end']}, beyond the text ({chars} chars)")
        if s["evidence_type"] not in EVIDENCE_TYPES:
            errs.append(f"skills[{i}] evidence_type must be one of {EVIDENCE_TYPES}")
        uri = s["esco_uri"]
        if uri != NO_ESCO and not str(uri).startswith(SKILL_PREFIX):
            errs.append(f"skills[{i}] esco_uri must be an ESCO skill URI or {NO_ESCO}")
        elif uri != NO_ESCO and store is not None and uri not in store.skills:
            errs.append(f"skills[{i}] unknown ESCO skill {uri}")
    ok = [s for s in skills if all(k in s for k in ("start", "end", "esco_uri"))
          and isinstance(s["start"], int) and isinstance(s["end"], int)]
    for i in range(len(ok)):
        for j in range(i + 1, len(ok)):
            if ok[i]["esco_uri"] == ok[j]["esco_uri"] and _overlap(ok[i], ok[j]):
                errs.append(f"duplicate skill label: {ok[i]['esco_uri']} on overlapping spans "
                            f"{ok[i]['start']}-{ok[i]['end']} and {ok[j]['start']}-{ok[j]['end']}")
    occs = rec["occupations"] if isinstance(rec["occupations"], list) else []
    if rec["status"] == "complete":
        if not skills and rec["no_skills"] is not True:
            errs.append("missing labels: no skills (set no_skills=true if the CV truly has none)")
        if skills and rec["no_skills"] is True:
            errs.append("no_skills=true but skills are listed")
        if not 1 <= len(occs) <= 3:
            errs.append(f"missing labels: 1-3 occupations required, got {len(occs)}")
    elif len(occs) > 3:
        errs.append(f"at most 3 occupations, got {len(occs)}")
    for i, o in enumerate(occs):
        uri, isco = o.get("esco_uri"), str(o.get("isco4", ""))
        if not re.fullmatch(r"\d{4}", isco):
            errs.append(f"occupations[{i}] isco4 must be 4 digits")
        if uri != ISCO_ONLY and not str(uri).startswith(OCC_PREFIX):
            errs.append(f"occupations[{i}] esco_uri must be an ESCO occupation URI or {ISCO_ONLY}")
        elif uri != ISCO_ONLY and store is not None:
            occ = store.occupations.get(uri)
            if occ is None:
                errs.append(f"occupations[{i}] unknown ESCO occupation {uri}")
            elif (occ.get("isco_group") or "")[:4] != isco:
                errs.append(f"occupations[{i}] isco4 {isco} does not match ESCO ({(occ.get('isco_group') or '')[:4]})")
    keys = [(o.get("esco_uri"), str(o.get("isco4"))) if o.get("esco_uri") == ISCO_ONLY else o.get("esco_uri") for o in occs]
    for k, n in Counter(keys).items():
        if n > 1:
            errs.append(f"duplicate occupation label {k}")
    return errs


def validate_collection(records: Sequence[dict], manifest: dict, store=None) -> dict:
    """All records against the manifest: per-record problems, duplicate (doc, annotator) records,
    unknown documents, documents still missing annotations, double annotations awaiting adjudication."""
    items = {it["doc_id"]: it for it in manifest["items"]}
    errors, seen = [], Counter()
    for k, r in enumerate(records):
        doc = r.get("doc_id")
        if doc not in items:
            errors.append(f"record {k}: doc_id {doc} is not in the sample manifest")
            continue
        seen[(doc, r.get("annotator_id"))] += 1
        errors += [f"{doc}/{r.get('annotator_id')}: {e}" for e in validate_record(r, items[doc], store)]
    errors += [f"{d}/{a}: duplicate record ({n} records for one annotator)" for (d, a), n in seen.items() if n > 1]
    done = defaultdict(set)
    for r in records:
        if r.get("doc_id") in items and r.get("status") == "complete":
            done[r["doc_id"]].add(r.get("annotator_id"))
    missing, pending = [], []
    for doc, it in sorted(items.items()):
        people = done[doc] - {ADJUDICATOR}
        if len(people) < it["annotators_required"]:
            missing.append(f"{doc}: {len(people)} of {it['annotators_required']} complete annotations")
        elif it["annotators_required"] == 2 and ADJUDICATOR not in done[doc]:
            pending.append(doc)
    return {"errors": errors, "missing": missing, "pending_adjudication": pending,
            "complete_docs": sum(1 for d in items if done[d]), "n_docs": len(items)}


def gold_by_doc(records: Sequence[dict], manifest: dict, allow_single: bool = False) -> Dict[str, dict]:
    """One gold record per document: the adjudicated record if present, else the single complete
    annotation of a single-annotator document. Double-annotated documents without adjudication are
    not gold yet - unless ``allow_single`` (no second annotator exists; agreement is then
    unavailable and must be reported so) and exactly one annotator completed them."""
    items = {it["doc_id"]: it for it in manifest["items"]}
    by = defaultdict(dict)
    for r in records:
        if r.get("doc_id") in items and r.get("status") == "complete":
            by[r["doc_id"]][r["annotator_id"]] = r
    gold = {}
    for doc, recs in by.items():
        if ADJUDICATOR in recs:
            gold[doc] = recs[ADJUDICATOR]
        elif len(recs) == 1 and (items[doc]["annotators_required"] == 1 or allow_single):
            gold[doc] = next(iter(recs.values()))
    return gold


def is_assisted(rec: dict) -> bool:
    """True when the record was made with engine proposals visible (import-review tags it)."""
    return "[assisted:" in (rec.get("notes") or "")


def agreement(records: Sequence[dict], manifest: dict) -> dict:
    """Two-annotator agreement on double-annotated documents (complete, non-adjudicated records)."""
    items = {it["doc_id"]: it for it in manifest["items"]}
    by = defaultdict(list)
    for r in records:
        it = items.get(r.get("doc_id"))
        if it and it["annotators_required"] == 2 and r.get("status") == "complete" and r["annotator_id"] != ADJUDICATOR:
            by[r["doc_id"]].append(r)
    pairs = [sorted(v, key=lambda r: r["annotator_id"])[:2] for _, v in sorted(by.items()) if len(v) >= 2]
    if not pairs:
        return {"docs": 0}
    real = lambda ss: [s for s in ss if s["esco_uri"] != NO_ESCO]   # noqa: E731
    top = lambda r, k: (r["occupations"][0][k] if r["occupations"] else "")   # noqa: E731
    return {"docs": len(pairs),
            "skill_span_f1_overlap": round(sum(span_f1(real(a["skills"]), real(b["skills"])) for a, b in pairs) / len(pairs), 4),
            "skill_span_f1_exact": round(sum(span_f1(real(a["skills"]), real(b["skills"]), "exact") for a, b in pairs) / len(pairs), 4),
            "occupation_top1_kappa": cohen_kappa([top(a, "esco_uri") for a, _ in pairs], [top(b, "esco_uri") for _, b in pairs]),
            "occupation_top1_isco4_kappa": cohen_kappa([top(a, "isco4") for a, _ in pairs], [top(b, "isco4") for _, b in pairs]),
            "occupation_any_shared_isco4": round(sum(bool({o["isco4"] for o in a["occupations"]} & {o["isco4"] for o in b["occupations"]})
                                                     for a, b in pairs) / len(pairs), 4)}


# ------------------------------------------------------------------ metrics (after labels exist)
def extraction_hits(gold_skills: Sequence[dict], segments: Sequence[Tuple[int, int]]) -> Tuple[int, int]:
    """(gold ESCO spans overlapped by any proposed segment, gold ESCO spans). NO_ESCO spans excluded."""
    gold = [s for s in gold_skills if s["esco_uri"] != NO_ESCO]
    hit = sum(1 for g in gold if any(a < g["end"] and g["start"] < b for a, b in segments))
    return hit, len(gold)


def link_counts(gold_skills: Sequence[dict], links: Sequence[dict]) -> Dict[str, int]:
    """Span-level linking: a predicted (esco_uri, span) is correct if a gold span with the same ESCO
    skill - or one of the near-duplicate concepts the engine folded into it (``equivalent``) -
    overlaps it; a gold ESCO span is found if any correct prediction overlaps it."""
    gold = [s for s in gold_skills if s["esco_uri"] != NO_ESCO]
    ok = lambda p, g: (g["esco_uri"] == p["esco_uri"] or g["esco_uri"] in p.get("equivalent", ())) \
        and _overlap(p, g)   # noqa: E731
    return {"pred": len(links), "pred_correct": sum(1 for p in links if any(ok(p, g) for g in gold)),
            "gold": len(gold), "gold_found": sum(1 for g in gold if any(ok(p, g) for p in links))}


def occupation_hits(gold_occs: Sequence[dict], predicted: Sequence[dict], ks: Iterable[int] = (1, 3, 5)) -> Dict[str, Optional[bool]]:
    """exact@k: a gold ESCO occupation is among the top-k (None if the gold is ISCO-4 only);
    family@k: a gold ISCO-4 group equals the ISCO-4 prefix of a top-k prediction."""
    uris = {o["esco_uri"] for o in gold_occs if o["esco_uri"] != ISCO_ONLY}
    fams = {str(o["isco4"]) for o in gold_occs}
    out: Dict[str, Optional[bool]] = {}
    for k in ks:
        top = predicted[:k]
        out[f"exact@{k}"] = any(p["esco_uri"] in uris for p in top) if uris else None
        out[f"family@{k}"] = any((p.get("isco_group") or "")[:4] in fams for p in top)
    return out


def error_analysis(gold: Dict[str, dict], predictions: Dict[str, dict], label=lambda u: u, top: int = 12) -> dict:
    """Where the engine fails on gold: gold ESCO spans never proposed by the segmenter (extraction
    miss), proposed but not linked correctly (linking miss), demonstrated links matching no gold
    skill (false positive), and top-1 occupations outside every gold ISCO-4 group (by gold -> predicted family)."""
    ext, link, fp, occ = Counter(), Counter(), Counter(), Counter()
    ok = lambda p, g: (g["esco_uri"] == p["esco_uri"] or g["esco_uri"] in p.get("equivalent", ())) and _overlap(p, g)   # noqa: E731
    for d, g in gold.items():
        p = predictions.get(d)
        if p is None:
            continue
        gs = [s for s in g["skills"] if s["esco_uri"] != NO_ESCO]
        for s in gs:
            if not any(a < s["end"] and s["start"] < b for a, b in p.get("segments", [])):
                ext[label(s["esco_uri"])] += 1
            elif not any(ok(x, s) for x in p.get("links", [])):
                link[label(s["esco_uri"])] += 1
        for x in p.get("links", []):
            if not any(ok(x, s) for s in gs):
                fp[label(x["esco_uri"])] += 1
        fams = {str(o["isco4"]) for o in g["occupations"]}
        top1 = (p.get("occupations") or [{}])[0].get("isco_group") or ""
        if top1[:4] not in fams:
            occ[f"{g['occupations'][0]['isco4']} -> {top1[:4] or 'none'}"] += 1
    return {"extraction_misses": {"total": sum(ext.values()), "top": ext.most_common(top)},
            "linking_misses": {"total": sum(link.values()), "top": link.most_common(top)},
            "false_positive_links": {"total": sum(fp.values()), "top": fp.most_common(top)},
            "occupation_family_misses_top1": {"total": sum(occ.values()), "top": occ.most_common(top)}}


def evaluate(gold: Dict[str, dict], predictions: Dict[str, dict], ks: Iterable[int] = (1, 3, 5)) -> dict:
    """Metrics over the gold documents. ``predictions[doc_id]`` = {"segments": [[start, end], ...],
    "links": [{"esco_uri", "start", "end"}, ...] (demonstrated links), "occupations": [{"esco_uri",
    "isco_group"}, ...] (ranked)}. Rates are pooled over spans/links; 95% CIs bootstrap documents."""
    from ..evaluation.datasets import bootstrap_ci
    ks = tuple(ks)
    docs = sorted(d for d in gold if d in predictions)
    rows = []
    for d in docs:
        g, p = gold[d], predictions[d]
        hit, n = extraction_hits(g["skills"], [tuple(s) for s in p.get("segments", [])])
        rows.append({"ext": (hit, n), "link": link_counts(g["skills"], p.get("links", [])),
                     "occ": occupation_hits(g["occupations"], p.get("occupations", []), ks)})

    def pooled(num, den):
        a, b = sum(num(r) for r in rows), sum(den(r) for r in rows)
        rng = random.Random(13)
        boots = []
        for _ in range(2000):
            s = [rows[rng.randrange(len(rows))] for _ in rows]
            bb = sum(den(r) for r in s)
            if bb:
                boots.append(sum(num(r) for r in s) / bb)
        boots.sort()
        ci = [round(100 * boots[int(0.025 * len(boots))], 2), round(100 * boots[int(0.975 * len(boots)) - 1], 2)] if boots else None
        return {"value": round(100 * a / b, 2) if b else None, "ci95": ci, "num": a, "den": b}

    out = {"docs_gold": len(gold), "docs_evaluated": len(docs), "missing_predictions": sorted(set(gold) - set(predictions))}
    if not rows:
        return out
    out["extraction_recall"] = pooled(lambda r: r["ext"][0], lambda r: r["ext"][1])
    out["linking_precision"] = pooled(lambda r: r["link"]["pred_correct"], lambda r: r["link"]["pred"])
    out["linking_recall"] = pooled(lambda r: r["link"]["gold_found"], lambda r: r["link"]["gold"])
    for k in ks:
        for m in ("exact", "family"):
            vals = [float(r["occ"][f"{m}@{k}"]) for r in rows if r["occ"][f"{m}@{k}"] is not None]
            out[f"{m}@{k}"] = {"value": round(100 * sum(vals) / len(vals), 2) if vals else None,
                               "ci95": bootstrap_ci(vals) if vals else None, "n": len(vals)}
    return out
