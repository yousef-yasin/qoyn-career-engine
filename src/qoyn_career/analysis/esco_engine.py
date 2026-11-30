"""Full-ESCO career engine (all 3,039 occupations, 13,939 skills).

Evidence sources for "person has ESCO skill S":
  * lexical  - reused qoyn-skill-intelligence extractor, mapped via the exact crosswalk
  * semantic - ProfileLinker (hybrid retrieval), rank-calibrated probabilities
  * hierarchy - a demonstrated *narrower* skill is weaker evidence for its broader
               requirement (ESCO ``broader`` links), discounted by HIERARCHY_DISCOUNT

Per requirement: demonstrated (conf >= SHOW) | weak_evidence | not_demonstrated.
Abstains when the profile yields fewer than MIN_LINKED_SKILLS linked skills.
"""
from __future__ import annotations

from typing import Dict, Iterable, List, Optional

from ..evidence.model import Evidence, combine, combine_distinct
from ..kg.esco_store import EscoStore
from ..kg.graph import load_esco_graph
from ..sources.registry import load_registry
from ..understanding.extractors import LexicalExtractor

SHOW = 0.5
HIERARCHY_DISCOUNT = 0.7
MIN_LINKED_SKILLS = 3
EXACT_MARGIN = 0.05   # M4: chosen on synthetic validation (precision@1 98.2% clean / 64.9% noisy at >=74% coverage)
REL_W = {"essential": 1.0, "optional": 0.3}


class EscoCareerEngine:
    def __init__(self, store: EscoStore, profile_linker=None, lexical: Optional[LexicalExtractor] = None,
                 crosswalk: Optional[Dict[str, List[str]]] = None):
        self.store = store
        self.linker = profile_linker
        self.lexical = lexical or LexicalExtractor()
        g = load_esco_graph()
        self.crosswalk = crosswalk if crosswalk is not None else {c: g.esco_for(c) for c in g._same_as}
        self.registry = load_registry()
        # occupation document frequency of each essential skill (for IDF scoring)
        import math
        df: Dict[str, int] = {}
        for o in store.occupations.values():
            for u in o["essential_skills"]:
                df[u] = df.get(u, 0) + 1
        n_occ = max(1, len(store.occupations))
        self.idf = {u: math.log((n_occ + 1) / (c + 1)) + 1.0 for u, c in df.items()}
        self.avg_ess = (sum(len(o["essential_skills"]) for o in store.occupations.values()) / n_occ) if store.occupations else 1.0
        # child -> parents and parent -> children over skills only
        self.children: Dict[str, List[str]] = {}
        for uri, s in store.skills.items():
            for b in s.get("broader", []):
                if b in store.skills:
                    self.children.setdefault(b, []).append(uri)

    # ----------------------------------------------------------- evidence
    def profile_evidence(self, text: str = "", declared: Iterable[str] = ()) -> Dict[str, List[Evidence]]:
        ev: Dict[str, List[Evidence]] = {}
        for item in self.lexical.extract(text, declared):
            for uri in self.crosswalk.get(item.canonical_id, []):
                ev.setdefault(uri, []).extend(item.evidence)
        if self.linker is not None and text:
            for uri, items in self.linker.link(text).items():
                ev.setdefault(uri, []).extend(items)
        return tag_evidence_types(text or "", ev)

    def tax_closure(self, text: str, declared: Iterable[str] = ()) -> List[str]:
        """Canonical (qoyn-skill-intelligence) skills in the profile, incl. implied ones."""
        ids = [it.canonical_id for it in self.lexical.extract(text or "", declared)]
        return sorted(self.lexical.tax.closure(ids))

    def _requirement_conf(self, uri: str, ev: Dict[str, List[Evidence]]):
        direct = ev.get(uri, [])
        via = []
        for child in self.children.get(uri, []):
            for e in ev.get(child, []):
                via.append(Evidence("hierarchy", e.source_id, f"{e.locator}|narrower:{child}", e.quote,
                                    round(e.strength * HIERARCHY_DISCOUNT, 4)))
        allev = direct + via
        return (combine_distinct(allev) if allev else 0.0), allev

    # ----------------------------------------------------------- analysis
    def analyze(self, occupation_uri: str, text: str = "", declared: Iterable[str] = (), lang: str = "en",
                _ev: Optional[Dict[str, List[Evidence]]] = None) -> dict:
        occ = self.store.occupations.get(occupation_uri)
        if occ is None:
            return {"ok": False, "error": "UNKNOWN_OCCUPATION"}
        ev = _ev if _ev is not None else self.profile_evidence(text, declared)
        items, w_tot, w_cov = [], 0.0, 0.0
        for rel, uris in (("essential", occ["essential_skills"]), ("optional", occ["optional_skills"])):
            for uri in uris:
                conf, e = self._requirement_conf(uri, ev)
                w_tot += REL_W[rel]
                w_cov += REL_W[rel] * conf
                status = "demonstrated" if conf >= SHOW else ("weak_evidence" if conf > 0 else "not_demonstrated")
                items.append({"esco_uri": uri, "label": self.store.label(uri, lang), "relation": rel,
                              "status": status, "confidence": round(conf, 4) if conf else None,
                              "evidence": [x.to_dict() for x in e[:3]]})
        abstain = len(ev) < MIN_LINKED_SKILLS
        esco = self.registry.get("esco")
        return {
            "ok": True,
            "occupation": {"uri": occupation_uri, "label": occ["label"].get(lang) or occ["label"].get("en"),
                           "isco_group": occ.get("isco_group")},
            "verdict": "insufficient_evidence" if abstain else "assessed",
            "expected_coverage": round(w_cov / w_tot, 4) if w_tot else 0.0,
            "counts": {s: sum(1 for i in items if i["status"] == s)
                       for s in ("demonstrated", "weak_evidence", "not_demonstrated")},
            "gaps": [i["label"] for i in items if i["relation"] == "essential" and i["status"] == "not_demonstrated"],
            "requirements": items,
            "linked_skills": len(ev),
            "linker": getattr(self.linker, "system", None) or "lexical-only (degraded)",
            "citations": [{"source_id": esco.id, "attribution": esco.attribution, "url": esco.url}],
            "caveats": (["Too little linked evidence in the profile; no readiness verdict is given."] if abstain else []) + [
                "Confidence = calibrated P(correct link) on the TechWolf validation split (English job ads); "
                "Arabic and CV-domain calibration not yet measured.",
                "'not_demonstrated' means no evidence found, not that the skill is absent."],
        }

    SCORERS = ("coverage", "idf_coverage", "bm25", "bm25+onet")
    ONET_LAMBDA = 0.5   # fixed a priori (M3); NOT tuned on the 5 author-written profiles
    onet = None         # optional OnetTech (kg/onet.py); enables "bm25+onet"

    def attach_onet(self, onet_tech) -> None:
        import math
        self.onet = onet_tech
        df: Dict[str, int] = {}
        for skills in onet_tech.by_esco.values():
            for sid in skills:
                df[sid] = df.get(sid, 0) + 1
        n = max(1, len(onet_tech.by_esco))
        self.onet_idf = {sid: math.log((n + 1) / (c + 1)) + 1.0 for sid, c in df.items()}

    def _onet_scores(self, canon: set) -> Dict[str, float]:
        out = {}
        for uri, tech in self.onet.by_esco.items():
            hit = canon & tech
            if hit:
                out[uri] = sum(self.onet_idf[s] for s in hit) / (len(tech) ** 0.5)
        return out   # bm25 selected: eval/results/occupations.json

    def _score(self, scoring: str, ess: List[str], c: List[float]) -> float:
        if scoring == "coverage":           # expected essential coverage, shrunk for short lists
            return sum(c) / (len(ess) + 2)
        idf = [self.idf.get(u, 1.0) for u in ess]
        if scoring == "idf_coverage":       # specific (rare) skills weigh more
            return sum(x * w for x, w in zip(c, idf)) / (sum(idf) + 2.0)
        if scoring in ("bm25", "bm25+onet"):  # profile-as-query; tf=1, length-normalised
            k1, b = 1.2, 0.75
            norm = (k1 + 1) / (1 + k1 * (1 - b + b * len(ess) / self.avg_ess))
            return sum(x * w for x, w in zip(c, idf)) * norm
        raise ValueError(scoring)

    def recommend(self, text: str = "", declared: Iterable[str] = (), top_k: int = 10,
                  lang: str = "en", scoring: str = "bm25",
                  _ev: Optional[Dict[str, List[Evidence]]] = None) -> List[dict]:
        ev = _ev if _ev is not None else self.profile_evidence(text, declared)
        if len(ev) < MIN_LINKED_SKILLS:
            return []
        conf_cache: Dict[str, float] = {}

        def conf(u):
            if u not in conf_cache:
                conf_cache[u] = self._requirement_conf(u, ev)[0]
            return conf_cache[u]

        scored = []
        for uri, occ in self.store.occupations.items():
            ess = occ["essential_skills"]
            if not ess:
                continue
            c = [conf(u) for u in ess]
            score = self._score(scoring, ess, c)
            if score > 0:
                scored.append((score, uri, sum(1 for x in c if x >= SHOW)))
        if scoring == "bm25+onet" and self.onet is not None:
            canon = set(self.tax_closure(text, declared))
            on = self._onet_scores(canon)
            m_e = max((x[0] for x in scored), default=1.0) or 1.0
            m_o = max(on.values(), default=1.0) or 1.0
            base = {u: (sc / m_e, n) for sc, u, n in scored}
            for u in on:
                base.setdefault(u, (0.0, 0))
            scored = [(b + self.ONET_LAMBDA * on.get(u, 0.0) / m_o, u, n) for u, (b, n) in base.items()]
        scored.sort(key=lambda x: (-x[0], x[1]))
        use_onet = scoring == "bm25+onet" and self.onet is not None
        canon = set(self.tax_closure(text, declared)) if use_onet else set()
        out = []
        for s, u, n in scored[:top_k]:
            item = {"occupation_uri": u, "label": self.store.occupations[u]["label"].get(lang)
                    or self.store.occupations[u]["label"].get("en"),
                    "isco_group": self.store.occupations[u].get("isco_group"),
                    "score": round(s, 4), "essential_demonstrated": n,
                    "essential_total": len(self.store.occupations[u]["essential_skills"]),
                    "sources": ["esco"]}
            if use_onet and canon & self.onet.skills_for(u):
                item["onet_tech_matched"] = sorted(canon & self.onet.skills_for(u))   # evidence for the boost
                item["sources"].append("onet")
            out.append(item)
        if out:
            # M4 selective answering: exact occupation only when top-1 clearly leads; otherwise
            # the engine commits to the ISCO-4 family. Margin chosen on validation (synthetic).
            s1 = out[0]["score"]
            s2 = out[1]["score"] if len(out) > 1 else 0.0
            margin = (s1 - s2) / s1 if s1 else 0.0
            fam = (out[0].get("isco_group") or "")[:4]
            out[0]["answer_level"] = "exact" if margin >= EXACT_MARGIN else "family"
            out[0]["top1_margin"] = round(margin, 4)
            out[0]["family_isco4"] = fam
        return out


# Preference order, each selected + calibrated in docs/STACK.md. The first one whose model
# passes the memory gate is used; otherwise lexical-only. The chosen system is named in output.
SYSTEMS = (  # (name, e5 size, model, M3 rank table, M4 per-link calibrator)
    ("rrf:e5-base", "base", "intfloat/multilingual-e5-base", "calibration_rrf_e5-base.json", "link_calibrator_rrf_e5-base.json"),
    ("rrf-small", "small", "intfloat/multilingual-e5-small", "calibration_rrf-small.json", "link_calibrator_rrf-small.json"),
)
DEFAULT_SYSTEM = SYSTEMS[0][0]


def build_default_engine(semantic: bool = True, systems=SYSTEMS) -> EscoCareerEngine:
    """Full-ESCO engine with memory-gated fallback: e5-base -> e5-small -> lexical-only."""
    from importlib import resources

    from ..kg.esco_store import load_esco_store
    from ..linking import calibration
    import json as _json

    from ..linking.linkers import BM25Linker, e5
    from ..linking.scored import FeatureLinker, LinkCalibrator
    from ..linking.profile_linker import ProfileLinker
    from ..runtime.resources import check_model

    store = load_esco_store()
    pl = None
    if semantic:
        docs = store.documents("labels", langs=("en",))
        for name, size, model, cal_file, link_cal in systems:
            if not check_model(model)["ok"]:
                continue
            try:
                linker = FeatureLinker(BM25Linker(docs), e5(docs, size))
            except ImportError:
                break
            data = resources.files("qoyn_career.data")
            lc = data.joinpath(link_cal)
            thr = _json.loads(lc.read_text("utf-8"))["threshold"]
            pl = ProfileLinker(linker, calibration.load(data.joinpath(cal_file)), system=name,
                               calibrator=LinkCalibrator.load(lc), threshold=thr)
            break
    return EscoCareerEngine(store, pl)


# LLM cascade (linking/cascade.py) stays OFF until docs/STACK.md records a measured gain.
CASCADE_ENABLED = False


def tag_evidence_types(text: str, ev: Dict[str, List[Evidence]]) -> Dict[str, List[Evidence]]:
    """Attach a descriptive evidence_type to every item (M4; does not change strength)."""
    import dataclasses

    from ..evidence.model import _span, evidence_type_for
    from ..linking.profile_linker import segment

    segs = segment(text)
    lines = text.splitlines() or [text]

    def list_like(seg) -> bool:
        line = next((l for l in lines if seg.text in l), seg.text)
        return len(seg.text.split()) <= 4 and (":" in line or line.count(",") + line.count("،") >= 2)

    out: Dict[str, List[Evidence]] = {}
    for uri, items in ev.items():
        tagged = []
        for e in items:
            if e.kind == "declared":
                t = "declared"
            else:
                sp = _span(e)
                seg = next((s for s in segs if sp and s.start < sp[1] and sp[0] < s.end), None)
                t = evidence_type_for(seg.text, list_like(seg)) if seg else "contextual"
            tagged.append(dataclasses.replace(e, evidence_type=t))
        out[uri] = tagged
    return out
