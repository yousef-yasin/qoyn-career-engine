"""Contract models: request validation and response parsing (synthetic payloads only)."""
import pytest
from pydantic import ValidationError

from qoyn_shared import (AnalyzeRequest, AnalyzeResponse, ProfileSkillsResponse, RecommendRequest,
                         RecommendResponse)


def test_request_defaults_and_limits():
    r = RecommendRequest(text="Python, SQL, Docker")
    assert (r.top_k, r.scoring, r.lang, r.declared_skills) == (10, "bm25", "en", [])
    for bad in ({"top_k": 0}, {"top_k": 101}, {"lang": "fr"}, {"scoring": "magic"}, {"unknown_field": 1}):
        with pytest.raises(ValidationError):
            RecommendRequest(text="x", **bad)
    with pytest.raises(ValidationError):
        AnalyzeRequest(text="x")                       # occupation_uri is required


def test_profile_skills_response_parses_engine_shape():
    payload = {"skills": [{"esco_uri": "s:1", "label": "robotics", "also_matches": [], "confidence": 0.6,
                           "demonstrated": True, "explicit": True, "status": "explicit", "cautions": [],
                           "evidence": [{"kind": "label_match", "source_id": "profile", "locator": "7-15",
                                         "quote": "Robotics", "strength": 0.6, "evidence_type": "explicit_list"}]}],
               "distinct_skills": 1, "linked_concepts": 1, "calibration_domain": "job-ad"}
    r = ProfileSkillsResponse.model_validate(payload)
    assert r.skills[0].evidence[0].locator == "7-15"


def test_recommend_response_abstained_and_answered():
    assert RecommendResponse(abstained=True, answer=None, occupations=[]).occupations == []
    r = RecommendResponse.model_validate({
        "abstained": False,
        "answer": {"answer_level": "family", "top1_margin": 0.02, "family_isco4": "2511",
                   "family_share_top10": 0.4, "answer_reason": "top-1 margin below threshold"},
        "occupations": [{"occupation_uri": "o:1", "label": "x", "isco_group": "2511", "score": 1.0,
                         "essential_demonstrated": 2, "essential_total": 9, "sources": ["esco"]}]})
    assert r.answer.answer_level == "family"


def test_analyze_response_requires_known_verdict():
    base = {"occupation": {"uri": "o:1", "label": "x"}, "verdict": "assessed", "expected_coverage": 0.3,
            "counts": {"demonstrated": 1}, "gaps": [], "requirements": [], "linked_skills": 3,
            "distinct_skills": 3, "linker": "stub", "citations": [], "caveats": []}
    assert AnalyzeResponse.model_validate(base).verdict == "assessed"
    with pytest.raises(ValidationError):
        AnalyzeResponse.model_validate({**base, "verdict": "maybe"})
