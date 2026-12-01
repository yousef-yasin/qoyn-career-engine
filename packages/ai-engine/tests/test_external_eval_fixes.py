"""Regression tests for external-evaluation findings 1 (acronym pairs) and 3 (generic evidence).

Synthetic snippets only. Concept names mirror ESCO; URIs are toy URIs.
"""
import pytest

from qoyn_career.analysis import esco_engine as EE
from qoyn_career.analysis.esco_engine import EscoCareerEngine
from qoyn_career.kg.esco_store import EscoStore

from test_cv_audit_fixes import StubLinker

S = "x:"
SKILLS = [
    {"uri": S + "ar", "label": {"en": "augmented reality"}, "alt": {"en": ["AR", "AR techniques"]}, "broader": []},
    {"uri": S + "vr", "label": {"en": "virtual reality"}, "alt": {}, "broader": []},
    {"uri": S + "asp", "label": {"en": "ASP.NET"}, "alt": {}, "broader": []},
    {"uri": S + "unity", "label": {"en": "Unity (digital game creation systems)"}, "alt": {}, "broader": []},
    {"uri": S + "lin", "label": {"en": "leadership in nursing"}, "alt": {}, "broader": []},
    {"uri": S + "sqls", "label": {"en": "SQL Server"}, "alt": {}, "broader": []},
    {"uri": S + "led", "label": {"en": "manage the general ledger"}, "alt": {}, "broader": []},
]


def engine(table):
    return EscoCareerEngine(EscoStore(SKILLS, [], denylist=frozenset()), StubLinker(table), crosswalk={})


def _entry(res, label):
    return next((s for s in res["skills"] if s["label"] == label or label in s["also_matches"]), None)


# ------------------------------------------------------------------ finding 1: acronym pairs
@pytest.mark.parametrize("text", ["Reconciled AR/AP and vendor ledgers", "Handled AP & AR for 40 vendors", "AR/AP"])
def test_acronym_paired_with_unrelated_acronym_is_rejected(text):
    eng = engine({text: [(S + "ar", 0.53)], "AP": [(S + "asp", 0.18)]})
    assert S + "ar" not in eng.profile_evidence(text)


@pytest.mark.parametrize("text,table", [
    ("Built AR apps with Unity", {"Built AR apps with Unity": [(S + "unity", 0.48), (S + "ar", 0.6)]}),       # unpaired
    ("AR/VR developer", {"AR/VR developer": [(S + "ar", 0.6)], "VR": [(S + "vr", 0.25)]}),                    # related partner
    ("Augmented reality prototypes for AR/AP", {"Augmented reality prototypes for AR/AP": [(S + "ar", 0.6)]}),      # concept named
])
def test_legitimate_acronym_uses_are_kept(text, table):
    eng = engine(table)
    assert S + "ar" in eng.profile_evidence(text)


def test_acronym_pair_guard_ignores_concepts_without_short_alt_acronyms():
    eng = engine({"SQL/AP": [(S + "sqls", 0.6)], "AP": [(S + "asp", 0.18)]})
    assert S + "sqls" in eng.profile_evidence("SQL/AP")


# ------------------------------------------------------------------ finding 3: generic evidence
# EXPERIMENTAL rule, disabled by default (EE.GENERIC_EVIDENCE_GUARD = False); these tests enable it.
@pytest.fixture
def generic_on(monkeypatch):
    monkeypatch.setattr(EE, "GENERIC_EVIDENCE_GUARD", True)


def test_generic_rule_is_disabled_by_default_and_ar_fix_is_on():
    assert EE.GENERIC_EVIDENCE_GUARD is False and EE.ACRONYM_PAIR_GUARD is True
    eng = engine({"Leadership": [(S + "lin", 0.6)]})
    sk = _entry(eng.profile_skills("Leadership"), "leadership in nursing")
    assert sk["confidence"] == pytest.approx(0.6) and sk["demonstrated"]           # pre-existing behaviour


@pytest.mark.parametrize("generic", [False, True])
def test_ar_fix_is_independent_of_the_generic_rule(monkeypatch, generic):
    monkeypatch.setattr(EE, "GENERIC_EVIDENCE_GUARD", generic)
    eng = engine({"AR/AP": [(S + "ar", 0.53)], "AP": [(S + "asp", 0.18)],
                  "AR/VR developer": [(S + "ar", 0.6)], "VR": [(S + "vr", 0.25)]})
    assert S + "ar" not in eng.profile_evidence("AR/AP")
    assert S + "ar" in eng.profile_evidence("AR/VR developer")


@pytest.mark.usefixtures("generic_on")
@pytest.mark.parametrize("text,uri,label", [
    ("Leadership", S + "lin", "leadership in nursing"),
    ("SQL", S + "sqls", "SQL Server"),
])
def test_generic_one_word_evidence_cannot_demonstrate_narrower_skill(text, uri, label):
    eng = engine({text: [(uri, 0.6)]})
    sk = _entry(eng.profile_skills(text), label)
    assert sk["confidence"] == pytest.approx(EE.GENERIC_CAP) and not sk["demonstrated"]
    assert any("more general than this ESCO skill" in c for c in sk["cautions"])


@pytest.mark.usefixtures("generic_on")
def test_specific_evidence_still_demonstrates_the_skill():
    text = "Led nursing teams as charge nurse"
    eng = engine({text: [(S + "lin", 0.6)]})
    sk = _entry(eng.profile_skills(text), "leadership in nursing")
    assert sk["confidence"] == pytest.approx(0.6) and sk["demonstrated"]


@pytest.mark.usefixtures("generic_on")
def test_generic_evidence_plus_independent_evidence_can_demonstrate():
    text = "Leadership\nLed nursing teams as charge nurse"
    eng = engine({"Leadership": [(S + "lin", 0.6)], "Led nursing teams as charge nurse": [(S + "lin", 0.4)]})
    sk = _entry(eng.profile_skills(text), "leadership in nursing")
    assert sk["demonstrated"]                                    # 1 - 0.51 * 0.6 = 0.694


@pytest.mark.usefixtures("generic_on")
def test_full_label_named_is_not_generic():
    eng = engine({"Leadership in nursing": [(S + "lin", 0.6)]})
    assert not eng.generic_for(S + "lin", "Leadership in nursing")
    assert eng.generic_for(S + "lin", "leadership") and not eng.generic_for(S + "lin", "strong team leadership")


def test_guards_can_be_disabled_for_validation_comparisons(monkeypatch):
    monkeypatch.setattr(EE, "GENERIC_EVIDENCE_GUARD", False)
    monkeypatch.setattr(EE, "ACRONYM_PAIR_GUARD", False)
    eng = engine({"Leadership": [(S + "lin", 0.6)], "AR/AP": [(S + "ar", 0.53)], "AP": [(S + "asp", 0.18)]})
    ev = eng.profile_evidence("Leadership\nAR/AP")
    assert S + "ar" in ev and max(e.strength for e in ev[S + "lin"]) == pytest.approx(0.6)
