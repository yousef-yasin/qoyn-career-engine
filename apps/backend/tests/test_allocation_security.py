"""Security regressions for allocation: cross-company access and data leakage. Server-side filtering is checked on
the JSON that leaves the API. Synthetic fixture copy only (never the legacy snapshot or real database)."""
import json
import shutil
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

pytest.importorskip("ortools")

from qoyn_backend.app import create_app                                    # noqa: E402
from qoyn_backend.auth import create_organization, create_user, issue_token  # noqa: E402
from qoyn_backend.db import Database                                       # noqa: E402
from qoyn_backend.portal_api import PortalState                            # noqa: E402
from qoyn_backend.service import EngineService                             # noqa: E402
from qoyn_backend.workflow import Workflow                                 # noqa: E402
from qoyn_projects import allocation as AL                                 # noqa: E402

FIXTURE = Path(__file__).resolve().parents[3] / "packages" / "project-intelligence" / "tests" / "fixtures" / "allocation_synthetic.json"
P1_TEAM, P2_TEAM = {102, 106, 109}, {105, 108, 110}       # optimum on the fixture: P1 web team, P2 ML team


class W:
    def __init__(self, tmp_path, monkeypatch, snapshot=None):
        self.snap = tmp_path / "snapshot.json"
        if snapshot is None:
            shutil.copyfile(FIXTURE, self.snap)
        else:
            self.snap.write_text(json.dumps(snapshot), "utf-8")
        monkeypatch.setattr(AL, "DEFAULT_SNAPSHOT", self.snap)
        self.db = Database(str(tmp_path / "t.db"))
        svc = EngineService(factory=lambda: None)
        self.client = TestClient(create_app(svc, PortalState(lambda: self.db, lambda d: Workflow(d, svc))))
        self.acme, self.other, self.third = (create_organization(self.db, n) for n in ("Acme", "Other", "Third"))
        self.dana = self.h(create_user(self.db, "company", "Dana", self.acme))
        self.eve = self.h(create_user(self.db, "company", "Eve", self.other))
        self.zed = self.h(create_user(self.db, "company", "Zed", self.third))
        self.admin = self.h(create_user(self.db, "admin", "Root"))
        self.student = self.h(create_user(self.db, "student", "Sami"))
        self.link(1, self.acme)
        self.link(2, self.other)

    def link(self, project, org):
        with self.db.tx() as c:
            c.execute("INSERT INTO legacy_project_owners(legacy_project_id, organization_id) VALUES (?, ?) "
                      "ON CONFLICT(legacy_project_id) DO UPDATE SET organization_id = excluded.organization_id", (project, org))

    def h(self, uid):
        return {"Authorization": "Bearer " + issue_token(self.db, uid)}

    def get(self, url, who, status=200):
        r = self.client.get(url, headers=who)
        assert r.status_code == status, r.text
        return r.json()

    def post(self, url, who, status=200, **kw):
        r = self.client.post(url, headers=who, **kw)
        assert r.status_code == status, r.text
        return r.json()


@pytest.fixture()
def w(tmp_path, monkeypatch):
    return W(tmp_path, monkeypatch)


def student_ids(body) -> set:
    """Every legacy student id the analysis exposes, wherever it appears."""
    ids = set(body["fit_matrix"]["students"]) | {u["student_id"] for u in body["unplaced"]} | \
          {u["student_id"] for u in body["not_eligible"]}
    for t in body["teams"]:
        ids |= {m["student_id"] for m in t["members"]} | {k["owner"] for k in t["tasks"]}
        ids |= {x["student_id"] for r in t["requirements"] for x in r["holders"]}
    return ids


def project_ids(body) -> set:
    return ({t["project_id"] for t in body["teams"]} | {p["id"] for p in body["fit_matrix"]["projects"]}
            | {p["project_id"] for p in body["data"]["projects_not_ready"]} | {p["project_id"] for p in body["unstaffed_projects"]}
            | {p["project_id"] for p in body["data"]["ready_project_warnings"]})


# ------------------------------------------------------------------ analysis (GET /v1/allocation)
def test_company_analysis_is_limited_to_its_own_projects_and_candidates(w):
    acme, other = w.get("/v1/allocation", w.dana), w.get("/v1/allocation", w.eve)
    assert project_ids(acme) == {1} and project_ids(other) == {2}
    assert student_ids(acme) == {102, 103, 104, 106, 109}             # P1 team + students with evidence for P1
    assert not student_ids(acme) & P2_TEAM and not student_ids(other) & P1_TEAM
    for body in (acme, other):
        assert body["unplaced"] == [] and body["not_eligible"] == []
        assert all(m["violations"] == [] for m in body["comparison"].values())
        assert body["scope"]["viewer_role"] == "company" and body["scope"]["redacted"]
    raw = json.dumps(acme, ensure_ascii=False)
    assert "Synthetic ML Service" not in raw and "Synthetic Draft Project" not in raw and "ML_PREP" not in raw


def test_company_without_projects_and_students_see_nothing(w):
    body = w.get("/v1/allocation", w.zed)
    assert student_ids(body) == set() and project_ids(body) == set()
    w.get("/v1/allocation", w.student, 403)
    for url in ("/v1/allocation/proposals", "/v1/allocation/proposals/1"):
        w.get(url, w.student, 403)
    assert w.client.get("/v1/allocation").status_code == 401
    assert w.client.get("/v1/allocation", headers={"Authorization": "Bearer qoyn_forged"}).status_code == 401


def test_admin_sees_everything_explicitly(w):
    body = w.get("/v1/allocation", w.admin)
    assert project_ids(body) >= {1, 2, 3, 4, 5, 99} and student_ids(body) >= P1_TEAM | P2_TEAM | {101, 107}
    assert body["scope"] == {"viewer_role": "admin", "organization_id": None, "project_ids": [1, 2, 3],
                             "locked_projects": 0, "locked_students": 0, "redacted": []}


def test_company_view_does_not_mutate_the_shared_cache(w):
    w.get("/v1/allocation", w.dana)
    assert project_ids(w.get("/v1/allocation", w.admin)) >= {1, 2, 3}
    assert project_ids(w.get("/v1/allocation", w.eve)) == {2}


def test_duplicate_title_warning_does_not_reveal_other_project_ids(tmp_path, monkeypatch):
    snap = json.loads(FIXTURE.read_text("utf-8"))
    snap["projects"].append({"id": 6, "title": "Synthetic Web App", "status": "PUBLISHED"})
    snap["tasks"] += [{"id": 60 + k, "project_id": 6, "code": f"DUP{k}", "order": k, "role_key": "fullstack", "skills": ["React"]}
                      for k in (1, 2)]
    w = W(tmp_path, monkeypatch, snapshot=snap)
    warnings = [x for t in w.get("/v1/allocation", w.dana)["data"]["ready_project_warnings"] for x in t["warnings"]]
    assert any(x.startswith("same title as another project") for x in warnings)
    assert not any("6" in x for x in warnings if "same title" in x)
    admin = [x for t in w.get("/v1/allocation", w.admin)["data"]["ready_project_warnings"] for x in t["warnings"]]
    assert any("same title as project(s) 6" in x or "same title as project(s) 1" in x for x in admin)


# ------------------------------------------------------------------ proposals
def test_refresh_result_does_not_reveal_other_companies_locks(w):
    w.post("/v1/allocation/proposals/refresh", w.dana)
    p1 = w.get("/v1/allocation/proposals?status=pending", w.dana)["proposals"][0]
    w.post(f"/v1/allocation/proposals/{p1['id']}/accept", w.dana, json={"version": p1["version"]})
    eve = w.post("/v1/allocation/proposals/refresh", w.eve)
    assert eve["locked_projects"] == [] and eve["locked_students"] == []
    dana = w.post("/v1/allocation/proposals/refresh", w.dana)
    assert dana["locked_projects"] == [1] and set(dana["locked_students"]) == P1_TEAM
    assert w.post("/v1/allocation/proposals/refresh", w.admin)["locked_projects"] == [1]


def test_other_companies_proposals_are_invisible_and_undecidable(w):
    w.post("/v1/allocation/proposals/refresh", w.admin)
    mine = {p["project_id"]: p for p in w.get("/v1/allocation/proposals", w.dana)["proposals"]}
    theirs = {p["project_id"]: p for p in w.get("/v1/allocation/proposals", w.eve)["proposals"]}
    assert set(mine) == {1} and set(theirs) == {2}
    assert w.get("/v1/allocation/proposals", w.dana)["unlinked_project_ids"] == []
    pid = theirs[2]["id"]
    for who in (w.dana, w.zed):
        assert w.get(f"/v1/allocation/proposals/{pid}", who, 404)["error"] == "PROPOSAL_NOT_FOUND"
        for action, body in (("accept", {"version": 1}), ("reject", {"version": 1, "reason": "x"})):
            assert w.post(f"/v1/allocation/proposals/{pid}/{action}", who, 404, json=body)["error"] == "PROPOSAL_NOT_FOUND"
    assert w.db.one("SELECT status FROM allocation_proposals WHERE id = ?", (pid,))["status"] == "pending"
    assert w.post(f"/v1/allocation/proposals/{pid}/accept", w.admin, 403, json={"version": 1})["error"] == "FORBIDDEN_ROLE"


def test_unlinking_revokes_access_atomically(w):
    w.post("/v1/allocation/proposals/refresh", w.dana)
    pid = w.get("/v1/allocation/proposals", w.dana)["proposals"][0]["id"]
    with w.db.tx() as c:
        c.execute("DELETE FROM legacy_project_owners WHERE legacy_project_id = 1")
    assert w.post(f"/v1/allocation/proposals/{pid}/accept", w.dana, 404, json={"version": 1})["error"] == "PROPOSAL_NOT_FOUND"
    assert w.get("/v1/allocation/proposals", w.dana)["proposals"] == []


def test_decider_identity_is_hidden_from_another_organisation(w):
    w.post("/v1/allocation/proposals/refresh", w.dana)
    p = w.get("/v1/allocation/proposals", w.dana)["proposals"][0]
    w.post(f"/v1/allocation/proposals/{p['id']}/reject", w.dana, json={"version": 1, "reason": "no"})
    w.link(1, w.other)                                                   # project re-assigned by an admin
    d = w.get(f"/v1/allocation/proposals/{p['id']}", w.eve)["decision"]
    assert (d["decided_by"], d["decided_by_user_id"]) == ("another organisation", 0)


# ------------------------------------------------------------------ no re-allocation of accepted teams
def test_accepted_students_and_project_are_never_reallocated(w):
    w.post("/v1/allocation/proposals/refresh", w.dana)
    p1 = w.get("/v1/allocation/proposals", w.dana)["proposals"][0]
    w.post(f"/v1/allocation/proposals/{p1['id']}/accept", w.dana, json={"version": 1})
    admin = w.get("/v1/allocation", w.admin)
    assert 1 not in {t["project_id"] for t in admin["teams"]}
    assert not student_ids(admin) & P1_TEAM                              # gone from teams, matrix and lists
    assert admin["scope"]["locked_projects"] == 1 and admin["scope"]["locked_students"] == 3
    w.post("/v1/allocation/proposals/refresh", w.admin)
    for p in w.get("/v1/allocation/proposals?status=pending", w.admin)["proposals"]:
        assert p["project_id"] != 1 and not {m["student_id"] for m in p["members"]} & P1_TEAM


def test_second_acceptance_for_a_project_is_a_clean_conflict(w):
    w.post("/v1/allocation/proposals/refresh", w.dana)
    p1 = w.get("/v1/allocation/proposals", w.dana)["proposals"][0]
    w.post(f"/v1/allocation/proposals/{p1['id']}/accept", w.dana, json={"version": 1})
    run = w.db.one("SELECT id FROM allocation_runs ORDER BY id DESC LIMIT 1")["id"]
    team = json.dumps({"metrics": p1["metrics"], "warnings": [], "task_owners": [], "members": []})
    with w.db.tx() as c:                                                 # a pending one that should not exist
        pid = c.execute("INSERT INTO allocation_proposals(run_id, legacy_project_id, project_title, version, content_sha256, team_json) "
                        "VALUES (?, 1, 't', 2, 'z', ?)", (run, team)).lastrowid
    assert w.post(f"/v1/allocation/proposals/{pid}/accept", w.dana, 409, json={"version": 2})["error"] == "PROJECT_ALREADY_ACCEPTED"
