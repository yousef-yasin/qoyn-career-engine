"""Independent verification of a slot->student result (README section 3). Never trusts the solver."""
from __future__ import annotations

from collections import defaultdict
from typing import Any, Dict, List, Optional

from services import matching_engine as ME

from .model import Problem, slot_role


def violations(problem: Problem, slot_map: Dict[str, Optional[int]]) -> List[str]:
    """H1-H4. Messages carry slot codes only (no student ids/names)."""
    out: List[str] = []
    pool = {int(s["id"]): s for s in problem.students}
    used = defaultdict(int)
    codes = [str(sl.get("task_code", "")) for sl in problem.slots]
    if set(slot_map) - set(codes):
        out.append("result contains unknown slot codes")
    for sl, code in zip(problem.slots, codes):
        sid = slot_map.get(code)
        if not sid:
            continue
        used[sid] += 1
        if sid not in pool:
            out.append(f"H1 {code}: student not in request pool")
        elif not ME.is_role_compatible(pool[sid], sl):
            out.append(f"H2 {code}: role-family gate failed")
    if any(v > 1 for v in used.values()):
        out.append("H3 a student holds more than one slot")
    seen_empty = set()
    for code in codes:                                  # H4: no filled slot after an empty one of the same role
        rk = slot_role(code)
        if not slot_map.get(code):
            seen_empty.add(rk)
        elif rk in seen_empty:
            out.append(f"H4 {code}: filled while an earlier slot of the role is empty")
    return out


def bounds(problem: Problem) -> Dict[str, int]:
    """Independent optima by maximum bipartite matching: max roles coverable, max slots fillable."""
    import numpy as np
    from scipy.sparse import csr_matrix
    from scipy.sparse.csgraph import maximum_bipartite_matching

    S, slots = problem.students, problem.slots
    if not S or not slots:
        return {"max_roles": 0, "max_slots": 0}

    def mm(cols_slots):
        rows, cols = [], []
        for i, st in enumerate(S):
            for j, k in enumerate(cols_slots):
                if ME.is_role_compatible(st, slots[k]):
                    rows.append(i)
                    cols.append(j)
        if not rows:
            return 0
        g = csr_matrix((np.ones(len(rows), dtype=np.int8), (rows, cols)), shape=(len(S), len(cols_slots)))
        match = maximum_bipartite_matching(g, perm_type="column")
        return int((match >= 0).sum())

    firsts = [problem.first_slot[rk] for rk in problem.roles]
    return {"max_roles": mm(firsts), "max_slots": mm(list(range(len(slots))))}


def check(problem: Problem, qoe_metrics: Dict[str, Any], greedy_metrics: Dict[str, Any],
          slot_map: Dict[str, Optional[int]]) -> Dict[str, Any]:
    v = violations(problem, slot_map)
    b = bounds(problem)
    if qoe_metrics["roles_covered"] != b["max_roles"]:
        v.append("G2 roles covered below the independent maximum")
    if qoe_metrics["filled_slots"] != b["max_slots"]:
        v.append("G3 filled slots below the independent maximum")
    if (qoe_metrics["roles_covered"] < greedy_metrics["roles_covered"]
            or qoe_metrics["filled_slots"] < greedy_metrics["filled_slots"]):
        v.append("G4 worse than greedy on roles or slots")
    return {"verified": not v, "violations": v, "bounds": b}
