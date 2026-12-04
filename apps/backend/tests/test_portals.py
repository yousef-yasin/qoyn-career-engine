"""Company Portal + Student Portal end to end: real SQLite (migrations), real workflow, real Career
Engine on a toy ESCO store; only the LLM provider is scripted (tests/pi_testkit, test-only)."""
import base64
import datetime as dt
import json
import sys
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

sys.path.insert(0, str(Path(__file__).resolve().parents[3] / "packages" / "project-intelligence" / "tests"))
from pi_testkit import ScriptedLLM, envelope, make_toy_engine  # noqa: E402

from qoyn_backend import admin                                   # noqa: E402
from qoyn_backend.app import create_app                          # noqa: E402
from qoyn_backend.auth import create_organization, create_user, hash_token, issue_token  # noqa: E402
from qoyn_backend.db import Database                             # noqa: E402
from qoyn_backend.portal_api import PortalState                  # noqa: E402
from qoyn_backend.service import EngineService                   # noqa: E402
from qoyn_backend.workflow import Workflow                       # noqa: E402
from qoyn_projects.llm import LLMResult, LLMUnavailable, PERMANENT  # noqa: E402

BRIEF = {"title": "Invoice reader", "brief": "Build a service that reads supplier invoices (PDF) and extracts totals so the "
                                             "finance team stops typing them by hand.",
         "goals": ["Cut manual entry by 80%"], "expected_deliverables": ["Working prototype"], "deadline": (dt.date.today() + dt.timedelta(days=14)).isoformat(),
         "required_skills": ["Python"]}
REVIEW = json.dumps({"criteria": [{"id": "AC1", "status": "met", "quotes": ["accepts PDF uploads"], "rationale": "shown"},
                                  {"id": "AC2", "status": "partial", "quotes": ["rejects files over 10 MB"], "rationale": "ok"}]})


class SyncRunner:
    def submit(self, fn):
        fn()


class World:
    def __init__(self, tmp_path, reply=None, llm=True):
        self.db = Database(str(tmp_path / "t.db"))
        self.llm = ScriptedLLM(reply or (lambda aid, n, p: REVIEW if aid == "review" else None))
        factory = (lambda: self.llm) if llm else (lambda: (_ for _ in ()).throw(LLMUnavailable("none")))
        svc = EngineService(factory=make_toy_engine)
        self.wf = Workflow(self.db, svc, llm_factory=factory, runner=SyncRunner(), upload_dir=str(tmp_path / "up"),
                           orchestrator_kw={"sleep": lambda s: None})
        self.client = TestClient(create_app(svc, PortalState(lambda: self.db, lambda db: self.wf)))
        self.org = create_organization(self.db, "Acme")
        self.org2 = create_organization(self.db, "Other")
        self.co = self.h(create_user(self.db, "company", "Dana", self.org))
        self.co2 = self.h(create_user(self.db, "company", "Eve", self.org2))
        self.sid = create_user(self.db, "student", "Sami")
        self.stu = self.h(self.sid)
        self.sid2 = create_user(self.db, "student", "Lina")
        self.stu2 = self.h(self.sid2)

    def h(self, uid):
        return {"Authorization": "Bearer " + issue_token(self.db, uid)}

    def call(self, method, url, who, ok=(200, 201, 202), **kw):
        r = self.client.request(method, url, headers=who, **kw)
        assert r.status_code in ok, (r.status_code, r.text)
        return r.json()

    def approved_project(self):
        pid = self.call("POST", "/v1/company/projects", self.co, json=BRIEF)["id"]
        self.call("POST", f"/v1/company/projects/{pid}/analysis", self.co)
        self.call("POST", f"/v1/company/projects/{pid}/plan/approve", self.co)
        return pid


@pytest.fixture
def w(tmp_path):
    return World(tmp_path)


# ------------------------------------------------------------------ security
def test_auth_roles_and_organisation_isolation(w):
    assert w.client.get("/v1/company/projects").status_code == 401
    assert w.client.get("/v1/company/projects", headers={"Authorization": "Bearer nope"}).status_code == 401
    assert w.client.get("/v1/company/projects", headers=w.stu).status_code == 403
    assert w.client.get("/v1/student/portfolio", headers=w.co).status_code == 403
    pid = w.call("POST", "/v1/company/projects", w.co, json=BRIEF)["id"]
    assert w.client.get(f"/v1/company/projects/{pid}", headers=w.co2).status_code == 404       # no id leak
    assert w.client.post(f"/v1/company/projects/{pid}/analysis", headers=w.co2).status_code == 404
    assert w.call("GET", "/v1/company/projects", w.co2) == []
    tok = w.db.q("SELECT token_sha256 FROM api_tokens")
    assert all(len(t["token_sha256"]) == 64 for t in tok)                                      # only hashes stored
    assert w.client.post("/v1/company/projects", headers=w.co, json={**BRIEF, "role": "admin"}).status_code == 422


def test_admin_cli_bootstraps_users_and_tokens(tmp_path, capsys):
    db = str(tmp_path / "a.db")
    admin.main(["--db", db, "create-org", "Acme"])
    admin.main(["--db", db, "create-user", "--role", "company", "--name", "D", "--org", "1"])
    admin.main(["--db", db, "issue-token", "--user", "1"])
    token = capsys.readouterr().out.strip().splitlines()[-1]
    d = Database(db)
    assert d.one("SELECT user_id FROM api_tokens WHERE token_sha256 = ?", (hash_token(token),))["user_id"] == 1
    assert Database(db).migrate() == []                                                         # idempotent
    admin.main(["--db", db, "revoke-tokens", "--user", "1"])
    assert d.one("SELECT revoked_at FROM api_tokens")["revoked_at"]


# ------------------------------------------------------------------ company: brief -> clarification -> analysis -> plan
def test_clarification_blocks_analysis_until_answered(w):
    pid = w.call("POST", "/v1/company/projects", w.co, json={"title": "Thin idea", "brief": "An app"})["id"]
    r = w.client.post(f"/v1/company/projects/{pid}/analysis", headers=w.co)
    assert r.status_code == 409 and r.json()["error"] == "CLARIFICATION_REQUIRED"
    assert {q["field"] for q in r.json()["questions"]} >= {"brief", "goals", "deadline", "expected_deliverables"}
    assert w.call("GET", f"/v1/company/projects/{pid}", w.co)["status"] == "needs_clarification" and w.llm.calls == []
    proj = w.call("PUT", f"/v1/company/projects/{pid}/brief", w.co, json=BRIEF)
    assert proj["status"] == "draft" and not [q for q in proj["questions"] if q["blocking"]]
    run = w.call("POST", f"/v1/company/projects/{pid}/analysis", w.co)
    assert run["status"] == "running" and len(run["agents"]) == 11


def test_analysis_runs_all_agents_and_compiles_an_editable_plan(w):
    pid = w.call("POST", "/v1/company/projects", w.co, json=BRIEF)["id"]
    w.call("POST", f"/v1/company/projects/{pid}/analysis", w.co)
    run = w.call("GET", f"/v1/company/projects/{pid}/analysis", w.co)
    assert run["status"] == "completed" and {a["status"] for a in run["agents"]} == {"completed"} and run["llm"] == "scripted"
    assert len(w.call("GET", f"/v1/company/projects/{pid}/analysis/trace", w.co)) >= 22
    assert w.call("GET", f"/v1/company/projects/{pid}", w.co)["status"] == "plan_ready"
    plan = w.call("GET", f"/v1/company/projects/{pid}/plan", w.co)
    t = {x["task_code"]: x for x in plan["tasks"]}
    assert plan["version"] == 1 and plan["status"] == "draft" and list(t) == ["T-API", "T-ML"]
    assert t["T-API"]["required_skills"][0]["esco_uri"] == "s:py"                    # Career Engine normalisation
    edited = w.call("PATCH", f"/v1/company/projects/{pid}/plan/tasks/T-API", w.co,
                    json={"workload_hours": 12, "due_date": "2099-01-10",
                          "required_skills": [{"name": "Python", "weight": 1}, {"name": "Docker", "weight": 1}]})
    t = {x["task_code"]: x for x in edited["tasks"]}["T-API"]
    assert t["workload_hours"] == 12 and t["due_date"] == "2099-01-10" and edited["total_workload_hours"] == 52
    assert [c["esco_uri"] for c in t["rubric"] if c["kind"] == "skill"] == ["s:py", "s:docker"]
    w.call("POST", f"/v1/company/projects/{pid}/plan/approve", w.co)
    assert w.client.patch(f"/v1/company/projects/{pid}/plan/tasks/T-API", headers=w.co, json={"workload_hours": 5}).status_code == 409
    tasks = w.call("GET", f"/v1/company/projects/{pid}/tasks", w.co)
    assert [(x["task_code"], x["status"], x["due_date"]) for x in tasks] == [("T-API", "open", "2099-01-10"), ("T-ML", "open", BRIEF["deadline"])]


def test_llm_unavailable_refuses_analysis_instead_of_inventing(tmp_path):
    w = World(tmp_path, llm=False)
    pid = w.call("POST", "/v1/company/projects", w.co, json=BRIEF)["id"]
    r = w.client.post(f"/v1/company/projects/{pid}/analysis", headers=w.co)
    assert r.status_code == 503 and r.json()["error"] == "LLM_UNAVAILABLE"
    assert w.call("GET", f"/v1/company/projects/{pid}", w.co)["status"] == "draft"


def test_failed_agent_keeps_completed_work_and_a_rerun_resumes(tmp_path):
    fail = {"on": True}
    w = World(tmp_path, reply=lambda aid, n, p: LLMResult(False, error="HTTP_400", failure_kind=PERMANENT)
              if aid == "agent_06_api" and fail["on"] else None)
    pid = w.call("POST", "/v1/company/projects", w.co, json=BRIEF)["id"]
    w.call("POST", f"/v1/company/projects/{pid}/analysis", w.co)
    run = w.call("GET", f"/v1/company/projects/{pid}/analysis", w.co)
    st = {a["agent_id"]: a["status"] for a in run["agents"]}
    assert run["status"] == "failed" and st["agent_06_api"] == "failed" and st["agent_11_delivery"] == "blocked"
    assert st["agent_05_data"] == "completed" and w.call("GET", f"/v1/company/projects/{pid}", w.co)["status"] == "analysis_failed"
    fail["on"], before = False, len(w.llm.calls)
    w.call("POST", f"/v1/company/projects/{pid}/analysis", w.co)
    called = {a for a, _ in w.llm.calls[before:]}
    assert called == {"agent_06_api", "agent_07_ux", "agent_08_security", "agent_10_testing", "agent_11_delivery"}
    assert w.call("GET", f"/v1/company/projects/{pid}", w.co)["status"] == "plan_ready"


# ------------------------------------------------------------------ student journey: discover -> assign -> submit -> review
def _student_profile(w, who, role="fullstack", hours=10, text="I build REST APIs in Python."):
    return w.call("PUT", "/v1/student/profile", who, json={"path_role_key": role, "weekly_hours": hours, "profile_text": text})


def test_full_company_project_to_student_workflow(w):
    pid = w.approved_project()
    pf = _student_profile(w, w.stu)
    assert [(s["label"], s["status"]) for s in pf["skills"]] == [("Python", "claimed")] and pf["readiness"] is None
    _student_profile(w, w.stu2, role="ml_engineer", hours=25, text="machine learning")
    opp = w.call("GET", "/v1/student/opportunities", w.stu)
    assert [o["task"]["task_code"] for o in opp] == ["T-API"]                       # no machine-learning evidence for T-ML
    assert opp[0]["matched_skills"] == [{"label": "Python", "verified": False}] and opp[0]["missing_skills"] == ["SQL"]
    tid = opp[0]["task"]["id"]
    w.call("POST", f"/v1/student/opportunities/{tid}/interest", w.stu)
    rec = {r["task_code"]: r for r in w.call("GET", f"/v1/company/projects/{pid}/recommendations", w.co)}
    assert rec["T-API"]["recommended_student_id"] == w.sid and rec["T-API"]["top_candidates"][0]["interested"]
    assert rec["T-ML"]["recommended_student_id"] == w.sid2
    bad = w.client.post(f"/v1/company/tasks/{tid}/assignment", headers=w.co, json={"student_id": w.sid2})
    assert bad.status_code == 422 and bad.json()["error"] == "NO_SKILL_EVIDENCE"      # no Python/SQL evidence
    assert w.call("POST", f"/v1/company/tasks/{tid}/assignment", w.co, json={"student_id": w.sid})["status"] == "assigned"
    assert w.client.post(f"/v1/company/tasks/{tid}/assignment", headers=w.co, json={"student_id": w.sid}).status_code == 409

    mine = w.call("GET", "/v1/student/tasks", w.stu)
    assert [t["task_code"] for t in mine] == ["T-API"] and mine[0]["acceptance_criteria"] and mine[0]["rubric"]
    assert w.client.post(f"/v1/student/tasks/{tid}/submissions", headers=w.stu2,
                         json={"summary": "x" * 30}).status_code == 404                  # not their task
    code = base64.b64encode(b"def upload():\n    # rejects files over 10 MB\n    pass\n").decode()
    sub = w.call("POST", f"/v1/student/tasks/{tid}/submissions", w.stu, json={
        "summary": "Implemented the endpoint in Python; it accepts PDF uploads and stores them.",
        "links": ["https://example.org/repo"], "files": [{"name": "../../api.py", "content_type": "text/x-python", "content_base64": code}]})
    ev = sub["evaluation"]
    assert sub["status"] == "evaluated" and sub["files"] == [{"name": "api.py", "content_type": "text/x-python", "size_bytes": 54, "text_extracted": True}]
    assert {c["id"]: c["status"] for c in ev["criteria"]} == {"AC1": "met", "AC2": "partial", "SK1": "met", "SK2": "insufficient_evidence"}
    assert ev["gaps"] == ["SQL"] and ev["score"] == pytest.approx(72.5)
    assert w.client.post(f"/v1/student/tasks/{tid}/submissions", headers=w.stu, json={"summary": "y" * 30}).status_code == 409

    w.call("POST", f"/v1/company/submissions/{sub['id']}/review", w.co, json={"decision": "revise", "feedback": "Add SQL storage."})
    assert w.call("GET", "/v1/student/tasks", w.stu)[0]["status"] == "revision_requested"
    sub2 = w.call("POST", f"/v1/student/tasks/{tid}/submissions", w.stu, json={
        "summary": "Python endpoint accepts PDF uploads; totals are stored with SQL.", "files": [{"name": "api.py", "content_base64": code}]})
    assert w.client.post(f"/v1/company/submissions/{sub['id']}/review", headers=w.co, json={"decision": "accept"}).status_code == 409
    w.call("POST", f"/v1/company/submissions/{sub2['id']}/review", w.co, json={"decision": "accept", "feedback": "Good."})
    pf = w.call("GET", "/v1/student/portfolio", w.stu)
    verified = {s["label"]: s for s in pf["skills"] if s["status"] == "verified"}
    assert "Python" in verified and verified["Python"]["evidence"][0]["source"] == f"submission:{sub2['id']}"
    assert pf["completed_tasks"] == 1 and pf["readiness"] is not None and pf["acceptance_rate"] == 0.5
    prog = w.call("GET", f"/v1/company/projects/{pid}/progress", w.co)
    assert prog["by_status"] == {"accepted": 1, "open": 1} and prog["percent_complete"] == pytest.approx(33.3, abs=0.1)
    assert len(w.call("GET", f"/v1/company/projects/{pid}/submissions", w.co)) == 2
    assert w.client.get(f"/v1/company/projects/{pid}/submissions", headers=w.co2).status_code == 404
    assert w.db.one("SELECT COUNT(*) AS n FROM audit_log WHERE action LIKE 'submission.%'")["n"] == 4


def test_role_only_student_is_never_eligible_and_role_only_breaks_ties(w):
    """A learning path alone is not skill evidence: no opportunity, no interest, no assignment, no recommendation.
    Between students with the same evidence, the role-aligned one ranks first."""
    pid = w.approved_project()                       # T-API (fullstack): Python 2 + SQL 1
    _student_profile(w, w.stu, role="fullstack", hours=20, text="I enjoy team sports.")      # role only, no skill
    tid = next(t["id"] for t in w.call("GET", f"/v1/company/projects/{pid}/tasks", w.co) if t["task_code"] == "T-API")
    assert w.call("GET", "/v1/student/opportunities", w.stu) == []
    r = w.client.post(f"/v1/student/opportunities/{tid}/interest", headers=w.stu)
    assert (r.status_code, r.json()["error"]) == (422, "NO_SKILL_EVIDENCE")
    r = w.client.post(f"/v1/company/tasks/{tid}/assignment", headers=w.co, json={"student_id": w.sid})
    assert (r.status_code, r.json()["error"]) == (422, "NO_SKILL_EVIDENCE")

    _student_profile(w, w.stu2, role="ml_engineer", hours=20, text="I write Python.")       # evidence, other role
    rec = {x["task_code"]: x for x in w.call("GET", f"/v1/company/projects/{pid}/recommendations", w.co)}
    assert [c["student_id"] for c in rec["T-API"]["top_candidates"]] == [w.sid2]
    _student_profile(w, w.stu, role="fullstack", hours=20, text="I write Python.")          # same evidence, aligned role
    rec = {x["task_code"]: x for x in w.call("GET", f"/v1/company/projects/{pid}/recommendations", w.co)}
    cands = rec["T-API"]["top_candidates"]
    assert [c["student_id"] for c in cands] == [w.sid, w.sid2] and cands[0]["score"] == cands[1]["score"]
    assert [c["components"]["role_alignment"] for c in cands] == [1.0, 0.0]


def test_capacity_is_enforced_and_oversized_files_rejected(w):
    pid = w.approved_project()
    _student_profile(w, w.stu, hours=1)
    tid = w.call("GET", f"/v1/company/projects/{pid}/tasks", w.co)[0]["id"]
    assert w.call("GET", "/v1/student/opportunities", w.stu) == []
    r = w.client.post(f"/v1/company/tasks/{tid}/assignment", headers=w.co, json={"student_id": w.sid})
    assert r.status_code == 422 and r.json()["error"] == "NO_CAPACITY"
    _student_profile(w, w.stu, hours=20)
    w.call("POST", f"/v1/company/tasks/{tid}/assignment", w.co, json={"student_id": w.sid})
    big = base64.b64encode(b"a" * (2 * 1024 * 1024 + 1)).decode()
    r = w.client.post(f"/v1/student/tasks/{tid}/submissions", headers=w.stu,
                      json={"summary": "z" * 30, "files": [{"name": "a.txt", "content_base64": big}]})
    assert r.status_code == 413 and r.json()["error"] == "FILE_TOO_LARGE"
    r = w.client.post(f"/v1/student/tasks/{tid}/submissions", headers=w.stu,
                      json={"summary": "z" * 30, "links": ["javascript:alert(1)"]})
    assert r.status_code == 422


def test_auto_assign_respects_role_capacity_and_ownership(w):
    pid = w.approved_project()                       # T-API fullstack 20 h, T-ML ml_engineer 40 h, due in 2 weeks
    w.call("PUT", "/v1/student/profile", w.stu, json={"path_role_key": "fullstack", "weekly_hours": 12,
                                                      "profile_text": "Python developer."})
    w.call("PUT", "/v1/student/profile", w.stu2, json={"path_role_key": "ml_engineer", "weekly_hours": 5,
                                                       "profile_text": "machine learning"})
    url = f"/v1/company/projects/{pid}/assignments/auto"
    assert w.client.post(url, headers=w.stu).status_code == 403
    assert w.client.post(url, headers=w.co2).status_code == 404
    res = {r["task_code"]: r for r in w.call("POST", url, w.co)}
    assert (res["T-API"]["status"], res["T-API"]["student_id"], res["T-API"]["student_name"]) == ("assigned", w.sid, "Sami")
    assert res["T-ML"]["status"] == "unassigned" and "availability" in res["T-ML"]["reason"]   # needs 20 h/wk, has 5
    tasks = {t["task_code"]: t for t in w.call("GET", f"/v1/company/projects/{pid}/tasks", w.co)}
    assert (tasks["T-API"]["status"], tasks["T-API"]["assigned_student_name"]) == ("assigned", "Sami")
    assert (tasks["T-ML"]["status"], tasks["T-ML"]["assigned_student_name"]) == ("open", "")
    assert [t["task_code"] for t in w.call("GET", "/v1/student/tasks", w.stu)] == ["T-API"]
    assert w.call("GET", "/v1/student/tasks", w.stu2) == []
    again = w.call("POST", url, w.co)                # idempotent: assigned tasks are skipped
    assert [r["task_code"] for r in again] == ["T-ML"] and again[0]["status"] == "unassigned"


def test_student_project_fit_uses_recorded_evidence_only(w):
    pid = w.approved_project()                       # project skills: Python (2) + SQL (1) from T-API, machine learning (1)
    w.call("PUT", "/v1/student/profile", w.stu, json={"path_role_key": "fullstack", "weekly_hours": 12,
                                                      "profile_text": "I write Python."})
    w.call("PUT", "/v1/student/profile", w.stu2, json={"path_role_key": "ml_engineer", "weekly_hours": 40,
                                                       "profile_text": "nothing relevant"})
    plan = w.call("GET", f"/v1/company/projects/{pid}/plan", w.co)
    assert {s["name"]: s["weight"] for s in plan["skills"]} == {"Python": 2, "SQL": 1, "machine learning": 1}
    assert plan["source_facts"] and all(f.startswith("[agent_") for f in plan["source_facts"])
    fits = {f["student_id"]: f["fit"] for f in w.call("GET", f"/v1/company/projects/{pid}/student-fit", w.co)}
    # Python matched: weight 2 of 4 = 50 %; the role adds nothing (it is reported for tie-breaking only)
    assert (fits[w.sid]["base_skill_fit"], fits[w.sid]["fit_percent"], fits[w.sid]["role_alignment_bonus_applied"]) == (50.0, 50.0, False)
    assert (fits[w.sid]["matching_skills"], fits[w.sid]["missing_skills"]) == (["Python"], ["SQL", "machine learning"])
    assert (fits[w.sid]["verified_matches"], fits[w.sid]["role_alignment"]) == (0, "match")       # claimed = unverified
    assert (fits[w.sid2]["fit_percent"], fits[w.sid2]["role_alignment"]) == (0.0, "match")       # aligned role, no evidence
    assert w.client.get(f"/v1/company/projects/{pid}/student-fit", headers=w.co2).status_code == 404
    assert w.client.get(f"/v1/company/projects/{pid}/student-fit", headers=w.stu).status_code == 403
    opp = w.call("GET", "/v1/student/opportunities", w.stu)
    assert opp and opp[0]["project_fit"]["fit_percent"] == 50.0


def test_only_supported_profile_skills_become_claims():
    from qoyn_backend.workflow import claim_supported
    assert claim_supported({"explicit": True, "confidence": 0.6})
    assert claim_supported({"status": "inferred", "confidence": 0.81})           # engine-confident inference
    assert not claim_supported({"status": "inferred", "confidence": 0.221})       # "exams" -> "administer exams"
    assert not claim_supported({"status": "inferred", "confidence": 0.4999})


def test_career_direction_gap_and_readiness_are_traceable_and_cached(w):
    assert w.client.get("/v1/student/career", headers=w.co).status_code == 403
    r = w.client.get("/v1/student/career", headers=w.stu)
    assert (r.status_code, r.json()["error"]) == (409, "PROFILE_EMPTY")
    w.call("PUT", "/v1/student/profile", w.stu, json={"path_role_key": "fullstack", "weekly_hours": 12,
                                                      "profile_text": "I build Python services."})
    thin = w.call("GET", "/v1/student/career", w.stu)                           # < 3 linked skills: engine abstains
    assert thin["recommendation"]["abstained"] is True and thin["target"] is None
    w.call("PUT", "/v1/student/profile", w.stu, json={"path_role_key": "fullstack", "weekly_hours": 12,
                                                      "profile_text": "I build Python services, train machine learning "
                                                                      "models and ship them with Docker."})
    calls = {"rec": 0, "ana": 0}
    svc = w.wf.engine_svc
    rec0, ana0 = svc.recommend, svc.analyze
    svc.recommend = lambda *a, **k: (calls.__setitem__("rec", calls["rec"] + 1), rec0(*a, **k))[1]
    svc.analyze = lambda *a, **k: (calls.__setitem__("ana", calls["ana"] + 1), ana0(*a, **k))[1]
    c = w.call("GET", "/v1/student/career", w.stu)
    top = c["recommendation"]["occupations"][0]
    assert top["label"] == "data scientist" and (top["essential_demonstrated"], top["essential_total"]) == (2, 2)
    assert c["target"]["occupation"]["uri"] == "o:ds" and c["target"]["gaps"] == []
    assert (c["readiness"]["target_essential_demonstrated"], c["readiness"]["target_coverage"]) == (2, 1.0)
    assert c["readiness"]["verified_skills"] == 0 and c["readiness"]["average_accepted_score"] is None   # nothing invented
    assert c["inputs"]["verified_skills"] == []
    w.call("GET", "/v1/student/career", w.stu)                                   # same inputs: served from cache
    assert calls == {"rec": 1, "ana": 1}
    dev = w.call("GET", "/v1/student/career?occupation_uri=o:dev", w.stu)        # chosen target: its skill gap
    status = {q["label"]: q["status"] for q in dev["target"]["requirements"] if q["relation"] == "essential"}
    assert status["Python"] == "demonstrated" and {"SQL", "Git"} <= set(dev["target"]["gaps"])
    assert dev["readiness"]["target_coverage"] == round(1 / 3, 4)
    assert w.client.get("/v1/student/career?occupation_uri=o:nope", headers=w.stu).status_code == 404


def test_per_agent_metrics_come_from_the_trace(tmp_path):
    def reply(aid, n, prompt):
        if aid == "agent_03_domain" and n == 1:
            return "not json"                                  # forces the original single repair call
        return REVIEW if aid == "review" else None
    w = World(tmp_path, reply=reply)
    pid = w.call("POST", "/v1/company/projects", w.co, json=BRIEF)["id"]
    w.call("POST", f"/v1/company/projects/{pid}/analysis", w.co)
    run = w.call("GET", f"/v1/company/projects/{pid}/analysis", w.co)
    m = {a["agent_id"]: a["metrics"] for a in run["agents"]}
    assert set(m) == set(a["agent_id"] for a in run["agents"]) and all(m.values())
    assert m["agent_01_product"]["calls"] == 1 and m["agent_01_product"]["valid_first_reply"] is True
    assert (m["agent_03_domain"]["calls"], m["agent_03_domain"]["repairs"], m["agent_03_domain"]["valid_first_reply"]) == (2, 1, False)
    assert m["agent_11_delivery"]["prompt_chars"] > m["agent_01_product"]["prompt_chars"]   # it receives all 10 outputs


def test_career_does_not_auto_target_a_low_confidence_answer(w):
    from qoyn_shared.contracts import AnswerLevel, OccupationMatch, RecommendResponse
    w.call("PUT", "/v1/student/profile", w.stu, json={"path_role_key": "fullstack", "weekly_hours": 12, "profile_text": "Python and SQL."})
    occ = OccupationMatch(occupation_uri="o:dev", label="software developer", score=1.0, essential_demonstrated=1,
                          essential_total=3, sources=["bm25"])
    w.wf.engine_svc.recommend = lambda *a, **k: RecommendResponse(
        abstained=False, answer=AnswerLevel(answer_level="family", top1_margin=0.01, family_share_top10=0.3,
                                            answer_reason="test"), occupations=[occ])
    c = w.call("GET", "/v1/student/career", w.stu)
    assert c["target"] is None and c["readiness"]["target_coverage"] is None      # listed, not chosen for the student
    assert w.call("GET", "/v1/student/career?occupation_uri=o:dev", w.stu)["target"]["occupation"]["uri"] == "o:dev"


def test_blueprint_is_served_follows_edits_and_reaches_students(w):
    pid = w.call("POST", "/v1/company/projects", w.co, json=BRIEF)["id"]
    assert w.client.get(f"/v1/company/projects/{pid}/blueprint", headers=w.co).status_code == 404     # no plan yet
    w.call("POST", f"/v1/company/projects/{pid}/analysis", w.co)
    bp = w.call("GET", f"/v1/company/projects/{pid}/blueprint", w.co)
    assert [s["key"] for s in bp["sections"]] == list("ABCDEFGHIJKLMNOPQRSTUVWXY")
    assert bp["project"]["title"] == BRIEF["title"] and bp["project"]["company_name"]
    assert set(bp["validation"]["rules_checked"]) >= {"api_requirement_mapping", "circular_dependencies"}
    assert all(r["key"].startswith(("FR-", "NFR-")) and r["key"][-2:].isdigit() for r in bp["requirements"])
    md = w.client.get(f"/v1/company/projects/{pid}/blueprint.md", headers=w.co)
    assert md.status_code == 200 and md.headers["content-type"].startswith("text/markdown")
    assert md.text.startswith(f"# {BRIEF['title']} -- QOYN Phase 3 Blueprint") and "## Y. Consistency Validation" in md.text
    # company edit -> Blueprint section R follows
    w.call("PATCH", f"/v1/company/projects/{pid}/plan/tasks/T-API", w.co, json={"title": "Booking API v2"})
    r_tasks = next(s for s in w.call("GET", f"/v1/company/projects/{pid}/blueprint", w.co)["sections"] if s["key"] == "R")["tasks"]
    assert next(t for t in r_tasks if t["task_code"] == "T-API")["title"] == "Booking API v2"
    # approval: each task carries the requirements it implements to the student
    w.call("POST", f"/v1/company/projects/{pid}/plan/approve", w.co)
    plan = w.call("GET", f"/v1/company/projects/{pid}/plan", w.co)
    linked = {t["task_code"]: t["requirement_ids"] for t in plan["tasks"]}
    tasks = w.call("GET", f"/v1/company/projects/{pid}/tasks", w.co)
    some = next(t for t in tasks if linked[t["task_code"]])
    assert [r["key"] for r in some["requirements"]] == linked[some["task_code"]] and some["requirements"][0]["title"]
    # access control
    assert w.client.get(f"/v1/company/projects/{pid}/blueprint", headers=w.co2).status_code == 404
    assert w.client.get(f"/v1/company/projects/{pid}/blueprint.md", headers=w.stu).status_code == 403
