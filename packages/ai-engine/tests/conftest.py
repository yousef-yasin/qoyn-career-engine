import pytest

from qoyn_career.analysis.engine import CareerEngine
from qoyn_career.kg.graph import SkillGraph

U = "http://example.test/skill/"


@pytest.fixture(scope="session")
def toy_graph():
    """Small synthetic graph where most requirements are assessable."""
    skills = {f"{U}{n}": {"labels": {"en": n, "ar": ar}} for n, ar in
              [("python", "بايثون"), ("sql", "لغة الاستعلام"), ("statistics", "إحصاء"),
               ("javascript", "جافاسكريبت"), ("css", "css"), ("teamwork", "عمل جماعي")]}
    return SkillGraph({
        "source_id": "esco", "esco_version": "test",
        "skills": skills,
        "crosswalk": {n: [{"esco_uri": f"{U}{n}"}] for n in ("python", "sql", "statistics", "javascript", "css")},
        "occupations": {
            "http://example.test/occ/ds": {
                "key": "ds", "labels": {"en": "data scientist"}, "isco_group": "2511",
                "essential_skills": [{"uri": f"{U}python", "title": "python"},
                                     {"uri": f"{U}sql", "title": "sql"},
                                     {"uri": f"{U}statistics", "title": "statistics"}],
                "optional_skills": [{"uri": f"{U}teamwork", "title": "teamwork"}]},
            "http://example.test/occ/web": {
                "key": "web", "labels": {"en": "web developer"}, "isco_group": "2513",
                "essential_skills": [{"uri": f"{U}javascript", "title": "javascript"},
                                     {"uri": f"{U}css", "title": "css"},
                                     {"uri": f"{U}sql", "title": "sql"}],
                "optional_skills": []},
        },
    })


@pytest.fixture(scope="session")
def toy(toy_graph):
    return CareerEngine(graph=toy_graph)


@pytest.fixture(scope="session")
def real():
    return CareerEngine()
