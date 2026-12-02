"""Blueprint parity: the ORIGINAL lib/luma_blueprint_compiler.php, executed by the PHP CLI, against
qoyn_projects.luma_compiler on the same agent envelopes. The original reads four things from MySQL
(brief, source file names, project title, company name); a stub mysqli subclass serves them.
Compared: the whole blueprint (minus generated_at / project id) and the rendered Markdown.
Skipped when the original source / PHP CLI is not on this machine (e.g. CI)."""
import copy
import json
import os
import subprocess
from pathlib import Path

import pytest

from qoyn_projects import agents as A
from qoyn_projects import blueprint as B
from qoyn_projects import luma_compiler as LC

SRC = Path(os.environ.get("QOYN_LEGACY_SRC", "C:/xampp/htdocs/utbn-backend"))
PHP = Path(os.environ.get("QOYN_PHP", "C:/xampp/php/php.exe"))
needs_php = pytest.mark.skipif(not (PHP.exists() and (SRC / "lib" / "luma_blueprint_compiler.php").exists()),
                               reason="original PHP source or PHP CLI not available")
GEN = "2026-01-01T00:00:00+00:00"

HARNESS = r"""
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
require '%LIB%';
$in = json_decode(file_get_contents('php://stdin'), true);
class FakeResult { public $rows; function __construct($r) { $this->rows = $r; }
  function fetch_assoc() { return $this->rows[0] ?? null; } function fetch_all($m = 0) { return $this->rows; } }
class FakeStmt { public $rows; function __construct($r) { $this->rows = $r; }
  function bind_param(...$a) { return true; } function execute($p = null) { return true; }
  function get_result() { return new FakeResult($this->rows); } }
class FakeConn extends mysqli { public $in; function __construct($in) { $this->in = $in; }
  #[\ReturnTypeWillChange] function prepare($q) {
    if (str_contains($q, 'luma_brief_json')) return new FakeStmt([['luma_brief_json' => json_encode($this->in['ctx']['brief'])]]);
    if (str_contains($q, 'phase3_luma_sources')) return new FakeStmt(array_map(fn($n) => ['original_name' => $n], $this->in['ctx']['source_files']));
    if (str_contains($q, 'capstone_title')) return new FakeStmt([['capstone_title' => $this->in['ctx']['title'], 'company_id' => 7]]);
    if (str_contains($q, 'company_name')) return new FakeStmt([['company_name' => $this->in['ctx']['company_name']]]);
    return new FakeStmt([]); } }
$r = qoyneP3_luma_compile_blueprint(new FakeConn($in), 1, $in['prior']);
$bp = $r['blueprint']; $bp['generated_at'] = '%GEN%';
echo json_encode(['blueprint' => $bp, 'markdown' => qoyneP3_luma_render_markdown($bp)], JSON_UNESCAPED_UNICODE);
"""


def _php(prior: dict, ctx: dict) -> dict:
    code = HARNESS.replace("%LIB%", (SRC / "lib" / "luma_blueprint_compiler.php").as_posix()).replace("%GEN%", GEN)
    r = subprocess.run([str(PHP), "-r", code], input=json.dumps({"prior": prior, "ctx": ctx}), capture_output=True,
                       text=True, encoding="utf-8", timeout=60)
    assert r.returncode == 0, r.stderr[-2000:]
    return json.loads(r.stdout)


def _envelope(aid: str, output: dict, **kw) -> dict:
    env = {"agent_id": aid, "schema_version": "1.0", "status": "completed", "confidence": 0.8, "source_facts": [],
           "derived_recommendations": [], "unknowns": [], "conflicts": [], "output": output}
    env.update(kw)
    return env


def _fixture_prior() -> dict:
    from fast_mode import fixture_output
    return {aid: _envelope(aid, fixture_output(aid), source_facts=[f"fact {aid}"]) for aid in A.AGENT_ORDER}


def _adversarial_prior() -> dict:
    """Every repair / validation rule of the original, on purpose."""
    prior = _fixture_prior()
    o = copy.deepcopy
    p2 = {"requirements": [
        {"key": "fr-a", "type": "fr", "title": "Login", "description": "Users authenticate with a password and session token.",
         "priority": "HIGH", "source": "bogus", "acceptance_criteria": ["lockout after 5 tries", {"not": "scalar"}, ""]},
        {"key": "NFR-x", "type": "NFR", "description": "Encrypt personal records at rest for privacy compliance.", "category": "Privacy"},
        {"key": "R3", "type": "XYZ", "title": "", "description": "Export monthly appointment report.", "category": "security"},
        {"key": "", "description": ""},
        "not a dict"]}
    p11 = o(prior["agent_11_delivery"]["output"])
    p11["milestones"] = [{"key": "M1", "title": "Core", "sequence": "2", "dependencies": ["M1", "M2", "M9"], "exit_criteria": ["demo"]},
                         {"key": "M1", "title": "Dup", "sequence": 1, "dependencies": ["M1"]},
                         {"key": "M2", "title": "Later", "sequence": 3, "dependencies": ["M1"]},
                         {"key": "M3", "title": ""}]
    p11["tasks"] = [
        {"task_code": "T1", "title": "Auth", "description": "Login", "role_key": "Backend Developer", "milestone_key": "M1",
         "dependencies": ["T2", "T1", "ghost", ""], "required_skills": [{"name": "Python", "weight": "9"}, {"name": "", "weight": 1},
                                                                         "SQL", {"name": "react.js", "level": "Expert", "weight": 0}],
         "requirement_ids": ["FR-A", "nope"], "estimated_effort": "huge", "difficulty": "ADVANCED", "priority": "urgent"},
        {"task_code": "T2", "title": "", "description": "Schema " * 40, "role_key": "pentester", "milestone_key": "M2",
         "dependencies": ["T1"], "required_skills": [], "requirement_ids": []},
        {"task_code": "T1", "title": "Dup code", "role_key": "ml_engineer", "milestone_key": "M7",
         "required_skills": [{"name": "Machine Learning (ML)", "weight": 3}], "requirement_ids": ["r3"]},
        {"task_code": "T1", "title": "Dup code 3", "role_key": "", "milestone_key": "",
         "required_skills": [{"name": "machine learning", "weight": 2.9}]},
        {"title": "", "description": ""}]
    p11["team_roles"] = [{"role_key": "ml engineer", "role_name": "X", "why": "models", "dependencies": ["fullstack", "nobody", "fullstack"]},
                         {"role_key": "pentester", "why": "security"}, {"role_key": "pentester", "why": "dup"}]
    p11["risks"] = [{"name": "R-hh", "probability": "High", "impact": "high"}, {"name": "R-lm", "probability": "low", "impact": "medium"},
                    {"name": "R-given", "severity": "Critical"}, {"name": ""}]
    p5 = {"entities": [{"name": "User", "attributes": [{"name": "email", "required": "0"}, {"name": "pw", "required": "false", "default_value": 0}],
                        "foreign_keys": [{"field": "org_id", "references_entity": "Org"}]},
                       {"name": "User", "purpose": "dup"}, {"name": "Appointment Report", "foreign_keys": [{"field": "u", "references_entity": "User"}]}],
          "erd_mermaid": "", "data_lifecycle_notes": ""}
    p6 = {"endpoints": [{"method": "post", "path": "/login", "purpose": "Users authenticate with password", "related_entities": ["user"]},
                        {"method": "POST", "path": "/login", "purpose": "dup"},
                        {"method": "FETCH", "path": "/reports/monthly", "purpose": "Export monthly appointment report",
                         "errors": ["boom"], "success_responses": [{"code": 200, "description": "ok"}, {"code": ""}]},
                        {"path": "/ping", "purpose": "health"}], "external_services": [], "sequence_flows": []}
    p4 = o(prior["agent_04_architecture"]["output"])
    p4["components"].append({"name": "Café Ünit", "connects_to": "Web UI"})
    p9 = {"applicable": "0", "not_applicable_reason": "", "ai_use_cases": [], "datasets_needed": [], "evaluation_approach": "",
          "fallback_behavior": "", "monitoring_notes": ""}
    p10 = o(prior["agent_10_testing"]["output"])
    p10["security_tests"] = "login lockout"
    p10["acceptance_tests"] = [{"requirement_ref": "FR-A", "method": "wrong password 5x"}, {"requirement_ref": "zz", "method": "x"},
                               {"requirement_ref": "nfr-x", "method": ""}]
    for aid, out in (("agent_02_requirements", p2), ("agent_11_delivery", p11), ("agent_05_data", p5), ("agent_06_api", p6),
                     ("agent_04_architecture", p4), ("agent_09_ai", p9), ("agent_10_testing", p10)):
        prior[aid]["output"] = out
    prior["agent_03_domain"]["unknowns"] = ["Which EHR?"]
    prior["agent_08_security"]["conflicts"] = ["Brief says no login; FR says login"]
    return prior


CTX = {"brief": {"business_objective": "Cut no-shows", "constraints": "GDPR", "existing_systems": "",
                 "preferred_technologies": "Python, PostgreSQL"},
       "source_files": ["brief.pdf"], "title": "Clinic booking", "company_name": "Demo Clinic"}


def _py(prior: dict) -> dict:
    bp = LC.compile_blueprint(copy.deepcopy(prior), CTX)
    return {k: v for k, v in bp.items() if not k.startswith("_")}


@needs_php
@pytest.mark.parametrize("case", ["fixture", "adversarial"])
def test_blueprint_matches_original_php_compiler(case):
    prior = _fixture_prior() if case == "fixture" else _adversarial_prior()
    php = _php(prior, CTX)
    want = php["blueprint"]
    want.pop("generated_at")
    want["project"].pop("id")
    got = _py(prior)
    for key in want:                                        # field-by-field for readable failures
        assert got[key] == want[key], key
    assert set(got) == set(want)
    assert LC.render_markdown(got, GEN) == php["markdown"]
    if case == "adversarial":                               # the rules really fired
        titles = {i["issue"] for i in want["validation"]["issues"]}
        assert len(titles) >= 15 and want["validation"]["high_severity_count"] > 0


def test_compile_plan_keeps_the_original_blueprint_and_follows_task_edits():
    from fast_mode import fixture_envelope
    envs = {aid: A.AgentEnvelope(**json.loads(fixture_envelope(aid))) for aid in A.AGENT_ORDER}
    plan = B.compile_plan(envs, None, ctx=CTX)
    sec = {x["key"]: x for x in plan.blueprint["sections"]}
    assert list(sec) == list("ABCDEFGHIJKLMNOPQRSTUVWXY")
    assert [r["key"] for r in plan.requirements] == ["FR-01", "FR-02", "NFR-01"]
    assert {t.task_code: t.requirement_ids for t in plan.tasks}["T-SEC"] == ["NFR-01"]
    assert [d["key"] for d in plan.blueprint["diagrams"]] == ["erd", "architecture", "sitemap"]
    assert plan.blueprint["endpoints"][0]["requirement_ids"] == ["FR-01"] and plan.risks[0]["severity"] == "high"
    md = LC.render_markdown(B.full_blueprint(plan), GEN)
    assert "## R. Student Task Decomposition" in md and "- **T-API**" in md
    # a company edit of a task flows into sections R / S / T / X
    t = next(x for x in plan.tasks if x.task_code == "T-SEC")
    t.role_key, t.role_name, t.requirement_ids = "fullstack", "Fullstack Developer", ["FR-02"]
    plan.skills = B.project_skills(plan.tasks, "Python, PostgreSQL")
    B.refresh_blueprint(plan)
    sec = {x["key"]: x for x in plan.blueprint["sections"]}
    assert next(r for r in sec["R"]["tasks"] if r["task_code"] == "T-SEC")["role_key"] == "fullstack"
    assert "pentester" not in {r["role_key"] for r in sec["S"]["roles"]}
    assert "T-SEC" in next(r for r in sec["X"]["rows"] if r["task_code"] == "FR-02")["requirement_ids"]
    assert all("related_tasks" in s for s in sec["T"]["skills"])
