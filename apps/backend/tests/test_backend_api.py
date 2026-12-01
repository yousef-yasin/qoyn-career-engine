"""Backend API tests: real EscoCareerEngine on a small synthetic ESCO-like store (no embedding model).

Covers routing, request validation, error mapping, the engine->contract mapping (drift check) and
the committed OpenAPI snapshot used by frontend developers.
"""
import json
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

from qoyn_backend.app import create_app
from qoyn_backend.service import EngineService
from qoyn_career.analysis.esco_engine import EscoCareerEngine
from qoyn_career.kg.esco_store import EscoStore
from qoyn_shared import AnalyzeResponse, AnswerLevel, OccupationMatch, ProfileSkillsResponse, Skill

S = "s:"
SKILLS = [{"uri": S + n, "label": {"en": lab}, "alt": {}, "broader": []} for n, lab in
          [("rob", "robotics"), ("ml", "machine learning"), ("stat", "statistics"), ("git", "Git"),
           ("css", "CSS"), ("js", "JavaScript")]]
OCCS = [{"uri": "o:ds", "label": {"en": "data scientist"}, "isco_group": "2511",
         "essential_skills": [S + "ml", S + "stat", S + "git"], "optional_skills": [S + "rob"]},
        {"uri": "o:web", "label": {"en": "web developer"}, "isco_group": "2513",
         "essential_skills": [S + "css", S + "js", S + "git"], "optional_skills": []}]
PROFILE = "Skills: Machine learning, Statistics, Git, Robotics"
SNAPSHOT = Path(__file__).resolve().parents[3] / "packages" / "shared" / "schemas" / "openapi.json"


def toy_engine():
    return EscoCareerEngine(EscoStore(SKILLS, OCCS, denylist=frozenset()), None, crosswalk={})


@pytest.fixture()
def client():
    return TestClient(create_app(EngineService(factory=toy_engine)))


def test_health_reports_lazy_engine(client):
    r = client.get("/health")
    assert r.status_code == 200 and r.json() == {"status": "ok", "api_version": "v1",
                                                 "engine_loaded": False, "linker": None}


def test_profile_skills(client):
    r = client.post("/v1/profile/skills", json={"text": PROFILE})
    assert r.status_code == 200
    body = r.json()
    labels = {s["label"]: s for s in body["skills"]}
    assert labels["robotics"]["explicit"] and labels["robotics"]["status"] == "explicit"
    assert body["distinct_skills"] == 4 and "job-ad" in body["calibration_domain"]
    ev = labels["robotics"]["evidence"][0]
    assert PROFILE[slice(*map(int, ev["locator"].split("-")))] == ev["quote"]   # spans index the submitted text
    assert client.get("/health").json()["engine_loaded"] is True


def test_recommend_ranks_and_reports_answer_level(client):
    r = client.post("/v1/occupations/recommend", json={"text": PROFILE, "top_k": 5})
    assert r.status_code == 200
    body = r.json()
    assert body["abstained"] is False and body["occupations"][0]["occupation_uri"] == "o:ds"
    assert body["answer"]["answer_level"] in ("exact", "family", "abstain") and body["answer"]["answer_reason"]


def test_recommend_abstains_on_thin_evidence(client):
    r = client.post("/v1/occupations/recommend", json={"text": "Skills: Git"})
    assert r.status_code == 200 and r.json() == {"abstained": True, "answer": None, "occupations": []}


def test_analyze_and_unknown_occupation(client):
    r = client.post("/v1/occupations/analyze", json={"text": PROFILE, "occupation_uri": "o:ds"})
    assert r.status_code == 200
    body = r.json()
    assert body["verdict"] == "assessed" and body["occupation"]["label"] == "data scientist"
    assert {q["status"] for q in body["requirements"]} <= {"demonstrated", "weak_evidence", "not_demonstrated"}
    r = client.post("/v1/occupations/analyze", json={"text": PROFILE, "occupation_uri": "o:nope"})
    assert r.status_code == 404 and r.json()["error"] == "UNKNOWN_OCCUPATION"


@pytest.mark.parametrize("path,payload", [
    ("/v1/profile/skills", {"text": "x", "lang": "fr"}),
    ("/v1/profile/skills", {"text": "x", "unexpected": 1}),
    ("/v1/occupations/recommend", {"text": "x", "top_k": 0}),
    ("/v1/occupations/analyze", {"text": "x"}),
])
def test_request_validation(client, path, payload):
    assert client.post(path, json=payload).status_code == 422


def test_engine_unavailable_maps_to_503():
    def broken():
        raise FileNotFoundError("ESCO dump missing")
    r = TestClient(create_app(EngineService(factory=broken))).post("/v1/profile/skills", json={"text": "x"})
    assert r.status_code == 503 and r.json()["error"] == "ENGINE_UNAVAILABLE"


def test_contract_declares_every_engine_field():
    """Drift check: a new engine output field must be added to packages/shared before it reaches the API."""
    eng = toy_engine()
    ps = eng.profile_skills(PROFILE)
    assert set(ps) <= set(ProfileSkillsResponse.model_fields)
    assert set(ps["skills"][0]) <= set(Skill.model_fields)
    top = eng.recommend(PROFILE)[0]
    assert set(top) <= set(OccupationMatch.model_fields) | set(AnswerLevel.model_fields)
    assert set(eng.analyze("o:ds", PROFILE)) <= set(AnalyzeResponse.model_fields)


def test_openapi_snapshot_is_current():
    """packages/shared/schemas/openapi.json must match the app (regenerate: python apps/backend/scripts/export_openapi.py)."""
    current = json.loads(json.dumps(create_app(EngineService(factory=toy_engine)).openapi(), sort_keys=True))
    assert json.loads(SNAPSHOT.read_text("utf-8")) == current
