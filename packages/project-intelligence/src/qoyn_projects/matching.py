"""Task-student matching -- faithful port of the original ai-service/services/matching_engine.py
(assign_students_to_tasks, called by utbn-backend/api/phase3/match.php), parity-tested against it.

Original behaviour, unchanged:
- role_family(): token-based role families (ml_ai | algorithm | security | fullstack), whole tokens only;
- is_role_compatible(): HARD gate before scoring -- the student's learning-path role or declared role
  must be in the task's role family;
- role_match_score(): 0.65 if the declared role equals the task role + 0.25 if the path role does;
- skill_overlap_score(): |student skills ∩ task skills| / |task skills| (count, not weight);
- final score = 0.40 role + 0.30 skills + 0.20 performance + 0.05 coins + 0.05 history, rounded to 4;
- greedy in task order, top 5 candidates, stable sort by score, and a student is assigned at most
  ONE task per matching run (original ``used_students``).

Mapped onto data the new platform actually has (no value is invented):
- skill identity: same ESCO concept, else the original fuzzy name rule from lib/skill_fit.php
  (skill_similarity.skill_names_similar) -- the original's own fix for "same skill, different id";
- performance: the original fed the student's role skill-gap coverage (``role_score``); here it is
  readiness = the student's average evaluated score on accepted QOYN tasks (0..1);
- coins: the new platform has no coins, so the component is 0 for everyone (rank-neutral);
- history: acceptance rate of reviewed submissions (the original reserved this field).
Added because the product spec requires it: availability is a hard gate (remaining weekly hours
must cover workload ÷ weeks to the due date). Verified vs claimed status is reported per skill.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from typing import List, Optional, Sequence

from .skill_similarity import skills_match

W_ROLE, W_SKILL, W_PERF, W_COIN, W_HIST = 0.40, 0.30, 0.20, 0.05, 0.05
TOP_K = 5
COIN_SCALE = 50000.0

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


def is_role_compatible(s: StudentProfile, t: TaskNeed) -> bool:
    fam = role_family(t.role_key)
    if not fam:
        return False
    return any(r and role_family(r) == fam for r in (s.path_role_key, s.declared_role_key))


def role_score(s: StudentProfile, t: TaskNeed) -> float:
    task_role = _norm(t.role_key)
    return min((0.65 if _norm(s.declared_role_key) == task_role else 0.0)
               + (0.25 if _norm(s.path_role_key) == task_role else 0.0), 1.0)


def _student_skill_items(s: StudentProfile) -> List[dict]:
    items = {}
    for k in s.skills:                                   # verified wins over claimed for the same concept
        if k.key not in items or (k.verified and not items[k.key]["verified"]):
            items[k.key] = {"key": k.key, "label": k.label, "verified": k.verified,
                            "esco_uri": None if k.key.startswith("name:") else k.key, "name": k.key[5:] if k.key.startswith("name:") else ""}
    return list(items.values())


def skill_score(s: StudentProfile, t: TaskNeed):
    """Original skill_overlap_score: matched task skills / number of task skills."""
    reqs, seen = [], set()
    for x in t.skills:                                   # the original treated task skills as a set
        if x["key"] not in seen:
            seen.add(x["key"])
            reqs.append(x)
    have = _student_skill_items(s)
    if not reqs or not have:
        return 0.0, [], [x["label"] for x in reqs]
    matched, missing = [], []
    for x in reqs:
        uri = None if x["key"].startswith("name:") else x["key"]
        hit = skills_match(x.get("name") or x["label"], uri, have) or \
            (skills_match(x["label"], uri, have) if x.get("name") and x["label"] != x.get("name") else None)
        if hit:
            matched.append({"label": x["label"], "verified": hit["verified"]})
        else:
            missing.append(x["label"])
    return len(matched) / max(len(reqs), 1), matched, missing


def weekly_load(t: TaskNeed) -> float:
    return t.workload_hours / max(t.weeks_available, 0.5)


def has_capacity(s: StudentProfile, t: TaskNeed) -> bool:
    return s.weekly_hours > 0 and s.weekly_hours - s.committed_hours >= weekly_load(t) - 1e-9


def score(s: StudentProfile, t: TaskNeed) -> dict:
    r = role_score(s, t)
    sk, matched, missing = skill_score(s, t)
    perf = max(0.0, min(s.readiness if s.readiness is not None else 0.0, 1.0))
    coin = max(0.0, min((s.coins or 0) / COIN_SCALE, 1.0))
    hist = max(0.0, min(s.acceptance_rate if s.acceptance_rate is not None else 0.0, 1.0))
    total = round(W_ROLE * r + W_SKILL * sk + W_PERF * perf + W_COIN * coin + W_HIST * hist, 4)
    return {"student_id": s.student_id, "name": s.name, "score": total,
            "components": {"role": round(r, 4), "skills": round(sk, 4), "performance": round(perf, 4),
                           "coins": round(coin, 4), "history": round(hist, 4)},
            "matched_skills": matched, "missing_skills": missing,
            "available_hours_per_week": round(s.weekly_hours - s.committed_hours, 2),
            "required_hours_per_week": round(weekly_load(t), 2),
            "has_track_record": s.readiness is not None}


def rank(students: Sequence[StudentProfile], task: TaskNeed, k: int = TOP_K, exclude=frozenset()) -> List[dict]:
    out = [score(s, task) for s in students
           if s.student_id not in exclude and is_role_compatible(s, task) and has_capacity(s, task)]
    out.sort(key=lambda x: x["score"], reverse=True)    # stable, like the original
    return out[:k]


def recommend_assignments(students: Sequence[StudentProfile], tasks: Sequence[TaskNeed]) -> List[dict]:
    """Original assign_students_to_tasks: greedy in task (dependency) order, best eligible candidate,
    each student at most once per run; plus the availability gate."""
    pool = [StudentProfile(**{**s.__dict__, "skills": list(s.skills)}) for s in students]
    by_id = {s.student_id: s for s in pool}
    used, out = set(), []
    for t in tasks:
        ranked = rank(pool, t, exclude=used)
        best = ranked[0] if ranked else None
        if best:
            used.add(best["student_id"])
            by_id[best["student_id"]].committed_hours += weekly_load(t)
        out.append({"task_id": t.task_id, "task_code": t.task_code, "role_key": t.role_key, "top_candidates": ranked,
                    "recommended_student_id": best["student_id"] if best else None,
                    "reason": None if best else "no student with a matching role path and enough weekly availability "
                                                "who is not already recommended for another task in this run"})
    return out
