import json
from pathlib import Path

import pytest

from qoyn_career.evaluation.benchmark import run
from qoyn_career.evaluation.metrics import (citation_validity, expected_calibration_error, micro_prf,
                                            mrr, ndcg_at_k, prf, recall_at_k)
from qoyn_career.evidence.model import combine
from qoyn_career.retrieval.hybrid import BM25Retriever, Document, HybridRetriever, normalize
from qoyn_career.sources.registry import load_registry
from qoyn_career.understanding.extractors import EnsembleExtractor, LexicalExtractor, LLMExtractor

TEXT = "I build APIs in Python and query MySQL."


# ---------------- evidence
def test_combine_noisy_or():
    assert combine([]) == 0.0
    assert combine([0.5, 0.5]) == 0.75
    assert combine([1.0, 1.0]) < 1.0


# ---------------- sources
def test_registry_statuses():
    reg = load_registry()
    assert reg.usable("esco") and reg.usable("onet") and reg.usable("profile")
    assert not reg.usable("jo_dos")        # licence unverified -> candidate only
    assert not reg.usable("sfia")          # licence required -> deferred
    assert "CC BY 4.0" in reg.get("onet").attribution and "31.0" in reg.get("onet").attribution


# ---------------- understanding
def test_lexical_extractor_reuses_foundation():
    found = {s.canonical_id: s for s in LexicalExtractor().extract(TEXT, ["Git"])}
    assert {"python", "mysql", "api", "git"} <= set(found)
    assert found["git"].evidence[0].kind == "declared"
    assert found["python"].evidence[0].quote == "Python"


def fake_llm(payload):
    return lambda prompt: json.dumps(payload)


def test_llm_extractor_keeps_only_span_verified_mentions():
    ex = LLMExtractor(fake_llm({"mentions": [
        {"skill": "Python", "quote": "Python"},                 # ok
        {"skill": "Kubernetes", "quote": "deployed on k8s"},    # hallucinated quote
        {"skill": "Basket weaving", "quote": "MySQL"},          # unknown skill
    ]}))
    found = ex.extract(TEXT)
    assert [s.canonical_id for s in found] == ["python"]
    assert found[0].evidence[0].kind == "llm_span"
    assert {r["reason"] for r in ex.rejected} == {"quote_not_in_text", "unknown_skill"}


def test_llm_extractor_invalid_json_fails_closed():
    ex = LLMExtractor(lambda p: "not json")
    assert ex.extract(TEXT) == [] and ex.rejected[0]["reason"] == "invalid_json"


def test_ensemble_merges_evidence():
    ex = EnsembleExtractor(LexicalExtractor(), LLMExtractor(fake_llm({"mentions": [{"skill": "python", "quote": "Python"}]})))
    py = next(s for s in ex.extract(TEXT) if s.canonical_id == "python")
    assert {e.kind for e in py.evidence} == {"profile_span", "llm_span"}


# ---------------- retrieval
DOCS = [Document("a", "Python (computer programming) | بايثون", "esco", "uri:a"),
        Document("b", "SQL | لغة الاستعلام البنيوية", "esco", "uri:b"),
        Document("c", "machine learning | التعلّم الآلي", "esco", "uri:c")]


def test_arabic_normalization():
    assert normalize("التعلّم") == "التعلم"
    assert normalize("أحمد") == normalize("احمد")


def test_bm25_english_and_arabic():
    bm = BM25Retriever(DOCS)
    assert bm.search("python")[0].doc.id == "a"
    assert bm.search("التعلم الالي")[0].doc.id == "c"
    assert bm.search("nothing matches")== []


class StubDense:
    name = "dense"

    def search(self, q, k=10):
        from qoyn_career.retrieval.hybrid import Hit
        return [Hit(DOCS[2], 0.9, "dense"), Hit(DOCS[0], 0.5, "dense")]


def test_hybrid_rrf_fuses_and_keeps_citations():
    hits = HybridRetriever([BM25Retriever(DOCS), StubDense()]).search("python", k=3)
    assert hits[0].doc.id == "a"                 # ranked by both retrievers
    assert all(h.doc.locator.startswith("uri:") for h in hits)


# ---------------- metrics
def test_metrics():
    assert prf({"a", "b"}, {"a", "c"}) == (0.5, 0.5, 0.5)
    assert prf(set(), set()) == (1.0, 1.0, 1.0)
    assert micro_prf([({"a"}, {"a"}), ({"b"}, {"c"})]) == (0.5, 0.5, 0.5)
    assert recall_at_k(["x", "a"], {"a"}, 1) == 0.0 and recall_at_k(["x", "a"], {"a"}, 2) == 1.0
    assert mrr(["x", "a"], {"a"}) == 0.5
    assert ndcg_at_k(["a", "b"], {"a": 1, "b": 1}, 2) == 1.0
    assert expected_calibration_error([0.9, 0.9], [True, False]) == pytest.approx(0.4)
    assert expected_calibration_error([], []) is None


def test_citation_validity_rejects_unusable_sources():
    reg = load_registry()
    good = {"evidence": [{"source_id": "esco", "locator": "uri"}]}
    bad = {"evidence": [{"source_id": "jo_dos", "locator": "x"}]}
    assert citation_validity([good, bad], reg) == 0.5
    assert citation_validity([{"evidence": []}], reg) == 0.0


# ---------------- benchmark (regression guard on the seed set)
def test_seed_benchmark_baseline(real):
    r = run(str(Path(__file__).resolve().parents[1] / "eval/authored/seed_v0.jsonl"), real)
    assert r["cases"] == 8
    assert r["skill_extraction"]["micro_precision"] >= 0.95
    assert r["skill_extraction"]["micro_recall"] >= 0.75
    assert r["citation_validity"] == 1.0
    failed = {f["id"] for f in r["failures"]}
    assert "en-trap-1" not in failed and "en-trap-2" not in failed   # traps must pass
    assert failed <= {"en-implicit-1", "ar-1", "ar-2"}                # only documented known failures
