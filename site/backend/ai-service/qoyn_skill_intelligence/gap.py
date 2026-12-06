"""Skill-gap analysis: student skills vs. a target role profile.

Credit rules per required skill (highest applicable wins):

* ``exact``    – student declared/has the skill itself              -> 1.0
* ``implied``  – a student skill implies it (Django -> Python)       -> 1.0
* ``related``  – student has a related skill (PostgreSQL ~ MySQL)    -> RELATED_CREDIT
* ``missing``  – none of the above                                   -> 0.0

The output keeps the legacy QOYN ``/skill-gap/analyze`` keys (``ok``,
``target_role_key``, ``matched_skills``, ``missing_skills``,
``coverage_score``, ``gap_score``, ``top_missing_skills``) so it can be
dropped in behind the existing endpoint.
"""
from __future__ import annotations

from typing import Any, Dict, Iterable, List, Optional

from .extraction import SkillExtractor
from .roles import RoleCatalog, RoleProfile, load_default_roles
from .taxonomy import Taxonomy, load_default_taxonomy

RELATED_CREDIT = 0.5

READINESS_BANDS = (  # (min coverage, label)
    (0.85, "job_ready"),
    (0.65, "nearly_ready"),
    (0.40, "developing"),
    (0.0, "beginner"),
)


def readiness_band(coverage: float) -> str:
    for threshold, label in READINESS_BANDS:
        if coverage >= threshold:
            return label
    return "beginner"


class SkillGapAnalyzer:
    def __init__(self, taxonomy: Optional[Taxonomy] = None, roles: Optional[RoleCatalog] = None):
        self.taxonomy = taxonomy or load_default_taxonomy()
        self.roles = roles or load_default_roles()
        self._extractor: Optional[SkillExtractor] = None

    @property
    def extractor(self) -> SkillExtractor:
        if self._extractor is None:
            self._extractor = SkillExtractor(self.taxonomy)
        return self._extractor

    def analyze(
        self,
        target_role_key: str,
        student_skills: Optional[Iterable[str] | str] = None,
        profile_text: Optional[str] = None,
        user_id: Optional[int] = None,
    ) -> Dict[str, Any]:
        role_key = (target_role_key or "").strip().lower()
        if not role_key:
            return {"ok": False, "error": "target_role_key is required"}
        role = self.roles.get(role_key)
        if role is None:
            return {"ok": False, "error": "NO_ROLE_SKILLS_FOUND", "target_role_key": role_key,
                    "available_roles": self.roles.keys()}

        declared, unrecognized = self.taxonomy.split_and_resolve(
            list(student_skills) if isinstance(student_skills, (list, tuple, set)) else student_skills)
        detected = self.extractor.extract_ids(profile_text) if profile_text else []
        have = list(dict.fromkeys(declared + detected))
        return self._score(role, have, declared, detected, unrecognized, user_id)

    def _score(self, role: RoleProfile, have: List[str], declared: List[str],
               detected: List[str], unrecognized: List[str], user_id: Optional[int]) -> Dict[str, Any]:
        tax = self.taxonomy
        have_set = set(have)
        closure = tax.closure(have)

        matched, partial, missing = [], [], []
        covered = 0.0
        for req in role.requirements:
            item: Dict[str, Any] = {
                "skill_id": req.skill_id,
                "skill_name": tax.get(req.skill_id).name,
                "importance": req.importance,
                "weight": round(req.weight, 4),
            }
            if req.skill_id in have_set:
                item.update(match_type="exact", credit=1.0, matched_by=req.skill_id)
                matched.append(item)
            elif req.skill_id in closure:
                via = next(s for s in have if req.skill_id in tax.closure([s]))
                item.update(match_type="implied", credit=1.0, matched_by=via)
                matched.append(item)
            else:
                rel = [s for s in have if s in tax.related_to(req.skill_id)]
                if rel:
                    item.update(match_type="related", credit=RELATED_CREDIT, matched_by=rel[0])
                    partial.append(item)
                else:
                    item.update(match_type="missing", credit=0.0)
                    missing.append(item)
            covered += item["credit"] * req.weight

        total = role.total_weight
        coverage = covered / total if total else 0.0
        rank = lambda x: (-x["weight"], x["skill_name"])  # noqa: E731
        missing.sort(key=rank)
        partial.sort(key=rank)
        # What to learn next: largest remaining weighted gap first.
        gaps = sorted(missing + partial,
                      key=lambda x: (-x["weight"] * (1 - x["credit"]), x["skill_name"]))
        priorities = [x["skill_id"] for x in gaps]

        return {
            "ok": True,
            "user_id": user_id,
            "target_role_key": role.key,
            "target_role_title": role.title,
            "student_skills": have,
            "declared_skills": declared,
            "detected_skills": detected,
            "unrecognized_skills": unrecognized,
            "required_skills_count": len(role.requirements),
            "matched_skills": matched,
            "partial_skills": partial,
            "missing_skills": missing,
            "coverage_score": round(coverage, 4),
            "gap_score": round(1.0 - coverage, 4),
            "readiness_band": readiness_band(coverage),
            "core_missing": [x["skill_id"] for x in missing if x["importance"] == "core"],
            "top_missing_skills": [x["skill_name"] for x in missing[:10]],
            "learning_priorities": priorities,
            "taxonomy_version": tax.version,
        }

    def rank_roles(self, student_skills=None, profile_text: Optional[str] = None, top_k: int = 5):
        """Score the student against every role; best fit first."""
        results = []
        for role in self.roles:
            r = self.analyze(role.key, student_skills, profile_text)
            results.append({"role_key": role.key, "title": role.title,
                            "coverage_score": r["coverage_score"],
                            "readiness_band": r["readiness_band"],
                            "core_missing": r["core_missing"]})
        results.sort(key=lambda x: (-x["coverage_score"], x["role_key"]))
        return results[:top_k]


def analyze_skill_gap(target_role_key: str, student_skills=None, profile_text: Optional[str] = None,
                      user_id: Optional[int] = None) -> Dict[str, Any]:
    """Functional entry point mirroring the legacy ``analyze_skill_gap`` signature (DB-free)."""
    return SkillGapAnalyzer().analyze(target_role_key, student_skills, profile_text, user_id)
