"""GET /v1/allocation: auth + typed contract, on the SYNTHETIC fixture (never the legacy snapshot)."""
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

pytest.importorskip("ortools")

from qoyn_backend.app import create_app                                   # noqa: E402
from qoyn_backend.auth import create_organization, create_user, issue_token  # noqa: E402
from qoyn_backend.db import Database                                       # noqa: E402
from qoyn_backend.portal_api import PortalState                            # noqa: E402
from qoyn_backend.service import EngineService                             # noqa: E402
from qoyn_backend.workflow import Workflow                                 # noqa: E402
from qoyn_projects import allocation as AL                                 # noqa: E402
from qoyn_shared.allocation import AllocationResponse                      # noqa: E402

FIXTURE = Path(__file__).resolve().parents[3] / "packages" / "project-intelligence" / "tests" / "fixtures" / "allocation_synthetic.json"


@pytest.fixture()
def world(tmp_path, monkeypatch):
    monkeypatch.setattr(AL, "DEFAULT_SNAPSHOT", FIXTURE)
    db = Database(str(tmp_path / "t.db"))
    svc = EngineService(factory=lambda: None)
    client = TestClient(create_app(svc, PortalState(lambda: db, lambda d: Workflow(d, svc))))
    org = create_organization(db, "Acme")
    auth = lambda uid: {"Authorization": "Bearer " + issue_token(db, uid)}  # noqa: E731
    return (client, auth(create_user(db, "company", "Dana", org)), auth(create_user(db, "student", "Sami")),
            auth(create_user(db, "admin", "Root")))


def test_allocation_requires_company_or_admin(world):
    client, _, student, _ = world
    assert client.get("/v1/allocation").status_code == 401
    assert client.get("/v1/allocation", headers=student).status_code == 403


def test_allocation_returns_typed_proposal_to_admin(world):
    client, _, _, admin_h = world
    r = client.get("/v1/allocation", headers=admin_h)
    assert r.status_code == 200, r.text
    body = AllocationResponse.model_validate(r.json())
    assert body.decision.status == "PROPOSAL" and body.decision.final_decision_by == "company"
    assert body.checks.consistent and body.scope.viewer_role == "admin" and body.scope.redacted == []
    assert {s.student_id for s in body.not_eligible} == {101, 107}


def test_company_without_linked_projects_sees_no_student_or_project_detail(world):
    client, company, _, _ = world
    body = AllocationResponse.model_validate(client.get("/v1/allocation", headers=company).json())
    assert body.teams == [] and body.unplaced == [] and body.not_eligible == [] and body.unstaffed_projects == []
    assert body.fit_matrix.students == [] and body.fit_matrix.projects == [] and body.data.projects_not_ready == []
    assert body.scope.viewer_role == "company" and body.scope.project_ids == [] and body.scope.redacted
