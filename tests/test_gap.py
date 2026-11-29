import json

import pytest

from qoyn_skill_intelligence import SkillGapAnalyzer, analyze_skill_gap, readiness_band
from qoyn_skill_intelligence.cli import main

LEGACY_KEYS = {"ok", "user_id", "target_role_key", "student_skills", "required_skills_count",
               "matched_skills", "missing_skills", "coverage_score", "gap_score", "top_missing_skills"}


@pytest.fixture(scope="module")
def an():
    return SkillGapAnalyzer()


def test_legacy_response_contract(an):
    r = an.analyze("ml_engineer", ["python"], user_id=7)
    assert LEGACY_KEYS <= r.keys()
    assert r["ok"] is True and r["user_id"] == 7
    for item in r["matched_skills"] + r["missing_skills"]:
        assert {"skill_name", "weight"} <= item.keys()


def test_missing_role_key(an):
    assert an.analyze("", ["python"]) == {"ok": False, "error": "target_role_key is required"}


def test_unknown_role(an):
    r = an.analyze("astronaut", ["python"])
    assert r["ok"] is False and r["error"] == "NO_ROLE_SKILLS_FOUND"
    assert "ml_engineer" in r["available_roles"]


def test_full_coverage(an):
    role = an.roles.get("pentester")
    r = an.analyze("pentester", [req.skill_id for req in role.requirements])
    assert r["coverage_score"] == 1.0 and r["gap_score"] == 0.0
    assert r["missing_skills"] == [] and r["readiness_band"] == "job_ready"


def test_no_skills(an):
    r = an.analyze("fullstack", [])
    assert r["coverage_score"] == 0.0 and r["readiness_band"] == "beginner"
    assert set(r["core_missing"]) == {"html", "css", "javascript"}


def test_java_does_not_cover_javascript(an):
    # Legacy skills_similar("java", "javascript") was True via substring match.
    r = an.analyze("frontend_developer", ["java"])
    assert "javascript" in [m["skill_id"] for m in r["missing_skills"]]


def test_implied_credit(an):
    r = an.analyze("backend_developer", ["postgresql"])
    sql = next(m for m in r["matched_skills"] if m["skill_id"] == "sql")
    assert sql["match_type"] == "implied" and sql["matched_by"] == "postgresql"


def test_related_partial_credit(an):
    r = an.analyze("fullstack", ["postgresql"])
    mysql = next(m for m in r["partial_skills"] if m["skill_id"] == "mysql")
    assert mysql["credit"] == 0.5
    assert "mysql" in r["learning_priorities"]


def test_weighted_coverage_math(an):
    # ml_engineer total weight: core 2x3 + important 6x2 + nice 3x1 = 21; python core -> 3/21
    r = an.analyze("ml_engineer", ["python"])
    assert r["coverage_score"] == round(3 / 21, 4)


def test_missing_sorted_by_weight(an):
    r = an.analyze("ml_engineer", [])
    weights = [m["weight"] for m in r["missing_skills"]]
    assert weights == sorted(weights, reverse=True)


def test_profile_text_merges_with_declared(an):
    r = an.analyze("data_analyst", "Excel", profile_text="I write SQL daily and build Power BI dashboards.")
    assert {"excel", "sql", "power_bi"} <= set(r["student_skills"])
    assert r["declared_skills"] == ["excel"]
    viz = next(m for m in r["matched_skills"] if m["skill_id"] == "data_visualization")
    assert viz["match_type"] == "implied"


def test_rank_roles(an):
    ranked = an.rank_roles(["html", "css", "javascript", "react", "typescript", "git"], top_k=3)
    assert ranked[0]["role_key"] == "frontend_developer"
    assert len(ranked) == 3


@pytest.mark.parametrize("cov,band", [(0.0, "beginner"), (0.4, "developing"),
                                      (0.65, "nearly_ready"), (0.85, "job_ready"), (1.0, "job_ready")])
def test_readiness_band(cov, band):
    assert readiness_band(cov) == band


def test_functional_entry_point():
    assert analyze_skill_gap("pentester", "linux, networking")["ok"] is True


def test_cli_gap(capsys):
    assert main(["gap", "--role", "ml_engineer", "--skills", "python, sql"]) == 0
    out = json.loads(capsys.readouterr().out)
    assert out["target_role_key"] == "ml_engineer"


def test_cli_unknown_role_exit_code(capsys):
    assert main(["gap", "--role", "nope"]) == 1


def test_cli_extract(capsys):
    assert main(["extract", "Docker and Kubernetes on AWS"]) == 0
    out = {m["skill_id"] for m in json.loads(capsys.readouterr().out)}
    assert out == {"docker", "kubernetes", "aws"}
