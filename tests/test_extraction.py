import pytest

from qoyn_skill_intelligence.extraction import SkillExtractor


@pytest.fixture(scope="module")
def ex():
    return SkillExtractor()


def ids(ex, text):
    return set(ex.extract_ids(text))


def test_java_not_detected_inside_javascript(ex):
    # Legacy cv_engine used substring matching and would report both.
    assert ids(ex, "I build SPAs in JavaScript.") == {"javascript"}


def test_longest_alias_wins(ex):
    found = ids(ex, "Shipped two apps with React Native.")
    assert "react_native" in found
    assert "react" not in found


def test_symbols_in_skill_names(ex):
    assert {"cpp", "csharp", "nodejs"} <= ids(ex, "Languages: C++, C#; backend in Node.js")


def test_ambiguous_aliases_ignored_in_prose(ex):
    found = ids(ex, "Please find my CV attached. I want to go to R&D and get a C grade.")
    assert not found & {"computer_vision", "go", "r", "c"}


def test_hyphen_and_spacing_variants(ex):
    assert "machine_learning" in ids(ex, "Strong machine-learning background")
    assert "machine_learning" in ids(ex, "Strong machine   learning background")


def test_sentence_punctuation_does_not_block_match(ex):
    assert "python" in ids(ex, "My main language is Python.")


def test_counts_and_evidence(ex):
    text = "Python scripts, Python APIs and more python."
    m = next(x for x in ex.extract(text) if x.skill_id == "python")
    assert m.count == 3
    assert m.evidence[0] == {"text": "Python", "start": 0, "end": 6}


def test_realistic_cv(ex):
    cv = """
    Yousef - Software Engineering student
    Skills: Python, pandas, NumPy, scikit-learn, SQL (MySQL), Git/GitHub, Docker
    Projects: Built a RESTful API with FastAPI; trained CNNs with PyTorch for computer vision.
    """
    found = ids(ex, cv)
    assert {"python", "pandas", "numpy", "scikit_learn", "sql", "mysql", "git", "github",
            "docker", "api", "fastapi", "pytorch", "computer_vision"} <= found
    assert "java" not in found


def test_empty_text(ex):
    assert ex.extract("") == []
    assert ex.extract(None) == []


def test_sql_not_detected_inside_nosql(ex):
    assert ids(ex, "Experience with NoSQL stores") == {"nosql"}
