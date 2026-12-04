"""Task-student matching for native QOYN tasks, on the shared evidence rules (``eligibility``).

Origin: a port of the original ai-service/services/matching_engine.py (assign_students_to_tasks). Kept from it:
token-based role families (``role_family``), greedy assignment in task (dependency) order, top 5 candidates, and
at most ONE task per student per matching run. Replaced (Phase 1, unified eligibility):
- the role HARD gate and the 0.40 role / 0.30 skills / 0.20 performance / 0.05 coins / 0.05 history score;
- the original fuzzy skill-name rule for counting a skill.
Now, exactly as in team allocation:
- eligible = recorded evidence for at least one of the task's required skills (same ESCO concept, or a name that
  matches exactly or more specifically); claimed (profile) skills count as UNVERIFIED evidence, skills verified by
  an accepted submission as VERIFIED; a role alone never makes a student eligible;
- availability stays a hard gate (remaining weekly hours must cover workload / weeks to the due date);
- ranking: evidence coverage (weighted share of the task's skills), then the shared tie-break (verified evidence,
  verified proficiency, role alignment), then the lower student id. Performance (readiness) and history
  (acceptance rate) are reported in ``components`` but do not rank.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from typing import List, Optional, Sequence

TOP_K = 5

_ROLE_FAMILY_TOKENS = {
    "ml_ai": {"ml", "ai", "machine", "learning", "data", "scientist", "scientists", "model", "models"},
    "algorithm": {"algorithm", "algorithms", "alg"},
    "security": {"pentest", "pentester", "pentesting", "security", "cyber", "cybersecurity"},
    "fullstack": {"fullstack", "full", "stack", "backend", "frontend", "database", "devops", "web"},
}


@dataclass
class StudentSkill:
    key: str                  # ESCO URI when known, else "name:<normalised name>"
    label: str
    verified: bool


@dataclass
class StudentProfile:
    student_id: int
    name: str
    path_role_key: str = ""
    declared_role_key: str = ""
    skills: List[StudentSkill] = field(default_factory=list)
    weekly_hours: float = 0.0
    committed_hours: float = 0.0          # hours already assigned per week
    readiness: Optional[float] = None     # 0..1, average evaluated score on accepted tasks
    acceptance_rate: Optional[float] = None
    coins: int = 0                        # not used by the new platform (always 0)


@dataclass
class TaskNeed:
    task_id: int
    task_code: str
    role_key: str
    skills: List[dict]                    # [{key, label, weight, name?}]
    workload_hours: float
    weeks_available: float = 4.0


def skill_key(name: str, esco_uri: Optional[str] = None) -> str:
    return esco_uri or "name:" + " ".join((name or "").lower().split())


def _norm(s) -> str:
    return (s or "").strip().lower()


def role_family(role_key: str) -> str:
    k = _norm(role_key).replace("-", "_").replace(" ", "_")
    if not k:
        return ""
    tokens = [t for t in k.split("_") if t]
    for fam, words in _ROLE_FAMILY_TOKENS.items():
        if any(t in words for t in tokens):
            return fam
    return k


def student_families(s: StudentProfile) -> set:
    """Role families of a student's learning path and declared role (tie-break information only)."""
    return {role_family(r) for r in (s.path_role_key, s.declared_role_key) if r and role_family(r)}


def _el():
    from . import eligibility                # lazy: eligibility -> skill_evidence -> matching (skill_key)
    return eligibility


def student_evidence(s: StudentProfile) -> dict:
    """The student's skills as evidence records: verified skills VERIFIED, claimed skills UNVERIFIED, no level."""
    return _el().native_evidence(s.student_id, [(k.label, None if k.key.startswith("name:") else k.key, k.verified,
                                                 "verified" if k.verified else "claimed") for k in s.skills])


def task_requirements(t: TaskNeed) -> List[dict]:
    """The task's required skills (deduplicated by identity) in the shared requirement format."""
    out, seen = [], set()
    for x in t.skills:
        if x["key"] in seen:
            continue
        seen.add(x["key"])
        out.append({"skill": x.get("name") or x["label"], "label": x["label"], "weight": x.get("weight", 1) or 1,
                    "critical": False, "esco_uri": None if x["key"].startswith("name:") else x["key"]})
    return out


def task_fit(s: StudentProfile, t: TaskNeed, evidence: Optional[dict] = None) -> dict:
    """Shared ``eligibility.skill_fit`` of a student for one task."""
    fam = role_family(t.role_key)
    return _el().skill_fit(student_evidence(s) if evidence is None else evidence, task_requirements(t),
                           student_families(s), {fam} if fam else set())


def is_eligible(s: StudentProfile, t: TaskNeed, fit: Optional[dict] = None) -> bool:
    """Skill eligibility only (recorded evidence for a required skill); capacity is checked separately."""
    return _el().is_skill_eligible(fit if fit is not None else task_fit(s, t))


def weekly_load(t: TaskNeed) -> float:
    return t.workload_hours / max(t.weeks_available, 0.5)


def has_capacity(s: StudentProfile, t: TaskNeed) -> bool:
    return s.weekly_hours > 0 and s.weekly_hours - s.committed_hours >= weekly_load(t) - 1e-9


def score(s: StudentProfile, t: TaskNeed, fit: Optional[dict] = None) -> dict:
    f = fit if fit is not None else task_fit(s, t)
    reqs = {r["skill"]: r for r in task_requirements(t)}
    perf = max(0.0, min(s.readiness if s.readiness is not None else 0.0, 1.0))
    hist = max(0.0, min(s.acceptance_rate if s.acceptance_rate is not None else 0.0, 1.0))
    return {"student_id": s.student_id, "name": s.name, "score": round(f["score_exact"] / 100, 4),
            "components": {"skills": round(f["score_exact"] / 100, 4), "verified_matches": float(f["verified_matches"]),
                           "known_level_matches": float(f["known_level_matches"]),
                           "role_alignment": 1.0 if f["role_alignment"] == "match" else 0.0,
                           "performance": round(perf, 4), "history": round(hist, 4)},
            "matched_skills": [{"label": reqs[m["requirement"]]["label"], "verified": m["state"] == "verified"}
                               for m in f["matched"]],
            "missing_skills": [reqs[n]["label"] for n in f["missing"]],
            "available_hours_per_week": round(s.weekly_hours - s.committed_hours, 2),
            "required_hours_per_week": round(weekly_load(t), 2),
            "has_track_record": s.readiness is not None,
            "eligible": _el().is_skill_eligible(f), "role_alignment": f["role_alignment"], "tie_break": _el().tie_break(f)}


def ineligibility(s: StudentProfile, t: TaskNeed, fit: Optional[dict] = None) -> Optional[tuple]:
    """(code, detail) when the student cannot take the task, else None. Evidence first, then capacity."""
    if not task_requirements(t):
        return "NO_SKILL_EVIDENCE", "the task lists no required skill, so no student can show evidence for it"
    if not is_eligible(s, t, fit):
        return "NO_SKILL_EVIDENCE", "the student has no recorded evidence for any of this task's required skills"
    if not has_capacity(s, t):
        return "NO_CAPACITY", "the student does not have enough weekly hours for this task"
    return None


def rank(students: Sequence[StudentProfile], task: TaskNeed, k: int = TOP_K, exclude=frozenset()) -> List[dict]:
    out = []
    for s in students:
        if s.student_id in exclude or not has_capacity(s, task):
            continue
        f = task_fit(s, task)
        if _el().is_skill_eligible(f):
            out.append((_el().rank_key(f, s.student_id), score(s, task, f)))
    out.sort(key=lambda x: x[0])
    return [x for _, x in out[:k]]


def recommend_assignments(students: Sequence[StudentProfile], tasks: Sequence[TaskNeed]) -> List[dict]:
    """Greedy in task (dependency) order, best eligible candidate, each student at most once per run; capacity is
    reduced by each recommendation."""
    pool = [StudentProfile(**{**s.__dict__, "skills": list(s.skills)}) for s in students]
    by_id = {s.student_id: s for s in pool}
    used, out = set(), []
    for t in tasks:
        ranked = rank(pool, t, exclude=used)
        best = ranked[0] if ranked else None
        if best:
            used.add(best["student_id"])
            by_id[best["student_id"]].committed_hours += weekly_load(t)
        reason = None
        if not best:
            reason = ("the task lists no required skill, so no student can show evidence for it" if not task_requirements(t)
                      else "no student with recorded evidence for this task's skills and enough weekly availability "
                           "who is not already recommended for another task in this run")
        out.append({"task_id": t.task_id, "task_code": t.task_code, "role_key": t.role_key, "top_candidates": ranked,
                    "recommended_student_id": best["student_id"] if best else None, "reason": reason})
    return out
