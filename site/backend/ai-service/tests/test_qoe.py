"""Stage 1 QOE tests -- synthetic fixtures only (no real student data).

    cd utbn-backend/ai-service
    python -m unittest discover -s tests -p "test_qoe.py" -v

Covers: exhaustive brute-force optimality of the lexicographic objective, the independent verifier,
request-order invariance, edge cases, the D9 log content/rotation, the switch (greedy default, 'qoe'
refused), and that /phase3/match returns a byte-identical response in greedy and shadow mode -- also when
QOE fails.
"""
from __future__ import annotations

import itertools
import json
import os
import random
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

AI_DIR = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AI_DIR))

from services import matching_engine as ME                      # noqa: E402
from services.qoe import audit, config, model, shadow, solver, verify  # noqa: E402

ROLE_KEYS = ["ml_engineer", "algorithm_engineer", "pentester", "fullstack_developer",
             "backend_developer", "database_specialist", "game_designer"]
SKILLS = ["python", "sql", "react", "pytorch", "docker", "linux", "c++"]


def make_students(rng, n, start_id=1):
    out = []
    ids = rng.sample(range(start_id, start_id + 4 * n), n)
    for sid in ids:
        out.append({
            "id": sid,
            "full_name": f"SECRET NAME {sid}",
            "coins": rng.randint(20001, 60000),
            "selected_role_key": rng.choice(ROLE_KEYS + ["", ""]),
            "role_score": rng.choice([0, 25, 50, 75, 100]),
            "selected_path_role_key": rng.choice(ROLE_KEYS + [""]),
            "skills_text": ", ".join(rng.sample(SKILLS, rng.randint(0, 4))) + ", private cv words",
        })
    return out


def make_slots(rng, n_roles):
    slots = []
    for rk in rng.sample(ROLE_KEYS, n_roles):
        raw = rk.upper() if rng.random() < 0.3 else rk          # raw prefix may differ in case (match.php)
        skills = rng.sample(SKILLS, rng.randint(1, 3))           # match.php: one aggregated list per role
        for j in range(1, rng.choice([1, 2]) + 1):
            slots.append({"id": 0, "task_code": f"{raw}_SLOT_{j}", "role_key": rk, "role_name": rk,
                          "skills": list(skills)})
    return slots


def level_vector(problem, slot_map, greedy_map):
    """(roles, slots, agree, score_int, tie) -- the README's L1..L5 for any result."""
    n = len(problem.students)
    rank = {int(s["id"]): i for i, s in enumerate(problem.students)}
    by_id = {int(s["id"]): s for s in problem.students}
    gpairs = {(sid, model.slot_role(c)) for c, sid in greedy_map.items() if sid}
    roles, filled, agree, sc, tie = set(), 0, 0, 0, 0
    for sl in problem.slots:
        code = sl["task_code"]
        sid = slot_map.get(code)
        if not sid:
            continue
        rk = model.slot_role(code)
        roles.add(rk)
        filled += 1
        agree += (sid, rk) in gpairs
        sc += int(round(ME.final_student_task_score(by_id[sid], sl) * solver.SCALE))
        tie += n - rank[sid]
    return (len(roles), filled, agree, sc, tie)


def brute_best(problem, greedy_map):
    codes = [s["task_code"] for s in problem.slots]
    opts = []
    for sl in problem.slots:
        opts.append([None] + [int(s["id"]) for s in problem.students if ME.is_role_compatible(s, sl)])
    best = None
    for combo in itertools.product(*opts):
        ids = [x for x in combo if x]
        if len(ids) != len(set(ids)):
            continue
        m = dict(zip(codes, combo))
        if verify.violations(problem, m):          # H4 etc.
            continue
        v = level_vector(problem, m, greedy_map)
        if best is None or v > best:
            best = v
    return best


def greedy_map_for(problem, students, slots):
    return model.greedy_slot_map(problem, ME.assign_students_to_tasks(students, slots))


class TestSolverOptimality(unittest.TestCase):
    def test_exhaustive_bruteforce_matches_lexicographic_optimum(self):
        rng = random.Random(20261205)
        checked = 0
        for _ in range(400):
            students = make_students(rng, rng.randint(1, 5))
            slots = make_slots(rng, rng.randint(1, 3))
            if len(slots) > 5:
                continue
            p = model.build_problem(students, slots)
            g = greedy_map_for(p, students, slots)
            q = solver.solve(p, g)
            self.assertEqual(verify.violations(p, q), [])
            self.assertEqual(level_vector(p, q, g), brute_best(p, g))
            qm = model.metrics(p, q, ME.final_student_task_score)
            gm = model.metrics(p, g, ME.final_student_task_score)
            chk = verify.check(p, qm, gm, q)
            self.assertTrue(chk["verified"], chk["violations"])
            checked += 1
        self.assertGreater(checked, 300)

    def test_request_order_invariance(self):
        rng = random.Random(7)
        for _ in range(100):
            students = make_students(rng, rng.randint(2, 9))
            slots = make_slots(rng, rng.randint(1, 4))
            p = model.build_problem(students, slots)
            g = greedy_map_for(p, students, slots)
            ref = solver.solve(p, g)
            shuffled = students[:]
            rng.shuffle(shuffled)
            p2 = model.build_problem(shuffled, slots)
            self.assertEqual(solver.solve(p2, g), ref)

    def test_greedy_blocking_case_qoe_completes_team(self):
        # Student 1 fits both roles and scores best for ML, so the greedy gives ML to 1 and leaves fullstack
        # empty; student 2 fits ML only. QOE: 2 -> ML, 1 -> fullstack (all roles, all slots).
        s1 = {"id": 1, "selected_path_role_key": "ml_engineer", "selected_role_key": "fullstack_developer",
              "coins": 50000, "role_score": 100, "skills_text": "python"}
        s2 = {"id": 2, "selected_path_role_key": "ml_engineer", "selected_role_key": "", "coins": 21000,
              "role_score": 0, "skills_text": ""}
        slots = [{"task_code": "ml_engineer_SLOT_1", "role_key": "ml_engineer", "skills": ["python"]},
                 {"task_code": "fullstack_developer_SLOT_1", "role_key": "fullstack_developer", "skills": ["react"]}]
        p = model.build_problem([s1, s2], slots)
        g = greedy_map_for(p, [s1, s2], slots)
        self.assertEqual(g, {"ml_engineer_SLOT_1": 1, "fullstack_developer_SLOT_1": None})
        q = solver.solve(p, g)
        self.assertEqual(q, {"ml_engineer_SLOT_1": 2, "fullstack_developer_SLOT_1": 1})
        qm = model.metrics(p, q, ME.final_student_task_score)
        self.assertTrue(qm["team_complete"])

    def test_stability_no_change_without_gain(self):
        rng = random.Random(11)
        for _ in range(150):
            students = make_students(rng, rng.randint(1, 8))
            slots = make_slots(rng, rng.randint(1, 3))
            p = model.build_problem(students, slots)
            g = greedy_map_for(p, students, slots)
            q = solver.solve(p, g)
            gm = model.metrics(p, g, ME.final_student_task_score)
            qm = model.metrics(p, q, ME.final_student_task_score)
            if (qm["roles_covered"], qm["filled_slots"]) == (gm["roles_covered"], gm["filled_slots"]):
                gp = {(sid, model.slot_role(c)) for c, sid in g.items() if sid}
                qp = {(sid, model.slot_role(c)) for c, sid in q.items() if sid}
                self.assertEqual(gp, qp)


class TestEdgeCases(unittest.TestCase):
    def test_empty_and_degenerate_inputs(self):
        slot = {"task_code": "ml_engineer_SLOT_1", "role_key": "ml_engineer", "skills": []}
        cases = [
            ([], [slot]),
            ([{"id": 1, "selected_path_role_key": "ml_engineer"}], []),
            ([{"id": 0, "selected_path_role_key": "ml_engineer"}, {"id": -3, "selected_path_role_key": "ml_engineer"}], [slot]),
            ([{"id": 5, "selected_path_role_key": "pentester"}], [slot]),                    # nobody compatible
            ([{"id": 5, "selected_path_role_key": "ml_engineer"}, {"id": 5, "selected_path_role_key": "ml_engineer"}], [slot]),
            ([{"id": 9, "selected_path_role_key": "unknown_role"}],
             [{"task_code": "unknown_role_SLOT_1", "role_key": "unknown_role", "skills": []}]),
        ]
        for students, slots in cases:
            rec = shadow.run_shadow(students, slots, ME.assign_students_to_tasks(students, slots),
                                    log_path=Path(tempfile.mkdtemp()) / "x.jsonl")
            self.assertEqual(rec["status"], "ok", rec)
            self.assertTrue(rec["verified"], rec)

    def test_weight_overflow_is_skipped_not_approximated(self):
        students = [{"id": 1, "selected_path_role_key": "ml_engineer"}]
        slots = [{"task_code": "ml_engineer_SLOT_1", "role_key": "ml_engineer", "skills": []}]
        with mock.patch.object(solver, "FLOAT_EXACT", 10):
            rec = shadow.run_shadow(students, slots, ME.assign_students_to_tasks(students, slots),
                                    log_path=Path(tempfile.mkdtemp()) / "x.jsonl")
        self.assertEqual((rec["status"], rec["reason"]), ("skipped", "weight_overflow"))
        self.assertNotIn("qoe", rec)


    def test_non_identical_role_slots_are_skipped(self):
        students = [{"id": 1, "selected_path_role_key": "ml_engineer"}]
        slots = [{"task_code": "ml_engineer_SLOT_1", "role_key": "ml_engineer", "skills": ["python"]},
                 {"task_code": "ml_engineer_SLOT_2", "role_key": "ml_engineer", "skills": ["sql"]}]
        rec = shadow.run_shadow(students, slots, ME.assign_students_to_tasks(students, slots),
                                log_path=Path(tempfile.mkdtemp()) / "x.jsonl")
        self.assertEqual((rec["status"], rec["reason"]), ("skipped", "non_identical_role_slots"))


class TestShadowLog(unittest.TestCase):
    def test_record_has_no_personal_data(self):
        rng = random.Random(3)
        students = make_students(rng, 8)
        slots = make_slots(rng, 3)
        path = Path(tempfile.mkdtemp()) / "shadow.jsonl"
        shadow.run_shadow(students, slots, ME.assign_students_to_tasks(students, slots), log_path=path)
        line = path.read_text(encoding="utf-8").strip()
        rec = json.loads(line)
        for forbidden in ("SECRET NAME", "private cv words", "full_name", "skills_text", "python", "role_score"):
            self.assertNotIn(forbidden, line)
        self.assertTrue(set(rec) <= audit.ALLOWED_KEYS)
        ids_logged = {d["greedy_student_id"] for d in rec["differences"]} | {d["qoe_student_id"] for d in rec["differences"]}
        if rec["identical"]:
            self.assertEqual(ids_logged, set())

    def test_qoe_failure_is_logged_never_raised(self):
        path = Path(tempfile.mkdtemp()) / "shadow.jsonl"
        with mock.patch.object(solver, "solve", side_effect=RuntimeError("boom with secret detail")):
            rec = shadow.run_shadow([{"id": 1}], [{"task_code": "a_SLOT_1", "role_key": "a"}], {"assignments": []},
                                    log_path=path)
        self.assertEqual(rec["status"], "error")
        self.assertEqual(rec["error_type"], "RuntimeError")
        self.assertNotIn("secret detail", path.read_text(encoding="utf-8"))

    def test_rotation_10mb_x5_settings_and_behaviour(self):
        self.assertEqual(config.LOG_MAX_BYTES, 10 * 1024 * 1024)
        self.assertEqual(config.LOG_BACKUP_COUNT, 5)
        d = Path(tempfile.mkdtemp())
        path = d / "rot.jsonl"
        with mock.patch.object(config, "LOG_MAX_BYTES", 400):
            for _ in range(60):
                audit.write({"status": "ok", "engine": "x" * 100}, path)
        names = sorted(p.name for p in d.iterdir())
        self.assertEqual(names, ["rot.jsonl"] + [f"rot.jsonl.{i}" for i in range(1, 6)])

    def test_string_log_path_is_accepted(self):
        path = Path(tempfile.mkdtemp()) / "str.jsonl"
        shadow.run_shadow([], [], {"assignments": []}, log_path=str(path))
        self.assertEqual(json.loads(path.read_text(encoding="utf-8"))["status"], "ok")

    def test_default_log_path_is_ai_service_logs(self):
        with mock.patch.dict(os.environ, {}, clear=False):
            os.environ.pop(config.ENV_LOG, None)
            self.assertEqual(config.shadow_log_path(), AI_DIR / "logs" / "qoe_shadow.jsonl")


class TestSwitch(unittest.TestCase):
    def mode(self, value):
        env = dict(os.environ)
        env.pop(config.ENV_ENGINE, None)
        if value is not None:
            env[config.ENV_ENGINE] = value
        with mock.patch.dict(os.environ, env, clear=True):
            return config.engine_mode()

    def test_default_is_greedy_and_qoe_cannot_be_activated(self):
        self.assertEqual(self.mode(None), "greedy")
        self.assertEqual(self.mode(""), "greedy")
        self.assertEqual(self.mode("greedy"), "greedy")
        self.assertEqual(self.mode("qoe"), "greedy")
        self.assertEqual(self.mode("QOE"), "greedy")
        self.assertEqual(self.mode("anything"), "greedy")
        self.assertEqual(self.mode(" Shadow "), "shadow")

    def test_greedy_mode_schedules_nothing(self):
        bg = mock.Mock()
        with mock.patch.dict(os.environ, {config.ENV_ENGINE: "greedy"}):
            shadow.schedule(bg, [], [], {"ok": True, "assignments": []})
        bg.add_task.assert_not_called()

    def test_schedule_failure_is_swallowed(self):
        bg = mock.Mock()
        bg.add_task.side_effect = RuntimeError("x")
        with mock.patch.dict(os.environ, {config.ENV_ENGINE: "shadow"}):
            shadow.schedule(bg, [], [], {"ok": True, "assignments": []})   # must not raise


class TestRouteResponseUnchanged(unittest.TestCase):
    """Real app, real route. Skipped (with the reason) only if app.py cannot be imported in this environment."""

    @classmethod
    def setUpClass(cls):
        try:
            from fastapi.testclient import TestClient
            import app as app_module
        except Exception as exc:  # pragma: no cover
            raise unittest.SkipTest(f"app.py not importable here: {type(exc).__name__}: {exc}")
        cls.app_module = app_module
        cls.client = TestClient(app_module.app)
        import base64
        token = getattr(app_module, "INTERNAL_API_TOKEN", "")      # loaded by app.py from .env; never printed
        if not token:
            raise unittest.SkipTest("INTERNAL_API_TOKEN not configured; the route fails closed (503)")
        cls.headers = {"Authorization": "Basic " + base64.b64encode(f"test:{token}".encode()).decode()}

    def post(self, body):
        return self.client.post("/phase3/match", json=body, headers=self.headers)

    def test_identical_response_in_greedy_and_shadow_and_on_qoe_failure(self):
        rng = random.Random(99)
        tmp = Path(tempfile.mkdtemp())
        for n in range(25):
            body = {"students": make_students(rng, rng.randint(0, 10)), "tasks": make_slots(rng, rng.randint(1, 4))}
            expected = json.dumps(ME.assign_students_to_tasks(body["students"], body["tasks"]))
            log = tmp / f"s{n}.jsonl"
            env = {config.ENV_LOG: str(log)}

            with mock.patch.dict(os.environ, {**env, config.ENV_ENGINE: "greedy"}):
                r_g = self.post(body)
            self.assertFalse(log.exists(), "greedy mode must not run QOE")
            with mock.patch.dict(os.environ, {**env, config.ENV_ENGINE: "shadow"}):
                r_s = self.post(body)
            with mock.patch.dict(os.environ, {**env, config.ENV_ENGINE: "shadow"}), \
                    mock.patch.object(solver, "solve", side_effect=RuntimeError("fail")):
                r_f = self.post(body)

            self.assertEqual(r_g.status_code, 200, r_g.text)
            self.assertEqual(r_g.content, r_s.content)
            self.assertEqual(r_g.content, r_f.content)
            self.assertEqual(json.dumps(r_g.json()), expected)
            lines = [json.loads(x) for x in log.read_text(encoding="utf-8").splitlines()]
            self.assertEqual([x["status"] for x in lines], ["ok", "error"])
            self.assertTrue(lines[0]["verified"], lines[0])


if __name__ == "__main__":
    unittest.main()
