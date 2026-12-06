from typing import List, Dict, Any, Set
import math


def normalize_text(s: str) -> str:
    return (s or "").strip().lower()


def tokenize_skills(text: str) -> Set[str]:
    raw = (text or "").replace("،", ",").replace(";", ",")
    parts = [x.strip().lower() for x in raw.split(",")]
    return {p for p in parts if p}


def normalize_task_skills(task: Dict[str, Any]) -> Set[str]:
    task_skills = task.get("skills", [])
    if isinstance(task_skills, str):
        task_skills = tokenize_skills(task_skills)
    elif isinstance(task_skills, list):
        # QOYN-converted tasks carry {name, level, weight} objects; legacy ones bare strings.
        task_skills = {normalize_text(str(x.get("name", "") if isinstance(x, dict) else x)) for x in task_skills}
        task_skills.discard("")
    else:
        task_skills = set()
    return task_skills


_TAXONOMY = None


def _taxonomy():
    """M1 skill taxonomy (aliases only), loaded once; None if unavailable."""
    global _TAXONOMY
    if _TAXONOMY is None:
        try:
            from qoyn_skill_intelligence.taxonomy import load_default_taxonomy
            _TAXONOMY = load_default_taxonomy()
        except Exception:  # matching must never fail because of the taxonomy
            _TAXONOMY = False
    return _TAXONOMY or None


def canonical_skill(name: str) -> str:
    """Same skill under different spellings -> one key ("ReactJS", "React.js" ->
    "react"). Exact match only: a different skill that merely contains the
    name ("React Router", "React Forms") stays distinct."""
    n = normalize_text(name)
    tax = _taxonomy()
    if tax is not None and n:
        sid = tax.resolve(n)
        if sid:
            return "skill:" + sid
    return n


# --------------------------------------------------------------------------
# Role-family compatibility -- HARD eligibility gate (Phase 3 root-cause fix).
#
# Bug this closes: assign_students_to_tasks() used to rank every available
# student for every task and always fill the task with whoever scored best,
# even when that student's real selected role/path had nothing to do with
# the task's role (role match was only 40% of the score, never a
# requirement) -- so an ML-path student could win a Fullstack task slot
# just for being "the best available body" once no better-fitting candidate
# remained. Per the product requirement, role/path compatibility must be
# the PRIMARY eligibility condition, enforced BEFORE scoring, not blended
# into it.
#
# QOYN's own platform paths/roles (learning_paths.role_key /
# user_selected_role.role_key / career_roles.role_key -- see
# utbn-backend/api/phase2_get_or_create_project.php's identical role map)
# are always one of exactly 4 canonical keys: ml_engineer, algorithm_engineer,
# pentester, fullstack. Real Phase 3 task role_key values are free-text,
# AI-authored per project (e.g. "ai_engineer", "data_scientist",
# "FULL_STACK_DEV", "backend_developer", "PENTESTER", "ALG_ENGINEER", ...),
# so an exact string match would wrongly treat a Fullstack-path student as
# ineligible for a "backend_developer" task. Both sides are normalized here
# into the same small set of families by whole underscore-separated TOKEN
# (never substring -- substring matching would false-positive e.g. "html"
# containing "ml"), so compatibility means "same real-world discipline",
# not "identical string".
_ROLE_FAMILY_TOKENS = {
    "ml_ai": {"ml", "ai", "machine", "learning", "data", "scientist", "scientists", "model", "models"},
    "algorithm": {"algorithm", "algorithms", "alg"},
    "security": {"pentest", "pentester", "pentesting", "security", "cyber", "cybersecurity"},
    "fullstack": {"fullstack", "full", "stack", "backend", "frontend", "database", "devops", "web"},
}


def role_family(role_key: str) -> str:
    k = normalize_text(role_key).replace("-", "_").replace(" ", "_")
    if not k:
        return ""
    tokens = [t for t in k.split("_") if t]
    for family, keywords in _ROLE_FAMILY_TOKENS.items():
        if any(t in keywords for t in tokens):
            return family
    return k  # unrecognized role_key -> itself, so it only matches an identical unrecognized key


def is_role_compatible(student: Dict[str, Any], task: Dict[str, Any]) -> bool:
    """True only when a REAL, DB-sourced student role/path signal shares a
    role family with the task -- never guessed, never defaulted. Checks
    both real fields match.php already sends (never hardcoded here):
    selected_path_role_key (user_selected_path -> learning_paths.role_key,
    always present once a path is chosen) and selected_role_key (the
    student's own declared top career interest, when available). Either
    one matching is enough -- learning-path enrollment is the primary
    eligibility condition, per spec, but a student's explicit declared role
    counts too when the path signal is missing or the interest role is the
    only real signal available.
    """
    task_family = role_family(task.get("role_key", ""))
    if not task_family:
        return False

    path_family = role_family(student.get("selected_path_role_key", ""))
    if path_family and path_family == task_family:
        return True

    role_family_ = role_family(student.get("selected_role_key", ""))
    if role_family_ and role_family_ == task_family:
        return True

    return False


def role_match_score(student: Dict[str, Any], task: Dict[str, Any]) -> float:
    task_role = normalize_text(task.get("role_key", ""))
    sr = normalize_text(student.get("selected_role_key", ""))
    pr = normalize_text(student.get("selected_path_role_key", ""))

    score = 0.0
    if sr == task_role:
        score += 0.65
    if pr == task_role:
        score += 0.25

    return min(score, 1.0)


def skill_overlap_score(student: Dict[str, Any], task: Dict[str, Any]) -> float:
    student_skills = {canonical_skill(s) for s in tokenize_skills(student.get("skills_text", ""))}
    task_skills = {canonical_skill(s) for s in normalize_task_skills(task)}

    if not student_skills or not task_skills:
        return 0.0

    inter = len(student_skills & task_skills)
    union = len(task_skills)
    return inter / max(union, 1)


def performance_score(student: Dict[str, Any]) -> float:
    role_score = float(student.get("role_score", 0) or 0)
    return max(0.0, min(role_score / 100.0, 1.0))


def coin_score(student: Dict[str, Any]) -> float:
    coins = int(student.get("coins", 0) or 0)
    return max(0.0, min(coins / 50000.0, 1.0))


def success_history_score(student: Dict[str, Any]) -> float:
    # جاهزة للمستقبل
    history = float(student.get("success_history", 0) or 0)
    return max(0.0, min(history, 1.0))


def final_student_task_score(student: Dict[str, Any], task: Dict[str, Any]) -> float:
    r = role_match_score(student, task)
    s = skill_overlap_score(student, task)
    p = performance_score(student)
    c = coin_score(student)
    h = success_history_score(student)

    score = (
        0.40 * r +
        0.30 * s +
        0.20 * p +
        0.05 * c +
        0.05 * h
    )
    return round(score, 4)


def assign_students_to_tasks(students: List[Dict[str, Any]], tasks: List[Dict[str, Any]]) -> Dict[str, Any]:
    assignments = []
    used_students = set()

    for task in tasks:
        ranked = []

        for student in students:
            sid = int(student.get("id", 0) or 0)
            if sid <= 0:
                continue
            if sid in used_students:
                continue
            # Hard eligibility gate (root-cause fix): never rank, let alone
            # assign, a student whose real selected role/path family doesn't
            # match this task's role family -- no matter how well they'd
            # otherwise score on skills/performance/coins. Scoring below is
            # unchanged and only runs AFTER this filter, so it still ranks
            # exactly as before among role-compatible candidates.
            if not is_role_compatible(student, task):
                continue

            score = final_student_task_score(student, task)
            ranked.append({
                "student_id": sid,
                "full_name": student.get("full_name", ""),
                "score": score,
                "role_match_score": round(role_match_score(student, task), 4),
                "skill_overlap_score": round(skill_overlap_score(student, task), 4),
                "performance_score": round(performance_score(student), 4),
                "coin_score": round(coin_score(student), 4),
                "success_history_score": round(success_history_score(student), 4),
            })

        ranked.sort(key=lambda x: x["score"], reverse=True)
        best = ranked[0] if ranked else None

        assignments.append({
            "task_id": int(task.get("id", 0) or 0),
            "task_code": task.get("task_code"),
            "role_key": task.get("role_key"),
            "top_candidates": ranked[:5],
            "assigned_student_id": best["student_id"] if best else None,
            "assigned_score": best["score"] if best else 0.0
        })

        if best:
            used_students.add(best["student_id"])

    return {
        "ok": True,
        "assignments": assignments
    }