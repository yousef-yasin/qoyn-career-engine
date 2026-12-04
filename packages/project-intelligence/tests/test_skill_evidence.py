"""Unit tests for the skill evidence model (qoyn_projects.skill_evidence). Synthetic rows only."""
import json
from pathlib import Path

from qoyn_projects import skill_evidence as E
from qoyn_projects.skill_evidence import EvidenceState, Proficiency, Verification

FIXTURE = Path(__file__).parent / "fixtures" / "allocation_synthetic.json"


def row(skill, level=None, source="profile_wizard", skill_id=1, **extra):
    return {"user_id": 7, "skill_id": skill_id, "skill": skill, "source": source, "confidence": 1, "level": level, **extra}


# ------------------------------------------------------------------ proficiency
def test_explicit_beginner_differs_from_unknown_level():
    beginner = E.normalize_record(7, row("Python", "Beginner"))
    unknown = E.normalize_record(7, row("Python", None))
    assert beginner.proficiency is Proficiency.BEGINNER and beginner.level_raw == "Beginner"
    assert unknown.proficiency is Proficiency.UNKNOWN and unknown.level_raw is None
    v_beginner = E.normalize_record(7, row("Python", "Beginner", verified=True))
    v_unknown = E.normalize_record(7, row("Python", None, verified=True))
    s_b, s_u = E.summarize([v_beginner]), E.summarize([v_unknown])
    assert (s_b.best_known, s_b.has_unknown_level) == (Proficiency.BEGINNER, False)
    assert (s_u.best_known, s_u.has_unknown_level) == (None, True)       # unknown is NOT turned into Beginner


def test_proficiency_comes_from_verified_records_only():
    """A level on an unverified record stays recorded data; it is not the skill's proficiency."""
    s = E.summarize([E.normalize_record(7, row("Python", "Advanced"))])
    assert s.state is EvidenceState.UNVERIFIED and s.best_known is None
    assert s.records[0].level_raw == "Advanced" and s.records[0].proficiency is Proficiency.ADVANCED   # kept as recorded
    mixed = E.summarize([E.normalize_record(7, row("Python", "Advanced")),
                         E.normalize_record(7, row("Python", "Beginner", verified=True))])
    assert mixed.state is EvidenceState.VERIFIED and mixed.best_known is Proficiency.BEGINNER       # never the unverified level


def test_unrecognised_level_is_unknown_and_raw_value_kept():
    rec = E.normalize_record(7, row("Python", "Expert-ish"))
    assert rec.proficiency is Proficiency.UNKNOWN and rec.level_raw == "Expert-ish"


def test_unknown_level_has_no_numeric_score():
    unknown = E.summarize([E.normalize_record(7, row("Python", None))])
    assert unknown.best_known is None and Proficiency.UNKNOWN not in E.PROFICIENCY_SCORE
    assert not hasattr(E, "UNKNOWN_LEVEL_SCORING_ASSUMPTION") and not hasattr(E, "scoring_level")


# ------------------------------------------------------------------ verification
def test_legacy_rows_without_verification_field_are_unverified():
    for src in ("profile_wizard", "keyword", "phase3_task_332"):
        rec = E.normalize_record(7, row("SQL", "Advanced", source=src))
        assert rec.verification is Verification.UNVERIFIED                # never inferred from the source name


def test_explicit_verified_flag_is_respected():
    verified = E.summarize([E.normalize_record(7, row("SQL", "Advanced", verified=True))])
    unverified = E.summarize([E.normalize_record(7, row("SQL", "Advanced", verified=False))])
    assert verified.state is EvidenceState.VERIFIED
    assert unverified.state is EvidenceState.UNVERIFIED


# ------------------------------------------------------------------ missing record vs evidence
def test_missing_record_is_no_record_state_not_absence():
    ev = E.normalize_student_evidence(7, [row("React", "Beginner")])
    missing = E.evidence_for(ev, "Docker")
    assert missing.state is EvidenceState.NO_RECORD and missing.records == ()
    assert set(EvidenceState) == {EvidenceState.VERIFIED, EvidenceState.UNVERIFIED, EvidenceState.NO_RECORD}  # no "absent"
    present = E.evidence_for(ev, "React")
    assert present.state is EvidenceState.UNVERIFIED and present.best_known is None   # unverified level: unknown


def test_student_without_rows_has_no_evidence_even_with_a_role():
    """Roles are not evidence: the model only reads skill rows (allocation maps a role-only student to {})."""
    from qoyn_projects import allocation as AL
    data = AL.map_snapshot(json.loads(FIXTURE.read_text("utf-8")))
    role_only = next(s for s in data["students"] if s["id"] == 101)
    assert role_only["profile"].declared_role_key == "fullstack"
    assert role_only["evidence"] == {} and role_only["status"] == "ROLE_ONLY_NO_EVIDENCE"


# ------------------------------------------------------------------ identity and source preservation
def test_original_source_skill_identity_and_student_are_preserved():
    rec = E.normalize_record(42, row("Python (computer programming)", "Advanced", source="phase3_task_332", skill_id=14797))
    assert (rec.student_id, rec.skill_id, rec.label, rec.source, rec.level_raw) == \
           (42, 14797, "Python (computer programming)", "phase3_task_332", "Advanced")
    assert rec.key == "name:python (computer programming)"


# ------------------------------------------------------------------ multiple records
def test_multiple_records_for_one_skill_are_all_kept_and_summarised():
    rows = [row("machine learning", None, source="keyword", skill_id=6819),
            row("machine learning", "Advanced", source="profile_wizard", skill_id=6819),
            row("Machine Learning", "Beginner", source="phase3_task_1", skill_id=6819)]
    ev = E.normalize_student_evidence(7, rows)
    assert list(ev) == ["name:machine learning"]
    s = ev["name:machine learning"]
    assert len(s.records) == 3                                            # nothing dropped
    assert s.best_known is None and s.has_unknown_level is True        # unverified records: proficiency unknown
    assert s.state is EvidenceState.UNVERIFIED
    assert {r.source for r in s.records} == {"keyword", "profile_wizard", "phase3_task_1"}


def test_unknown_level_never_lowers_a_recorded_level():
    s = E.summarize([E.normalize_record(7, row("SQL", None, verified=True)),
                     E.normalize_record(7, row("SQL", "Intermediate", verified=True))])
    assert s.best_known is Proficiency.INTERMEDIATE and s.has_unknown_level is True


# ------------------------------------------------------------------ determinism
def test_normalization_is_deterministic_and_order_independent():
    rows = [row("SQL", "Beginner", skill_id=3), row("React", None, skill_id=2, source="keyword"),
            row("React", "Advanced", skill_id=2), row("Docker", "Intermediate", skill_id=1)]
    a = E.normalize_student_evidence(7, rows)
    b = E.normalize_student_evidence(7, list(reversed(rows)))
    assert a == b
    assert list(a) == sorted(a)
    assert [r.source for r in a["name:react"].records] == ["keyword", "profile_wizard"]


# ------------------------------------------------------------------ allocation uses evidence, never an assumed level
def test_allocation_never_assigns_a_level_to_unknown_proficiency():
    from qoyn_projects import allocation as AL
    data = AL.map_snapshot(json.loads(FIXTURE.read_text("utf-8")))
    s105 = next(s for s in data["students"] if s["id"] == 105)          # Python, keyword source, no level
    p2 = next(p for p in data["projects"] if p["id"] == 2)
    m = AL.fit(s105, p2, data)["matched"][0]
    assert m["proficiency"] == "unknown" and m["records"][0]["level"] is None
    assert not hasattr(AL, "UNKNOWN_LEVEL_SCORING_ASSUMPTION")
