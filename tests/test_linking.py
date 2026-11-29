import csv

import pytest

from qoyn_career.evaluation.skill_linking import evaluate, load_cases, mrr, recall_at_k, rp_at_k
from qoyn_career.kg.esco_store import EscoStore
from qoyn_career.linking.linkers import BM25Linker, RRFLinker
from qoyn_career.sources.registry import load_registry

SKILLS = [
    {"uri": "u:py", "label": {"en": "Python (computer programming)", "ar": "بايثون"},
     "alt": {"en": ["Python"]}, "description": "A programming language."},
    {"uri": "u:sql", "label": {"en": "SQL", "ar": "لغة الاستعلام البنيوية"},
     "alt": {"en": ["structured query language"]}, "description": "Database query language."},
    {"uri": "u:cust", "label": {"en": "assist customers"}, "alt": {"en": ["help customers"]}, "description": ""},
]


@pytest.fixture()
def store():
    return EscoStore(SKILLS)


def test_store_label_resolution_prefers_preferred_label(store):
    assert store.uri_for_label("sql") == "u:sql"
    assert store.uri_for_label("Help Customers") == "u:cust"   # alt label fallback
    assert store.uri_for_label("unknown") is None
    assert store.label("u:py", "ar") == "بايثون"


def test_documents_language_filter(store):
    en = {d.id: d.text for d in store.documents(langs=("en",))}
    assert "بايثون" not in en["u:py"] and "Python" in en["u:py"]
    both = {d.id: d.text for d in store.documents()}
    assert "بايثون" in both["u:py"]


def test_load_cases_drops_not_present_and_counts_unresolved(store, tmp_path):
    p = tmp_path / "t.csv"
    with open(p, "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(["sentence", "span", "sub_span", "label"])
        w.writerow(["we use python and sql", "python", "", "Python (computer programming)"])
        w.writerow(["we use python and sql", "sql", "", "SQL"])
        w.writerow(["redis", "redis", "", "LABEL NOT PRESENT"])
        w.writerow(["obsolete", "x", "", "label removed in v1.2"])
    d = load_cases(p, store)
    assert d["cases"] == [{"text": "we use python and sql", "gold": {"u:py", "u:sql"}}]
    assert d["unresolved_labels"] == ["label removed in v1.2"]


def test_metrics():
    assert mrr(["a", "b"], {"b"}) == 0.5
    assert rp_at_k(["a", "b", "c"], {"a", "c"}, 5) == 1.0      # denominator min(k,|G|)
    assert recall_at_k(["a"], {"a", "b"}, 5) == 0.5


def test_bm25_and_rrf_linkers_end_to_end(store):
    docs = store.documents()
    cases = [{"text": "Experience with Python and SQL", "gold": {"u:py", "u:sql"}},
             {"text": "you will help our customers", "gold": {"u:cust"}},
             {"text": "خبرة في بايثون", "gold": {"u:py"}}]
    bm = BM25Linker(docs)
    r = evaluate(bm, cases)
    assert r["n"] == 3 and r["mrr"] == 100.0
    fused = RRFLinker([bm, bm]).rank(["python"], k=2)[0]
    assert fused[0][0] == "u:py"


def test_registry_rejects_unverified_and_non_data_sources():
    reg = load_registry()
    assert reg.usable("esco") and reg.usable("world_bank_wdi")
    assert not reg.usable("ilostat")                       # licence unverified
    assert not reg.usable("bench_techwolf_tech")           # benchmark, not a citable data source
    assert reg.get("model_jina-embeddings-v3").status == "rejected"   # non-commercial
    for s in reg.all():
        assert s.url or s.kind == "user_data"
