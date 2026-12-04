"""Unified student eligibility and skill fit: ONE implementation shared by native task assignment
(``matching``), legacy team allocation (``allocation``) and the future team-count recommendation.

Built on the evidence model in ``skill_evidence`` (records, verification, proficiency, requirement matching);
this module only aggregates it per requirement list. Rules:

1. Skill eligibility = recorded evidence for at least one requirement (same ESCO concept, or a name that matches
   the requirement exactly or more specifically). Broader or loosely related names are hints, never evidence.
2. Verified evidence ranks above unverified evidence; unverified evidence counts but is always labelled.
3. Proficiency comes from verified records only; otherwise it is unknown (never Beginner, never assumed).
4. A missing record means "no recorded evidence", never "the student lacks the skill".
5. A job role / learning path is ONLY a tie-break after evidence: never eligibility, never skill evidence,
   never part of the fit score.
6. Weekly capacity is a separate hard gate where hours are known (native assignment, ``matching.has_capacity``).
"""
from __future__ import annotations

from typing import Iterable, Mapping, Optional, Sequence, Tuple

from .skill_evidence import (PROFICIENCY_SCORE, EvidenceState, SkillEvidenceSummary, evidence_for,
                             normalize_student_evidence, related_for)

POLICIES = [
    "Recorded skill evidence is the only basis for skill eligibility: a student is eligible when a record names a requirement exactly or more specifically, or is the same ESCO concept.",
    "Verified evidence ranks above unverified evidence; unverified evidence counts but is always labelled unverified.",
    "Proficiency comes from verified evidence only; a level on an unverified record, or no level, is reported as unknown and never assumed.",
    "No skill record means no recorded evidence, not that the student lacks the skill.",
    "A declared role or learning path is not skill evidence and not part of the fit score; it is only used to break ties.",
    "Broader or loosely related skill names are shown as hints and not counted.",
]

ROLE_ALIGNMENT = ("match", "mismatch", "unknown")


def native_evidence(student_id: int, skills: Iterable[Tuple[str, Optional[str], bool, str]]) -> dict:
    """Native QOYN skills -> evidence. ``skills``: (label, esco_uri or None, verified, source). Native skills record no
    proficiency level, so every level is unknown. ``verified`` is True only for skills verified by an accepted
    submission (``student_skills.status = 'verified'``)."""
    rows = [{"skill": label, "esco_uri": uri, "verified": bool(verified), "source": source, "level": None, "skill_id": None}
            for label, uri, verified, source in skills]
    return normalize_student_evidence(student_id, rows)


def role_alignment(student_families: Iterable[str], required_families: Iterable[str]) -> str:
    """Tie-break information only. 'unknown' when the student has no role or the requirement has none."""
    mine, need = {f for f in student_families if f}, {f for f in required_families if f}
    if not mine or not need:
        return "unknown"
    return "match" if mine & need else "mismatch"


def _summary_out(req: Mapping, s: SkillEvidenceSummary) -> dict:
    return {"requirement": req["skill"], "weight": req.get("weight", 1), "critical": bool(req.get("critical", False)),
            "state": s.state.value, "proficiency": s.best_known.value if s.best_known else "unknown",
            "records": [{"legacy_skill": r.label, "skill_id": r.skill_id, "source": r.source, "level": r.level_raw,
                         "verification": r.verification.value} for r in s.records]}


def skill_fit(evidence: Mapping[str, SkillEvidenceSummary], requirements: Sequence[Mapping],
              student_families: Iterable[str] = (), required_families: Iterable[str] = ()) -> dict:
    """Evidence fit of one student for a list of requirements ``[{skill, weight?, critical?, esco_uri?}]``.

    score = weighted share (0..100) of the requirements the student has recorded evidence for. Verification,
    proficiency (verified only) and role alignment are reported next to it and never mixed into it."""
    matched, related, missing = [], [], []
    for req in requirements:
        s = evidence_for(evidence, req["skill"], req.get("esco_uri"))
        if s.state is not EvidenceState.NO_RECORD:
            matched.append((req, s))
        else:
            missing.append(req["skill"])
            related += [{"requirement": req["skill"], "legacy_skill": r.label, "match": t}
                        for r, t in related_for(evidence, req["skill"], req.get("esco_uri"))]
    W = sum(r.get("weight", 1) for r in requirements) or 1
    exact = 100.0 * sum(r.get("weight", 1) for r, _ in matched) / W
    known = [PROFICIENCY_SCORE[s.best_known] for _, s in matched if s.best_known]
    return {"score": round(exact, 1), "score_exact": round(exact, 4),
            "matched": [_summary_out(r, s) for r, s in matched], "related": related, "missing": missing,
            "verified_matches": sum(1 for _, s in matched if s.state is EvidenceState.VERIFIED),
            "known_level_matches": len(known), "unknown_level_matches": len(matched) - len(known),
            "known_level_avg": round(sum(known) / len(known), 1) if known else None,
            "role_alignment": role_alignment(student_families, required_families)}


def is_skill_eligible(fit: Mapping) -> bool:
    """Eligible = recorded evidence for at least one requirement. A role alone never makes a student eligible."""
    return fit["score_exact"] > 0


def tie_break(fit: Mapping) -> int:
    """Lowest-priority preference after evidence coverage: verified evidence (x100), then verified proficiency
    (x10), then role alignment (x1). Small integers; never outweighs evidence coverage."""
    return 100 * fit["verified_matches"] + 10 * fit["known_level_matches"] + (1 if fit["role_alignment"] == "match" else 0)


def rank_key(fit: Mapping, student_id: int) -> tuple:
    """Deterministic order: evidence coverage, then the tie-break, then the lower student id (not a merit judgement)."""
    return (-fit["score_exact"], -tie_break(fit), student_id)

