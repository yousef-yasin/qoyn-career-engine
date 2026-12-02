"""Deterministic skill/role name similarity -- faithful port of the original utbn-backend/lib/skill_fit.php
(qoyne_normalize_role_text, qoyne_role_token_set, qoyne_canonical_skill_name, qoyne_skill_token_set,
qoyne_skill_bounded_in, qoyne_skill_names_similar, qoyne_roles_similar) and the student<->project fit
formula (qoyne_compute_student_project_skill_fit / qoyne_compute_student_project_match).

The original needed fuzzy NAME matching because the same real-world skill routinely ended up under two
different ids ("machine learning" from ESCO vs "Machine Learning (ML)" from an AI extraction). The new
engine has the same situation (ESCO URI vs an unmapped name), so ESCO-URI equality is tried first and
this is the fallback. No AI call; byte-for-byte parity with the PHP is checked in tests (php CLI).
"""
from __future__ import annotations

import re
from decimal import ROUND_HALF_UP, Decimal
from typing import Dict, Iterable, List, Optional, Sequence

_ROLE_STOP = {"and", "or", "the", "a", "an", "of", "to", "for", "in", "on", "with"}
_SKILL_STOP = _ROLE_STOP | {"using", "use", "basic", "advanced", "intro", "introduction", "skill", "skills",
                            "knowledge", "competence", "competencies"}
_ALIASES = {
    "ml": "machine learning", "ai": "artificial intelligence", "js": "javascript",
    "ts": "typescript", "py": "python", "cv": "computer vision",
    "nlp": "natural language processing", "dl": "deep learning", "nn": "neural networks",
    "neural network": "neural networks", "sql db": "sql", "mysql database": "mysql",
    "rest api": "api", "restful api": "api",
}
_NON_ROLE = re.compile(r"[^\w+#.\s,]|_", re.UNICODE)        # PHP: [^\p{L}\p{N}+#.\s,]  (\w minus "_")
_NON_SKILL = re.compile(r"[^a-z0-9+#.\s]")


def normalize_role_text(s) -> str:
    s = str(s if s is not None else "").strip().lower()
    for ch in ("،", ";", "|"):
        s = s.replace(ch, ",")
    for ch in ("/", "-", "_"):
        s = s.replace(ch, " ")
    s = _NON_ROLE.sub(" ", s)
    s = re.sub(r"\s+", " ", s)
    return s.strip()


def role_token_set(s: str) -> List[str]:
    s = normalize_role_text(s)
    if not s:
        return []
    return list(dict.fromkeys(t for t in s.split(" ") if t and t not in _ROLE_STOP))


def canonical_skill_name(s) -> str:
    s = normalize_role_text(s)
    s = _NON_SKILL.sub(" ", s)
    s = re.sub(r"\s+", " ", s).strip()
    return _ALIASES.get(s, s)


def skill_token_set(s: str) -> List[str]:
    s = canonical_skill_name(s)
    if not s:
        return []
    return list(dict.fromkeys(t for t in s.split(" ") if t and t not in _SKILL_STOP and len(t) > 1))


def bounded_in(needle: str, haystack: str) -> bool:
    if not needle or not haystack:
        return False
    return re.search(r"(?<![a-z0-9])" + re.escape(needle) + r"(?![a-z0-9])", haystack) is not None


def _jaccard_half(ta: Sequence[str], tb: Sequence[str]) -> bool:
    if not ta or not tb:
        return False
    union = len(set(ta) | set(tb))
    return union > 0 and len(set(ta) & set(tb)) / union >= 0.5


def skill_names_similar(a: str, b: str) -> bool:
    a, b = canonical_skill_name(a), canonical_skill_name(b)
    if not a or not b:
        return False
    if a == b:
        return True
    if len(a) >= 3 and len(b) >= 3 and (bounded_in(a, b) or bounded_in(b, a)):
        return True
    return _jaccard_half(skill_token_set(a), skill_token_set(b))


def roles_similar(a: str, b: str) -> bool:
    a, b = normalize_role_text(a), normalize_role_text(b)
    if not a or not b:
        return False
    if a == b:
        return True
    if bounded_in(a, b) or bounded_in(b, a):
        return True
    return _jaccard_half(role_token_set(a), role_token_set(b))


def skills_match(req_name: str, req_uri: Optional[str], student: Iterable[dict]) -> Optional[dict]:
    """First student skill matching a requirement: same ESCO concept, else the original fuzzy name rule.
    student items: {key, label, esco_uri?, verified}"""
    student = list(student)
    if req_uri:
        for s in student:
            if s.get("esco_uri") == req_uri or s.get("key") == req_uri:
                return s
    for s in student:
        if skill_names_similar(req_name, s.get("label") or "") or skill_names_similar(req_name, s.get("name") or ""):
            return s
    return None


def php_round(x: float, places: int = 2) -> float:
    """PHP's round(): half away from zero on the value's shortest decimal form (PHP pre-rounds), so
    round(63.125, 2) == 63.13 there while Python's round() gives 63.12 (binary float, half-even)."""
    q = Decimal(1).scaleb(-places)
    return float(Decimal(repr(float(x))).quantize(q, rounding=ROUND_HALF_UP))


def student_project_match(project_skills: Sequence[dict], student_skills: Sequence[dict],
                          student_role_name: Optional[str], project_role_names: Sequence[str]) -> Dict:
    """qoyne_compute_student_project_match: weighted fuzzy overlap of the project's required skills,
    fit = base * 0.85 (+10 when the student's role aligns with a project task role) -- the bonus only
    amplifies a real match, never creates one. project_skills: {name, weight, esco_uri?}."""
    total = sum(int(s.get("weight", 1) or 1) for s in project_skills)
    matching, missing = [], []
    for ps in project_skills:
        (matching if skills_match(ps["name"], ps.get("esco_uri"), student_skills) else missing).append(ps)
    base = php_round(sum(int(s.get("weight", 1) or 1) for s in matching) / total * 100) if total > 0 else 0.0
    aligned = bool(total > 0 and student_role_name and any(roles_similar(student_role_name, r) for r in project_role_names if r))
    if aligned and base > 0:
        fit = min(100.0, php_round(base * 0.85 + 10))
    else:
        fit = min(100.0, php_round(base * 0.85)) if base > 0 else 0.0
    return {"fit_percent": fit, "base_skill_fit": base, "has_project_skills_data": total > 0,
            "role_alignment_bonus_applied": aligned, "matching_skills": [s["name"] for s in matching],
            "missing_skills": [s["name"] for s in missing]}
