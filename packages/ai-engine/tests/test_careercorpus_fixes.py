"""Regression tests for engine fixes found by the CareerCorpus dev automated diagnostic.

Synthetic snippets and toy URIs only (no CareerCorpus text). Reuses the toy store of
test_cv_audit_fixes.
"""
import pytest

from qoyn_career.analysis import esco_engine as EE
from qoyn_career.analysis.esco_engine import EscoCareerEngine
from qoyn_career.kg.esco_store import EscoStore

from test_cv_audit_fixes import DENY, S, SKILLS, XWALK, StubLinker, engine


def _ev(eng, text, uri):
    return [e for e in eng.profile_evidence(text).get(uri, []) if e.kind == "label_match"]


def _entry(res, uri_label):
    return next((s for s in res["skills"] if s["label"] == uri_label or uri_label in s["also_matches"]), None)


# ------------------------------------------------------------------ inner label match (fix 1)
def test_preferred_label_named_inside_a_longer_segment_is_explicit():
    text = "Coursework in robotics and machine learning at a state college"
    eng = engine()
    rob = _ev(eng, text, S + "rob")
    assert len(rob) == 1 and rob[0].quote == "robotics" and rob[0].locator == f"{text.index('robotics')}-{text.index('robotics') + 8}"
    assert _ev(eng, text, S + "ml")[0].quote == "machine learning"
    res = eng.profile_skills(text)
    assert _entry(res, "robotics")["explicit"] and _entry(res, "robotics")["demonstrated"]


def test_longest_inner_match_wins_and_matches_do_not_overlap():
    text = "Built tools with Microsoft Visual C++ for clients"
    eng = engine()
    assert [e.quote for e in _ev(eng, text, S + "msvc")] == ["Microsoft Visual C++"]
    assert _ev(eng, text, S + "cpp") == []                    # "C++" is inside the longer label match


def test_uncorroborated_alternative_label_inside_a_segment_is_not_matched():
    # "data analysis" is only an ALTERNATIVE label of statistics: inside a sentence it is not
    # evidence of statistics unless the independent semantic linker agrees on that span
    text = "Did data analysis for regional sales teams"
    assert _ev(engine(), text, S + "stat") == []
    eng = engine({text: [(S + "stat", 0.4)]})
    assert [e.quote for e in _ev(eng, text, S + "stat")] == ["data analysis"]


def test_short_one_word_inner_matches_are_ignored():
    store = EscoStore([{"uri": S + "sql", "label": {"en": "SQL"}, "alt": {}, "broader": []},
                       {"uri": S + "bank", "label": {"en": "banking"}, "alt": {}, "broader": []}], [], denylist=frozenset())
    eng = EscoCareerEngine(store, StubLinker({}), crosswalk={})
    text = "Wrote queries in SQL for retail banking teams"
    assert _ev(eng, text, S + "sql") == []                    # 3 characters: too ambiguous as an inner match
    assert [e.quote for e in _ev(eng, text, S + "bank")] == ["banking"]


def test_whole_segment_rules_are_unchanged_and_the_switch_turns_it_off(monkeypatch):
    assert _entry(engine().profile_skills("Tools: Robotics, Git"), "robotics")["explicit"]
    monkeypatch.setattr(EE, "INNER_LABEL_MATCH", False)
    assert _ev(engine(), "Coursework in robotics and machine learning at a state college", S + "rob") == []


def test_vendor_guard_applies_to_inner_matches():
    store = EscoStore([{"uri": S + "visio", "label": {"en": "Microsoft Visio"}, "alt": {"en": ["Visio"]}, "broader": []},
                       {"uri": S + "acro", "label": {"en": "Adobe Acrobat"}, "alt": {}, "broader": []}], [], denylist=frozenset())
    eng = EscoCareerEngine(store, StubLinker({}), crosswalk={})
    assert [e.quote for e in _ev(eng, "Prepared diagrams in Microsoft Visio weekly", S + "visio")] == ["Microsoft Visio"]
    assert _ev(eng, "Prepared diagrams in MS Office weekly", S + "visio") == []


def test_all_caps_names_and_short_generic_words_are_not_inner_matches():
    store = EscoStore([{"uri": S + "salt", "label": {"en": "Salt (tools for software configuration management)"}, "alt": {"en": ["Salt"]}, "broader": []},
                       {"uri": S + "plan", "label": {"en": "plan"}, "alt": {}, "broader": []},
                       {"uri": S + "java", "label": {"en": "Java"}, "alt": {}, "broader": []},
                       {"uri": S + "nasa", "label": {"en": "NASA standards"}, "alt": {"en": ["NASA"]}, "broader": []}], [], denylist=frozenset())
    text = "Clerk at The SALT Group; plan and deliver lessons; wrote Java services; met NASA rules"
    seg = next(x for x in __import__("qoyn_career.linking.profile_linker", fromlist=["x"]).linkable_segments(text) if "SALT" in x.text)
    eng = EscoCareerEngine(store, StubLinker({seg.text: [(S + "salt", 0.4)]}), crosswalk={})
    assert _ev(eng, text, S + "salt") == []                   # corroborated alt label, but written as an org name
    assert _ev(eng, text, S + "plan") == []                   # 4-letter lowercase everyday word
    assert [e.quote for e in _ev(eng, text, S + "java")] == ["Java"]
    assert [e.quote for e in _ev(eng, text, S + "nasa")] == []  # alt "NASA" is uncorroborated: still not matched
