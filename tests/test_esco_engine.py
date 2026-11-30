import pytest

from qoyn_career.analysis.esco_engine import EscoCareerEngine
from qoyn_career.kg.esco_store import EscoStore
from qoyn_career.linking import calibration
from qoyn_career.linking.linkers import BM25Linker
from qoyn_career.linking.profile_linker import ProfileLinker, segment

SK = [
    {"uri": "s:prog", "label": {"en": "computer programming", "ar": "برمجة الحاسوب"}, "alt": {}, "broader": []},
    {"uri": "s:py", "label": {"en": "Python (computer programming)"}, "alt": {"en": ["Python"]}, "broader": ["s:prog"]},
    {"uri": "s:sql", "label": {"en": "SQL"}, "alt": {}, "broader": []},
    {"uri": "s:stats", "label": {"en": "statistics"}, "alt": {}, "broader": []},
    {"uri": "s:cust", "label": {"en": "assist customers"}, "alt": {"en": ["help customers"]}, "broader": []},
]
OCC = [
    {"uri": "o:ds", "label": {"en": "data scientist", "ar": "عالم البيانات"}, "isco_group": "2511",
     "essential_skills": ["s:prog", "s:sql", "s:stats"], "optional_skills": ["s:cust"]},
    {"uri": "o:shop", "label": {"en": "shop assistant"}, "isco_group": "5223",
     "essential_skills": ["s:cust"], "optional_skills": []},
]
CAL = {1: 0.8, 2: 0.4, 3: 0.2}


@pytest.fixture(scope="module")
def eng():
    store = EscoStore(SK, OCC, version="test")
    pl = ProfileLinker(BM25Linker(store.documents()), CAL, top_k=1)
    return EscoCareerEngine(store, pl, crosswalk={"sql": ["s:sql"]})


# ------------------------------------------------------------- calibration
def test_calibration_fit_and_apply():
    t = calibration.fit([["a", "x"], ["y", "b"]], [{"a"}, {"b"}], max_rank=2)
    assert t == {1: round(2 / 4, 4), 2: round(2 / 4, 4)}       # Laplace (1+1)/(2+2)
    assert calibration.apply({1: 0.9, 2: 0.5}, 7) == 0.5
    assert calibration.ece_of({1: 1.0}, [["a"], ["b"]], [{"a"}, {"a"}], max_rank=1) == 0.5


# ------------------------------------------------------------- segmentation
def test_segment_sentences_and_skill_lists_with_offsets():
    text = "Skills: Python, SQL, Docker\nI help customers daily. خبرة في الإحصاء"
    segs = segment(text)
    assert [s.text for s in segs][:3] == ["Skills: Python", "SQL", "Docker"]
    for s in segs:
        assert text[s.start:s.end] == s.text
    assert "خبرة في الإحصاء" in [s.text for s in segs]


# ------------------------------------------------------------- engine
def test_analyze_uses_semantic_lexical_and_hierarchy_evidence(eng):
    r = eng.analyze("o:ds", "I write Python. Statistics daily. Queries in SQL.")
    st = {i["label"]: i for i in r["requirements"]}
    assert st["computer programming"]["evidence"][0]["kind"] == "hierarchy"     # via narrower Python
    assert st["computer programming"]["confidence"] == pytest.approx(0.8 * 0.7)
    assert st["statistics"]["status"] == "demonstrated"
    kinds = {e["kind"] for e in st["SQL"]["evidence"]}
    assert {"profile_span"} <= kinds                                           # lexical via crosswalk
    # M4: lexical + semantic evidence on the SAME words counts once (no double counting)
    assert st["SQL"]["confidence"] == pytest.approx(0.8)
    assert r["verdict"] == "assessed" and r["citations"][0]["source_id"] == "esco"


def test_abstains_on_thin_profile(eng):
    r = eng.analyze("o:ds", "Python")
    assert r["verdict"] == "insufficient_evidence"
    assert eng.recommend("Python") == []


def test_recommend_orders_by_expected_coverage(eng):
    recs = eng.recommend("Python developer. SQL queries. statistics and help customers.", lang="ar")
    assert recs[0]["occupation_uri"] == "o:ds" and recs[0]["label"] == "عالم البيانات"
    assert recs[0]["essential_demonstrated"] >= 2


def test_degraded_mode_without_semantic_linker():
    store = EscoStore(SK, OCC)
    e = EscoCareerEngine(store, None, crosswalk={"sql": ["s:sql"]})
    r = e.analyze("o:ds", "SQL")
    assert r["linker"].startswith("lexical-only")


def test_unknown_occupation(eng):
    assert eng.analyze("o:nope")["ok"] is False


@pytest.mark.parametrize("scoring", EscoCareerEngine.SCORERS)
def test_all_scorers_rank_matching_occupation_first(eng, scoring):
    recs = eng.recommend("Python developer. SQL queries. statistics work.", scoring=scoring)
    assert recs[0]["occupation_uri"] == "o:ds"


def test_idf_downweights_ubiquitous_skills():
    occ = [{"uri": f"o:{i}", "label": {"en": str(i)}, "essential_skills": ["s:cust"] + (["s:sql"] if i == 0 else []),
            "optional_skills": []} for i in range(3)]
    e = EscoCareerEngine(EscoStore(SK, occ), None, crosswalk={})
    assert e.idf["s:sql"] > e.idf["s:cust"] >= 1.0   # in 1 of 3 occupations vs all 3


def test_distinct_mentions_reinforce_but_same_span_does_not():
    from qoyn_career.evidence.model import Evidence, combine_distinct
    a = Evidence("profile_span", "profile", "10-13", "SQL", 0.6)
    b = Evidence("semantic_link", "profile", "0-20", "Queries in SQL daily", 0.8)    # overlaps a
    c = Evidence("semantic_link", "profile", "40-55", "SQL tuning work", 0.8)        # separate mention
    d = Evidence("hierarchy", "profile", "10-13|narrower:s:x", "SQL", 0.56)          # derived from a
    assert combine_distinct([a, b, d]) == pytest.approx(0.8)
    assert combine_distinct([a, b, c]) == pytest.approx(1 - 0.2 * 0.2)
    assert combine_distinct([Evidence("declared", "profile", "declared_skills", "sql", 0.5), a]) == pytest.approx(0.8)


def test_selective_answer_level(eng):
    recs = eng.recommend("Python developer. SQL queries. statistics work.")
    assert recs[0]["answer_level"] in ("exact", "family") and "top1_margin" in recs[0]
    assert recs[0]["answer_level"] == ("exact" if recs[0]["top1_margin"] >= 0.05 else "family")
