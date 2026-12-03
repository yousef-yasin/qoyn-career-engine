"""Characterization tests for qoyn_projects.allocation (Phase 1 of the allocation audit).

Data: tests/fixtures/allocation_synthetic.json -- SYNTHETIC students/projects, never the private legacy snapshot.

Two groups:
* ``test_char_*`` pin CURRENT behaviour that the audit flagged as problematic. They pass today on purpose:
  each one documents the defect with exact numbers, and is expected to be rewritten (flipped) when the
  corresponding Phase 2 change lands. The audit finding is named in every docstring.
* ``test_keep_*`` pin valid behaviour that must survive every later phase.
"""
import copy
import json
from pathlib import Path

import pytest

pytest.importorskip("ortools")  # the solver tests need OR-Tools (a declared dependency of this package)

from qoyn_projects import allocation as AL  # noqa: E402

FIXTURE = Path(__file__).parent / "fixtures" / "allocation_synthetic.json"


@pytest.fixture(scope="module")
def snap():
    return json.loads(FIXTURE.read_text("utf-8"))


@pytest.fixture(scope="module")
def data(snap):
    return AL.map_snapshot(snap)


def students(data):
    return {s["profile"].student_id: s for s in data["students"]}


def projects(data):
    return {p["id"]: p for p in data["projects"]}


def subset(data, ids):
    d = copy.copy(data)
    d["students"] = [s for s in data["students"] if s["profile"].student_id in ids]
    return d


# =============================================================== CURRENT (problematic) behaviour
def test_char_role_only_student_gets_positive_fit(data):
    """Audit finding 1: a declared role alone yields fit 40 and makes the pair eligible (x exists when fit > 0)."""
    S, P = students(data), projects(data)
    f = AL.fit(S[101], P[1])                     # #101: role fullstack, zero skill rows
    assert S[101]["rows"] == []
    assert f["matched"] == [] and f["skill_part"] == 0.0 and f["role_part"] == 100
    assert f["score"] == 40.0                    # 0.6*0 + 0.4*100
    assert not any("fit 0" in v for v in AL.violations({1: [101, 102]}, data))   # treated as an eligible pair


def test_char_skill_evidence_without_role_scores_below_role_only(data):
    """Audit findings 1-2: #103 holds React (Beginner, critical on P1) but declared no role -> fit 20;
    #101 holds nothing but declared fullstack -> fit 40."""
    S, P = students(data), projects(data)
    with_evidence, role_only = AL.fit(S[103], P[1]), AL.fit(S[101], P[1])
    assert with_evidence["matched"] == ["React"] and with_evidence["role_part"] is None
    assert with_evidence["score"] == 20.0        # skill share alone: 2*50 / 5
    assert role_only["score"] == 40.0
    assert with_evidence["score"] < role_only["score"]


def test_char_declaring_non_matching_role_lowers_fit_below_no_role(data):
    """Audit finding 2: identical evidence (React, Beginner); a non-matching declared role (ml) scores 0.6x
    the score of declaring no role at all."""
    S, P = students(data), projects(data)
    no_role, wrong_role = AL.fit(S[103], P[1]), AL.fit(S[104], P[1])
    assert no_role["skill_part"] == wrong_role["skill_part"] == 20.0
    assert wrong_role["role_part"] == 0
    assert (no_role["score"], wrong_role["score"]) == (20.0, 12.0)


def test_char_missing_skill_record_is_treated_as_absent_skill(data):
    """Audit finding 4: no user_skills row == 'student lacks the skill' (level 0), and the critical-gap
    metric reports it as a gap, although the record is simply missing."""
    S = students(data)
    assert AL.skill_level(S[101], "React") == 0
    ev = AL.evaluate({1: [101, 108]}, data)      # neither has a React record
    assert "React" in ev["per_project"][0]["critical_gaps"]


def test_char_two_beginners_sum_to_full_skill_coverage(data):
    """Audit finding 7: depth = min(100, sum of levels): two Beginners (50+50) equal one Advanced (100)."""
    two_beginners = AL.evaluate({1: [103, 106]}, data)["per_project"][0]["coverage_pct"]
    one_advanced = AL.evaluate({1: [109, 101]}, data)["per_project"][0]["coverage_pct"]   # #101 adds nothing
    assert two_beginners == one_advanced == 40.0  # React (w=2) at depth 100 out of W=5


def test_char_unknown_level_counts_as_beginner(data):
    """Audit finding 8: a skill row with no level (keyword source, #105) is scored exactly like an explicit
    Beginner self-report (#110); nothing marks the value as unknown."""
    S, P = students(data), projects(data)
    unknown = [r for r in S[105]["rows"] if r["skill"] == "Python"][0]
    assert unknown["level"] is None and unknown["source"] == "keyword"
    assert AL.skill_level(S[105], "Python") == AL.skill_level(S[110], "Python") == AL.LEVEL["beginner"] == 50
    assert AL.fit(S[105], P[2]) == {**AL.fit(S[110], P[2]), "evidence": AL.fit(S[105], P[2])["evidence"]}


def test_char_zero_critical_gaps_with_zero_coverage(data):
    """Audit finding 6: P3 has no critical skill (each needed by one task), so a team with NO skill evidence
    reports 0 critical gaps next to 0% coverage."""
    P = projects(data)
    assert not any(s["critical"] for s in P[3]["skills"])
    per = AL.evaluate({3: [101, 106]}, data)["per_project"][0]
    assert per == {"project_id": 3, "coverage_pct": 0.0, "critical_gaps": []}


def test_char_optimum_staffs_project_without_any_skill_evidence(data):
    """Audit findings 3 and 6: on this data the optimum staffs P3 with three students who have no evidence for
    any P3 requirement (coverage 0%, critical gaps 0), including role-only #101."""
    opt = AL.optimise(data)
    assert opt["status"] == "OPTIMAL"
    assert sorted(opt["teams"][3]) == [101, 106, 109]
    per = {p["project_id"]: p for p in AL.evaluate(opt["teams"], data)["per_project"]}
    assert per[3]["coverage_pct"] == 0.0 and per[3]["critical_gaps"] == []


def test_char_greedy_violates_hard_constraints(data):
    """Audit finding 11: the greedy baseline ignores the minimum team size and the primary-role rule."""
    d = subset(data, {103, 108})
    teams = AL.greedy(d)
    assert teams == {1: [103], 2: [108]}
    v = AL.violations(teams, d)
    assert "project 1: team size 1 outside 2..3" in v
    assert "project 1: no member of primary role family fullstack" in v
    assert "project 2: team size 1 outside 2..3" in v


def test_char_task_owner_without_matching_evidence(data):
    """Audit finding 15: stage 2 must give every member a task, so a member with no evidence (#101) owns a task
    whose skills they have no record of."""
    S, P = students(data), projects(data)
    owners = AL.assign_tasks([101, 102], P[1], data)
    assert owners[101]                                    # owns at least one task
    tasks = {t.task_code: t for t in P[1]["tasks"]}
    for code in owners[101]:
        assert all(AL.skill_level(S[101], s["label"]) == 0 for s in tasks[code].skills)


# =============================================================== valid behaviour to KEEP
def test_keep_optimum_has_no_hard_constraint_violation(data):
    opt = AL.optimise(data)
    assert AL.violations(opt["teams"], data) == []


def test_keep_at_most_one_team_per_student(data):
    opt = AL.optimise(data)
    placed = [m for members in opt["teams"].values() for m in members]
    assert len(placed) == len(set(placed))


def test_keep_team_size_limits(data):
    P = projects(data)
    opt = AL.optimise(data)
    assert opt["teams"]
    for pid, members in opt["teams"].items():
        assert AL.TEAM_MIN <= len(members) <= min(AL.TEAM_MAX, len(P[pid]["tasks"]))


def test_keep_every_task_one_owner_and_every_member_owns_a_task(data):
    P = projects(data)
    opt = AL.optimise(data)
    for pid, members in opt["teams"].items():
        owners = AL.assign_tasks(members, P[pid], data)
        owned = [c for codes in owners.values() for c in codes]
        assert sorted(owned) == sorted(t.task_code for t in P[pid]["tasks"])    # every task exactly once
        assert all(owners[m] for m in members)                                 # every member >= 1 task


def test_keep_skip_and_exclusion_reasons(data):
    assert data["excluded_students"] == [{"student_id": 107, "reason": (
        "legacy record has 0 user_skills rows, no user_selected_role and no user_selected_path: "
        "nothing to match against any project requirement")}]
    assert [(p["project_id"], p["reason"]) for p in data["skipped_projects"]] == [
        (4, "status DRAFT"), (5, "no tasks with skills"), (99, "tasks reference a project that no longer exists")]


def test_keep_deterministic_output_for_identical_input():
    def stable(res):
        res = copy.deepcopy(res)
        res.pop("generated_at")
        res["solver"].pop("wall_s")
        return res
    a, b = AL.run(FIXTURE), AL.run(FIXTURE)
    assert stable(a) == stable(b)
    assert a["checks"]["consistent"] is True
