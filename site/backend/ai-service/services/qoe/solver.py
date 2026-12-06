"""Exact lexicographic slot assignment (README section 2).

L1 roles covered > L2 filled slots > L3 agreement with the greedy's (student, role) pairs >
L4 original business score > L5 lower student id. Hard rules H1-H4 by construction:
only pool students (H1), only pairs passing matching_engine.is_role_compatible (H2), assignment
=> one per slot and one per student (H3), and a role's earlier slot is always filled first (H4: slots of
a role are identical, the solver can only gain by using the first one; the result is also re-packed in slot
order).
"""
from __future__ import annotations

from collections import defaultdict
from typing import Any, Dict, Optional

from services import matching_engine as ME   # original business rules, imported -- never copied

from .model import Problem, slot_role

SCALE = 10_000          # final_student_task_score is rounded to 4 decimals -> exact integer
FLOAT_EXACT = 2 ** 53


class Skip(Exception):
    """QOE cannot give an exact, guaranteed answer for this request; the caller logs 'skipped' with the reason
    (never approximates)."""

    def __init__(self, reason: str):
        super().__init__(reason)
        self.reason = reason


def _check_identical_role_slots(problem: Problem) -> None:
    """match.php gives every slot of a role the same role_key and aggregated skills; the exactness argument
    (README section 3) relies on it. Anything else is skipped."""
    sig = {}
    for sl in problem.slots:
        rk = slot_role(str(sl.get("task_code", "")))
        key = (str(sl.get("role_key", "")), tuple(sorted(map(str, sl.get("skills") or []))) if isinstance(
            sl.get("skills"), list) else str(sl.get("skills")))
        if sig.setdefault(rk, key) != key:
            raise Skip("non_identical_role_slots")


def solve(problem: Problem, greedy_map: Optional[Dict[str, Optional[int]]] = None) -> Dict[str, Optional[int]]:
    import numpy as np
    from scipy.optimize import linear_sum_assignment

    S, slots = problem.students, problem.slots
    codes = [str(sl.get("task_code", "")) for sl in slots]
    empty = {c: None for c in codes}
    if not S or not slots:
        return empty
    _check_identical_role_slots(problem)

    greedy_pairs = set()
    for code, sid in (greedy_map or {}).items():
        if sid:
            greedy_pairs.add((int(sid), slot_role(code)))

    n, m = len(S), len(slots)
    pairs = []          # (i, k, first, agree, score_int, tie)
    for i, st in enumerate(S):                      # S is id-sorted -> i is the id rank
        sid = int(st["id"])
        for k, sl in enumerate(slots):
            if not ME.is_role_compatible(st, sl):
                continue
            rk = slot_role(codes[k])
            first = 1 if problem.first_slot.get(rk) == k else 0
            agree = 1 if (sid, rk) in greedy_pairs else 0
            sc = int(round(ME.final_student_task_score(st, sl) * SCALE))
            if not 0 <= sc <= SCALE:
                raise Skip("score_outside_0_1")
            pairs.append((i, k, first, agree, sc, n - i))   # tie: lower id -> larger value
    if not pairs:
        return empty

    # Level bases: each strictly exceeds the largest possible total of all lower levels (<= m pairs chosen).
    B5 = 1
    B4 = B5 * (m * n + 1)
    B3 = B4 * (m * SCALE + 1)
    B2 = B3 * (m + 1)
    B1 = B2 * (m + 1)
    W = np.zeros((n, m))
    allowed = np.zeros((n, m), dtype=bool)
    for i, k, first, agree, sc, tie in pairs:
        w = B1 * first + B2 * 1 + B3 * agree + B4 * sc + B5 * tie
        if w >= FLOAT_EXACT:
            raise Skip("weight_overflow")
        W[i, k] = w
        allowed[i, k] = True
    rows, cols = linear_sum_assignment(W, maximize=True)

    # Re-pack per role in slot order: the higher-scoring member takes the earlier slot (greedy convention),
    # ties -> lower id. Keeps H4 explicit.
    chosen = defaultdict(list)
    for i, k in zip(rows, cols):
        if allowed[i, k]:
            st = S[i]
            chosen[slot_role(codes[k])].append((-ME.final_student_task_score(st, slots[k]), int(st["id"])))
    out = dict(empty)
    role_slots = defaultdict(list)
    for k, c in enumerate(codes):
        role_slots[slot_role(c)].append(c)
    for rk, picks in chosen.items():
        for code, (_neg, sid) in zip(role_slots[rk], sorted(picks)):
            out[code] = sid
    return out
