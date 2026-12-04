"""Regression tests for qoyn_projects.allocation (formerly the Phase 1 characterization tests).

Data: tests/fixtures/allocation_synthetic.json -- SYNTHETIC students/projects, never the private legacy snapshot.

* ``test_fixed_*`` were ``test_char_*``: each pinned an audit defect; it now asserts the corrected behaviour.
* ``test_keep_*`` pin valid behaviour that must survive every change.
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


@pytest.fixture(scope="module")
def opt(data):
    return AL.optimise(data)


def students(data):
    return {s["id"]: s for s in data["students"]}


def projects(data):
    return {p["id"]: p for p in data["projects"]}


def subset(data, ids):
    d = copy.copy(data)
    d["students"] = [s for s in data["students"] if s["id"] in ids]
    d["_fit"] = {}
    return d


# =============================================================== FIXED (were characterization tests)
def test_fixed_role_only_student_has_zero_fit_and_is_not_eligible(data):
    """Audit finding 1: a declared role alone no longer yields fit or eligibility."""
    S, P = students(data), projects(data)
    f = AL.fit(S[101], P[1], data)
    assert S[101]["rows"] == [] and f["matched"] == [] and f["score"] == 0.0
    assert f["role_alignment"] == "match"                     # reported, but not scored
    assert S[101]["status"] == "ROLE_ONLY_NO_EVIDENCE"
    assert any("#101 has no recorded evidence" in v for v in AL.violations({1: [101, 102]}, data))


def test_fixed_skill_evidence_without_role_beats_role_only(data):
    """Audit findings 1-2: #103 (React evidence, no role) now scores above #101 (role only)."""
    S, P = students(data), projects(data)
    assert AL.fit(S[103], P[1], data)["score"] == 40.0        # React weight 2 of total weight 5
    assert AL.fit(S[103], P[1], data)["score"] > AL.fit(S[101], P[1], data)["score"]
    assert AL.fit(S[103], P[1], data)["role_alignment"] == "unknown"


def test_fixed_non_matching_role_does_not_lower_fit(data):
    """Audit finding 2: identical evidence gives identical fit whatever role was declared."""
    S, P = students(data), projects(data)
    no_role, wrong_role = AL.fit(S[103], P[1], data), AL.fit(S[104], P[1], data)
    assert no_role["score"] == wrong_role["score"] == 40.0
    assert (no_role["role_alignment"], wrong_role["role_alignment"]) == ("unknown", "mismatch")


def test_fixed_missing_record_is_reported_as_no_recorded_evidence(data):
    """Audit finding 4: a missing record is 'no recorded evidence', not 'lacks the skill'."""
    m = AL.team_metrics(1, [101, 108], data)
    react = next(r for r in m["requirements"] if r["skill"] == "React")
    assert react["status"] == "no_recorded_evidence" and react["holders"] == []
    assert react["pool_has_evidence"] is True                 # other eligible students do have React records
    assert "React" in m["critical_no_evidence"]


def test_fixed_two_beginners_do_not_add_up_to_advanced(data):
    """Audit finding 7: levels are never summed. Breadth counts evidence presence. Proficiency comes from verified
    records only, and these fixture records are unverified, so no level is reported for either team (the verified
    case is covered in test_eligibility.py)."""
    two_beginners = AL.team_metrics(1, [103, 106], data)
    one_advanced = AL.team_metrics(1, [109, 101], data)
    assert two_beginners["breadth_pct"] == one_advanced["breadth_pct"] == 40.0     # both have React evidence
    lvl = lambda m: next(r for r in m["requirements"] if r["skill"] == "React")["best_known_level"]  # noqa: E731
    assert (lvl(two_beginners), lvl(one_advanced)) == (None, None)


def test_fixed_unknown_level_is_not_beginner(data):
    """Audit finding 8: #105's keyword record without a level stays 'unknown'; #110 is an explicit Beginner."""
    S, P = students(data), projects(data)
    unknown, beginner = AL.fit(S[105], P[2], data), AL.fit(S[110], P[2], data)
    assert unknown["matched"][0]["proficiency"] == "unknown" and unknown["matched"][0]["records"][0]["level"] is None
    # #110's Beginner is recorded (kept as the raw level) but unverified, so its proficiency is unknown as well
    assert beginner["matched"][0]["proficiency"] == "unknown" and beginner["matched"][0]["records"][0]["level"] == "Beginner"
    assert (unknown["known_level_matches"], unknown["unknown_level_matches"], unknown["known_level_avg"]) == (0, 1, None)
    assert (beginner["known_level_matches"], beginner["known_level_avg"]) == (0, None)
    assert unknown["score"] == beginner["score"]              # both ARE evidence; no level is invented for either


def test_fixed_zero_coverage_is_not_reported_as_healthy(data):
    """Audit finding 6: a team without evidence shows 0 of N requirements, not just '0 critical gaps'."""
    m = AL.team_metrics(3, [101, 106], data)
    assert m["breadth_pct"] == 0.0 and m["requirements_covered"] == 0 and m["requirements_total"] == 4
    assert sorted(m["no_evidence_in_pool"]) == ["Docker", "Kubernetes", "Nginx", "Terraform"]


def test_fixed_optimum_does_not_staff_project_without_evidence(data, opt):
    """Audit findings 3 and 6: P3 (no eligible student has evidence for any requirement) is not staffed."""
    assert opt["status"] == "OPTIMAL"
    assert 3 not in opt["teams"]
    res = AL.run(FIXTURE)
    assert [(p["project_id"], p["code"], p["students_with_evidence"]) for p in res["unstaffed_projects"]] ==            [(3, "TOO_FEW_STUDENTS_WITH_EVIDENCE", 0)]
    for pid, members in opt["teams"].items():
        assert all(AL.fit(students(data)[m], projects(data)[pid], data)["score"] > 0 for m in members)


def test_fixed_comparison_uses_shared_denominators(data, opt):
    """Real-data finding: per-allocation denominators made a greedy result with 1 of 1 critical look better than
    6 of 10. Every allocation is now also measured against all ready projects."""
    a, b, empty = AL.evaluate(opt["teams"], data), AL.evaluate(AL.greedy(data), data), AL.evaluate({}, data)
    for e in (a, b, empty):
        assert (e["critical_total_ready"], e["requirements_total_ready"]) == (2, 11)
    assert empty["critical_covered"] == 0


def test_fixed_greedy_respects_hard_rules(data):
    """Audit finding 11: the greedy baseline no longer creates one-person teams; undersized teams are dissolved."""
    d = subset(data, {103, 108})
    assert AL.greedy(d) == {}
    assert AL.violations(AL.greedy(data), data) == []


def test_fixed_task_owners_prefer_evidence(data):
    """Audit finding 15: tasks go to members with evidence whenever possible; when not, it is flagged."""
    P = projects(data)
    tasks = AL.assign_tasks([102, 109], P[1], data)
    by = {t["code"]: t for t in tasks}
    assert by["WEB_UI"]["owner_has_evidence"] and by["WEB_STYLE"]["owner_has_evidence"]
    assert by["WEB_DB"]["owner_has_evidence"] is False        # nobody has SQL: flagged, not hidden
    assert {t["owner"] for t in tasks} == {102, 109}


# =============================================================== valid behaviour to KEEP
def test_keep_optimum_has_no_hard_constraint_violation(data, opt):
    assert AL.violations(opt["teams"], data) == []


def test_keep_at_most_one_team_per_student(opt):
    placed = [m for members in opt["teams"].values() for m in members]
    assert len(placed) == len(set(placed))


def test_keep_team_size_limits(data, opt):
    P = projects(data)
    assert opt["teams"]
    for pid, members in opt["teams"].items():
        assert AL.TEAM_MIN <= len(members) <= min(AL.TEAM_MAX, len(P[pid]["tasks"]))


def test_keep_every_task_one_owner_and_every_member_owns_a_task(data, opt):
    P = projects(data)
    for pid, members in opt["teams"].items():
        tasks = AL.assign_tasks(members, P[pid], data)
        assert sorted(t["code"] for t in tasks) == sorted(t["code"] for t in P[pid]["tasks"])   # each task once
        assert {t["owner"] for t in tasks} == set(members)                                      # every member >= 1


def test_keep_readiness_and_exclusion_reasons(data):
    S = students(data)
    assert (S[107]["status"], S[101]["status"]) == ("NO_PROFILE_DATA", "ROLE_ONLY_NO_EVIDENCE")
    assert [(p["project_id"], p["codes"]) for p in data["not_ready"]] == [
        (4, ["PROJECT_DRAFT", "TOO_FEW_TASKS"]), (5, ["NO_SKILL_REQUIREMENTS"]), (99, ["ORPHAN_TASKS"])]


def test_keep_deterministic_output_for_identical_input():
    def stable(res):
        res = copy.deepcopy(res)
        res.pop("generated_at")
        res["solver"].pop("wall_s")
        return res
    a, b = AL.run(FIXTURE), AL.run(FIXTURE)
    assert stable(a) == stable(b)
    assert a["checks"]["consistent"] is True
    assert a["decision"] == {"status": "PROPOSAL", "final_decision_by": "company", "note": a["decision"]["note"]}
