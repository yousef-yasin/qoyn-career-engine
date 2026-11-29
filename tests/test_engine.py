import json

from qoyn_career.cli import main
from qoyn_career.evaluation.metrics import citation_validity


def test_assessed_path_with_evidence_and_citations(toy):
    r = toy.analyze("ds", "I use Python and SQL daily.")
    assert r["verdict"] == "assessed"
    assert r["counts"] == {"demonstrated": 2, "not_demonstrated": 1, "not_assessable": 1}
    assert [g["label"] for g in r["gaps"]] == ["statistics"]
    py = next(i for i in r["requirements"] if i["label"] == "python")
    assert py["evidence"][0]["quote"] == "Python" and py["evidence"][0]["locator"] == "6-12"
    assert 0 < py["confidence"] < 1
    assert citation_validity(r["claims"], toy.registry) == 1.0
    assert "ESCO" in r["citations"][0]["attribution"]


def test_not_assessable_is_not_a_gap(toy):
    r = toy.analyze("ds", "Python")
    team = next(i for i in r["requirements"] if i["label"] == "teamwork")
    assert team["status"] == "not_assessable" and team["confidence"] is None
    assert "teamwork" not in [g["label"] for g in r["gaps"]]


def test_more_evidence_raises_confidence(toy):
    one = toy.analyze("ds", "Python")
    two = toy.analyze("ds", "Python. More Python.", declared=["python"])
    c = lambda r: next(i for i in r["requirements"] if i["label"] == "python")["confidence"]  # noqa: E731
    assert c(two) > c(one)
    assert c(two) < 1.0  # never certain


def test_implied_skill_counts_with_weaker_evidence(toy):
    r = toy.analyze("ds", "Built dashboards backed by PostgreSQL.")
    sql = next(i for i in r["requirements"] if i["label"] == "sql")
    assert sql["status"] == "demonstrated"
    assert sql["evidence"][0]["kind"] == "implied"


def test_arabic_labels(toy):
    r = toy.analyze("ds", "Python", lang="ar")
    assert "بايثون" in [i["label"] for i in r["requirements"]]


def test_recommend_ranks_matching_occupation_first(toy):
    assert toy.recommend("JavaScript and CSS with some SQL")[0]["occupation"] == "web"
    assert toy.recommend("Python, SQL and statistics")[0]["occupation"] == "ds"


def test_unknown_occupation(toy):
    r = toy.analyze("astronaut", "x")
    assert r["ok"] is False and "ds" in r["available"]


def test_real_esco_sample_abstains_when_thin(real):
    # Real ESCO occupations are mostly broad competences outside the crosswalk.
    r = real.analyze("data_scientist", "Python, SQL, statistics")
    assert r["verdict"] == "insufficient_evidence"
    assert r["assessability"] < 0.10
    assert "no readiness verdict" in r["caveats"][0]
    assert r["occupation"]["labels"]["ar"]


def test_real_sample_integrity(real):
    g = real.graph
    assert g.version == "v1.2.1" and len(g.occupations) == 5
    for occ in g.occupations.values():
        assert occ.uri.startswith("http://data.europa.eu/esco/occupation/")
        assert all(r.skill_uri.startswith("http://data.europa.eu/esco/skill/") for r in occ.requirements)
    assert g.esco_for("python") == ["http://data.europa.eu/esco/skill/ccd0a1d9-afda-43d9-b901-96344886e14d"]


def test_suggest_returns_cited_candidates(real):
    hits = real.suggest_esco_skills("python programming")
    assert hits and hits[0]["source_id"] == "esco" and hits[0]["status"] == "candidate"
    assert "Python" in hits[0]["text"]


def test_cli_analyze_and_sources(capsys):
    assert main(["analyze", "--occupation", "web_developer", "--text", "JavaScript, CSS"]) == 0
    out = json.loads(capsys.readouterr().out)
    assert out["occupation"]["key"] == "web_developer"
    assert main(["sources"]) == 0
    ids = {s["id"] for s in json.loads(capsys.readouterr().out)}
    assert {"esco", "onet", "ilostat"} <= ids
