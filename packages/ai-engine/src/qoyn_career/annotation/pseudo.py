"""Automated diagnostic evaluation for CareerCorpus when NO human gold labels exist.

Everything here produces PSEUDO-LABELS: machine-generated, never human gold, never written to the
human ``records/`` folder, never used for agreement or accuracy claims. Each source is chosen to
be independent of the engine under test (multilingual-e5 hybrid linker + skill-based occupation
recommender) as far as possible:

* ``lexical``  - verbatim ESCO v1.2.1 skill labels (preferred + alternative, English) found in the
                 text: a string matcher, no model. Covers only explicitly NAMED skills.
* ``llm``      - a small local LLM (different model family) that copies skill mentions and the job
                 title out of the CV. A mention it cannot quote verbatim is discarded (evidence check).
* ``titles``   - ESCO occupation labels found verbatim in the CV (job titles), most recent first.
* ``domain``   - the dataset's own domain label (assigned by the dataset authors, not by us or the
                 engine), mapped a priori to plausible ISCO-08 unit groups. Coarse but external.

The diagnostics measure how the engine relates to these references (coverage, support, family
consistency). Agreement with pseudo-labels is NOT accuracy: shared blind spots stay invisible, and
the lexical reference shares lexical signal with the engine's own BM25 component.
"""
from __future__ import annotations

import json
import random
import re
from collections import Counter, defaultdict
from typing import Dict, Iterable, List, Optional, Sequence, Tuple

PSEUDO_VERSION = "qoyn-careercorpus-pseudo/1"
STATUS = "PSEUDO-LABEL: machine-generated, NOT human gold"
SKILL_PREFIX = "http://data.europa.eu/esco/skill/"
OCC_PREFIX = "http://data.europa.eu/esco/occupation/"

# ------------------------------------------------------------------ dataset domain -> ISCO-08
# Fixed a priori from the ISCO-08 unit-group definitions (not tuned on engine output). "strict" =
# occupations the domain name directly denotes; "broad" adds adjacent groups a CV in that domain
# plausibly fits (managers, clerks/associates of the same function). Entries ending in "*" are
# ISCO prefixes (e.g. "23*" = every teaching professional group).
DOMAIN_ISCO = {
    "ACCOUNTANT": {"strict": ["2411", "3313", "4311"],
                   "broad": ["1211", "2412", "2413", "3311", "3312", "4312", "4313"]},
    "Finance": {"strict": ["1211", "2412", "2413", "3311"],
                "broad": ["2411", "3312", "3313", "3315", "1346", "4312", "4311", "2631"]},
    "Banking": {"strict": ["1346", "3312", "4211", "2412", "4312"],
                "broad": ["1211", "2413", "3311", "4214", "4311", "3313", "4222", "3321"]},
    "TEACHER": {"strict": ["23*"], "broad": ["5312", "1345", "2635", "3423"]},
    "Research Assistant": {"strict": ["21*", "22*", "2631", "2632", "2633", "2634", "2310", "2120"],
                           "broad": ["31*", "3212", "2422", "2423", "4416", "2611", "2621", "2643", "26*"]},
    "Apparel": {"strict": ["2163", "7531", "7532", "7533", "8153", "8156"],
                "broad": ["1321", "3122", "1420", "5222", "5223", "3322", "3323", "2431", "5242", "3432", "7318", "8159", "9329"]},
}


def domain_match(domain: str, isco4: str, level: str = "strict") -> bool:
    """Is ISCO-4 group ``isco4`` consistent with the dataset domain (strict, or strict+broad)?"""
    m = DOMAIN_ISCO.get(domain)
    if not m or not isco4:
        return False
    pats = m["strict"] + (m["broad"] if level == "broad" else [])
    return any(isco4.startswith(p[:-1]) if p.endswith("*") else isco4 == p for p in pats)


# ------------------------------------------------------------------ text helpers
_TOKEN = re.compile(r"[a-z0-9][a-z0-9+#.]*[a-z0-9+#]|[a-z0-9]", re.I)


def tokens(text: str) -> List[Tuple[str, int, int]]:
    """Lowercase word tokens with character offsets (code points == Python indices)."""
    return [(m.group(0).lower(), m.start(), m.end()) for m in _TOKEN.finditer(text)]


def norm_label(s: str) -> Tuple[str, ...]:
    return tuple(t for t, _, _ in tokens(s))


class LabelIndex:
    """Exact (token-sequence) index of labels -> ids; longest match first, no overlaps."""

    def __init__(self, labels: Iterable[Tuple[str, str]], min_chars: int = 3, max_tokens: int = 8,
                 exclude: Optional[set] = None):
        self.idx: Dict[Tuple[str, ...], set] = defaultdict(set)
        self.surface: Dict[Tuple[str, ...], str] = {}
        exclude = exclude or set()
        for uri, lab in labels:
            key = norm_label(lab)
            if not key or len(key) > max_tokens or len(" ".join(key)) < min_chars or (uri, lab.lower()) in exclude:
                continue
            self.idx[key].add(uri)
            self.surface.setdefault(key, lab)
        self.max_len = max((len(k) for k in self.idx), default=0)

    def find(self, text: str) -> List[dict]:
        toks = tokens(text)
        out, i = [], 0
        while i < len(toks):
            hit = None
            for n in range(min(self.max_len, len(toks) - i), 0, -1):
                key = tuple(t for t, _, _ in toks[i:i + n])
                if key in self.idx:
                    hit = (n, key)
                    break
            if hit:
                n, key = hit
                out.append({"start": toks[i][1], "end": toks[i + n - 1][2], "uris": sorted(self.idx[key]),
                            "label": self.surface[key], "n_tokens": n})
                i += n
            else:
                i += 1
        return out


def specific(text: str, hit: dict) -> bool:
    """A priori noise rule for one-word matches (many one-word ESCO labels are everyday words:
    "lead", "plan", "call", "source"): keep a one-word match only if it is >= 7 characters or looks
    like a named tool/product in the text (inner capitals, digits or symbols: SAP, iOS, C++, .NET)."""
    if hit["n_tokens"] > 1:
        return True
    s = text[hit["start"]:hit["end"]]
    return len(s) >= 7 or bool(re.search(r"[A-Z].*[A-Z]|[a-z][A-Z]|[0-9+#.]", s))


def lexical_skills(text: str, idx: "LabelIndex") -> List[dict]:
    return [h for h in idx.find(text) if specific(text, h)]


def title_hits(text: str, idx: "LabelIndex") -> List[dict]:
    """ESCO occupation labels in the CV: experience block first (in text order, most recent role
    usually first), then the rest; one-word titles count only inside the experience block."""
    exp = experience_start(text)
    hits = [h for h in idx.find(text) if h["n_tokens"] > 1 or h["start"] >= exp]
    return sorted(hits, key=lambda h: (h["start"] < exp, h["start"]))


def skill_index(store, denylist: Optional[set] = None) -> LabelIndex:
    """ESCO skill labels (preferred + alternative, English). ``denylist`` = {(uri, label lower)}:
    the reviewed ESCO label denylist shipped with the engine (labels known to be misleading)."""
    labs = []
    for u in store.skills:
        if not u.startswith(SKILL_PREFIX):
            continue
        labs.append((u, store.label(u)))
        labs += [(u, a) for a in store.alt_labels(u, "en")]
    return LabelIndex(labs, exclude=denylist)


def occupation_index(store) -> LabelIndex:
    labs = []
    for u, o in store.occupations.items():
        labs.append((u, (o.get("label") or {}).get("en") or ""))
        labs += [(u, a) for a in (o.get("alt") or {}).get("en", [])]
    return LabelIndex([x for x in labs if x[1]], min_chars=4)


# ------------------------------------------------------------------ independent raters
LLM_PROMPT = """You read a resume and copy information out of it. Answer with JSON only.

Resume:
<<<
{text}
>>>

Return this JSON object:
{{"title": the person's most recent job title, copied exactly from the resume, or null,
  "occupation": the occupation that best describes this person, as a short common job title,
  "skills": a list of up to 25 skills, tools or knowledge areas the resume states or shows, each copied EXACTLY as written in the resume (1 to 5 words each)}}"""


def parse_llm(raw: str) -> dict:
    """Tolerant JSON parse of the LLM answer -> {title, occupation, skills[list of str]}."""
    try:
        d = json.loads(raw)
    except (json.JSONDecodeError, TypeError):
        m = re.search(r"\{.*\}", raw or "", re.S)
        try:
            d = json.loads(m.group(0)) if m else {}
        except json.JSONDecodeError:
            d = {}
    if not isinstance(d, dict):
        d = {}
    sk = d.get("skills") or []
    if isinstance(sk, str):
        sk = [x for x in re.split(r"[;,\n]", sk)]
    sk = [str(x).strip() for x in sk if isinstance(x, (str, int, float)) and str(x).strip()]
    s = lambda v: str(v).strip() if isinstance(v, (str, int, float)) and str(v).strip() and str(v).lower() != "null" else None   # noqa: E731
    return {"title": s(d.get("title")), "occupation": s(d.get("occupation")), "skills": sk[:40]}


def locate(text: str, phrase: str, used: Optional[List[Tuple[int, int]]] = None) -> Optional[Tuple[int, int]]:
    """First verbatim (case-insensitive, whitespace-tolerant) occurrence of ``phrase`` in ``text``
    not overlapping ``used`` spans; None if the phrase is not in the text (unverifiable)."""
    words = [re.escape(w) for w in phrase.split()]
    if not words:
        return None
    rx = re.compile(r"(?<![A-Za-z0-9])" + r"\s+".join(words) + r"(?![A-Za-z0-9])", re.I)
    for m in rx.finditer(text):
        if not any(m.start() < b and a < m.end() for a, b in (used or [])):
            return m.start(), m.end()
    return None


def llm_mentions(text: str, parsed: dict) -> dict:
    """Evidence check: keep only LLM skill mentions and title found verbatim in the text."""
    used, kept, dropped = [], [], []
    for ph in parsed.get("skills", []):
        if len(ph.split()) > 8:
            dropped.append(ph)
            continue
        sp = locate(text, ph, used)
        if sp:
            used.append(sp)
            kept.append({"start": sp[0], "end": sp[1]})
        else:
            dropped.append(ph)
    t = parsed.get("title")
    tsp = locate(text, t) if t else None
    return {"mentions": kept, "unverified": len(dropped), "title_span": list(tsp) if tsp else None,
            "occupation_text": parsed.get("occupation")}


def experience_start(text: str) -> int:
    """Offset of the last block (the CareerCorpus text is Education, Skills, Experience)."""
    k = text.rfind("\n\n")
    return k + 2 if k >= 0 else 0


# ------------------------------------------------------------------ pseudo-labels
def pseudo_skills(lex: Sequence[dict], llm: Sequence[dict]) -> List[dict]:
    """Merge lexical ESCO matches and verified LLM mentions into pseudo skill labels with a
    confidence that reflects how many independent sources support them and how specific they are.
    Lexical: 2+ tokens & one ESCO concept 0.85, one token 0.65, label shared by several concepts 0.4
    (flag ambiguous); +0.1 when a verified LLM mention overlaps. LLM-only mentions: no ESCO id
    (mention-level only), confidence 0.5."""
    ov = lambda a, b: a["start"] < b["end"] and b["start"] < a["end"]   # noqa: E731
    out = []
    for m in lex:
        amb = len(m["uris"]) > 1
        conf = 0.4 if amb else (0.85 if m["n_tokens"] >= 2 else 0.65)
        both = any(ov(m, x) for x in llm)
        out.append({"start": m["start"], "end": m["end"], "esco_uris": m["uris"], "label": m["label"],
                    "sources": ["lexical"] + (["llm"] if both else []),
                    "confidence": round(min(conf + (0.1 if both else 0), 0.95), 2), "flags": (["ambiguous"] if amb else [])})
    for x in llm:
        if not any(ov(x, m) for m in lex):
            out.append({"start": x["start"], "end": x["end"], "esco_uris": [], "sources": ["llm"], "confidence": 0.5,
                        "flags": ["no ESCO label in text"]})
    return sorted(out, key=lambda s: (s["start"], s["end"]))


def resolve_hit(hit: dict, isco_of, pref_of=None) -> List[dict]:
    """Which occupation(s) a matched title denotes. One concept, or the concept whose PREFERRED
    label it is -> exact. A label shared by several concepts in ONE ISCO-4 group -> that family only
    (``exact`` False). Shared across groups -> nothing (too ambiguous to be a reference)."""
    uris = hit["uris"]
    if len(uris) == 1:
        return [{"esco_uri": uris[0], "isco4": isco_of(uris[0]), "exact": True}]
    if pref_of is not None:
        key = norm_label(hit.get("label") or "")
        pref = [u for u in uris if norm_label(pref_of(u)) == key]
        if len(pref) == 1:
            return [{"esco_uri": pref[0], "isco4": isco_of(pref[0]), "exact": True}]
    fams = {isco_of(u) for u in uris}
    if len(fams) == 1:
        f = fams.pop()
        return [{"esco_uri": "ISCO4:" + f, "isco4": f, "exact": False}]
    return []


def pseudo_occupations(domain: str, title_hits: Sequence[dict], llm_hits: Sequence[dict], isco_of, pref_of=None) -> dict:
    """Occupation pseudo-label from independent signals: ESCO occupation titles found in the CV
    (``title_hits``, most recent first), the LLM's occupation mapped to ESCO (``llm_hits``), and the
    dataset domain. Confidence: high = title and LLM agree on the ISCO-4 group and it fits the
    domain; medium = two of the three signals agree; low = otherwise (or nothing found)."""
    cand: Dict[str, dict] = {}
    for src, hits in (("title", title_hits), ("llm", llm_hits)):
        for rank, h in enumerate(hits):
            for r in resolve_hit(h, isco_of, pref_of):
                c = cand.setdefault(r["esco_uri"], {**r, "sources": set(), "rank": 99})
                c["sources"].add(src)
                c["rank"] = min(c["rank"], rank if src == "title" else 50)
    for c in cand.values():
        if domain_match(domain, c["isco4"], "strict"):
            c["sources"].add("domain")
    groups: Dict[str, set] = defaultdict(set)
    for c in cand.values():
        groups[c["isco4"]] |= c["sources"]
    ranked = sorted(cand.values(), key=lambda c: (-len(groups[c["isco4"]]), -len(c["sources"]), c["rank"], c["esco_uri"]))
    top = ranked[:3]
    if not top:
        return {"occupations": [], "confidence": "none", "signals": []}
    sig = groups[top[0]["isco4"]]
    conf = "high" if {"title", "llm", "domain"} <= sig else "medium" if len(sig) >= 2 else "low"
    return {"occupations": [{"esco_uri": c["esco_uri"], "isco4": c["isco4"], "exact": c["exact"],
                             "sources": sorted(c["sources"])} for c in top],
            "confidence": conf, "signals": sorted(sig)}


# ------------------------------------------------------------------ diagnostics
def _ov(a, b) -> bool:
    return a["start"] < b["end"] and b["start"] < a["end"]


def bootstrap(rows: Sequence[Tuple[float, float]], n: int = 2000, seed: int = 13) -> dict:
    """Pooled ratio sum(num)/sum(den) with a 95% bootstrap CI over documents."""
    a, b = sum(r[0] for r in rows), sum(r[1] for r in rows)
    if not b:
        return {"value": None, "ci95": None, "num": a, "den": b}
    rng, boots = random.Random(seed), []
    for _ in range(n):
        s = [rows[rng.randrange(len(rows))] for _ in rows]
        d = sum(r[1] for r in s)
        if d:
            boots.append(sum(r[0] for r in s) / d)
    boots.sort()
    return {"value": round(100 * a / b, 1), "ci95": [round(100 * boots[int(0.025 * len(boots))], 1),
                                                       round(100 * boots[int(0.975 * len(boots)) - 1], 1)],
            "num": a, "den": b}


def diagnose(docs: Dict[str, dict], preds: Dict[str, dict], verified: Optional[Dict[str, List[float]]] = None,
             tau: float = 0.5) -> dict:
    """Engine vs independent references, per split. ``docs[d]`` = {domain, pseudo_skills,
    llm_mentions, pseudo_occ}; ``preds[d]`` = engine predictions {segments, links (demonstrated;
    esco_uri, start, end, equivalent), occupations [{esco_uri, isco_group}]}; ``verified[d]`` =
    independent-model similarity for each engine link (same order)."""
    R = defaultdict(list)
    lost, unsup = Counter(), Counter()
    for d, x in docs.items():
        p = preds.get(d)
        if p is None:
            continue
        segs = [{"start": a, "end": b} for a, b in p.get("segments", [])]
        links = p.get("links", [])
        same = lambda l, s: (l["esco_uri"] in s["esco_uris"] or any(u in s["esco_uris"] for u in l.get("equivalent", ()))) and _ov(l, s)   # noqa: E731
        lex_hi = [s for s in x["pseudo_skills"] if "lexical" in s["sources"] and s["confidence"] >= 0.65]
        R["extraction_lex"].append((sum(any(_ov(s, g) for g in segs) for s in lex_hi), len(lex_hi)))
        R["linking_recall_lex"].append((sum(any(same(l, s) for l in links) for s in lex_hi), len(lex_hi)))
        for s in lex_hi:
            if not any(same(l, s) for l in links):
                lost[s.get("label") or s["esco_uris"][0]] += 1
        llm = x["llm_mentions"]
        R["extraction_llm"].append((sum(any(_ov(m, g) for g in segs) for m in llm), len(llm)))
        R["mention_coverage_llm"].append((sum(any(_ov(m, l) for l in links) for m in llm), len(llm)))
        anyp = x["pseudo_skills"]
        sup_lex = [any(same(l, s) for s in anyp if "lexical" in s["sources"]) for l in links]
        sup_any = [any(_ov(l, s) for s in anyp) for l in links]
        sims = (verified or {}).get(d) or [None] * len(links)
        if len(sims) != len(links):
            raise ValueError(f"verifier scores for {d} do not match its links ({len(sims)} vs {len(links)}): stale verify file")
        sup_ver = [v is not None and v >= tau for v in sims]
        R["links_lexically_confirmed"].append((sum(sup_lex), len(links)))
        R["links_on_a_pseudo_mention"].append((sum(sup_any), len(links)))
        if verified is not None:
            R["links_semantically_verified"].append((sum(sup_ver), len(links)))
            R["links_supported_by_any_check"].append((sum(a or b or c for a, b, c in zip(sup_lex, sup_any, sup_ver)), len(links)))
            for l, a, b, c in zip(links, sup_lex, sup_any, sup_ver):
                if not (a or b or c):
                    unsup[l["esco_uri"]] += 1
        occ = p.get("occupations", [])
        fam = lambda k, lvl: any(domain_match(x["domain"], (o.get("isco_group") or "")[:4], lvl) for o in occ[:k])   # noqa: E731
        for k in (1, 3, 5):
            for lvl in ("strict", "broad"):
                R[f"domain_{lvl}@{k}"].append((float(fam(k, lvl)), 1.0))
        po = x["pseudo_occ"]
        if po["confidence"] in ("high", "medium"):
            pu = {o["esco_uri"] for o in po["occupations"] if o.get("exact", True)}
            pf = {o["isco4"] for o in po["occupations"]}
            for k in (1, 3, 5):
                if pu:                      # exact@k only where an exact occupation is known
                    R[f"pseudo_occ_exact@{k}"].append((float(any(o["esco_uri"] in pu for o in occ[:k])), 1.0))
                R[f"pseudo_occ_family@{k}"].append((float(any((o.get("isco_group") or "")[:4] in pf for o in occ[:k])), 1.0))
    out = {k: bootstrap(v) for k, v in R.items()}
    out["_n_docs"] = sum(1 for d in docs if d in preds)
    out["_top_lexical_skills_not_linked"] = lost.most_common(15)
    out["_top_unsupported_links"] = unsup.most_common(15)
    return out


def coverage(docs: Dict[str, dict]) -> dict:
    """Pseudo-label coverage and confidence (no engine involved)."""
    sk = [s for x in docs.values() for s in x["pseudo_skills"]]
    conf = Counter("high (>=0.8)" if s["confidence"] >= 0.8 else "medium (0.6-0.8)" if s["confidence"] >= 0.6 else "low (<0.6)" for s in sk)
    src = Counter("+".join(s["sources"]) for s in sk)
    occ = Counter(x["pseudo_occ"]["confidence"] for x in docs.values())
    n = len(docs) or 1
    return {"docs": len(docs), "skill_pseudo_labels": len(sk), "per_cv": round(len(sk) / n, 1),
            "with_esco_id": sum(1 for s in sk if s["esco_uris"]), "ambiguous": sum(1 for s in sk if "ambiguous" in s["flags"]),
            "skill_confidence": dict(conf), "skill_sources": dict(src), "occupation_confidence": dict(occ),
            "cvs_without_any_skill_pseudo_label": sum(1 for x in docs.values() if not x["pseudo_skills"]),
            "llm_unverified_mentions_dropped": sum(x.get("llm_unverified", 0) for x in docs.values()),
            "llm_verified_mentions": sum(len(x["llm_mentions"]) for x in docs.values())}
