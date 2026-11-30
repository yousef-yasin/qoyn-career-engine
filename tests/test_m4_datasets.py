import json

import pytest

from qoyn_career.evaluation import datasets as D

from qoyn_career.kg.esco_store import DEFAULT_DIR as _ESCO_DIR

# Needs the (gitignored) public CSVs AND the (gitignored) full ESCO dump.
HAVE_PUBLIC = (D.BENCH_DIR / "tech_test.csv").exists() and (_ESCO_DIR / "skills.jsonl.gz").exists()


def test_manifest_kinds_licences_and_checksums_are_declared():
    m = D.manifest()
    assert {d["kind"] for d in m.values()} <= set(D.KINDS)
    for d in m.values():
        assert d["licence"] and d["provenance"] and d["split"]
        if d["file"]:
            assert len(d["sha256"]) == 64
    assert not any(d["kind"] == "human" for d in m.values())        # none exist yet


def test_authored_profiles_are_never_labelled_real():
    a = D.manifest()["authored-seed-v0"]
    assert a["kind"] == "authored" and "NOT real CVs" in a["provenance"]
    assert a["file"].startswith("eval/authored/")
    D.verified_path("authored-seed-v0")                               # checksum matches


def test_checksum_mismatch_is_refused(tmp_path, monkeypatch):
    f = tmp_path / "x.jsonl"
    f.write_text("{}\n", "utf-8")
    man = tmp_path / "datasets.json"
    man.write_text(json.dumps({"datasets": [{"id": "x", "kind": "authored", "split": "test", "file": "x.jsonl",
                                             "location": "bench_dir", "sha256": "0" * 64}]}), "utf-8")
    monkeypatch.setattr(D, "MANIFEST", man)
    monkeypatch.setattr(D, "BENCH_DIR", tmp_path)
    with pytest.raises(ValueError, match="checksum mismatch"):
        D.verified_path("x")


def test_bootstrap_ci_and_disjoint_guard():
    lo, hi = D.bootstrap_ci([0.0, 1.0] * 50)
    assert lo < 50 < hi
    D.assert_disjoint(["a b"], ["c"])
    with pytest.raises(AssertionError, match="leakage"):
        D.assert_disjoint(["Hello  World"], ["hello world"])


@pytest.mark.skipif(not HAVE_PUBLIC, reason="public TechWolf CSVs or ESCO dump not downloaded")
def test_public_test_splits_are_deleaked_against_validation():
    from qoyn_career.kg.esco_store import load_esco_store
    store = load_esco_store()
    val = D.validation_sentences()
    t = D.load_public("techwolf-tech-test", store)
    assert t["removed_for_leakage"] == 7                              # measured 2026-11-30
    D.assert_disjoint([c["text"] for c in t["cases"]], val)
