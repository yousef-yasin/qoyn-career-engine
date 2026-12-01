import pytest

from qoyn_career.kg.esco_store import EscoStore
from qoyn_career.linking.cascade import (AgreementLinker, ClaudeVerifier, cascade_rerank, estimate_cost_usd,
                                         fit_agreement_calibration)
from qoyn_career.linking.linkers import BM25Linker
from qoyn_career.retrieval.hybrid import light_stem_ar, tokenize_stemmed
from qoyn_career.runtime.resources import GiB, MemoryStatus, check_model, memory_status


# ------------------------------------------------------------- memory guard
def test_memory_guard_refuses_large_model_on_small_host():
    small = MemoryStatus(16 * GiB, int(3.8 * GiB), int(3.8 * GiB))
    assert check_model("intfloat/multilingual-e5-small", small)["ok"]
    r = check_model("BAAI/bge-m3", small)
    assert not r["ok"] and r["required_gib"] == pytest.approx(5.23, abs=0.01)
    low_commit = MemoryStatus(16 * GiB, 10 * GiB, int(1.0 * GiB))
    assert check_model("intfloat/multilingual-e5-base", low_commit)["reason"] == "insufficient commit (page file)"


def test_memory_guard_never_guesses_unknown_models():
    assert not check_model("some/unknown-model")["ok"]


def test_memory_status_reads_real_host():
    st = memory_status()
    assert st.total_physical > 0 and 0 <= st.available_physical <= st.total_physical


# ------------------------------------------------------------- Arabic
def test_light_stem_arabic_only_and_min_length():
    assert light_stem_ar("البيانات") == "بيان"          # al- prefix and -at suffix stripped
    assert light_stem_ar("python") == "python"           # Latin untouched
    assert light_stem_ar("علم") == "علم"                 # never below 3 letters
    assert tokenize_stemmed("تحليل البيانات SQL") == ["تحليل", "بيان", "sql"]


def test_documents_drop_ar_withholds_only_arabic():
    store = EscoStore([{"uri": "u", "label": {"en": "statistics", "ar": "إحصاء"}, "alt": {}}])
    assert "إحصاء" in store.documents()[0].text
    held = store.documents(drop_ar=frozenset({"u"}))[0].text
    assert "إحصاء" not in held and "statistics" in held


# ------------------------------------------------------------- cascade
class Fixed:
    def __init__(self, name, top):
        self.name, self.top = name, top

    def rank(self, texts, k=20):
        return [[(u, 1.0 / (i + 1)) for i, u in enumerate(self.top)] for _ in texts]


def test_agreement_signal():
    agree = AgreementLinker(Fixed("a", ["x", "y"]), Fixed("b", ["x", "z"]))
    (fused, flag), = agree.rank_with_signal(["s"])
    assert flag and fused[0][0] == "x"
    (fused, flag), = AgreementLinker(Fixed("a", ["y", "x"]), Fixed("b", ["x", "y"])).rank_with_signal(["s"])
    assert not flag


def test_agreement_calibration_separates_buckets():
    runs = [(["a"], True), (["a"], True), (["b"], False), (["c"], False)]
    golds = [{"a"}, {"a"}, {"x"}, {"c"}]
    t = fit_agreement_calibration(runs, golds, max_rank=1)
    assert t["agree"][1] == pytest.approx(3 / 4) and t["disagree"][1] == pytest.approx(2 / 4)


def test_verifier_is_closed_set_and_span_verified():
    def fake(prompt):
        assert "1. SQL" in prompt and "2. Python" in prompt
        return ([{"candidate": 2, "quote": "Python"},          # ok
                 {"candidate": 9, "quote": "Python"},          # not a candidate
                 {"candidate": 1, "quote": "MySQL tuning"}],   # quote not in text
                120, 30)

    v = ClaudeVerifier({"u:sql": "SQL", "u:py": "Python"}, call=fake)
    r = v.verify("I write Python daily", ["u:sql", "u:py"])
    assert r.selected == [("u:py", "Python")]
    assert {x["reason"] for x in r.rejected} == {"not_a_candidate", "quote_not_in_segment"}
    assert (r.input_tokens, r.output_tokens) == (120, 30)
    assert cascade_rerank([("u:sql", 0.5), ("u:py", 0.4)], r)[0][0] == "u:py"


def test_verifier_fails_closed():
    def boom(prompt):
        raise TimeoutError

    r = ClaudeVerifier({}, call=boom).verify("x", ["u"])
    assert r.selected == [] and r.rejected[0]["reason"] == "call_failed:TimeoutError"
    assert cascade_rerank([("u", 1.0)], r) == [("u", 1.0)]


def test_cost_estimate_uses_list_prices():
    assert estimate_cost_usd(1_000_000, 0) == 4.0
    assert estimate_cost_usd(0, 1_000_000, "claude-haiku-5-5") == 0.5


def test_cascade_disabled_by_default():
    from qoyn_career.analysis import esco_engine
    assert getattr(esco_engine, "CASCADE_ENABLED", False) is False


# ------------------------------------------------------------- fallback chain, manifests, licences
def test_every_system_has_a_calibration_file():
    from importlib import resources
    from qoyn_career.analysis.esco_engine import SYSTEMS
    for _, _, _, cal, link_cal in SYSTEMS:
        assert resources.files("qoyn_career.data").joinpath(link_cal).is_file()
        assert resources.files("qoyn_career.data").joinpath(cal).is_file()


def test_fallback_to_lexical_only_when_memory_gate_refuses(monkeypatch):
    import qoyn_career.runtime.resources as R
    from qoyn_career.analysis import esco_engine
    from qoyn_career.kg import esco_store
    monkeypatch.setattr(R, "check_model", lambda m, status=None: {"ok": False, "reason": "test"})
    monkeypatch.setattr(esco_store, "load_esco_store", lambda *a, **k: EscoStore(
        [{"uri": "s", "label": {"en": "SQL"}, "alt": {}}], []))
    eng = esco_engine.build_default_engine()
    assert eng.linker is None   # -> responses say "lexical-only (degraded)"


def test_data_manifests_have_licence_url_and_sha256():
    import json
    from pathlib import Path
    root = Path(__file__).resolve().parents[1] / "data"
    manifests = list(root.rglob("*.manifest.json"))
    assert len(manifests) >= 6          # 2 ESCO + 3 O*NET + 1 crosswalk
    for m in manifests:
        d = json.loads(m.read_text("utf-8"))
        assert len(d.get("sha256") or d.get("sha256_uncompressed")) == 64, m
        if "url" in d:                  # O*NET / crosswalk manifests
            assert d["licence"] and d["url"].startswith("https://")


def test_selected_data_sources_have_dated_licence_checks():
    from qoyn_career.sources.registry import load_registry
    for s in load_registry().all():
        if s.status == "selected" and s.kind in ("dataset", "benchmark", "model"):
            assert s.license_verified[:4] == "2026", s.id
        if "nc" in s.license.lower().replace("non-commercial", "nc").split("-") or "by-nc" in s.license.lower():
            assert s.status == "rejected", s.id


def test_onet_scorer_reorders_with_tech_overlap_and_ignores_without_data():
    from qoyn_career.analysis.esco_engine import EscoCareerEngine
    from qoyn_career.kg.onet import OnetTech
    sk = [{"uri": f"s:{i}", "label": {"en": f"generic skill {i}"}, "alt": {}} for i in range(4)]
    occ = [{"uri": u, "label": {"en": u}, "essential_skills": ["s:0", "s:1"], "optional_skills": []}
           for u in ("o:a", "o:b")]
    eng = EscoCareerEngine(EscoStore(sk, occ), None, crosswalk={"python": ["s:0"], "sql": ["s:1"], "git": ["s:2"]})
    text = "Python, SQL and Git"
    base = [r["occupation_uri"] for r in eng.recommend(text, scoring="bm25+onet")]   # no O*NET attached -> plain bm25
    assert base[0] == "o:a"                                                          # tie broken by uri
    eng.attach_onet(OnetTech(by_esco={"o:b": {"python", "git"}, "o:a": {"excel"}}))
    assert eng.recommend(text, scoring="bm25+onet")[0]["occupation_uri"] == "o:b"


def test_onet_boost_is_evidenced_and_cited():
    from qoyn_career.analysis.esco_engine import EscoCareerEngine
    from qoyn_career.kg.onet import OnetTech
    sk = [{"uri": f"s:{i}", "label": {"en": f"generic skill {i}"}, "alt": {}} for i in range(3)]
    occ = [{"uri": "o:b", "label": {"en": "b"}, "essential_skills": ["s:0", "s:1"], "optional_skills": []}]
    eng = EscoCareerEngine(EscoStore(sk, occ), None, crosswalk={"python": ["s:0"], "sql": ["s:1"], "git": ["s:2"]})
    eng.attach_onet(OnetTech(by_esco={"o:b": {"python", "git"}}))
    r = eng.recommend("Python, SQL and Git", scoring="bm25+onet")[0]
    assert r["onet_tech_matched"] == ["git", "python"] and r["sources"] == ["esco", "onet"]
    assert "onet_tech_matched" not in eng.recommend("Python, SQL and Git")[0]      # default bm25: no O*NET claim
