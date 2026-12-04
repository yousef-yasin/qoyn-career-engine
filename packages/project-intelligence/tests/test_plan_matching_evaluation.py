import json

import pytest

from pi_testkit import ScriptedLLM, envelope
from qoyn_projects import agents as A
from qoyn_projects import blueprint as B
from qoyn_projects import clarify as C
from qoyn_projects import evaluation as E
from qoyn_projects import matching as M
from qoyn_projects.llm import LLMResult


def envs(**over):
    out = {}
    for aid in A.AGENT_ORDER:
        e = json.loads(envelope(aid))
        if aid in over:
            e["output"] = over[aid]
        out[aid] = A.normalize_envelope(e, aid)
    return out


# ------------------------------------------------------------------ decomposition
def test_plan_normalises_roles_orders_by_dependency_and_builds_rubrics():
    plan = B.compile_plan(envs(), normalize_skills=lambda names: {"Python": ("s:py", "Python")})
    t = {x.task_code: x for x in plan.tasks}
    assert [x.task_code for x in plan.tasks] == ["T-API", "T-ML"]
    assert t["T-API"].role_key == "fullstack" and t["T-ML"].role_key == "ml_engineer"
    assert t["T-API"].workload_hours == 20 and t["T-ML"].workload_hours == 40 and plan.total_workload_hours == 60
    assert t["T-API"].required_skills[0].esco_uri == "s:py" and t["T-API"].required_skills[1].esco_uri is None
    rub = t["T-API"].rubric
    assert sum(c.weight for c in rub) == pytest.approx(1.0, abs=1e-3)
    assert [c.kind for c in rub].count("acceptance") == 2 and sum(c.weight for c in rub if c.kind == "skill") == pytest.approx(0.3, abs=1e-3)
    assert plan.issues == [] and [m.key for m in plan.milestones] == ["M1", "M2"]


def test_plan_resolves_invalid_agent_output_and_records_every_fix():
    out = json.loads(envelope("agent_11_delivery"))["output"]
    out["tasks"] = [
        {"task_code": "A", "title": "a", "role_key": "project_manager", "milestone_key": "M9", "dependencies": ["B", "A", "ZZ"],
         "required_skills": [], "requirement_ids": ["FR-1", "FR-404"]},
        {"task_code": "B", "title": "b", "role_key": "pentester", "milestone_key": "M1", "dependencies": ["A"],
         "required_skills": ["Burp Suite"], "requirement_ids": ["FR-2"]},
        {"task_code": "B", "title": "dup", "role_key": "pentester", "milestone_key": "M1", "required_skills": ["x"], "requirement_ids": ["FR-2"]}]
    plan = B.compile_plan(envs(agent_11_delivery=out))
    titles = [i.title for i in plan.issues]
    for t in ("Unrecognized task role_key", "Dangling milestone reference on task", "Self-dependency on task",
              "Dangling task dependency", "Circular task dependency", "Task has no required skills",
              "Dangling requirement reference on task"):
        assert t in titles, t
    assert "Duplicate task code" not in titles                                # original: renamed silently (B -> B_2)
    t = {x.task_code: x for x in plan.tasks}
    assert t["A"].role_key == "fullstack" and t["A"].milestone_key == "M0" and t["A"].requirement_ids == ["FR-01"]      # original renumbering
    assert not (t["A"].dependencies and t["B"].dependencies)                 # the cycle is broken
    assert "B_2" in t and t["B"].required_skills == []       # original: plain-string skills are not skill objects
    assert B.topo_sort(list(t), {k: v.dependencies for k, v in t.items()})[1] == []


def test_clarification_questions_from_brief_and_agent_unknowns():
    q = C.brief_questions(A.ProjectBrief(title="x", brief="short"))
    fields = {x["field"] for x in q}
    assert {"brief", "goals", "expected_deliverables", "deadline"} <= fields and all(x["blocking"] for x in q if x["field"] == "deadline")
    answered = A.ProjectBrief(title="x", brief="short", clarifications=[{"question": "What is the deadline or expected duration?", "answer": "June"}])
    assert "deadline" not in {x["field"] for x in C.brief_questions(answered)}
    e = envs()
    e["agent_01_product"].unknowns = ["Which ERP is used?"]
    e["agent_05_data"].unknowns = ["which ERP is used"]
    assert [x["question"] for x in C.agent_questions(e)] == ["Which ERP is used?"]


# ------------------------------------------------------------------ matching
def _student(i, role="fullstack", skills=(), hours=10, committed=0, readiness=None):
    return M.StudentProfile(i, f"s{i}", path_role_key=role, skills=[M.StudentSkill(k, k, v) for k, v in skills],
                            weekly_hours=hours, committed_hours=committed, readiness=readiness)


TASK = M.TaskNeed(1, "T-API", "fullstack", [{"key": "s:py", "label": "Python", "weight": 2}, {"key": "s:sql", "label": "SQL", "weight": 1}],
                  workload_hours=20, weeks_available=4)


def test_role_is_not_a_gate_and_availability_is_a_hard_filter():
    """Eligibility = recorded evidence + capacity. A role mismatch does not exclude; too few hours does."""
    r = M.rank([_student(1, "pentester", [("s:py", True)]), _student(2, skills=[("s:py", True)], hours=4),
                _student(3, skills=[("s:py", False)])], TASK)
    assert [x["student_id"] for x in r] == [1, 3] and r[0]["required_hours_per_week"] == 5.0   # verified beats role


def test_skill_coverage_is_weighted_evidence_and_gaps_are_explained():
    """Coverage = weighted share of the task's skills with recorded evidence (Python 2 + SQL 1); claimed skills count
    as unverified evidence; verification is reported per matched skill and only breaks ties."""
    r = M.rank([_student(1, skills=[("s:py", False), ("s:sql", False)]), _student(2, skills=[("s:py", True)])], TASK)
    assert [x["student_id"] for x in r] == [1, 2]                                  # coverage before verification
    assert r[0]["components"]["skills"] == pytest.approx(1.0) and r[1]["components"]["skills"] == pytest.approx(0.6667)
    assert r[1]["missing_skills"] == ["SQL"] and r[1]["matched_skills"] == [{"label": "Python", "verified": True}]


def test_loosely_related_skill_names_are_not_evidence():
    """The shared evidence rule (same as allocation): exact or more specific names count; broader/related do not."""
    t = M.TaskNeed(9, "T-9", "fullstack", [{"key": "name:rest api", "label": "REST API", "name": "REST API", "weight": 1},
                                            {"key": "name:java", "label": "Java", "name": "Java", "weight": 1}], 8)
    s = M.StudentProfile(1, "x", "fullstack", "", [M.StudentSkill("name:api", "api", False),
                                                  M.StudentSkill("name:javascript", "JavaScript", False)], weekly_hours=10)
    f = M.task_fit(s, t)
    assert f["score"] == 0.0 and not M.is_eligible(s, t, f) and f["missing"] == ["REST API", "Java"]
    assert [(h["requirement"], h["match"]) for h in f["related"]] == [("REST API", "broader")]   # shown as a hint only
    s2 = M.StudentProfile(2, "y", "", "", [M.StudentSkill("name:java (computer programming)", "Java (computer programming)", False)],
                          weekly_hours=10)
    assert M.task_fit(s2, t)["score"] == 50.0                                      # more specific name counts


def test_a_student_gets_at_most_one_task_per_run():
    t2 = M.TaskNeed(2, "T-2", "fullstack", TASK.skills, workload_hours=1, weeks_available=4)
    rec = M.recommend_assignments([_student(1, skills=[("s:py", True)], hours=40)], [TASK, t2])
    assert rec[0]["recommended_student_id"] == 1 and rec[1]["recommended_student_id"] is None


def test_assignment_recommendations_respect_remaining_capacity():
    t2 = M.TaskNeed(2, "T-2", "fullstack", TASK.skills, workload_hours=20, weeks_available=4)
    rec = M.recommend_assignments([_student(1, skills=[("s:py", True)], hours=8), _student(2, skills=[("s:py", False)], hours=8)],
                                  [TASK, t2])
    assert rec[0]["recommended_student_id"] == 1 and rec[1]["recommended_student_id"] == 2
    rec = M.recommend_assignments([_student(1, skills=[("s:py", True)], hours=8)], [TASK, t2])
    assert rec[1]["recommended_student_id"] is None and "availability" in rec[1]["reason"]


# ------------------------------------------------------------------ evaluation
TASK_DICT = {"title": "Upload API", "description": "Build it", "deliverables": ["endpoint"],
             "required_skills": [{"name": "Python", "esco_uri": "s:py"}, {"name": "Docker", "esco_uri": "s:docker"}],
             "rubric": [{"id": "AC1", "kind": "acceptance", "description": "Accepts PDF uploads", "weight": 0.35},
                        {"id": "AC2", "kind": "acceptance", "description": "Rejects files over 10 MB", "weight": 0.35},
                        {"id": "SK1", "kind": "skill", "description": "Demonstrates Python (intermediate)", "weight": 0.2, "esco_uri": "s:py"},
                        {"id": "SK2", "kind": "skill", "description": "Demonstrates Docker (beginner)", "weight": 0.1, "esco_uri": "s:docker"}]}
SUB = "I built the upload endpoint in Python with FastAPI. It accepts PDF uploads; a machine learning classifier tags them."


def test_evaluation_uses_engine_evidence_and_only_verbatim_reviewer_quotes(toy_engine):
    reply = json.dumps({"criteria": [
        {"id": "AC1", "status": "met", "quotes": ["It accepts PDF uploads"], "rationale": "shown"},
        {"id": "AC2", "status": "met", "quotes": ["files over 10 MB are rejected"], "rationale": "invented"}]})
    res = E.evaluate(TASK_DICT, SUB, ["https://example.org/repo"], [],
                     extractor=lambda t: toy_engine.profile_skills(t)["skills"], llm=ScriptedLLM(lambda a, n, p: reply))
    st = {c.id: c.status for c in res.criteria}
    assert st == {"AC1": "met", "AC2": "insufficient_evidence", "SK1": "met", "SK2": "insufficient_evidence"}
    assert res.score == pytest.approx(55.0) and res.assessed_weight == pytest.approx(1.0)
    assert res.gaps == ["Docker"] and res.demonstrated_skills[0].quotes and "machine learning" in [s.label for s in res.other_skills]


def test_without_an_llm_acceptance_criteria_are_not_assessed_and_not_scored(toy_engine):
    res = E.evaluate(TASK_DICT, SUB, [], [], extractor=lambda t: toy_engine.profile_skills(t)["skills"], llm=None)
    assert {c.id for c in res.criteria if c.status == "not_assessed"} == {"AC1", "AC2"}
    assert res.assessed_weight == pytest.approx(0.3) and res.score == pytest.approx(66.7)
    assert any("no LLM" in w for w in res.warnings)
    down = E.evaluate(TASK_DICT, SUB, [], [], extractor=None,
                      llm=ScriptedLLM(lambda a, n, p: LLMResult(False, error="x", failure_kind="transient")))
    assert any("reviewer unavailable" in w for w in down.warnings) and down.gaps == ["Docker"]
