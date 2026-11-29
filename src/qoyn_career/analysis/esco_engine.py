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

from ..evidence.model import Evidence, combine
from ..kg.esco_store import EscoStore
from ..kg.graph import load_esco_graph
from ..sources.registry import load_registry
from ..understanding.extractors import LexicalExtractor

SHOW = 0.5
HIERARCHY_DISCOUNT = 0.7
MIN_LINKED_SKILLS = 3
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
        return ev

    def _requirement_conf(self, uri: str, ev: Dict[str, List[Evidence]]):
        direct = ev.get(uri, [])
        via = []
        for child in self.children.get(uri, []):
            for e in ev.get(child, []):
                via.append(Evidence("hierarchy", e.source_id, f"narrower:{child}", e.quote,
                                    round(e.strength * HIERARCHY_DISCOUNT, 4)))
        allev = direct + via
        return (combine([e.strength for e in allev]) if allev else 0.0), allev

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

    SCORERS = ("coverage", "idf_coverage", "bm25")   # bm25 selected: eval/results/occupations.json

    def _score(self, scoring: str, ess: List[str], c: List[float]) -> float:
        if scoring == "coverage":           # expected essential coverage, shrunk for short lists
            return sum(c) / (len(ess) + 2)
        idf = [self.idf.get(u, 1.0) for u in ess]
        if scoring == "idf_coverage":       # specific (rare) skills weigh more
            return sum(x * w for x, w in zip(c, idf)) / (sum(idf) + 2.0)
        if scoring == "bm25":               # profile-as-query; tf=1, length-normalised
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
        scored.sort(key=lambda x: (-x[0], x[1]))
        return [{"occupation_uri": u, "label": self.store.occupations[u]["label"].get(lang)
                 or self.store.occupations[u]["label"].get("en"),
                 "isco_group": self.store.occupations[u].get("isco_group"),
                 "score": round(s, 4), "essential_demonstrated": n,
                 "essential_total": len(self.store.occupations[u]["essential_skills"])}
                for s, u, n in scored[:top_k]]


DEFAULT_SYSTEM = "rrf-small"   # selected in docs/STACK.md (BM25 + multilingual-e5-small, RRF)


def build_default_engine(semantic: bool = True) -> EscoCareerEngine:
    """Full-ESCO engine. Falls back to lexical-only (flagged in output) without the semantic extra."""
    from importlib import resources

    from ..kg.esco_store import load_esco_store
    from ..linking import calibration
    from ..linking.linkers import BM25Linker, RRFLinker, e5
    from ..linking.profile_linker import ProfileLinker

    store = load_esco_store()
    pl = None
    if semantic:
        try:
            docs = store.documents("labels", langs=("en",))
            linker = RRFLinker([BM25Linker(docs), e5(docs, "small")])
            cal_path = resources.files("qoyn_career.data").joinpath(f"calibration_{DEFAULT_SYSTEM}.json")
            pl = ProfileLinker(linker, calibration.load(cal_path), system=DEFAULT_SYSTEM)
        except ImportError:
            pl = None
    return EscoCareerEngine(store, pl)
