import pytest

from qoyn_career.linking.profile_linker import SEGMENT_MODES, WAW_STOPWORDS, segment
from qoyn_career.retrieval.hybrid import normalize, tokenize

CASES = [
    "خبرة في Python و SQL وتحليل البيانات باستخدام pandas",
    "تطوير الويب وواجهات المستخدم، والبرمجة بلغة Java",
    "Skills: Python, SQL, Docker\nI help customers daily.",
    "Built REST APIs, unit tests and CI pipelines; mentored juniors",
    "",
]


@pytest.mark.parametrize("mode", SEGMENT_MODES)
@pytest.mark.parametrize("text", CASES)
def test_offsets_always_index_original_text(text, mode):
    for s in segment(text, mode=mode):
        assert text[s.start:s.end] == s.text and s.text == s.text.strip()


def texts(t, mode="aggressive+en"):
    return [s.text for s in segment(t, mode=mode)]


def test_waw_conjunction_split_on_arabic_words_and_latin_terms():
    assert texts(CASES[0]) == ["خبرة في Python", "SQL", "تحليل البيانات باستخدام pandas"]


def test_waw_root_letter_words_are_not_split():
    # "ويب" (web) and "واجهات" (interfaces) begin with a root waw; only the conjunction is cut
    assert texts(CASES[1]) == ["تطوير الويب", "واجهات المستخدم", "البرمجة بلغة Java"]
    assert texts("تصميم واجهة المستخدم") == ["تصميم واجهة المستخدم"]
    assert {"ويب", "واجهة", "وظيفة"} <= WAW_STOPWORDS


def test_conservative_mode_only_splits_safe_cases():
    assert texts("الأمن السيبراني واختبار الاختراق", "conservative") == ["الأمن السيبراني واختبار الاختراق"]
    assert texts("الأمن السيبراني واختبار الاختراق", "aggressive") == ["الأمن السيبراني", "اختبار الاختراق"]
    assert texts("البرمجة والتصميم", "conservative") == ["البرمجة", "التصميم"]


def test_english_lists_split_on_commas_and_and():
    assert texts("Built REST APIs, unit tests, docs and CI pipelines") == [
        "Built REST APIs", "unit tests", "docs", "CI pipelines"]
    # Known limitation (rule fixed on validation): a 1-comma list "A, B and C" is not split.
    assert texts(CASES[3]) == ["Built REST APIs, unit tests and CI pipelines", "mentored juniors"]
    assert texts("I enjoy reading and writing") == ["I enjoy reading and writing"]   # not a list
    assert texts(CASES[3], "m3") == ["Built REST APIs, unit tests and CI pipelines", "mentored juniors"]


def test_arabic_comma_and_semicolon():
    assert texts("Python، SQL؛ Docker") == ["Python", "SQL", "Docker"]


def test_normalization_spelling_variants_and_digits():
    assert normalize("خبرة ٣ سنوات") == normalize("خبرة 3 سنوات")
    assert normalize("۵") == "5"
    assert normalize("کمپیوتر") == normalize("كمپيوتر")          # Persian kaf/yeh -> Arabic
    assert normalize("الإحصاء") == normalize("الاحصاء")           # hamza-alef variants
    assert normalize("مُبَرْمِج") == normalize("مبرمج")            # diacritics stripped
    assert normalize("بـرمجة") == normalize("برمجة")               # tatweel stripped
    assert tokenize("Python و SQL") == ["python", "و", "sql"]


# ------------------------------------------------------------- evidence types (descriptive)
def test_evidence_types_en_ar():
    from qoyn_career.evidence.model import evidence_type_for
    assert evidence_type_for("Built REST APIs with FastAPI", False) == "project_usage"
    assert evidence_type_for("طورت تطبيقات باستخدام Python", False) == "project_usage"
    assert evidence_type_for("Familiar with Docker basics", False) == "weak_claim"
    assert evidence_type_for("لدي إلمام بلغة SQL", False) == "weak_claim"
    assert evidence_type_for("Python", True) == "explicit_list"
    assert evidence_type_for("Strong statistics background", False) == "contextual"


def test_engine_tags_evidence_without_changing_strength():
    from qoyn_career.analysis.esco_engine import EscoCareerEngine
    from qoyn_career.kg.esco_store import EscoStore
    store = EscoStore([{"uri": "s:sql", "label": {"en": "SQL"}, "alt": {}}], [])
    eng = EscoCareerEngine(store, None, crosswalk={"sql": ["s:sql"], "docker": ["s:sql"]})
    ev = eng.profile_evidence("Skills: SQL, Excel, Git\nFamiliar with Docker basics.", declared=["sql"])
    types = sorted(e.evidence_type for e in ev["s:sql"])
    # lexical span + exact ESCO label match on the same "SQL" item (Fix 3), declared, weak claim
    assert types == ["declared", "explicit_list", "explicit_list", "weak_claim"]
    assert {e.kind for e in ev["s:sql"]} == {"declared", "profile_span", "label_match"}
    assert {e.strength for e in ev["s:sql"] if e.kind in ("profile_span", "label_match")} == {0.6}


# ------------------------------------------------------------- ambiguous aliases (authored hard negatives)
def test_authored_hard_negatives_have_no_lexical_false_positives():
    import json
    from pathlib import Path
    from qoyn_career.understanding.extractors import LexicalExtractor
    lx = LexicalExtractor()
    path = Path(__file__).resolve().parents[1] / "eval" / "authored" / "hard_negatives_v1.jsonl"
    for line in path.read_text("utf-8").splitlines():
        c = json.loads(line)
        got = {i.canonical_id for i in lx.extract(c["text"])}
        assert not set(c["must_not"]) & got, c["id"]
        assert set(c["must"]) <= got, c["id"]
