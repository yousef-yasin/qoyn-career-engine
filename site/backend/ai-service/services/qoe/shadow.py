"""Shadow entry point used by app.py's /phase3/match route.

schedule() is called with the greedy result AFTER it has been computed. In 'greedy' mode (default) it does
nothing. In 'shadow' mode it deep-copies the request and the greedy result and adds a FastAPI background
task, which Starlette runs after the response has been sent. Nothing here can change, delay or fail the
response: every exception is caught and logged.
"""
from __future__ import annotations

import copy
import logging
import time
from datetime import datetime, timezone
from typing import Any, Dict, List

from . import VERSION, audit, config, model

_log = logging.getLogger("qoyn.qoe")


def schedule(background_tasks, students: List[Dict[str, Any]], tasks: List[Dict[str, Any]],
             greedy_result: Dict[str, Any]) -> None:
    try:
        if config.engine_mode() != config.SHADOW:
            return
        background_tasks.add_task(run_shadow, copy.deepcopy(students), copy.deepcopy(tasks),
                                  copy.deepcopy(greedy_result))
    except Exception as exc:  # never let shadow scheduling affect the request
        _log.warning("QOE shadow scheduling failed: %s", type(exc).__name__)


def run_shadow(students: List[Dict[str, Any]], tasks: List[Dict[str, Any]], greedy_result: Dict[str, Any],
               log_path=None) -> Dict[str, Any]:
    """Solve, verify and log one request. Returns the record written (for tests). Never raises."""
    rec: Dict[str, Any] = {
        "ts": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "engine": VERSION,
        "mode": config.SHADOW,
    }
    try:
        from services import matching_engine as ME
        from . import solver, verify

        rec["payload_sha256"] = model.payload_sha256(students, tasks)
        problem = model.build_problem(students, tasks)
        rec.update(n_students=len(problem.students), n_slots=len(problem.slots), n_roles=len(problem.roles))

        gmap = model.greedy_slot_map(problem, greedy_result)
        t0 = time.perf_counter()
        try:
            qmap = solver.solve(problem, gmap)
        except solver.Skip as skip:
            qmap = None
            rec.update(status="skipped", reason=skip.reason)
        if qmap is not None:
            t1 = time.perf_counter()
            gm = model.metrics(problem, gmap, ME.final_student_task_score)
            qm = model.metrics(problem, qmap, ME.final_student_task_score)
            chk = verify.check(problem, qm, gm, qmap)
            t2 = time.perf_counter()

            diffs = [{"slot": code, "greedy_student_id": gmap.get(code), "qoe_student_id": qmap.get(code)}
                     for code in qmap if gmap.get(code) != qmap.get(code)]
            rec.update(status="ok", greedy=gm, qoe=qm, bounds=chk["bounds"], verified=chk["verified"],
                       violations=chk["violations"], identical=not diffs, differences=diffs,
                       timing_ms={"solve": round((t1 - t0) * 1000, 2), "verify": round((t2 - t1) * 1000, 2)})
    except Exception as exc:
        rec.update(status="error", error_type=type(exc).__name__)
    try:
        audit.write(rec, log_path)
    except Exception as exc:
        _log.warning("QOE shadow log write failed: %s", type(exc).__name__)
    return rec
