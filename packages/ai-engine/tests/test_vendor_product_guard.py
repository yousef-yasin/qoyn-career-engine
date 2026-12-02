"""Regression tests for external-evaluation finding 4: vendor-only mentions ("MS Office", "Adobe
Acrobat", "Adobe CC") must not support a DIFFERENT product of the same vendor.

Synthetic snippets only. Labels mirror ESCO v1.2.1 (incl. its alternative labels); URIs are toy URIs.
"""
import pytest

from qoyn_career.analysis import esco_engine as EE
from qoyn_career.analysis.esco_engine import EscoCareerEngine
from qoyn_career.kg.esco_store import EscoStore

from test_cv_audit_fixes import StubLinker

S = "x:"
SKILLS = [
    {"uri": S + "gfx", "label": {"en": "graphics editor software"}, "alt": {}, "broader": []},
    {"uri": S + "visio", "label": {"en": "Microsoft Visio"},
     "alt": {"en": ["MS Visio", "Microsoft Office Visio", "Visio 2016"]}, "broader": []},
    {"uri": S + "ill", "label": {"en": "Adobe Illustrator"}, "alt": {"en": ["Adobe Illustrator CC"]}, "broader": [S + "gfx"]},
    {"uri": S + "ps", "label": {"en": "Adobe Photoshop"}, "alt": {"en": ["Adobe Photoshop CC"]}, "broader": [S + "gfx"]},
    {"uri": S + "office", "label": {"en": "use microsoft office"}, "alt": {}, "broader": []},
    {"uri": S + "ordb", "label": {"en": "Oracle Relational Database"}, "alt": {}, "broader": []},
    {"uri": S + "ar", "label": {"en": "augmented reality"}, "alt": {"en": ["AR"]}, "broader": []},
    {"uri": S + "book", "label": {"en": "keep records of finances"}, "alt": {}, "broader": []},
    {"uri": S + "entry", "label": {"en": "perform data entry"}, "alt": {}, "broader": []},   # in no occupation
]
# A prepress-like occupation (graphics tools) and an office-administration-like one.
OCCS = [
    {"uri": "o:prepress", "label": {"en": "prepress operator"}, "isco_group": "7321",
     "essential_skills": [S + "ill", S + "ps", S + "visio", S + "gfx"], "optional_skills": []},
    {"uri": "o:office", "label": {"en": "office clerk"}, "isco_group": "4110",
     "essential_skills": [S + "office", S + "ordb", S + "book"], "optional_skills": []},
]


def engine(table):
    return EscoCareerEngine(EscoStore(SKILLS, OCCS, denylist=frozenset()), StubLinker(table), crosswalk={})


@pytest.mark.parametrize("quote,uri", [
    ("MS Office", S + "visio"),                                 # suite, not Visio
    ("Microsoft Word, Excel and PowerPoint", S + "visio"),      # other Microsoft products
    ("Adobe Acrobat", S + "ill"),                               # a different Adobe product
    ("Adobe Acrobat", S + "ps"),
    ("Adobe CC", S + "ill"),                                    # umbrella: names no single product
])
def test_vendor_only_mention_does_not_support_another_product(quote, uri):
    eng = engine({quote: [(uri, 0.55)]})
    assert uri not in eng.profile_evidence(quote)


@pytest.mark.parametrize("quote,uri", [
    ("Visio", S + "visio"),                                     # product named, vendor not mentioned
    ("Skilled in MS Visio", S + "visio"),                       # alias MS -> Microsoft, product named
    ("Proficient in Microsoft Office Visio", S + "visio"),      # an ESCO alternative label
    ("Adobe Photoshop/Illustrator", S + "ill"),                 # product named in a co-listed pair
    ("Oracle Database", S + "ordb"),                            # ANY product word suffices
    ("MS Office", S + "office"),                                # task label, not a "<Vendor> <Product>" label
    ("AR", S + "ar"),                                           # concepts without a vendor prefix: unaffected
])
def test_legitimate_product_and_non_vendor_links_are_kept(quote, uri):
    eng = engine({quote: [(uri, 0.55)]})
    assert uri in eng.profile_evidence(quote)


def test_rejected_child_link_does_not_reach_the_parent_through_the_hierarchy():
    eng = engine({"Adobe Acrobat": [(S + "ill", 0.55), (S + "ps", 0.55)]})
    ev = eng.profile_evidence("Adobe Acrobat")
    assert eng._requirement_conf(S + "gfx", ev)[0] == 0.0


PROFILE = "MS Office\nAdobe Acrobat\nAdobe CC\nBookkeeping\nData entry"
PROFILE_LINKS = {"MS Office": [(S + "visio", 0.55), (S + "office", 0.7)],
                 "Adobe Acrobat": [(S + "ill", 0.45), (S + "ps", 0.45)],
                 "Adobe CC": [(S + "ill", 0.55), (S + "ps", 0.5)],
                 "Bookkeeping": [(S + "book", 0.6)],
                 "Data entry": [(S + "entry", 0.6)]}


def test_office_and_adobe_mentions_no_longer_rank_the_graphics_occupation_first(monkeypatch):
    monkeypatch.setattr(EE, "VENDOR_PRODUCT_GUARD", False)       # the external-eval failure, reproduced
    assert engine(PROFILE_LINKS).recommend(PROFILE, top_k=2)[0]["label"] == "prepress operator"
    monkeypatch.setattr(EE, "VENDOR_PRODUCT_GUARD", True)
    recs = engine(PROFILE_LINKS).recommend(PROFILE, top_k=2)
    assert [r["label"] for r in recs] == ["office clerk"]           # no graphics evidence is left at all


def test_guard_is_on_by_default_and_can_be_disabled(monkeypatch):
    assert EE.VENDOR_PRODUCT_GUARD is True
    monkeypatch.setattr(EE, "VENDOR_PRODUCT_GUARD", False)
    eng = engine({"MS Office": [(S + "visio", 0.55)]})
    assert S + "visio" in eng.profile_evidence("MS Office")      # pre-guard behaviour, for comparisons


def test_other_guards_keep_their_defaults():
    assert EE.ACRONYM_PAIR_GUARD is True and EE.GENERIC_EVIDENCE_GUARD is False
