"""FAST_TEST_MODE end to end over REAL HTTP: a uvicorn server on a local socket, the real app, SQLite
with migrations, the real background analysis runner, the real Career Engine on a toy ESCO store.
Only the LLM is a fixture (tests/fast_mode.py). Proves the company-to-student workflow and
authorization -- NOT the quality of real LLM output."""
import base64
import datetime as dt
import sys
import threading
import time
from pathlib import Path

import httpx
import pytest
import uvicorn

sys.path.insert(0, str(Path(__file__).resolve().parents[3] / "packages" / "project-intelligence" / "tests"))
from fast_mode import FastModeLLM                                # noqa: E402
from pi_testkit import make_toy_engine                           # noqa: E402

from qoyn_backend.app import create_app                          # noqa: E402
from qoyn_backend.auth import create_organization, create_user, issue_token  # noqa: E402
from qoyn_backend.db import Database                             # noqa: E402
from qoyn_backend.portal_api import PortalState                  # noqa: E402
from qoyn_backend.service import EngineService                   # noqa: E402
from qoyn_backend.workflow import ThreadRunner, Workflow         # noqa: E402

DEADLINE = (dt.date.today() + dt.timedelta(days=70)).isoformat()
BRIEF = {
    "title": "Clinic appointment booking",
    "brief": ("A small family clinic takes appointments by phone only; double bookings happen weekly and no-shows "
              "are not tracked. Build a web app where patients book or cancel 20-minute slots and the receptionist "
              "manages schedules and marks no-shows."),
    "business_objective": "Reduce phone load and double bookings.", "target_users": "Patients and the receptionist.",
    "constraints": "Open-source stack; one small Linux VPS; patient data stays private.", "deadline": DEADLINE,
    "goals": ["Zero double bookings", "No-show rate reported monthly"],
    "requirements": ["Slot booking and cancellation"], "required_skills": ["Python", "SQL"],
    "expected_deliverables": ["Web application", "REST API", "Security review"],
}


@pytest.fixture(scope="module")
def live(tmp_path_factory, monkeypatch_module):
    monkeypatch_module.setenv("QOYN_FAST_TEST_MODE", "1")
    monkeypatch_module.delenv("QOYN_ENV", raising=False)
    tmp = tmp_path_factory.mktemp("fast_http")
    db = Database(str(tmp / "fast.db"))
    llm = FastModeLLM()
    svc = EngineService(factory=make_toy_engine)
    wf = Workflow(db, svc, llm_factory=lambda: llm, runner=ThreadRunner(), upload_dir=str(tmp / "uploads"),
                  orchestrator_kw={"sleep": lambda s: None})
    app = create_app(svc, PortalState(lambda: db, lambda d: wf))
    server = uvicorn.Server(uvicorn.Config(app, host="127.0.0.1", port=0, log_level="warning", lifespan="off"))
    th = threading.Thread(target=server.run, daemon=True)
    th.start()
    t0 = time.time()
    while not server.started:
        assert time.time() - t0 < 10, "server did not start"
        time.sleep(0.02)
    port = server.servers[0].sockets[0].getsockname()[1]
    org, org2 = create_organization(db, "Synthetic Clinic"), create_organization(db, "Other Co")
    users = {"co": create_user(db, "company", "Clinic PM", org), "co2": create_user(db, "company", "Other PM", org2),
             "fs": create_user(db, "student", "Student FS"), "ml": create_user(db, "student", "Student ML"),
             "sec": create_user(db, "student", "Student SEC")}
    hdr = {k: {"Authorization": "Bearer " + issue_token(db, uid)} for k, uid in users.items()}
    with httpx.Client(base_url=f"http://127.0.0.1:{port}", timeout=30) as c:
        yield c, hdr, users, llm
    server.should_exit = True
    th.join(5)


@pytest.fixture(scope="module")
def monkeypatch_module():
    mp = pytest.MonkeyPatch()
    yield mp
    mp.undo()


def ok(r, *codes):
    assert r.status_code in (codes or (200, 201, 202)), (r.status_code, r.text)
    return r.json()


def test_company_to_student_workflow_over_http(live):
    c, H, U, llm = live
    co, fs = H["co"], H["fs"]

    # 1. brief + clarification gate
    pid = ok(c.post("/v1/company/projects", headers=co, json={"title": "Clinic appointment booking", "brief": "Online booking."}))["id"]
    r = c.post(f"/v1/company/projects/{pid}/analysis", headers=co)
    assert r.status_code == 409 and r.json()["error"] == "CLARIFICATION_REQUIRED"
    assert {q["field"] for q in r.json()["questions"] if q["blocking"]} >= {"goals", "expected_deliverables", "deadline"}
    assert not [x for x in llm.calls]                              # no agent ran on a thin brief
    ok(c.put(f"/v1/company/projects/{pid}/brief", headers=co, json=BRIEF))
    ok(c.post(f"/v1/company/projects/{pid}/clarifications", headers=co,
              json={"answers": [{"question": "Appointments per day?", "answer": "About 60."}]}))

    # 2. analysis: all 11 agents through the real background runner, polled over HTTP
    run = ok(c.post(f"/v1/company/projects/{pid}/analysis", headers=co), 202)
    assert run["llm"] == FastModeLLM.name
    t0 = time.time()
    while run["status"] == "running":
        assert time.time() - t0 < 30
        time.sleep(0.05)
        run = ok(c.get(f"/v1/company/projects/{pid}/analysis", headers=co))
    assert run["status"] == "completed", run
    assert len(run["agents"]) == 11 and all(a["status"] == "completed" and a["attempts"] == 1 for a in run["agents"])
    trace = ok(c.get(f"/v1/company/projects/{pid}/analysis/trace", headers=co))
    calls = [e for e in trace if e["event"] == "call"]
    assert len(calls) == 11 and all(e["prompt_sha256"] and e["ok"] for e in calls)
    assert "About 60." in next(p for a, p in llm.calls if a == "agent_01_product")   # clarification reached agents

    # 3. plan: decomposition, dependencies, roles, ESCO skills, hours, rubrics, compiler issues
    plan = ok(c.get(f"/v1/company/projects/{pid}/plan", headers=co))
    t = {x["task_code"]: x for x in plan["tasks"]}
    assert list(t) == ["T-DB", "T-API", "T-SEC", "T-NOSHOW"]                         # topological order
    assert t["T-API"]["dependencies"] == ["T-DB"] and t["T-NOSHOW"]["dependencies"] == ["T-API"]
    assert any("T-GHOST" in (i["detail"] + i["where"] + i["resolution"]) for i in plan["issues"])
    assert (t["T-API"]["role_key"], t["T-NOSHOW"]["role_key"]) == ("fullstack", "ml_engineer")
    assert {s["name"]: s["esco_uri"] for s in t["T-DB"]["required_skills"]} == {"SQL": "s:sql", "Python": "s:py"}
    assert (t["T-DB"]["workload_hours"], t["T-API"]["workload_hours"]) == (8, 20)
    for x in plan["tasks"]:
        assert abs(sum(r["weight"] for r in x["rubric"]) - 1) < 1e-3
        assert [r["id"] for r in x["rubric"] if r["kind"] == "acceptance"] == [f"AC{i + 1}" for i in range(len(x["acceptance_criteria"]))]
    plan = ok(c.patch(f"/v1/company/projects/{pid}/plan/tasks/T-API", headers=co, json={"workload_hours": 16}))
    assert next(x for x in plan["tasks"] if x["task_code"] == "T-API")["workload_hours"] == 16
    assert ok(c.post(f"/v1/company/projects/{pid}/plan/approve", headers=co))["status"] == "approved"
    assert c.patch(f"/v1/company/projects/{pid}/plan/tasks/T-API", headers=co, json={"workload_hours": 9}).status_code == 409

    # 4. students: claimed skills via the engine, evidence-gated opportunities (a role never qualifies), interest
    profiles = {"fs": ("fullstack", "I build REST APIs in Python with SQL databases and use Git daily."),
                "ml": ("ml_engineer", "I train machine learning models in Python."),
                "sec": ("pentester", "I harden Docker containers and test web apps.")}
    for who, (role, text) in profiles.items():
        pf = ok(c.put("/v1/student/profile", headers=H[who], json={"path_role_key": role, "weekly_hours": 10, "profile_text": text}))
        assert all(s["status"] == "claimed" for s in pf["skills"]) and pf["skills"]
    opp = {who: {o["task"]["task_code"]: o for o in ok(c.get("/v1/student/opportunities", headers=H[who]))} for who in profiles}
    # eligibility = recorded evidence for a required skill: the ML student's claimed Python qualifies for the Python
    # tasks too, whatever their role; the pentester has no SQL/Python evidence
    assert set(opp["fs"]) == {"T-DB", "T-API"} and set(opp["ml"]) == {"T-DB", "T-API", "T-NOSHOW"} and set(opp["sec"]) == {"T-SEC"}
    assert all(m["verified"] is False for o in opp["ml"].values() for m in o["matched_skills"])   # claimed = unverified
    ok(c.post(f"/v1/student/opportunities/{opp['fs']['T-DB']['task']['id']}/interest", headers=fs))

    # 5. matching + assignment rules
    recs = {r["task_code"]: r for r in ok(c.get(f"/v1/company/projects/{pid}/recommendations", headers=co))}
    db_task = recs["T-DB"]
    assert db_task["recommended_student_id"] == U["fs"]
    assert next(x for x in db_task["top_candidates"] if x["student_id"] == U["fs"])["interested"] is True
    assert recs["T-SEC"]["recommended_student_id"] == U["sec"]
    # greedy in plan order, one task per student per run (unchanged): the ML student's Python evidence makes them the
    # best remaining candidate for T-API, so T-NOSHOW has no one left in this run (before: T-API had no one, by role)
    assert recs["T-API"]["recommended_student_id"] == U["ml"] and recs["T-NOSHOW"]["recommended_student_id"] is None
    assert [x["student_id"] for x in recs["T-NOSHOW"]["top_candidates"]] == []
    r = c.post(f"/v1/company/tasks/{db_task['task_id']}/assignment", headers=co, json={"student_id": U["sec"]})
    assert (r.status_code, r.json()["error"]) == (422, "NO_SKILL_EVIDENCE")              # no SQL/Python evidence
    ok(c.post(f"/v1/company/tasks/{db_task['task_id']}/assignment", headers=co, json={"student_id": U["fs"]}))
    r = c.post(f"/v1/company/tasks/{db_task['task_id']}/assignment", headers=co, json={"student_id": U["fs"]})
    assert (r.status_code, r.json()["error"]) == (409, "TASK_NOT_OPEN")

    # 6. submission -> revision -> resubmission -> acceptance -> verified skills
    tid = db_task["task_id"]
    code = b"-- schema\nCREATE TABLE slots (id SERIAL PRIMARY KEY, booked BOOLEAN NOT NULL DEFAULT FALSE);\n"
    s1 = ok(c.post(f"/v1/student/tasks/{tid}/submissions", headers=fs, json={
        "summary": "Schema in SQL; in Python the booking code ensures slot rows are locked before booking.",
        "links": ["https://example.org/clinic/pull/1"],
        "files": [{"name": "schema.sql", "content_type": "text/plain", "content_base64": base64.b64encode(code).decode()}]}), 201)
    st1 = {x["id"]: x["status"] for x in s1["evaluation"]["criteria"]}
    assert (st1["AC1"], st1["AC2"]) == ("met", "not_met")
    assert {x["name"] for x in s1["evaluation"]["demonstrated_skills"] if x["demonstrated"]} >= {"Python"}   # toy ESCO store: no inner match for 3-letter "SQL"
    ok(c.post(f"/v1/company/submissions/{s1['id']}/review", headers=co, json={"decision": "revise", "feedback": "Show migrations."}))
    assert next(x for x in ok(c.get("/v1/student/tasks", headers=fs)) if x["id"] == tid)["status"] == "revision_requested"
    assert not [s for s in ok(c.get("/v1/student/portfolio", headers=fs))["skills"] if s["status"] == "verified"]
    s2 = ok(c.post(f"/v1/student/tasks/{tid}/submissions", headers=fs, json={
        "summary": "Schema in SQL; slot rows are locked before booking in Python, and migrations run on PostgreSQL in CI."}), 201)
    assert all(x["status"] == "met" for x in s2["evaluation"]["criteria"] if x["kind"] == "acceptance")
    assert s2["evaluation"]["score"] > s1["evaluation"]["score"]
    ok(c.post(f"/v1/company/submissions/{s2['id']}/review", headers=co, json={"decision": "accept", "feedback": "Good."}))
    pf = ok(c.get("/v1/student/portfolio", headers=fs))
    assert {s["label"] for s in pf["skills"] if s["status"] == "verified"} >= {"Python"}
    assert pf["readiness"] is not None and pf["completed_tasks"] == 1
    prog = ok(c.get(f"/v1/company/projects/{pid}/progress", headers=co))
    assert prog["by_status"].get("accepted") == 1 and prog["workload_hours_accepted"] == 8

    # 7. authorization over HTTP
    assert c.get("/v1/company/projects").status_code == 401
    assert c.get("/v1/company/projects", headers={"Authorization": "Bearer qoyn_not_a_token"}).status_code == 401
    assert c.get("/v1/company/projects", headers=fs).status_code == 403
    assert c.get("/v1/student/portfolio", headers=co).status_code == 403
    assert c.get(f"/v1/company/projects/{pid}", headers=H["co2"]).status_code == 404
    assert c.post(f"/v1/company/submissions/{s2['id']}/review", headers=H["co2"], json={"decision": "accept"}).status_code == 404
    assert c.post(f"/v1/company/tasks/{recs['T-SEC']['task_id']}/assignment", headers=H["co2"],
                  json={"student_id": U["sec"]}).status_code == 404
    assert c.post(f"/v1/student/tasks/{tid}/submissions", headers=H["ml"], json={"summary": "x" * 30}).status_code == 404
    assert tid not in {x["id"] for x in ok(c.get("/v1/student/tasks", headers=H["ml"]))}
