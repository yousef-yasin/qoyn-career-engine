"""Source-behaviour parity: the Python ports against the ORIGINAL code, executed.
- skill_fit.php primitives run through the PHP CLI (QOYN_PHP or C:/xampp/php/php.exe);
- ai-service/services/matching_engine.py imported from the original source tree.
Skipped when the original source / PHP is not on this machine (e.g. CI)."""
import importlib.util
import itertools
import json
import os
import subprocess
from pathlib import Path

import pytest

from qoyn_projects import matching as M
from qoyn_projects import skill_similarity as S

SRC = Path(os.environ.get("QOYN_LEGACY_SRC", "C:/xampp/htdocs/utbn-backend"))
PHP = Path(os.environ.get("QOYN_PHP", "C:/xampp/php/php.exe"))

NAMES = ["Machine Learning (ML)", "machine learning", "ML", "Java", "JavaScript", "js", "React", "react.js",
         "R", "Network Security", "Penetration Testing", "penetration testing tool", "REST API", "api", "SQL",
         "MySQL database", "mysql", "Python (computer programming)", "python", "py", "C++", "C#", "node.js",
         "Deep-Learning", "neural network", "Neural Networks", "data analysis", "Data Analysis skills", "",
         "تعلم الآلة", "Docker", "docker compose", "web application security", "OWASP Top 10", "Git"]
ROLES = ["Fullstack Developer", "Full-Stack Developer", "Machine Learning Engineer", "ML Engineer",
         "Penetration Tester", "Security Engineer", "Algorithm Engineer", "backend_developer", "Data Scientist", ""]


def _php(code: str) -> str:
    r = subprocess.run([str(PHP), "-r", code], capture_output=True, text=True, encoding="utf-8", timeout=60)
    assert r.returncode == 0, r.stderr
    return r.stdout


needs_php = pytest.mark.skipif(not (PHP.exists() and (SRC / "lib" / "skill_fit.php").exists()),
                               reason="original PHP source or PHP CLI not available")


@needs_php
def test_skill_fit_php_primitives_parity():
    pairs = list(itertools.product(NAMES, NAMES))
    rpairs = list(itertools.product(ROLES, ROLES))
    lib = (SRC / "lib" / "skill_fit.php").as_posix()
    code = (f"require '{lib}'; $n = json_decode(file_get_contents('php://stdin'), true); $o = [];"
            "foreach ($n['names'] as $x) { $o['canon'][] = qoyne_canonical_skill_name($x); $o['tok'][] = qoyne_skill_token_set($x);"
            " $o['norm'][] = qoyne_normalize_role_text($x); }"
            "foreach ($n['pairs'] as $p) { $o['sim'][] = qoyne_skill_names_similar($p[0], $p[1]); }"
            "foreach ($n['rpairs'] as $p) { $o['rsim'][] = qoyne_roles_similar($p[0], $p[1]); }"
            "echo json_encode($o, JSON_UNESCAPED_UNICODE);")
    r = subprocess.run([str(PHP), "-r", code], input=json.dumps({"names": NAMES, "pairs": pairs, "rpairs": rpairs}),
                       capture_output=True, text=True, encoding="utf-8", timeout=60)
    assert r.returncode == 0, r.stderr
    php = json.loads(r.stdout)
    assert [S.canonical_skill_name(x) for x in NAMES] == php["canon"]
    assert [S.skill_token_set(x) for x in NAMES] == php["tok"]
    assert [S.normalize_role_text(x) for x in NAMES] == php["norm"]
    py = [S.skill_names_similar(a, b) for a, b in pairs]
    diff = [(pairs[i], php["sim"][i]) for i in range(len(pairs)) if py[i] != php["sim"][i]]
    assert not diff, diff[:10]
    assert [S.roles_similar(a, b) for a, b in rpairs] == php["rsim"]


@needs_php
def test_student_project_match_formula_parity():
    """qoyne_compute_student_project_match's arithmetic, re-run in PHP on the same inputs."""
    cases = [([("Python", 2), ("SQL", 1)], ["python"], "Fullstack Developer", ["Fullstack Developer"]),
             ([("Python", 2), ("SQL", 1)], ["python"], "Machine Learning Engineer", ["Fullstack Developer"]),
             ([("Docker", 1)], [], "Penetration Tester", ["Penetration Tester"]),
             ([("machine learning", 3), ("deep learning", 1)], ["ML", "neural network"], "ML Engineer", ["Machine Learning Engineer"]),
             ([], ["python"], "Fullstack Developer", ["Fullstack Developer"]),
             # regression: 62.5 * 0.85 + 10 = 63.125 -> PHP 63.13 (Python round() would give 63.12)
             ([("Python", 3), ("SQL", 2), ("Git", 1), ("Docker", 1), ("machine learning", 1)], ["SQL", "Python"],
              "Fullstack Developer", ["Fullstack Developer"]),
             ([("a1", 1), ("b2", 2), ("c3", 3)], ["a1"], "x", ["y"])]

    lib = (SRC / "lib" / "skill_fit.php").as_posix()
    for proj, stu, role, proles in cases:
        code = (f"require '{lib}'; $c = json_decode(file_get_contents('php://stdin'), true);"
                "$total = array_sum(array_column($c['p'], 1)); $m = 0;"
                "foreach ($c['p'] as $ps) { foreach ($c['s'] as $s) { if (qoyne_skill_names_similar($ps[0], $s)) { $m += $ps[1]; break; } } }"
                "$base = $total > 0 ? round(($m / $total) * 100, 2) : 0.0; $al = false;"
                "if ($total > 0 && $c['r']) { foreach ($c['pr'] as $r) { if (qoyne_roles_similar($c['r'], $r)) { $al = true; break; } } }"
                "$fit = ($al && $base > 0) ? min(100.0, round($base * 0.85 + 10, 2)) : ($base > 0 ? min(100.0, round($base * 0.85, 2)) : 0.0);"
                "echo json_encode([$base, $fit, $al]);")
        r = subprocess.run([str(PHP), "-r", code], input=json.dumps({"p": proj, "s": stu, "r": role, "pr": proles}),
                           capture_output=True, text=True, timeout=60)
        base, fit, al = json.loads(r.stdout)
        py = S.student_project_match([{"name": n, "weight": w} for n, w in proj], [{"label": x} for x in stu], role, proles)
        assert (py["base_skill_fit"], py["fit_percent"], py["role_alignment_bonus_applied"]) == (float(base), float(fit), al)


@needs_php
def test_php_round_parity():
    vals = [63.125, 2.675, 1.005, 0.125, 62.5 * 0.85 + 10, 1 / 3 * 100, 2 / 3 * 100, 16.666666 * 0.85, 99.995, 0.0, 12.345]
    php = json.loads(_php("echo json_encode(array_map(fn($v) => round($v, 2), json_decode('" + json.dumps(vals) + "', true)));"))
    assert [S.php_round(v) for v in vals] == [float(x) for x in php]


# ---------------------------------------------------------------- matching_engine.py (original Python)
def _original_matching():
    p = SRC / "ai-service" / "services" / "matching_engine.py"
    if not p.exists():
        pytest.skip("original ai-service source not available")
    spec = importlib.util.spec_from_file_location("legacy_matching_engine", p)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


STUDENTS = [
    {"id": 1, "full_name": "A", "selected_path_role_key": "fullstack", "selected_role_key": "fullstack",
     "skills_text": "python, sql, git", "role_score": 80, "coins": 30000, "success_history": 0.5},
    {"id": 2, "full_name": "B", "selected_path_role_key": "fullstack", "selected_role_key": "",
     "skills_text": "javascript, python", "role_score": 40, "coins": 25000, "success_history": 0},
    {"id": 3, "full_name": "C", "selected_path_role_key": "ml_engineer", "selected_role_key": "data_scientist",
     "skills_text": "machine learning, python", "role_score": 90, "coins": 21000, "success_history": 1},
    {"id": 4, "full_name": "D", "selected_path_role_key": "", "selected_role_key": "pentester",
     "skills_text": "docker, owasp", "role_score": 10, "coins": 50000, "success_history": 0.2},
    {"id": 5, "full_name": "E", "selected_path_role_key": "fullstack", "selected_role_key": "fullstack",
     "skills_text": "sql", "role_score": 0, "coins": 0, "success_history": 0},
]
TASKS = [
    {"id": 10, "task_code": "T1", "role_key": "fullstack", "skills": ["python", "sql"]},
    {"id": 11, "task_code": "T2", "role_key": "fullstack", "skills": ["python"]},
    {"id": 12, "task_code": "T3", "role_key": "ml_engineer", "skills": ["machine learning"]},
    {"id": 13, "task_code": "T4", "role_key": "pentester", "skills": "docker, owasp"},
    {"id": 14, "task_code": "T5", "role_key": "algorithm_engineer", "skills": ["algorithms"]},
    {"id": 15, "task_code": "T6", "role_key": "fullstack", "skills": ["git"]},
]


def _ported_inputs():
    studs = [M.StudentProfile(s["id"], s["full_name"], s["selected_path_role_key"], s["selected_role_key"],
                              [M.StudentSkill("name:" + x.strip(), x.strip(), False) for x in s["skills_text"].split(",")],
                              weekly_hours=40, readiness=s["role_score"] / 100, acceptance_rate=s["success_history"],
                              coins=s["coins"]) for s in STUDENTS]
    tasks = [M.TaskNeed(t["id"], t["task_code"], t["role_key"],
                        [{"key": "name:" + x.strip(), "label": x.strip(), "weight": 1}
                         for x in (t["skills"] if isinstance(t["skills"], list) else t["skills"].split(","))], 1.0)
             for t in TASKS]
    return studs, tasks


def test_role_family_and_gate_parity():
    legacy = _original_matching()
    keys = ["fullstack", "FULL_STACK_DEV", "backend_developer", "ml_engineer", "ai_engineer", "data_scientist", "html_dev",
            "PENTESTER", "cyber-security", "ALG_ENGINEER", "algorithm_engineer", "designer", "", "web developer"]
    for k in keys:
        assert M.role_family(k) == legacy.role_family(k), k


def test_assignment_and_scores_match_the_original_engine():
    legacy = _original_matching()
    exp = legacy.assign_students_to_tasks(STUDENTS, TASKS)["assignments"]
    studs, tasks = _ported_inputs()
    got = M.recommend_assignments(studs, tasks)
    assert [g["recommended_student_id"] for g in got] == [e["assigned_student_id"] for e in exp]
    for g, e in zip(got, exp):
        assert [c["student_id"] for c in g["top_candidates"]] == [c["student_id"] for c in e["top_candidates"]]
        assert [c["score"] for c in g["top_candidates"]] == [c["score"] for c in e["top_candidates"]]


@needs_php
def test_prior_context_encoding_matches_php_json_encode():
    """Prior agent outputs are embedded exactly as the original luma_agents.php encodes them
    (json_encode(..., JSON_UNESCAPED_UNICODE): compact; PHP additionally escapes '/', the port does not)."""
    from qoyn_projects import agents as A
    out = {"requirements": [{"key": "FR-1", "title": "Book a slot / cancel", "acceptance_criteria": ["تأكيد الحجز", "x"]}],
           "n": 1.5, "flag": True, "none": None}
    env = A.AgentEnvelope(agent_id="agent_02_requirements", output=out)
    block = A.prior_context_block({"agent_02_requirements": env}, ("agent_02_requirements",))
    php = _php("echo json_encode(json_decode('" + json.dumps(out).replace("'", "\'") + "', true), JSON_UNESCAPED_UNICODE);")
    assert php.replace("\/", "/") in block
