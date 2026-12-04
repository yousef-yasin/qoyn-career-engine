"""Company review of allocation proposals: persistence, permissions, ownership, accept/reject, duplicate and stale
decisions. Runs on a temporary COPY of the synthetic fixture (never the legacy snapshot)."""
import hashlib
import json
import shutil
import sqlite3
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

pytest.importorskip("ortools")

from qoyn_backend import admin                                             # noqa: E402
from qoyn_backend.app import create_app                                    # noqa: E402
from qoyn_backend.auth import create_organization, create_user, issue_token  # noqa: E402
from qoyn_backend.db import Database                                       # noqa: E402
from qoyn_backend.portal_api import PortalState                            # noqa: E402
from qoyn_backend.service import EngineService                             # noqa: E402
from qoyn_backend.workflow import Workflow                                 # noqa: E402
from qoyn_projects import allocation as AL                                 # noqa: E402
from qoyn_shared.allocation import AllocationProposal, ProposalList       # noqa: E402

FIXTURE = Path(__file__).resolve().parents[3] / "packages" / "project-intelligence" / "tests" / "fixtures" / "allocation_synthetic.json"
BASE = "/v1/allocation/proposals"


class World:
    def __init__(self, tmp_path, monkeypatch):
        self.snap = tmp_path / "snapshot.json"
        shutil.copyfile(FIXTURE, self.snap)
        monkeypatch.setattr(AL, "DEFAULT_SNAPSHOT", self.snap)
        self.db_path = str(tmp_path / "t.db")
        self.db = Database(self.db_path)
        self.client = self.app(self.db)
        self.acme, self.other = create_organization(self.db, "Acme"), create_organization(self.db, "Other")
        self.dana_id = create_user(self.db, "company", "Dana", self.acme)
        self.dana = self.h(self.dana_id)
        self.eve = self.h(create_user(self.db, "company", "Eve", self.other))
        self.admin = self.h(create_user(self.db, "admin", "Root"))
        self.student = self.h(create_user(self.db, "student", "Sami"))
        assert admin.main(["--db", self.db_path, "link-legacy-project", "--project", "1", "--org", str(self.acme)]) == 0

    @staticmethod
    def app(db):
        svc = EngineService(factory=lambda: None)
        return TestClient(create_app(svc, PortalState(lambda: db, lambda d: Workflow(d, svc))))

    def h(self, uid):
        return {"Authorization": "Bearer " + issue_token(self.db, uid)}

    def call(self, method, url, who, status=200, **kw):
        r = self.client.request(method, url, headers=who, **kw)
        assert r.status_code == status, (r.status_code, r.text)
        return r.json()

    def refresh(self, who=None):
        return self.call("POST", f"{BASE}/refresh", who or self.dana)

    def mine(self, who=None, status="pending"):
        return {p["project_id"]: p for p in self.call("GET", f"{BASE}?status={status}", who or self.dana)["proposals"]}


@pytest.fixture()
def w(tmp_path, monkeypatch):
    return World(tmp_path, monkeypatch)


# ------------------------------------------------------------------ persistence
def test_refresh_persists_proposals_with_members_tasks_and_evidence(w):
    r = w.refresh()
    assert (r["created"], r["superseded"], r["unchanged"]) == (1, 0, 0) and r["solver_status"] == "OPTIMAL"   # Acme's P1 only
    assert (lambda a: (a["created"], a["unchanged"]))(w.refresh(w.admin)) == (0, 2)                         # admin: all
    assert r["snapshot_sha256"] == hashlib.sha256(w.snap.read_bytes()).hexdigest()
    p = w.mine()[1]
    AllocationProposal.model_validate(p)
    assert (p["version"], p["status"], p["can_decide"]) == (1, "pending", True)
    assert sorted(m["student_id"] for m in p["members"]) == [102, 106, 109]
    assert {t["task_code"] for t in p["task_owners"]} == {"WEB_UI", "WEB_STYLE", "WEB_DB"}
    assert p["members"][0]["evidence"][0]["state"] == "unverified"
    rows = w.db.q("SELECT legacy_student_id FROM allocation_proposal_members m JOIN allocation_proposals p ON p.id = m.proposal_id "
                  "WHERE p.legacy_project_id = 1 ORDER BY 1")
    assert [x["legacy_student_id"] for x in rows] == [102, 106, 109]


def test_refresh_is_idempotent(w):
    w.refresh()
    assert (lambda r: (r["created"], r["unchanged"]))(w.refresh()) == (0, 1)


def test_decision_survives_a_new_app_instance(w):
    w.refresh()
    p = w.mine()[1]
    w.call("POST", f"{BASE}/{p['id']}/accept", w.dana, json={"version": 1})
    fresh = World.app(Database(w.db_path))
    got = fresh.get(f"{BASE}/{p['id']}", headers=w.dana).json()
    assert got["status"] == "accepted" and got["decision"]["decided_by"] == "Dana"


# ------------------------------------------------------------------ permissions and ownership
def test_permissions(w):
    w.refresh()
    pid = w.mine()[1]["id"]
    assert w.client.get(BASE).status_code == 401
    assert w.client.get(BASE, headers=w.student).status_code == 403
    assert w.client.post(f"{BASE}/refresh", headers=w.student).status_code == 403
    assert w.client.post(f"{BASE}/{pid}/accept", headers=w.student, json={"version": 1}).status_code == 403
    r = w.client.post(f"{BASE}/{pid}/accept", headers=w.admin, json={"version": 1})      # admin views, never decides
    assert (r.status_code, r.json()["error"]) == (403, "FORBIDDEN_ROLE")


def test_company_sees_and_decides_only_its_own_projects(w):
    w.refresh()
    assert set(w.mine()) == {1}                                         # P2 is not linked to Acme
    assert w.mine(w.eve) == {}                                          # Other owns nothing yet
    admin_view = ProposalList.model_validate(w.call("GET", BASE, w.admin))
    assert {p.project_id for p in admin_view.proposals} == {1, 2} and admin_view.unlinked_project_ids == [2]
    assert not any(p.can_decide for p in admin_view.proposals)
    p1 = w.mine()[1]["id"]
    p2 = next(p.id for p in admin_view.proposals if p.project_id == 2)
    for who, pid in ((w.eve, p1), (w.dana, p2)):
        assert w.client.get(f"{BASE}/{pid}", headers=who).status_code == 404
        r = w.client.post(f"{BASE}/{pid}/accept", headers=who, json={"version": 1})
        assert (r.status_code, r.json()["error"]) == (404, "PROPOSAL_NOT_FOUND")
    assert w.db.one("SELECT status FROM allocation_proposals WHERE id = ?", (p1,))["status"] == "pending"


# ------------------------------------------------------------------ accept / reject
def test_accept_records_decision_and_audit(w):
    w.refresh()
    p = w.mine()[1]
    got = w.call("POST", f"{BASE}/{p['id']}/accept", w.dana, json={"version": 1})
    d = got["decision"]
    assert got["status"] == "accepted" and not got["can_decide"]
    assert (d["decision"], d["decided_by_user_id"], d["organization_id"], d["rejection_reason"]) == ("accepted", w.dana_id, w.acme, None)
    assert d["decided_at"]
    audit = w.db.one("SELECT user_id, detail_json FROM audit_log WHERE action = 'allocation.accept'")
    assert audit["user_id"] == w.dana_id and json.loads(audit["detail_json"])["project_id"] == 1


def test_reject_with_reason_is_not_reproposed(w):
    w.refresh()
    p = w.mine()[1]
    got = w.call("POST", f"{BASE}/{p['id']}/reject", w.dana, json={"version": 1, "reason": "  need a SQL owner  "})
    assert got["status"] == "rejected" and got["decision"]["rejection_reason"] == "need a SQL owner"
    r = w.refresh()
    assert r["created"] == 0 and 1 not in w.mine()                      # same team on same data is not re-proposed
    long = w.client.post(f"{BASE}/{p['id']}/reject", headers=w.dana, json={"version": 1, "reason": "x" * 2001})
    assert long.status_code == 422


def test_duplicate_decisions_are_refused(w):
    w.refresh()
    pid = w.mine()[1]["id"]
    w.call("POST", f"{BASE}/{pid}/accept", w.dana, json={"version": 1})
    for action in ("accept", "reject"):
        r = w.client.post(f"{BASE}/{pid}/{action}", headers=w.dana, json={"version": 1})
        assert (r.status_code, r.json()["error"]) == (409, "PROPOSAL_ALREADY_DECIDED")
    assert w.db.one("SELECT COUNT(*) n FROM audit_log WHERE action LIKE 'allocation.accept'")["n"] == 1


# ------------------------------------------------------------------ stale proposals
def test_wrong_version_is_stale(w):
    w.refresh()
    pid = w.mine()[1]["id"]
    r = w.client.post(f"{BASE}/{pid}/accept", headers=w.dana, json={"version": 2})
    assert (r.status_code, r.json()["error"]) == (409, "PROPOSAL_STALE")


def test_changed_snapshot_makes_pending_proposal_stale(w):
    w.refresh()
    old = w.mine()[1]
    snap = json.loads(w.snap.read_text("utf-8"))                          # the temporary COPY only
    snap["user_skills"].append({"user_id": 103, "skill_id": 9010, "skill": "SQL", "source": "profile_wizard", "level": "Advanced"})
    w.snap.write_text(json.dumps(snap), "utf-8")
    r = w.client.post(f"{BASE}/{old['id']}/accept", headers=w.dana, json={"version": 1})
    assert (r.status_code, r.json()["error"]) == (409, "PROPOSAL_STALE")
    w.refresh()
    new = w.mine()[1]
    assert new["version"] == 2 and new["id"] != old["id"]
    superseded = w.mine(status="superseded")[1]
    assert superseded["id"] == old["id"] and superseded["superseded_at"]
    r = w.client.post(f"{BASE}/{old['id']}/accept", headers=w.dana, json={"version": 1})
    assert (r.status_code, r.json()["error"]) == (409, "PROPOSAL_STALE")
    assert w.call("POST", f"{BASE}/{new['id']}/accept", w.dana, json={"version": 2})["status"] == "accepted"


def test_missing_snapshot_blocks_acceptance(w):
    w.refresh()
    pid = w.mine()[1]["id"]
    w.snap.unlink()
    r = w.client.post(f"{BASE}/{pid}/accept", headers=w.dana, json={"version": 1})
    assert (r.status_code, r.json()["error"]) == (409, "PROPOSAL_STALE")


# ------------------------------------------------------------------ accepted teams are authoritative
def test_accepted_team_is_locked_out_of_later_runs(w):
    w.refresh()
    w.call("POST", f"{BASE}/{w.mine()[1]['id']}/accept", w.dana, json={"version": 1})
    r = w.refresh()
    assert r["locked_projects"] == [1] and r["locked_students"] == [102, 106, 109]
    rows = w.db.q("SELECT status FROM allocation_proposals WHERE legacy_project_id = 1")
    assert [x["status"] for x in rows] == ["accepted"]                   # never re-proposed or superseded
    for p in w.call("GET", BASE, w.admin)["proposals"]:
        if p["status"] == "pending":
            assert not {m["student_id"] for m in p["members"]} & {102, 106, 109}


def test_student_already_accepted_elsewhere_blocks_acceptance(w):
    w.refresh()
    w.call("POST", f"{BASE}/{w.mine()[1]['id']}/accept", w.dana, json={"version": 1})
    run = w.db.one("SELECT id FROM allocation_runs ORDER BY id DESC LIMIT 1")["id"]
    team = {"metrics": w.mine(status="accepted")[1]["metrics"], "warnings": [], "task_owners": [],
            "members": [{"student_id": 102, "fit_score": 10.0, "evidence": []}, {"student_id": 104, "fit_score": 10.0, "evidence": []}]}
    with w.db.tx() as c:                                                 # e.g. a proposal made before that acceptance
        pid = c.execute("INSERT INTO allocation_proposals(run_id, legacy_project_id, project_title, version, content_sha256, team_json) "
                        "VALUES (?, 3, 'Ops', 1, 'x', ?)", (run, json.dumps(team))).lastrowid
        c.executemany("INSERT INTO allocation_proposal_members VALUES (?, ?, 10)", [(pid, 102), (pid, 104)])
        c.execute("INSERT INTO legacy_project_owners(legacy_project_id, organization_id) VALUES (3, ?)", (w.acme,))
    assert w.mine()[3]["conflicts"] == [102]
    r = w.client.post(f"{BASE}/{pid}/accept", headers=w.dana, json={"version": 1})
    assert (r.status_code, r.json()["error"]) == (409, "STUDENT_ALREADY_ACCEPTED")


def test_database_allows_one_pending_and_one_accepted_per_project(w):
    w.refresh()
    run = w.db.one("SELECT id FROM allocation_runs")["id"]
    with pytest.raises(sqlite3.IntegrityError):
        with w.db.tx() as c:
            c.execute("INSERT INTO allocation_proposals(run_id, legacy_project_id, project_title, version, content_sha256, team_json) "
                      "VALUES (?, 1, 't', 9, 'y', '{}')", (run,))
    with pytest.raises(sqlite3.IntegrityError):                          # decided without who/when
        with w.db.tx() as c:
            c.execute("UPDATE allocation_proposals SET status = 'accepted' WHERE legacy_project_id = 1")


def test_original_fixture_is_never_modified(w):
    before = hashlib.sha256(FIXTURE.read_bytes()).hexdigest()
    w.refresh()
    assert hashlib.sha256(FIXTURE.read_bytes()).hexdigest() == before
