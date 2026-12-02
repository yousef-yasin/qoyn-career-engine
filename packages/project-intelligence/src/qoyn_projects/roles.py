"""Student role keys (ported from the original lib/phase3_role_keys.php).

QOYN has exactly four matchable student career paths; agents may describe a more specific
responsibility in a task, but a task's role_key always lands on one of these.
"""
from __future__ import annotations

import re

VALID_ROLE_KEYS = ("fullstack", "ml_engineer", "algorithm_engineer", "pentester")

ROLE_NAMES = {
    "fullstack": "Fullstack Developer",
    "ml_engineer": "Machine Learning Engineer",
    "algorithm_engineer": "Algorithm Engineer",
    "pentester": "Penetration Tester",
}

_MAP = {
    "backend_developer": "fullstack", "frontend_developer": "fullstack", "full_stack_developer": "fullstack",
    "fullstack_developer": "fullstack", "web_developer": "fullstack", "software_engineer": "fullstack",
    "data_scientist": "ml_engineer", "data_analyst": "ml_engineer", "machine_learning": "ml_engineer",
    "machine_learning_engineer": "ml_engineer", "ml_engineer": "ml_engineer",
    "machine_learning_specialist": "ml_engineer", "ai_engineer": "ml_engineer",
    "algorithmic_analyst": "algorithm_engineer", "algorithm_engineer": "algorithm_engineer",
    "algorithm_specialist": "algorithm_engineer",
    "security_specialist": "pentester", "security_engineer": "pentester", "penetration_tester": "pentester",
    "pentester": "pentester", "security_tester": "pentester", "cybersecurity_engineer": "pentester",
}


def normalize_role_key(rk: str) -> str:
    """Original mapping; an unknown key is returned normalised (callers decide whether it is valid)."""
    k = re.sub(r"[^a-z0-9_]+", "_", (rk or "").strip().lower())
    return _MAP.get(k, k)


def is_valid_role_key(rk: str) -> bool:
    return rk in VALID_ROLE_KEYS
