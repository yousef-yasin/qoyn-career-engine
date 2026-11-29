import pytest

from qoyn_skill_intelligence.taxonomy import load_default_taxonomy, normalize_term, taxonomy_from_dict


@pytest.fixture(scope="module")
def tax():
    return load_default_taxonomy()


@pytest.mark.parametrize("term,expected", [
    ("Python", "python"), ("py", "python"), ("  PYTHON3 ", "python"),
    ("ML", "machine_learning"), ("machine-learning", "machine_learning"),
    ("Machine_Learning", "machine_learning"),
    ("C++", "cpp"), ("c#", "csharp"), ("Node.js", "nodejs"), ("React.js", "react"),
    ("rest api", "api"), ("RESTful API", "api"), ("postgres", "postgresql"),
    ("sklearn", "scikit_learn"), ("Go", "go"), ("R", "r"),
])
def test_resolve_aliases(tax, term, expected):
    assert tax.resolve(term) == expected


def test_resolve_unknown_returns_none(tax):
    assert tax.resolve("underwater basket weaving") is None


def test_java_and_javascript_are_distinct(tax):
    assert tax.resolve("java") == "java"
    assert tax.resolve("javascript") == "javascript"


def test_closure_is_transitive(tax):
    # Next.js -> React -> JavaScript
    assert {"nextjs", "react", "javascript"} <= tax.closure(["nextjs"])


def test_related_is_symmetric(tax):
    assert "postgresql" in tax.related_to("mysql")
    assert "mysql" in tax.related_to("postgresql")


def test_split_and_resolve_handles_arabic_comma_and_dedup(tax):
    known, unknown = tax.split_and_resolve("Python، py; SQL | mystery skill\nsql")
    assert known == ["python", "sql"]
    assert unknown == ["mystery skill"]


def test_normalize_term():
    assert normalize_term("  Deep   Learning!! ") == "deep learning"
    assert normalize_term(None) == ""


def test_duplicate_alias_rejected():
    data = {"skills": [
        {"id": "a", "name": "A", "aliases": ["x"]},
        {"id": "b", "name": "B", "aliases": ["x"]},
    ]}
    with pytest.raises(ValueError, match="alias"):
        taxonomy_from_dict(data)


def test_dangling_reference_rejected():
    with pytest.raises(ValueError, match="unknown skill"):
        taxonomy_from_dict({"skills": [{"id": "a", "name": "A", "implies": ["ghost"]}]})


def test_every_default_role_skill_exists(tax):
    from qoyn_skill_intelligence.roles import load_default_roles
    for role in load_default_roles():
        for req in role.requirements:
            assert req.skill_id in tax.skills
