"""Request -> problem model, and metrics for any slot->student result.

Only the fields match.php already sends are used. Slot codes are '<RAW_ROLE_KEY>_SLOT_<n>' (match.php line
'$roleKey . "_SLOT_" . $slot'); the RAW prefix is the role identity, exactly as match.php groups results
back with /^(.*)_SLOT_[12]$/. Nothing here reads task ownership -- the request does not carry it (D6).
"""
from __future__ import annotations

import hashlib
import json
import re
from dataclasses import dataclass, field
from typing import Any, Dict, List, Optional

_SLOT_RE = re.compile(r"^(.*)_SLOT_(\d+)$")


def slot_role(code: str) -> str:
    m = _SLOT_RE.match(code or "")
    return m.group(1) if m else (code or "")


@dataclass
class Problem:
    students: List[Dict[str, Any]]            # pool, id > 0, de-duplicated, sorted by id (canonical)
    slots: List[Dict[str, Any]]               # request order (slot order is part of the problem)
    roles: List[str] = field(default_factory=list)          # raw role keys, first-appearance order
    first_slot: Dict[str, int] = field(default_factory=dict)  # role -> index of its first slot


def build_problem(students: List[Dict[str, Any]], tasks: List[Dict[str, Any]]) -> Problem:
    seen, pool = set(), []
    for s in students:
        sid = int(s.get("id", 0) or 0)
        if sid > 0 and sid not in seen:
            seen.add(sid)
            pool.append(s)
    pool.sort(key=lambda s: int(s.get("id", 0) or 0))
    p = Problem(students=pool, slots=list(tasks))
    for k, sl in enumerate(p.slots):
        rk = slot_role(str(sl.get("task_code", "")))
        if rk not in p.first_slot:
            p.first_slot[rk] = k
            p.roles.append(rk)
    return p


def greedy_slot_map(problem: Problem, greedy_result: Dict[str, Any]) -> Dict[str, Optional[int]]:
    """slot code -> assigned student id (None if unfilled), from the greedy's response."""
    out: Dict[str, Optional[int]] = {str(sl.get("task_code", "")): None for sl in problem.slots}
    for row in (greedy_result or {}).get("assignments", []) or []:
        code = str(row.get("task_code", ""))
        sid = row.get("assigned_student_id")
        if code in out:
            out[code] = int(sid) if sid not in (None, 0, "0", "") else None
    return out


def metrics(problem: Problem, slot_map: Dict[str, Optional[int]], score_of) -> Dict[str, Any]:
    """roles_covered / filled_slots / team_complete (all slots filled == match.php 'ACTIVE') / total_score."""
    covered = set()
    filled, total = 0, 0.0
    by_id = {int(s["id"]): s for s in problem.students}
    for sl in problem.slots:
        sid = slot_map.get(str(sl.get("task_code", "")))
        if sid:
            filled += 1
            covered.add(slot_role(str(sl.get("task_code", ""))))
            if sid in by_id:
                total += score_of(by_id[sid], sl)
    return {
        "roles_covered": len(covered),
        "filled_slots": filled,
        "team_complete": bool(problem.slots) and filled == len(problem.slots),
        "total_score": round(total, 4),
    }


def payload_sha256(students: List[Dict[str, Any]], tasks: List[Dict[str, Any]]) -> str:
    """Identifies a request for replay without storing it: canonical JSON with full_name removed."""
    clean = [{k: v for k, v in s.items() if k != "full_name"} for s in students]
    blob = json.dumps({"students": clean, "tasks": tasks}, sort_keys=True, ensure_ascii=False, default=str)
    return hashlib.sha256(blob.encode("utf-8")).hexdigest()
