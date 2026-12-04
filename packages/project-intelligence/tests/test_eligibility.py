"""Unified eligibility (qoyn_projects.eligibility) and its consistency across native task matching
(qoyn_projects.matching) and legacy team allocation (qoyn_projects.allocation). SYNTHETIC rows only."""
import pytest

from qoyn_projects import eligibility as EL
from qoyn_projects import matching as M
from qoyn_projects.skill_evidence import normalize_student_evidence

REQS = [{"skill": "Python", "weight": 2}, {"skill": "SQL", "weight": 1}]


def ev(*rows):
    """rows: (skill, level, verified[, esco_uri])"""
    return normalize_student_evidence(7, [{"skill": r[0], "level": r[1], "verified": r[2], "source": "test",
                                           "esco_uri": r[3] if len(r) > 3 else None} for r in rows])


def student(i, skills=(), role="", hours=10, committed=0):
    """skills: (key, label, verified)"""
    return M.StudentProfile(i, f"s{i}", path_role_key=role, skills=[M.StudentSkill(k, lbl, v) for k, lbl, v in skills],
                            weekly_hours=hours, committed_hours=committed)


PY = ("name:python", "Python", False)
PY_V = ("name:python", "Python", True)
SQL = ("name:sql", "SQL", False)
TASK = M.TaskNeed(1, "T1", "fullstack", [{"key": "name:python", "label": "Python", "name": "Python", "weight": 2},
                                         {"key": "name:sql", "label": "SQL", "name": "SQL", "weight": 1}],
                  workload_hours=20, weeks_available=4)                     # 5 h/week


# ------------------------------------------------------------------ missing / unknown / unverified evidence
def test_missing_evidence_is_no_record_and_not_eligible():
    f = EL.skill_fit(ev(("Docker", None, True)), REQS)
    assert f["score"] == 0.0 and f["matched"] == [] and f["missing"] == ["Python", "SQL"]
    assert not EL.is_skill_eligible(f)


def test_unknown_level_is_never_beginner():
    f = EL.skill_fit(ev(("Python", None, True)), REQS)
    m = f["matched"][0]
    assert (m["state"], m["proficiency"]) == ("verified", "unknown")
    assert (f["known_level_matches"], f["unknown_level_matches"], f["known_level_avg"]) == (0, 1, None)


def test_unverified_evidence_counts_but_is_labelled_and_has_no_proficiency():
    f = EL.skill_fit(ev(("Python", "Advanced", False)), REQS)
    m = f["matched"][0]
    assert EL.is_skill_eligible(f) and f["score"] == pytest.approx(66.7)
    assert (m["state"], m["proficiency"], m["records"][0]["level"]) == ("unverified", "unknown", "Advanced")
    assert (f["verified_matches"], f["known_level_matches"]) == (0, 0)


def test_verified_evidence_supplies_proficiency():
    f = EL.skill_fit(ev(("Python", "Advanced", True), ("Python", "Beginner", False)), REQS)
    assert f["matched"][0]["proficiency"] == "advanced" and f["known_level_avg"] == 100.0
    f = EL.skill_fit(ev(("Python", "Beginner", True), ("Python", "Advanced", False)), REQS)
    assert f["matched"][0]["proficiency"] == "beginner"                      # never the unverified level


def test_same_esco_concept_counts_and_broader_names_do_not():
    by_uri = EL.skill_fit(ev(("Python (computer programming)", None, False, "esco:py")),
                          [{"skill": "Py scripting", "esco_uri": "esco:py", "weight": 1}])
    assert by_uri["score"] == 100.0
    broader = EL.skill_fit(ev(("React", None, True)), [{"skill": "React Router", "weight": 1}])
    assert broader["score"] == 0.0 and broader["related"][0]["match"] == "broader"


# ------------------------------------------------------------------ role: tie-break only
def test_role_only_student_is_not_eligible_anywhere():
    s = student(1, role="fullstack")
    f = M.task_fit(s, TASK)
    assert f["role_alignment"] == "match" and f["score"] == 0.0 and not M.is_eligible(s, TASK, f)
    assert M.ineligibility(s, TASK, f)[0] == "NO_SKILL_EVIDENCE"
    assert M.rank([s], TASK) == []
    assert M.score(s, TASK, f)["score"] == 0.0                               # the role adds nothing to the score


def test_role_breaks_a_tie_between_equal_evidence():
    aligned, other = student(2, [PY], role="fullstack"), student(1, [PY], role="pentester")
    r = M.rank([other, aligned], TASK)
    assert [x["student_id"] for x in r] == [2, 1]
    assert r[0]["score"] == r[1]["score"]                                    # identical evidence score


def test_role_never_outranks_more_evidence_or_verified_evidence():
    r = M.rank([student(1, [PY], role="fullstack"), student(2, [PY, SQL], role="pentester")], TASK)
    assert [x["student_id"] for x in r] == [2, 1]                            # coverage first
    r = M.rank([student(1, [PY], role="fullstack"), student(2, [PY_V], role="pentester")], TASK)
    assert [x["student_id"] for x in r] == [2, 1]                            # verified before role


def test_equal_students_are_ordered_by_id_deterministically():
    r = M.rank([student(5, [PY]), student(3, [PY])], TASK)
    assert [x["student_id"] for x in r] == [3, 5]


# ------------------------------------------------------------------ capacity
def test_capacity_is_a_separate_hard_gate():
    busy = student(1, [PY], hours=10, committed=6)                           # 4 h free, needs 5
    assert M.is_eligible(busy, TASK) and M.ineligibility(busy, TASK)[0] == "NO_CAPACITY"
    assert M.rank([busy], TASK) == []
    assert M.ineligibility(student(2, [PY], hours=5), TASK) is None          # exactly enough
    no_skills_task = M.TaskNeed(2, "T2", "fullstack", [], 4)
    assert M.ineligibility(student(3, [PY]), no_skills_task)[0] == "NO_SKILL_EVIDENCE"


# ------------------------------------------------------------------ same answer in every engine
def test_native_and_allocation_agree_on_eligibility_and_fit():
    """Same records, same requirements -> same eligibility, coverage and verification in both engines."""
    al = pytest.importorskip("qoyn_projects.allocation")
    people = {1: [("Python", False)], 2: [("Python (computer programming)", True)], 3: [("SQL", False), ("Python", True)],
              4: [("React", False)], 5: []}
    roles = {4: "fullstack", 5: "fullstack"}
    snap = {"students": [{"id": i} for i in people],
            "user_skills": [{"user_id": i, "skill_id": None, "skill": sk, "source": "test", "level": None, "verified": v}
                            for i, rows in people.items() for sk, v in rows],
            "selected_role": [{"user_id": i, "role_key": r} for i, r in roles.items()], "selected_path": [],
            "projects": [{"id": 1, "title": "P", "status": "PUBLISHED"}],
            "tasks": [{"id": 1, "project_id": 1, "code": "A", "role_key": "fullstack", "skills": ["Python"]},
                      {"id": 2, "project_id": 1, "code": "B", "role_key": "fullstack", "skills": ["Python", "SQL"]}],
            "project_skills": [], "legacy_assignments": []}
    data = al.map_snapshot(snap)
    pr = data["projects"][0]                                                 # Python weight 2, SQL weight 1
    task = M.TaskNeed(1, "T", "fullstack", [{"key": "name:python", "label": "Python", "name": "Python", "weight": 2},
                                            {"key": "name:sql", "label": "SQL", "name": "SQL", "weight": 1}], 1)
    for st in data["students"]:
        a = al.fit(st, pr, data)
        n = M.task_fit(student(st["id"], [(M.skill_key(sk), sk, v) for sk, v in people[st["id"]]], role=roles.get(st["id"], "")), task)
        assert (a["score"], a["verified_matches"], a["known_level_matches"]) == \
               (n["score"], n["verified_matches"], n["known_level_matches"]), st["id"]
        assert [m["requirement"] for m in a["matched"]] == [m["requirement"] for m in n["matched"]]
        assert EL.is_skill_eligible(a) == EL.is_skill_eligible(n) == (st["status"] == "ELIGIBLE")
        assert al.tie_break(st, pr, data) == EL.tie_break(n)
    status = {s["id"]: s["status"] for s in data["students"]}
    assert status == {1: "ELIGIBLE", 2: "ELIGIBLE", 3: "ELIGIBLE", 4: "NO_MATCHING_EVIDENCE", 5: "ROLE_ONLY_NO_EVIDENCE"}


def test_allocation_reports_verified_levels_only_and_never_sums_them():
    al = pytest.importorskip("qoyn_projects.allocation")
    pytest.importorskip("ortools")
    rows = [(1, "React", "Beginner", True), (2, "React", "Beginner", True), (3, "React", "Advanced", True),
            (4, "SQL", "Advanced", False), (5, "React", "Advanced", False)]
    snap = {"students": [{"id": i} for i in range(1, 6)],
            "user_skills": [{"user_id": u, "skill_id": None, "skill": s, "source": "t", "level": lv, "verified": v}
                            for u, s, lv, v in rows], "selected_role": [], "selected_path": [],
            "projects": [{"id": 1, "title": "P", "status": "PUBLISHED"}],
            "tasks": [{"id": 1, "project_id": 1, "code": "A", "skills": ["React"]}, {"id": 2, "project_id": 1, "code": "B", "skills": ["SQL"]}],
            "project_skills": [], "legacy_assignments": []}
    data = al.map_snapshot(snap)
    lvl = lambda team, skill: next(r for r in al.team_metrics(1, team, data)["requirements"] if r["skill"] == skill)["best_known_level"]  # noqa: E731
    assert (lvl([1, 2], "React"), lvl([3, 4], "React")) == (50, 100)         # two beginners are not an advanced
    assert lvl([3, 4], "SQL") is None and lvl([5, 4], "React") is None       # unverified levels: unknown
