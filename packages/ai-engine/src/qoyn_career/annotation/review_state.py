"""Review-page state for CareerCorpus annotation: what a person decided on PROPOSED labels, and how
those decisions become schema records. Pure functions (no I/O) so every rule is unit-tested.

A proposal is machine output and is never gold. A label exists only where a person
* accepted a proposed (skill, span)            -> ``decisions["<uri>|<start>|<end>"] = True``
* added a skill on a text span themselves       -> ``added``
* chose an occupation                           -> ``occ``
Rejections (``False``) are kept too, so a decision is never asked twice and never lost.

Per document the page shows three groups (``plan``):
* ``confident`` - strong/likely proposals (the engine would claim them, or the text names them):
  each must be accepted or rejected;
* ``chunks``    - text the engine did NOT confidently label: segments with no proposal and spans
  with only below-threshold ("uncertain") proposals, which are offered as hints. Each chunk must be
  resolved (a skill accepted/added on it, or marked "no skill") - this is the missing-skill check;
* blind documents get neither: no engine output of any kind is shown.
"""
from __future__ import annotations

from typing import Dict, Iterable, List, Optional, Sequence, Tuple

from .careercorpus import EVIDENCE_TYPES, NO_ESCO, SCHEMA_VERSION

ASSISTED_TAG = "[assisted:"          # careercorpus.is_assisted reads this prefix in notes


def key(uri: str, start: int, end: int) -> str:
    return f"{uri}|{start}|{end}"


def chunk_key(start: int, end: int) -> str:
    return f"{start}-{end}"


def _ov(a: Tuple[int, int], b: Tuple[int, int]) -> bool:
    return a[0] < b[1] and b[0] < a[1]


def empty_state() -> dict:
    return {"status": "in_progress", "no_skills": False, "notes": "", "decisions": {}, "et": {},
            "added": [], "chunks_done": [], "occ": []}


def is_empty(st: Optional[dict]) -> bool:
    return not st or not (st.get("decisions") or st.get("added") or st.get("occ") or st.get("chunks_done")
                          or st.get("status") == "complete" or (st.get("notes") or "").strip())


# ------------------------------------------------------------------ what the page asks
def plan(doc: dict) -> dict:
    """Split one document's proposals into the confident list and the chunks to check."""
    if doc.get("blind"):
        return {"confident": [], "chunks": []}
    conf = [i for i, p in enumerate(doc["skills"]) if p.get("tier") != "uncertain"]
    weak = [i for i, p in enumerate(doc["skills"]) if p.get("tier") == "uncertain"]
    taken = [(s["start"], s["end"]) for i in conf for s in doc["skills"][i]["spans"]]
    spans = [tuple(g) for g in doc.get("unlinked", [])]
    # uncertain spans on words a confident proposal already covers are not separate chunks: the
    # confident row lists them as alternatives ("ambiguous") and the person decides there
    spans += [(s["start"], s["end"]) for i in weak for s in doc["skills"][i]["spans"]
              if not any(_ov((s["start"], s["end"]), t) for t in taken)]
    merged: List[List[int]] = []
    for a, b in sorted(spans):                       # merge overlapping chunk spans
        if merged and a < merged[-1][1]:
            merged[-1][1] = max(merged[-1][1], b)
        else:
            merged.append([a, b])
    chunks = []
    for a, b in merged:
        hints = []
        for i in weak:
            sp = [s for s in doc["skills"][i]["spans"] if _ov((s["start"], s["end"]), (a, b))]
            if sp:
                hints.append({"i": i, "spans": [[s["start"], s["end"]] for s in sp]})
        hints.sort(key=lambda h: -doc["skills"][h["i"]]["confidence"])
        chunks.append({"start": a, "end": b, "hints": hints[:5]})
    return {"confident": conf, "chunks": chunks}


def chunk_resolved(chunk: dict, doc: dict, st: dict) -> bool:
    if chunk_key(chunk["start"], chunk["end"]) in st.get("chunks_done", []):
        return True
    span = (chunk["start"], chunk["end"])
    if any(_ov(span, (a["start"], a["end"])) for a in st.get("added", [])):
        return True
    for h in chunk["hints"]:
        u = doc["skills"][h["i"]]["esco_uri"]
        if any(st.get("decisions", {}).get(key(u, s, e)) is not None for s, e in h["spans"]):
            return True
    return False


def proposal_decision(p: dict, st: dict) -> Optional[bool]:
    """A confident proposal is decided when all its spans are; True if any span was accepted."""
    vals = [st.get("decisions", {}).get(key(p["esco_uri"], s["start"], s["end"])) for s in p["spans"]]
    if any(v is None for v in vals):
        return None
    return any(vals)


def kept_skills(doc: dict, st: dict) -> List[dict]:
    """Human-confirmed skills: accepted (uri, span) pairs plus added ones; same skill on
    overlapping spans is merged so a record never repeats a label."""
    out, seen = [], set()
    dec = st.get("decisions", {})
    for p in doc.get("skills", []):
        for s in p["spans"]:
            k = key(p["esco_uri"], s["start"], s["end"])
            seen.add(k)
            if dec.get(k) is True:
                et = st.get("et", {}).get(k) or s.get("evidence_type") or "explicit_list"
                out.append({"start": s["start"], "end": s["end"], "esco_uri": p["esco_uri"],
                            "evidence_type": et if et in EVIDENCE_TYPES else "explicit_list", "src": "proposal"})
    for k, v in dec.items():       # accepted on an earlier page whose suggestions differ: still a decision
        if v is True and k not in seen:
            u, a, b = k.rsplit("|", 2)
            et = st.get("et", {}).get(k, "explicit_list")
            out.append({"start": int(a), "end": int(b), "esco_uri": u,
                        "evidence_type": et if et in EVIDENCE_TYPES else "explicit_list", "src": "proposal"})
    for a in st.get("added", []):
        out.append({"start": int(a["start"]), "end": int(a["end"]), "esco_uri": a["esco_uri"],
                    "evidence_type": a.get("evidence_type") if a.get("evidence_type") in EVIDENCE_TYPES else "explicit_list",
                    "src": "human"})
    out.sort(key=lambda s: (s["start"], s["end"]))
    merged: List[dict] = []
    for s in out:
        m = next((x for x in merged if x["esco_uri"] == s["esco_uri"] and s["start"] < x["end"] and x["start"] < s["end"]), None)
        if m:
            m["start"], m["end"] = min(m["start"], s["start"]), max(m["end"], s["end"])
            if s["src"] == "human":
                m["src"] = "human"
        else:
            merged.append(dict(s))
    return merged


def problems(doc: dict, st: dict) -> List[str]:
    """Why the document cannot be marked complete yet (empty = it can)."""
    p, pl = [], plan(doc)
    und = sum(proposal_decision(doc["skills"][i], st) is None for i in pl["confident"])
    if und:
        p.append(f"{und} proposed skill(s) not decided")
    left = sum(not chunk_resolved(c, doc, st) for c in pl["chunks"])
    if left:
        p.append(f"{left} unlabelled text chunk(s) not checked")
    kept = kept_skills(doc, st)
    if not kept and not st.get("no_skills"):
        p.append("no skills kept (tick 'no skills' if the CV truly has none)")
    if kept and st.get("no_skills"):
        p.append("'no skills' is ticked but skills are kept")
    n = len(st.get("occ", []))
    if not 1 <= n <= 3:
        p.append("choose 1-3 occupations")
    return p


def to_record(doc: dict, item: dict, annotator: str, st: dict, source: str = "engine") -> dict:
    """Schema record from the page state. ``source`` = "engine" (assisted proposals) or
    "annotators" (adjudication: proposals are the two annotators' labels)."""
    skills = []
    for s in kept_skills(doc, st):
        rec = {k: s[k] for k in ("start", "end", "esco_uri", "evidence_type")}
        if s["src"] == "proposal":
            rec["note"] = "engine-suggested, accepted" if source == "engine" else "from annotator labels"
        skills.append(rec)
    notes = (st.get("notes") or "").strip()
    if source == "engine" and not doc.get("blind") and doc.get("skills"):
        acc = sum(1 for s in skills if s.get("note"))
        rej = sum(1 for v in st.get("decisions", {}).values() if v is False)
        tag = (f"{ASSISTED_TAG} engine proposals accepted for {acc} mentions, rejected {rej}; "
               f"{len(doc['skills'])} skills proposed]")
        notes = f"{tag} {notes}".strip()
    return {"schema_version": SCHEMA_VERSION, "doc_id": item["doc_id"], "annotator_id": annotator,
            "split": item["split"], "text_sha256": item["text_sha256"], "status": st.get("status", "in_progress"),
            "no_skills": bool(st.get("no_skills")) and not skills, "skills": skills,
            "occupations": [{"esco_uri": o["esco_uri"], "isco4": str(o["isco4"])} for o in st.get("occ", [])][:3],
            "notes": notes}


# ------------------------------------------------------------------ earlier browser-only pages
def from_legacy(store_key: str, value: dict, proposals: Dict[str, dict]) -> Dict[str, dict]:
    """Convert progress saved in the browser by earlier pages into page state per doc.
    * ``qoyn-cc-review:<batch>:<ann>``  (batch pages): per doc {skills:[{start,end,esco_uri,
      evidence_type,source,decision}], occupations, no_skills, notes, status}
    * ``qoyn-cc-review2:<page>:<ann>`` (single page): per doc {dec:{i:bool}, et:{i:..}, added,
      miss_done, occ, ...}; ``i`` indexes that document's proposals in order."""
    out = {}
    for doc_id, v in (value or {}).items():
        if not isinstance(v, dict):
            continue
        st = empty_state()
        st.update(status=v.get("status", "in_progress"), no_skills=bool(v.get("no_skills")), notes=v.get("notes") or "")
        st["occ"] = [{"esco_uri": o["esco_uri"], "isco4": str(o["isco4"]), "label": o.get("label", "")}
                     for o in v.get("occupations", v.get("occ", [])) if o.get("esco_uri")][:3]
        if store_key.startswith("qoyn-cc-review:"):
            for s in v.get("skills", []):
                if s.get("source") == "human":
                    st["added"].append({k: s[k] for k in ("start", "end", "esco_uri", "evidence_type") if k in s})
                elif s.get("decision") is not None:
                    k = key(s["esco_uri"], s["start"], s["end"])
                    st["decisions"][k] = bool(s["decision"])
                    st["et"][k] = s.get("evidence_type", "explicit_list")
            st["legacy"] = "batch page"
        elif store_key.startswith("qoyn-cc-review2:"):
            props = (proposals.get(doc_id) or {}).get("skills", [])
            for i, d in (v.get("dec") or {}).items():
                if d is None or int(i) >= len(props):
                    continue
                for s in props[int(i)]["spans"]:
                    k = key(props[int(i)]["esco_uri"], s["start"], s["end"])
                    st["decisions"][k] = bool(d)
                    if (v.get("et") or {}).get(i):
                        st["et"][k] = v["et"][i]
            st["added"] = [{k: a[k] for k in ("start", "end", "esco_uri", "evidence_type") if k in a} for a in v.get("added", [])]
            unl = (proposals.get(doc_id) or {}).get("unlinked_segments", [])
            st["chunks_done"] = [chunk_key(*unl[k]) for k in v.get("miss_done", []) if k < len(unl)]
            st["legacy"] = "single page"
        else:
            continue
        if not is_empty(st):
            out[doc_id] = st
    return out


def merge_rescued(current: Dict[str, dict], rescued: Dict[str, dict]) -> Tuple[Dict[str, dict], List[str], List[str]]:
    """Fill documents that have no decisions yet; never replace existing decisions.
    Returns (new state, adopted doc ids, conflicting doc ids left untouched)."""
    new, adopted, conflicts = dict(current), [], []
    for d, st in rescued.items():
        if is_empty(new.get(d)):
            new[d] = st
            adopted.append(d)
        elif new[d] != st:
            conflicts.append(d)
    return new, adopted, conflicts


def upsert_record(old: Sequence[dict], rec: dict) -> Tuple[List[dict], Optional[dict]]:
    """Records with ``rec`` replacing the same (doc, annotator). Returns (records, displaced) where
    ``displaced`` is a different earlier version that must go to the append-only history."""
    displaced, out = None, []
    for r in old:
        if r.get("doc_id") == rec["doc_id"] and r.get("annotator_id") == rec["annotator_id"]:
            if r != rec:
                displaced = r
            continue
        out.append(r)
    out.append(rec)
    return sorted(out, key=lambda r: r["doc_id"]), displaced


def ordered(docs: Iterable[dict]) -> List[dict]:
    """Blind documents first: annotate them before seeing any engine output, so the blind labels
    are not anchored by what the engine suggested elsewhere."""
    docs = list(docs)
    return [d for d in docs if d.get("blind")] + [d for d in docs if not d.get("blind")]


__all__ = ["key", "chunk_key", "empty_state", "is_empty", "plan", "chunk_resolved", "proposal_decision",
           "kept_skills", "problems", "to_record", "from_legacy", "merge_rescued", "upsert_record", "ordered",
           "NO_ESCO"]
