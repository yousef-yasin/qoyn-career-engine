"""Edge cases of the evidence-based allocation, on tiny inline SYNTHETIC snapshots (no legacy data)."""
import json

import pytest

pytest.importorskip("ortools")

from qoyn_projects import allocation as AL  # noqa: E402
from qoyn_projects.skill_evidence import match_type  # noqa: E402


def snapshot(skills, roles=(), projects=None, tasks=None, extra_students=()):
    """skills: [(student_id, skill, level, extra_fields)]; default: one project (id 1) with 3 tasks."""
    sids = sorted({s for s, *_ in skills} | {u for u, _ in roles} | set(extra_students))
    return {
        "students": [{"id": i, "major": "synthetic"} for i in sids],
        "user_skills": [{"user_id": s, "skill_id": 1000 + n, "skill": sk, "source": "profile_wizard", "level": lv, **ex}
                        for n, (s, sk, lv, ex) in enumerate(skills)],
        "selected_role": [{"user_id": u, "role_key": r} for u, r in roles], "selected_path": [],
        "projects": projects or [{"id": 1, "title": "Alpha", "status": "PUBLISHED"}],
        "tasks": tasks or [{"id": 1, "project_id": 1, "code": "T1", "order": 1, "role_key": "fullstack", "skills": ["Python"]},
                           {"id": 2, "project_id": 1, "code": "T2", "order": 2, "role_key": "fullstack", "skills": ["Python", "SQL"]},
                           {"id": 3, "project_id": 1, "code": "T3", "order": 3, "role_key": "fullstack", "skills": ["Docker"]}],
        "project_skills": [], "legacy_assignments": [],
    }


def ids(data):
    return {s["id"]: s for s in data["students"]}


# ------------------------------------------------------------------ matching
@pytest.mark.parametrize("req,label,expected", [
    ("ml", "machine learning", "exact"),
    ("Python", "Python (computer programming)", "specific"),
    ("React Router", "React", "broader"),
    ("Java", "JavaScript", None),
    ("SQL", "MySQL", None),
    ("CRUD API Integration", "rest api", None),            # legacy alias "rest api" -> "api" no longer over-matches
])
def test_match_types(req, label, expected):
    assert match_type(req, label) == expected


def test_broader_record_is_not_evidence_but_is_shown_as_hint():
    d = AL.map_snapshot(snapshot([(1, "Python", "Advanced", {}), (2, "Python", "Beginner", {}), (3, "Docker Compose", None, {}),
                                  (4, "Dock", None, {})],
                                 tasks=[{"id": 1, "project_id": 1, "code": "A", "skills": ["Docker Compose Files"]},
                                        {"id": 2, "project_id": 1, "code": "B", "skills": ["Python"]}]))
    S = ids(d)
    f = AL.fit(S[3], d["projects"][0], d)
    assert f["score"] == 0.0 and f["related"] and f["related"][0]["match"] == "broader"
    assert S[3]["status"] == "NO_MATCHING_EVIDENCE"


# ------------------------------------------------------------------ evidence policies
def test_verified_evidence_wins_a_tie_but_unverified_still_counts():
    """Two identical students except verification: both eligible; the verified one is preferred on a tie."""
    snap = snapshot([(1, "Python", "Advanced", {}), (2, "Python", "Advanced", {"verified": True}), (3, "SQL", "Beginner", {})],
                    tasks=[{"id": 1, "project_id": 1, "code": "A", "skills": ["Python"]},
                           {"id": 2, "project_id": 1, "code": "B", "skills": ["SQL"]}])
    d = AL.map_snapshot(snap)
    assert all(s["status"] == "ELIGIBLE" for s in d["students"])
    team = AL.optimise(d)["teams"][1]
    assert team == [2, 3]
    res = AL.run(snapshot=snap)
    m = {x["student_id"]: x for x in res["teams"][0]["members"]}
    assert m[2]["fit"]["matched"][0]["state"] == "verified"
    assert res["unplaced"][0]["student_id"] == 1 and res["unplaced"][0]["code"] == "LOWER_TIE_BREAK"


def test_role_never_creates_eligibility_or_coverage():
    d = AL.map_snapshot(snapshot([(1, "Python", None, {}), (2, "SQL", None, {})], roles=[(3, "fullstack"), (1, "fullstack")]))
    assert ids(d)[3]["status"] == "ROLE_ONLY_NO_EVIDENCE"
    opt = AL.optimise(d)
    assert 3 not in [m for v in opt["teams"].values() for m in v]
    assert opt["teams"] == {1: [1, 2]}


def test_unknown_levels_only_team_reports_no_known_level():
    d = AL.map_snapshot(snapshot([(1, "Python", None, {}), (2, "SQL", "", {})]))
    m = AL.team_metrics(1, [1, 2], d)
    assert m["known_level_avg"] is None and m["known_level_share_pct"] == 0.0
    assert all(r["best_known_level"] is None for r in m["requirements"] if r["holders"])


# ------------------------------------------------------------------ readiness
def test_readiness_codes():
    snap = snapshot([(1, "Python", "Advanced", {}), (2, "SQL", "Advanced", {})],
                    projects=[{"id": 1, "title": "Alpha", "status": "PUBLISHED"}, {"id": 2, "title": "One task", "status": "PUBLISHED"},
                              {"id": 3, "title": "No tasks", "status": "PUBLISHED"}],
                    tasks=[{"id": 1, "project_id": 1, "code": "A", "skills": ["Python"]},
                           {"id": 2, "project_id": 1, "code": "B", "skills": []},
                           {"id": 3, "project_id": 2, "code": "C", "skills": ["Python"]}])
    d = AL.map_snapshot(snap)
    assert {p["project_id"]: p["codes"] for p in d["not_ready"]} == {2: ["TOO_FEW_TASKS"], 3: ["NO_TASKS"]}
    assert d["projects"][0]["warnings"] == ["1 of 2 tasks list no skill"]


def test_duplicate_titles_are_staffed_at_most_once():
    tasks = [{"id": 10 * p + k, "project_id": p, "code": f"P{p}T{k}", "skills": ["Python"]} for p in (1, 2) for k in (1, 2)]
    snap = snapshot([(i, "Python", "Advanced", {}) for i in range(1, 5)],
                    projects=[{"id": 1, "title": "Same  Title", "status": "PUBLISHED"},
                              {"id": 2, "title": "same title", "status": "PUBLISHED"}], tasks=tasks)
    d = AL.map_snapshot(snap)
    opt = AL.optimise(d)
    assert len(opt["teams"]) == 1 and AL.violations(opt["teams"], d) == []
    assert "projects [1, 2]: same title, more than one staffed" in AL.violations({1: [1, 2], 2: [3, 4]}, d)


def test_no_eligible_students_is_a_clean_result():
    res = AL.run(snapshot=snapshot([], roles=[(1, "fullstack")]))
    assert res["solver"]["status"] == "NO_ELIGIBLE_STUDENTS" and res["teams"] == []
    assert res["not_eligible"][0]["code"] == "ROLE_ONLY_NO_EVIDENCE"


# ------------------------------------------------------------------ fairness and explanations
def test_weakest_team_is_lifted():
    """Two projects, four students: the solver balances evidence breadth instead of stacking one team."""
    tasks = [{"id": 1, "project_id": 1, "code": "A1", "skills": ["Python"]}, {"id": 2, "project_id": 1, "code": "A2", "skills": ["SQL"]},
             {"id": 3, "project_id": 2, "code": "B1", "skills": ["Python"]}, {"id": 4, "project_id": 2, "code": "B2", "skills": ["SQL"]}]
    snap = snapshot([(1, "Python", None, {}), (2, "Python", None, {}), (3, "SQL", None, {}), (4, "SQL", None, {})],
                    projects=[{"id": 1, "title": "A", "status": "PUBLISHED"}, {"id": 2, "title": "B", "status": "PUBLISHED"}],
                    tasks=tasks)
    opt = AL.optimise(AL.map_snapshot(snap))
    assert opt["levels"]["min_breadth"] == 100
    assert all(len(v) == 2 for v in opt["teams"].values())


def test_unplaced_student_gets_a_specific_reason_code():
    """#1 and #2 are identical: the documented final tie-break (lower id) decides, and the reason says so."""
    snap = snapshot([(1, "Python", "Advanced", {}), (2, "Python", "Advanced", {}), (3, "SQL", None, {})],
                    tasks=[{"id": 1, "project_id": 1, "code": "A", "skills": ["Python"]},
                           {"id": 2, "project_id": 1, "code": "B", "skills": ["SQL"]}])
    res = AL.run(snapshot=snap)
    assert [m["student_id"] for m in res["teams"][0]["members"]] == [1, 3]
    u = res["unplaced"][0]
    assert u["student_id"] == 2 and u["code"] == "LOWER_STABLE_ORDER" and "#1 would leave" in u["reason"]


# ------------------------------------------------------------------ contract
def test_output_round_trips_through_the_api_contract():
    pytest.importorskip("qoyn_shared")
    from qoyn_shared.allocation import AllocationResponse
    from pathlib import Path
    res = AL.run(Path(__file__).parent / "fixtures" / "allocation_synthetic.json")
    dumped = AllocationResponse.model_validate(res).model_dump(mode="json")
    assert dumped.pop("scope") is None                                   # set only by the API (per viewer)
    assert dumped == json.loads(json.dumps(res))
