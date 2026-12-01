"""Evidence-based skill-gap analysis and occupation recommendation.

Per ESCO requirement of a target occupation, the status is one of:

* ``demonstrated``     - profile evidence maps (via crosswalk) to this ESCO skill
* ``not_demonstrated`` - we *can* detect this skill, and found no evidence
* ``not_assessable``   - outside the crosswalk; we make NO claim either way

"Not demonstrated" is deliberately not "missing": absence of evidence in a
CV is weaker than evidence of absence. Coverage is computed only over
assessable requirements, and ``assessability`` (share of requirement weight
we can assess) is reported next to it. When assessability is below
``MIN_ASSESSABILITY`` the engine abstains instead of giving a verdict.
"""
from __future__ import annotations

from typing import Dict, Iterable, List, Optional

from qoyn_skill_intelligence import load_default_taxonomy

from ..evidence.model import STRENGTH, Claim, Evidence, combine
from ..kg.graph import SkillGraph, load_esco_graph
from ..retrieval.hybrid import BM25Retriever, HybridRetriever, esco_skill_documents
from ..sources.registry import SourceRegistry, load_registry
from ..understanding.extractors import Extractor, LexicalExtractor

RELATION_WEIGHT = {"essential": 1.0, "optional": 0.3}
MIN_ASSESSABILITY = 0.10
MIN_ASSESSABLE_REQUIREMENTS = 3


class CareerEngine:
    def __init__(self, graph: Optional[SkillGraph] = None, extractor: Optional[Extractor] = None,
                 registry: Optional[SourceRegistry] = None):
        self.graph = graph or load_esco_graph()
        self.extractor = extractor or LexicalExtractor()
        self.registry = registry or load_registry()
        self.tax = load_default_taxonomy()
        self.retriever = HybridRetriever([BM25Retriever(esco_skill_documents(self.graph))])

    # ---------------------------------------------------------------- profile
    def profile_skills(self, text: str = "", declared: Iterable[str] = ()) -> Dict[str, List[Evidence]]:
        """canonical id -> evidence, including implied skills (with their own, weaker evidence)."""
        found = {s.canonical_id: list(s.evidence) for s in self.extractor.extract(text, declared)}
        for sid in list(found):
            for implied in self.tax.closure([sid]) - {sid}:
                found.setdefault(implied, []).append(
                    Evidence("implied", "profile", f"implied_by:{sid}", sid, STRENGTH["implied"]))
        return found

    # -------------------------------------------------------------------- gap
    def analyze(self, occupation: str, text: str = "", declared: Iterable[str] = (),
                lang: str = "en") -> dict:
        occ = self.graph.occupation(occupation)
        if occ is None:
            return {"ok": False, "error": "UNKNOWN_OCCUPATION",
                    "available": sorted(self.graph.occupations)}
        have = self.profile_skills(text, declared)
        esco_src = self.registry.get(self.graph.source_id)

        items, w_total, w_assess, w_cov = [], 0.0, 0.0, 0.0
        for req in occ.requirements:
            w = RELATION_WEIGHT[req.relation]
            w_total += w
            cid = self.graph.canonical_for(req.skill_uri)
            req_ev = Evidence("source_requirement", esco_src.id, f"{occ.uri} -> {req.skill_uri}",
                              f"{req.relation} skill of '{occ.labels.get('en')}' ({esco_src.version})",
                              STRENGTH["source_requirement"])
            item = {"esco_uri": req.skill_uri, "label": self.graph.label(req.skill_uri, lang),
                    "relation": req.relation, "requirement_evidence": req_ev.to_dict()}
            if cid is None:
                item.update(status="not_assessable", confidence=None)
            else:
                w_assess += w
                ev = have.get(cid, [])
                if ev:
                    conf = combine([e.strength for e in ev])
                    w_cov += w * conf
                    item.update(status="demonstrated", canonical_id=cid, confidence=conf,
                                evidence=[e.to_dict() for e in ev])
                else:
                    item.update(status="not_demonstrated", canonical_id=cid, confidence=None)
            items.append(item)

        n_assess = sum(1 for i in items if i["status"] != "not_assessable")
        assessability = w_assess / w_total if w_total else 0.0
        coverage = w_cov / w_assess if w_assess else 0.0
        abstain = assessability < MIN_ASSESSABILITY or n_assess < MIN_ASSESSABLE_REQUIREMENTS
        gaps = sorted((i for i in items if i["status"] == "not_demonstrated"),
                      key=lambda i: (i["relation"] != "essential", i["label"]))
        return {
            "ok": True,
            "occupation": {"key": occ.key, "uri": occ.uri, "labels": occ.labels, "isco_group": occ.isco_group},
            "verdict": "insufficient_evidence" if abstain else "assessed",
            "evidence_weighted_coverage": round(coverage, 4),
            "assessability": round(assessability, 4),
            "counts": {s: sum(1 for i in items if i["status"] == s)
                       for s in ("demonstrated", "not_demonstrated", "not_assessable")},
            "gaps": [{"label": g["label"], "esco_uri": g["esco_uri"], "relation": g["relation"]} for g in gaps],
            "requirements": items,
            "claims": self._claims(occ, items),
            "citations": self.citations(),
            "caveats": self._caveats(abstain, assessability),
        }

    def _claims(self, occ, items) -> List[dict]:
        claims = []
        for i in items:
            if i["status"] == "demonstrated":
                ev = [Evidence(**e) for e in i["evidence"]] + [Evidence(**i["requirement_evidence"])]
                claims.append(Claim(f"Profile shows '{i['label']}', a {i['relation']} skill for "
                                    f"'{occ.labels.get('en')}'.", ev, i["confidence"]).to_dict())
        return claims

    def citations(self) -> List[dict]:
        src = self.registry.get(self.graph.source_id)
        return [{"source_id": src.id, "attribution": src.attribution, "url": src.url}]

    @staticmethod
    def _caveats(abstain: bool, assessability: float) -> List[str]:
        out = ["Confidence values are uncalibrated evidence priors, not probabilities of correctness.",
               "'not_demonstrated' means no evidence was found in the profile, not that the skill is absent."]
        if abstain:
            out.insert(0, f"Only {assessability:.0%} of this occupation's requirements can be assessed "
                          "automatically; no readiness verdict is given.")
        return out

    # -------------------------------------------------------------- recommend
    def recommend(self, text: str = "", declared: Iterable[str] = (), top_k: int = 5) -> List[dict]:
        out = []
        for key in self.graph.occupations:
            r = self.analyze(key, text, declared)
            # Expected coverage shrunk toward 0 by assessability (penalises thin evidence).
            score = r["evidence_weighted_coverage"] * r["assessability"]
            out.append({"occupation": key, "label": r["occupation"]["labels"].get("en"),
                        "score": round(score, 4), "verdict": r["verdict"],
                        "coverage": r["evidence_weighted_coverage"],
                        "assessability": r["assessability"], "top_gaps": [g["label"] for g in r["gaps"][:3]]})
        out.sort(key=lambda x: (-x["score"], x["occupation"]))
        return out[:top_k]

    # -------------------------------------------------------------- retrieval
    def suggest_esco_skills(self, term: str, k: int = 5) -> List[dict]:
        """Candidate ESCO skills for an unrecognized term (needs human/LLM confirmation)."""
        return [{"esco_uri": h.doc.locator, "text": h.doc.text, "score": h.score,
                 "source_id": h.doc.source_id, "status": "candidate"}
                for h in self.retriever.search(term, k)]
