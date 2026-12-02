"""Automated diagnostic track (no human gold): pseudo-label sources, evidence checks, confidence,
diagnostics and the run-once test guard. Synthetic text and a toy ESCO store only."""
import argparse
import json
import sys

import pytest

from qoyn_career.annotation import pseudo as PS
from qoyn_career.kg.esco_store import EscoStore
from test_careercorpus_annotation import ENGINE, OC, SK, synthetic_rows, write_xlsx

STORE = EscoStore(
    [{"uri": SK + "acc", "label": {"en": "accounting"}, "alt": {"en": ["bookkeeping practice"]}, "broader": []},
     {"uri": SK + "sap", "label": {"en": "SAP R3"}, "alt": {"en": ["SAP"]}, "broader": []},
     {"uri": SK + "lead", "label": {"en": "lead"}, "alt": {}, "broader": []},
     {"uri": SK + "ms", "label": {"en": "use microsoft office"}, "alt": {"en": ["Microsoft Office"]}, "broader": []},
     {"uri": SK + "a1", "label": {"en": "risk scoring"}, "alt": {"en": ["shared alias"]}, "broader": []},
     {"uri": SK + "a2", "label": {"en": "quality modelling"}, "alt": {"en": ["shared alias"]}, "broader": []}],
    [{"uri": OC + "acct", "label": {"en": "accountant"}, "alt": {"en": ["staff accountant"]}, "isco_group": "2411.1",
      "essential_skills": [SK + "acc"], "optional_skills": []},
     {"uri": OC + "tell", "label": {"en": "bank teller"}, "alt": {"en": ["teller"]}, "isco_group": "4211.1",
      "essential_skills": [], "optional_skills": []}],
    denylist=frozenset())
TEXT = "BBA, Accounting (2009)\n\nMicrosoft Office, SAP; lead by example\n\nStaff Accountant (2012-2014): full-cycle accounting"


def test_domain_mapping_supports_exact_groups_and_prefixes():
    assert PS.domain_match("ACCOUNTANT", "2411") and not PS.domain_match("ACCOUNTANT", "1211")
    assert PS.domain_match("ACCOUNTANT", "1211", "broad") and PS.domain_match("TEACHER", "2342")
    assert not PS.domain_match("TEACHER", "4211", "broad") and not PS.domain_match("Unknown", "2411")
    assert all(set(v) == {"strict", "broad"} for v in PS.DOMAIN_ISCO.values())


def test_lexical_matcher_finds_longest_verbatim_labels_with_exact_offsets():
    idx = PS.skill_index(STORE)
    hits = PS.lexical_skills(TEXT, idx)
    got = [(TEXT[h["start"]:h["end"]], h["uris"]) for h in hits]
    assert ("Accounting", [SK + "acc"]) in got and ("Microsoft Office", [SK + "ms"]) in got and ("SAP", [SK + "sap"]) in got
    assert all(t != "lead" for t, _ in got)                     # one-word everyday label: dropped a priori
    amb = PS.lexical_skills("Skills: shared alias", idx)
    assert amb[0]["uris"] == [SK + "a1", SK + "a2"]             # kept with both concepts -> flagged ambiguous later


def test_title_hits_prefer_the_experience_block_and_need_context_for_one_word_titles():
    oidx = PS.occupation_index(STORE)
    hits = PS.title_hits("Teller training (2001)\n\nskills\n\nStaff Accountant (2012): AR; Teller", oidx)
    assert [h["uris"] for h in hits] == [[OC + "acct"], [OC + "tell"]]   # one-word "Teller" outside experience dropped


def test_llm_answers_are_parsed_tolerantly_and_unverifiable_mentions_are_dropped():
    assert PS.parse_llm('noise {"title": "Staff Accountant", "occupation": "accountant", "skills": "SAP, payroll"}') == \
        {"title": "Staff Accountant", "occupation": "accountant", "skills": ["SAP", "payroll"]}
    assert PS.parse_llm("not json") == {"title": None, "occupation": None, "skills": []}
    lm = PS.llm_mentions(TEXT, {"title": "staff accountant", "occupation": "accountant",
                                "skills": ["Accounting", "accounting", "quantum chess", "SAP"]})
    assert [TEXT[m["start"]:m["end"]] for m in lm["mentions"]] == ["Accounting", "accounting", "SAP"]
    assert lm["unverified"] == 1 and lm["title_span"] is not None           # invented skill dropped


def test_pseudo_skill_confidence_reflects_specificity_and_independent_support():
    idx = PS.skill_index(STORE)
    lex = PS.lexical_skills(TEXT + "\nshared alias", idx)
    llm = PS.llm_mentions(TEXT, {"skills": ["Microsoft Office", "lead by example"]})["mentions"]
    ps = {TEXT[s["start"]:s["end"]] if s["end"] <= len(TEXT) else "shared alias": s for s in PS.pseudo_skills(lex, llm)}
    assert ps["Microsoft Office"]["confidence"] == 0.95 and ps["Microsoft Office"]["sources"] == ["lexical", "llm"]
    assert ps["Accounting"]["confidence"] == 0.65                          # one word, lexical only
    assert ps["shared alias"]["confidence"] == 0.4 and "ambiguous" in ps["shared alias"]["flags"]
    assert ps["lead by example"]["esco_uris"] == [] and ps["lead by example"]["confidence"] == 0.5


def test_pseudo_occupation_confidence_needs_agreeing_independent_signals():
    isco = lambda u: (STORE.occupations[u]["isco_group"])[:4]   # noqa: E731
    title = [{"uris": [OC + "acct"], "label": "staff accountant"}]
    hi = PS.pseudo_occupations("ACCOUNTANT", title, [{"uris": [OC + "acct"], "label": "accountant"}], isco)
    assert hi["confidence"] == "high" and hi["occupations"][0]["esco_uri"] == OC + "acct" and hi["occupations"][0]["exact"]
    assert PS.pseudo_occupations("Banking", title, [{"uris": [OC + "acct"]}], isco)["confidence"] == "medium"   # domain disagrees
    assert PS.pseudo_occupations("Banking", title, [], isco)["confidence"] == "low"
    assert PS.pseudo_occupations("Banking", [], [], isco) == {"occupations": [], "confidence": "none", "signals": []}


def test_a_title_shared_by_several_occupations_is_never_resolved_arbitrarily():
    isco = {"o:a": "2330", "o:b": "2330", "o:c": "2341"}.get
    pref = {"o:a": "biology teacher", "o:b": "chemistry teacher", "o:c": "teacher"}.get
    assert PS.resolve_hit({"uris": ["o:a", "o:b"], "label": "teacher"}, isco, pref) ==         [{"esco_uri": "ISCO4:2330", "isco4": "2330", "exact": False}]            # same family: family only
    assert PS.resolve_hit({"uris": ["o:a", "o:c"], "label": "Biology teacher"}, isco, pref)[0]["esco_uri"] == "o:a"
    assert PS.resolve_hit({"uris": ["o:a", "o:c"], "label": "science teacher"}, isco, pref) == []   # across families
    po = PS.pseudo_occupations("TEACHER", [{"uris": ["o:a", "o:b"], "label": "teacher"}], [], isco, pref)
    docs = {"d": {"domain": "TEACHER", "llm_mentions": [], "pseudo_skills": [], "pseudo_occ": {**po, "confidence": "medium"}}}
    r = PS.diagnose(docs, {"d": {"segments": [], "links": [], "occupations": [{"esco_uri": "o:a", "isco_group": "2330.1"}]}})
    assert "pseudo_occ_exact@1" not in r and r["pseudo_occ_family@1"]["value"] == 100.0


def test_diagnostics_measure_coverage_support_and_domain_consistency():
    docs = {"d1": {"domain": "ACCOUNTANT", "llm_mentions": [{"start": 0, "end": 5}, {"start": 50, "end": 55}],
                   "pseudo_skills": [{"start": 0, "end": 5, "esco_uris": [SK + "acc"], "sources": ["lexical"], "confidence": 0.85, "flags": [], "label": "accounting"},
                                     {"start": 10, "end": 15, "esco_uris": [SK + "sap"], "sources": ["lexical"], "confidence": 0.65, "flags": [], "label": "SAP"}],
                   "pseudo_occ": {"confidence": "high", "occupations": [{"esco_uri": OC + "acct", "isco4": "2411"}]}}}
    preds = {"d1": {"segments": [[0, 20]], "links": [{"esco_uri": SK + "acc", "start": 0, "end": 5},
                                                      {"esco_uri": SK + "lead", "start": 30, "end": 34}],
                    "occupations": [{"esco_uri": OC + "tell", "isco_group": "4211.1"}, {"esco_uri": OC + "acct", "isco_group": "2411.1"}]}}
    r = PS.diagnose(docs, preds, {"d1": [0.9, 0.2]}, 0.5)
    assert (r["extraction_lex"]["num"], r["extraction_lex"]["den"]) == (2, 2)
    assert (r["linking_recall_lex"]["num"], r["linking_recall_lex"]["den"]) == (1, 2)
    assert (r["mention_coverage_llm"]["num"], r["mention_coverage_llm"]["den"]) == (1, 2)
    assert (r["links_lexically_confirmed"]["num"], r["links_supported_by_any_check"]["num"]) == (1, 1)
    assert r["_top_unsupported_links"] == [(SK + "lead", 1)] and r["_top_lexical_skills_not_linked"] == [("SAP", 1)]
    assert r["domain_strict@1"]["value"] == 0.0 and r["domain_strict@3"]["value"] == 100.0
    assert r["pseudo_occ_exact@1"]["value"] == 0.0 and r["pseudo_occ_family@3"]["value"] == 100.0
    cov = PS.coverage(docs)
    assert cov["skill_pseudo_labels"] == 2 and cov["occupation_confidence"] == {"high": 1}


def test_bootstrap_pools_over_documents():
    b = PS.bootstrap([(1, 2), (1, 2), (0, 0)])
    assert b["value"] == 50.0 and b["ci95"] == [50.0, 50.0] and PS.bootstrap([(0, 0)])["value"] is None


# ------------------------------------------------------------------ CLI: pseudo-labels stay out of human records
@pytest.fixture
def cli():
    sys.path.insert(0, str(ENGINE / "scripts"))
    import careercorpus_pseudo as cli
    return cli


def test_build_writes_marked_pseudo_labels_outside_the_human_records(tmp_path, cli, monkeypatch):
    import careercorpus_annotation as CA
    xlsx = write_xlsx(tmp_path / "cc.xlsx", synthetic_rows())
    CA.main(["sample", "--xlsx", xlsx, "--out", str(tmp_path / "w")])
    man = str(tmp_path / "w" / "sample_manifest.json")
    monkeypatch.setattr(cli, "_store", lambda: (STORE, set()))
    m = json.loads(open(man, encoding="utf-8").read())
    d0 = next(it for it in m["items"] if it["split"] == "dev")
    text = (tmp_path / "w" / "texts" / "dev" / f"{d0['doc_id']}.txt").read_text("utf-8")
    (tmp_path / "w" / "pseudo" / "llm" / "dev").mkdir(parents=True)
    (tmp_path / "w" / "pseudo" / "llm" / "dev" / f"{d0['doc_id']}.json").write_text(json.dumps(
        {"text_sha256": d0["text_sha256"], "raw": json.dumps({"skills": [text.split()[0], "not in the text at all"]})}), "utf-8")
    assert cli.main(["build", "--manifest", man, "--split", "dev"]) == 0
    out = json.loads((tmp_path / "w" / "pseudo" / "pseudo_dev.json").read_text("utf-8"))
    assert out["_meta"]["status"].startswith("PSEUDO-LABEL") and out["_meta"]["missing_llm_ratings"] == 39
    assert out["docs"][d0["doc_id"]]["llm_unverified"] == 1 and len(out["docs"][d0["doc_id"]]["llm_mentions"]) == 1
    assert not (tmp_path / "w" / "records").exists()                         # never written where human labels live
    assert text not in json.dumps(out)


def test_diagnose_test_needs_a_freeze_and_runs_once(tmp_path, cli, monkeypatch):
    import careercorpus_annotation as CA
    xlsx = write_xlsx(tmp_path / "cc.xlsx", synthetic_rows())
    CA.main(["sample", "--xlsx", xlsx, "--out", str(tmp_path / "w")])
    man = str(tmp_path / "w" / "sample_manifest.json")
    with pytest.raises(SystemExit, match="not frozen"):
        cli.main(["diagnose-test", "--manifest", man])
    assert not (tmp_path / "w" / "reports" / "test_run.lock").exists()
    (tmp_path / "w" / "reports").mkdir(parents=True)
    (tmp_path / "w" / "reports" / "diagnostic_test.json").write_text("{}", "utf-8")
    with pytest.raises(SystemExit, match="already run once"):
        cli.main(["diagnose-test", "--manifest", man])


def test_verifier_scores_that_do_not_match_the_links_are_refused():
    docs = {"d": {"domain": "TEACHER", "llm_mentions": [], "pseudo_skills": [], "pseudo_occ": {"confidence": "none", "occupations": []}}}
    preds = {"d": {"segments": [], "links": [{"esco_uri": SK + "acc", "start": 0, "end": 3}], "occupations": []}}
    with pytest.raises(ValueError, match="stale verify file"):
        PS.diagnose(docs, preds, {"d": [0.9, 0.8]}, 0.5)
