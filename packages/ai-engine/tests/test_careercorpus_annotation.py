"""CareerCorpus annotation workflow: sampling, validation, agreement and metrics.

Synthetic data only: a generated .xlsx with invented CV text, a toy ESCO store, hand-built records.
No CareerCorpus content and no labels are created here.
"""
import copy
import json
import random
import sys
import zipfile
from pathlib import Path
from xml.sax.saxutils import escape

import pytest

from qoyn_career.annotation import careercorpus as CC
from qoyn_career.annotation.core import PrivateDataLocationError
from qoyn_career.kg.esco_store import EscoStore

ENGINE = Path(__file__).resolve().parents[1]
SK, OC = CC.SKILL_PREFIX, CC.OCC_PREFIX
HDR = ["ID", "Domain", "Education", "Skills and Achievements", "Experience", "Job_type"]
SIZES = {"Apparel": 24, "Banking": 23, "ACCOUNTANT": 12, "Finance": 12, "TEACHER": 12, "Research Assistant": 13}


def synthetic_rows(sizes=SIZES):
    rows, n = [], 0
    for dom, k in sizes.items():
        for i in range(k):
            n += 1
            rows.append([f"{1.0e7 + n:.7E}", dom, f"Diploma {n}", f"Skill list {dom} {i}", f"Worked {n} years"])
    return rows


def write_xlsx(path, rows, header=HDR):
    def cell(col, row, v):
        ref = f"{chr(65 + col)}{row}"
        return "" if v is None else f'<c r="{ref}" t="inlineStr"><is><t>{escape(str(v))}</t></is></c>'
    body = "".join(f'<row r="{r}">' + "".join(cell(c, r, v) for c, v in enumerate(vals)) + "</row>"
                   for r, vals in enumerate([header] + rows, start=1))
    main = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    rel = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    with zipfile.ZipFile(path, "w") as z:
        z.writestr("xl/workbook.xml", f'<workbook xmlns="{main}" xmlns:r="{rel}"><sheets>'
                                      f'<sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>')
        z.writestr("xl/_rels/workbook.xml.rels",
                   '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                   '<Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>')
        z.writestr("xl/worksheets/sheet1.xml", f'<worksheet xmlns="{main}"><sheetData>{body}</sheetData></worksheet>')
    return str(path)


@pytest.fixture
def corpus(tmp_path):
    return CC.load_corpus(write_xlsx(tmp_path / "cc.xlsx", synthetic_rows()))


@pytest.fixture
def manifest(corpus):
    return CC.sample(corpus, dataset_sha256="0" * 64)


STORE = EscoStore(
    [{"uri": SK + "py", "label": {"en": "Python (computer programming)"}, "alt": {}, "broader": []},
     {"uri": SK + "acc", "label": {"en": "accounting"}, "alt": {}, "broader": []}],
    [{"uri": OC + "acct", "label": {"en": "accountant"}, "isco_group": "2411.1", "essential_skills": [SK + "acc"], "optional_skills": []},
     {"uri": OC + "dev", "label": {"en": "software developer"}, "isco_group": "2512.4", "essential_skills": [SK + "py"], "optional_skills": []}],
    denylist=frozenset())


def record(item, annotator="A1", **kw):
    r = {"schema_version": CC.SCHEMA_VERSION, "doc_id": item["doc_id"], "annotator_id": annotator,
         "split": item["split"], "text_sha256": item["text_sha256"], "status": "complete",
         "skills": [{"start": 0, "end": 7, "esco_uri": SK + "acc", "evidence_type": "explicit_list"}],
         "no_skills": False, "occupations": [{"esco_uri": OC + "acct", "isco4": "2411"}]}
    r.update(kw)
    return r


# ------------------------------------------------------------------ corpus and sampling
def test_load_corpus_builds_text_and_text_derived_ids(tmp_path):
    rows = synthetic_rows({"Banking": 2}) + [["9.9E7", None, "no domain", "x", "y"]]
    docs = CC.load_corpus(write_xlsx(tmp_path / "c.xlsx", rows))
    assert len(docs) == 2                                              # rows without a domain are skipped
    d = docs[0]
    assert d["text"] == "Diploma 1\n\nSkill list Banking 0\n\nWorked 1 years"
    assert d["doc_id"] == "cc-" + CC.sha256(d["text"])[:12] and d["chars"] == len(d["text"])


def test_sample_meets_quotas_balances_splits_and_holds_no_text(manifest):
    assert CC.validate_manifest(manifest) == [] and manifest["n"] == 80 == sum(CC.QUOTAS.values())
    for dom, q in CC.QUOTAS.items():
        its = [it for it in manifest["items"] if it["domain"] == dom]
        assert len(its) == q
        assert sum(it["split"] == "dev" for it in its) == sum(it["split"] == "test" for it in its) == q // 2
        assert sum(it["annotators_required"] == 2 for it in its) == CC.DOUBLE[dom]
    assert sum(it["annotators_required"] == 2 for it in manifest["items"]) == 20
    assert "text" not in json.dumps(manifest).replace("text_sha256", "")       # ids, hashes, lengths only


def test_sample_is_deterministic_and_independent_of_row_order(corpus):
    a = CC.sample(corpus)
    shuffled = list(corpus)
    random.Random(1).shuffle(shuffled)
    b = CC.sample(shuffled)
    key = lambda m: sorted((it["doc_id"], it["split"], it["annotators_required"]) for it in m["items"])   # noqa: E731
    assert a == b and key(a) == key(b)
    assert key(CC.sample(corpus, seed=7)) != key(a)


def test_sample_excludes_ambiguous_ids_and_duplicate_texts(tmp_path):
    rows = synthetic_rows()
    rows.append([rows[0][0]] + ["Apparel", "Other diploma", "Other skills", "Other job"])   # same dataset ID, new text
    rows.append(list(rows[1]))                                                           # exact duplicate row
    docs = CC.load_corpus(write_xlsx(tmp_path / "d.xlsx", rows))
    m = CC.sample(docs)
    ids = {it["doc_id"] for it in m["items"]}
    bad = {d["doc_id"] for d in docs if d["source_id"] in (rows[0][0], rows[1][0])}
    assert len(m["excluded_doc_ids"]) == 3 and set(m["excluded_doc_ids"]) == bad and not ids & bad
    assert CC.validate_manifest(m) == []


def test_sample_refuses_a_domain_below_its_quota(corpus):
    with pytest.raises(ValueError, match="quota"):
        CC.sample(corpus, quotas={**CC.QUOTAS, "Apparel": 99})


def test_validate_manifest_detects_leakage_duplicates_quota_and_text(manifest):
    m = copy.deepcopy(manifest)
    dev = next(it for it in m["items"] if it["split"] == "dev")
    m["items"].append({**dev, "split": "test"})                         # same CV in both splits
    m["items"][1]["text"] = "CV text"
    errs = CC.validate_manifest(m)
    assert any("split leakage: doc_id" in e for e in errs) and any("split leakage: text_sha256" in e for e in errs)
    assert any("must not contain CV text" in e for e in errs) and any(f"domain {dev['domain']}" in e for e in errs)
    m2 = copy.deepcopy(manifest)
    m2["items"].append(dict(m2["items"][0]))
    assert any(e.startswith("duplicate: doc_id") for e in CC.validate_manifest(m2))


# ------------------------------------------------------------------ records
def test_valid_record_passes_with_esco_checks(manifest):
    it = manifest["items"][0]
    assert CC.validate_record(record(it), it, STORE) == []
    assert CC.validate_record(record(it, occupations=[{"esco_uri": CC.ISCO_ONLY, "isco4": "7531"}]), it, STORE) == []


@pytest.mark.parametrize("change,expected", [
    ({"schema_version": "v0"}, "schema_version must be"),
    ({"split": "train"}, "split must be one of"),
    ({"text_sha256": "abc"}, "text_sha256 must be"),
    ({"status": "done"}, "status must be one of"),
    ({"text": "Jane Doe, accountant"}, "must not contain CV text"),
    ({"occupation": []}, "unknown fields"),
    ({"skills": [{"start": 5, "end": 5, "esco_uri": SK + "acc", "evidence_type": "explicit_list"}]}, "bad span"),
    ({"skills": [{"start": 0, "end": 10_000, "esco_uri": SK + "acc", "evidence_type": "explicit_list"}]}, "beyond the text"),
    ({"skills": [{"start": 0, "end": 3, "esco_uri": SK + "nope", "evidence_type": "explicit_list"}]}, "unknown ESCO skill"),
    ({"skills": [{"start": 0, "end": 3, "esco_uri": "python", "evidence_type": "explicit_list"}]}, "must be an ESCO skill URI"),
    ({"skills": [{"start": 0, "end": 3, "esco_uri": SK + "py", "evidence_type": "listed"}]}, "evidence_type must be"),
    ({"skills": [{"start": 0, "end": 3, "esco_uri": SK + "py"}]}, "missing evidence_type"),
    ({"skills": [{"start": 0, "end": 3, "esco_uri": SK + "py", "evidence_type": "explicit_list", "conf": 1}]}, "unknown fields"),
    ({"skills": [], "no_skills": False}, "missing labels: no skills"),
    ({"no_skills": True}, "no_skills=true but skills are listed"),
    ({"occupations": []}, "missing labels: 1-3 occupations"),
    ({"occupations": [{"esco_uri": OC + "acct", "isco4": "2411"}] * 2}, "duplicate occupation"),
    ({"occupations": [{"esco_uri": OC + f"o{i}", "isco4": "2411"} for i in range(4)]}, "1-3 occupations"),
    ({"occupations": [{"esco_uri": OC + "ghost", "isco4": "2411"}]}, "unknown ESCO occupation"),
    ({"occupations": [{"esco_uri": OC + "acct", "isco4": "2512"}]}, "does not match ESCO"),
    ({"occupations": [{"esco_uri": OC + "acct", "isco4": "24"}]}, "isco4 must be 4 digits"),
])
def test_invalid_records_are_reported(manifest, change, expected):
    it = manifest["items"][0]
    errs = CC.validate_record(record(it, **change), it, STORE)
    assert any(expected in e for e in errs), errs


def test_missing_required_field_is_reported(manifest):
    r = record(manifest["items"][0])
    del r["occupations"]
    assert CC.validate_record(r) == ["missing occupations"]


def test_duplicate_skill_label_on_overlapping_spans(manifest):
    it = manifest["items"][0]
    sk = [{"start": 0, "end": 7, "esco_uri": SK + "acc", "evidence_type": "explicit_list"},
          {"start": 3, "end": 9, "esco_uri": SK + "acc", "evidence_type": "contextual"},
          {"start": 3, "end": 9, "esco_uri": SK + "py", "evidence_type": "contextual"}]     # other skill: fine
    errs = CC.validate_record(record(it, skills=sk), it, STORE)
    assert len([e for e in errs if "duplicate skill label" in e]) == 1


def test_record_must_match_manifest_split_and_text(manifest):
    it = manifest["items"][0]
    other = "test" if it["split"] == "dev" else "dev"
    errs = CC.validate_record(record(it, split=other, text_sha256="f" * 64), it)
    assert any("split leakage" in e for e in errs) and any("different text" in e for e in errs)


def test_in_progress_records_may_be_empty(manifest):
    it = manifest["items"][0]
    assert CC.validate_record(record(it, status="in_progress", skills=[], occupations=[]), it, STORE) == []


def test_validate_without_store_checks_format_only(manifest):
    it = manifest["items"][0]
    r = record(it, skills=[{"start": 0, "end": 3, "esco_uri": SK + "nope", "evidence_type": "explicit_list"}])
    assert CC.validate_record(r, it) == [] and CC.validate_record(r, it, STORE)


def test_schema_file_matches_the_validator():
    schema = json.loads((ENGINE / "eval" / "annotation" / "careercorpus.schema.json").read_text("utf-8"))
    assert tuple(schema["required"]) == CC.RECORD_FIELDS
    assert schema["$id"] == schema["properties"]["schema_version"]["const"] == CC.SCHEMA_VERSION
    assert schema["properties"]["occupations"]["maxItems"] == 3
    assert schema["properties"]["skills"]["items"]["properties"]["evidence_type"]["enum"] == list(CC.EVIDENCE_TYPES)


# ------------------------------------------------------------------ collection, gold, agreement
def _items(manifest, n):
    single = [it for it in manifest["items"] if it["annotators_required"] == 1]
    double = [it for it in manifest["items"] if it["annotators_required"] == 2]
    return single[:n], double[:n]


def test_collection_reports_unknown_docs_duplicates_missing_and_pending(manifest):
    (s1, s2), (d1, d2) = _items(manifest, 2)
    recs = [record(s1), record(s1),                                     # duplicate (doc, annotator)
            record(d1, "A1"), record(d1, "A2"),                         # double, no adjudication yet
            record(d2, "A1"),                                           # double, second annotator missing
            {**record(s2), "doc_id": "cc-000000000000"}]                # not in the manifest
    rep = CC.validate_collection(recs, manifest, STORE)
    assert any("duplicate record" in e for e in rep["errors"]) and any("not in the sample manifest" in e for e in rep["errors"])
    assert rep["pending_adjudication"] == [d1["doc_id"]]
    assert any(m.startswith(d2["doc_id"]) and "1 of 2" in m for m in rep["missing"])
    assert len(rep["missing"]) == manifest["n"] - 2                     # s1 and d1 are covered


def test_gold_prefers_adjudication_and_skips_unresolved_double_annotations(manifest):
    (s1,), (d1, d2) = _items(manifest, 1)[0], _items(manifest, 2)[1]
    adj = record(d1, CC.ADJUDICATOR, occupations=[{"esco_uri": OC + "dev", "isco4": "2512"}])
    recs = [record(s1), record(d1, "A1"), record(d1, "A2"), adj, record(d2, "A1"), record(d2, "A2"),
            record(_items(manifest, 3)[0][2], status="in_progress")]
    gold = CC.gold_by_doc(recs, manifest)
    assert set(gold) == {s1["doc_id"], d1["doc_id"]} and gold[d1["doc_id"]] is adj


def test_agreement_on_double_annotated_documents(manifest):
    _, (d1, d2) = _items(manifest, 2)
    same = [record(d1, "A1"), record(d1, "A2")]
    differ = [record(d2, "A1"),
              record(d2, "A2", skills=[{"start": 20, "end": 25, "esco_uri": SK + "py", "evidence_type": "contextual"}],
                     occupations=[{"esco_uri": OC + "dev", "isco4": "2512"}])]
    assert CC.agreement(same, manifest) == {"docs": 1, "skill_span_f1_overlap": 1.0, "skill_span_f1_exact": 1.0,
                                            "occupation_top1_kappa": 1.0, "occupation_top1_isco4_kappa": 1.0,
                                            "occupation_any_shared_isco4": 1.0}
    rep = CC.agreement(same + differ, manifest)
    assert rep["docs"] == 2 and rep["skill_span_f1_overlap"] == 0.5 and rep["occupation_any_shared_isco4"] == 0.5
    assert CC.agreement([record(d1, "A1")], manifest) == {"docs": 0}


# ------------------------------------------------------------------ metrics
GOLD_SKILLS = [{"start": 0, "end": 6, "esco_uri": SK + "py", "evidence_type": "explicit_list"},
               {"start": 10, "end": 20, "esco_uri": SK + "acc", "evidence_type": "contextual"},
               {"start": 30, "end": 35, "esco_uri": CC.NO_ESCO, "evidence_type": "weak_claim"}]


def test_extraction_recall_counts_gold_esco_spans_covered_by_segments():
    assert CC.extraction_hits(GOLD_SKILLS, [(0, 8), (31, 34)]) == (1, 2)       # NO_ESCO span not counted


def test_link_counts_match_skill_and_overlapping_span():
    links = [{"esco_uri": SK + "py", "start": 0, "end": 8},                    # correct
             {"esco_uri": SK + "py", "start": 10, "end": 20},                  # right span, wrong skill
             {"esco_uri": SK + "other", "start": 12, "end": 18, "equivalent": [SK + "acc"]},   # folded near-duplicate
             {"esco_uri": SK + "acc", "start": 30, "end": 35}]                 # on a NO_ESCO span
    assert CC.link_counts(GOLD_SKILLS, links) == {"pred": 4, "pred_correct": 2, "gold": 2, "gold_found": 2}


def test_occupation_hits_exact_and_family():
    gold = [{"esco_uri": OC + "acct", "isco4": "2411"}, {"esco_uri": CC.ISCO_ONLY, "isco4": "3313"}]
    pred = [{"esco_uri": OC + "x", "isco_group": "3313.2"}, {"esco_uri": OC + "acct", "isco_group": "2411.1"}]
    assert CC.occupation_hits(gold, pred, (1, 2)) == {"exact@1": False, "family@1": True, "exact@2": True, "family@2": True}
    assert CC.occupation_hits([{"esco_uri": CC.ISCO_ONLY, "isco4": "3313"}], pred, (1,)) == {"exact@1": None, "family@1": True}


def test_evaluate_pools_counts_and_reports_missing_predictions():
    gold = {"a": {"skills": GOLD_SKILLS, "occupations": [{"esco_uri": OC + "acct", "isco4": "2411"}]},
            "b": {"skills": GOLD_SKILLS[:1], "occupations": [{"esco_uri": CC.ISCO_ONLY, "isco4": "2512"}]},
            "c": {"skills": [], "occupations": [{"esco_uri": OC + "acct", "isco4": "2411"}]}}
    preds = {"a": {"segments": [[0, 8], [10, 20]], "links": [{"esco_uri": SK + "py", "start": 0, "end": 6}],
                   "occupations": [{"esco_uri": OC + "acct", "isco_group": "2411.1"}]},
             "b": {"segments": [], "links": [{"esco_uri": SK + "acc", "start": 0, "end": 6}],
                   "occupations": [{"esco_uri": OC + "dev", "isco_group": "2512.4"}]}}
    r = CC.evaluate(gold, preds, ks=(1,))
    assert (r["docs_gold"], r["docs_evaluated"], r["missing_predictions"]) == (3, 2, ["c"])
    assert (r["extraction_recall"]["num"], r["extraction_recall"]["den"]) == (2, 3)
    assert r["linking_precision"]["value"] == 50.0 and r["linking_recall"]["value"] == pytest.approx(33.33)
    assert r["exact@1"] == {"value": 100.0, "ci95": [100.0, 100.0], "n": 1}       # b has an ISCO-only gold
    assert r["family@1"]["value"] == 100.0 and r["family@1"]["n"] == 2
    assert r["linking_precision"]["ci95"] is not None
    assert CC.evaluate(gold, {}) == {"docs_gold": 3, "docs_evaluated": 0, "missing_predictions": ["a", "b", "c"]}


# ------------------------------------------------------------------ command-line workflow
@pytest.fixture
def cli():
    sys.path.insert(0, str(ENGINE / "scripts"))
    import careercorpus_annotation as cli
    return cli


def test_cli_sample_writes_manifest_texts_and_templates_outside_git(tmp_path, cli, capsys):
    xlsx = write_xlsx(tmp_path / "cc.xlsx", synthetic_rows())
    out = tmp_path / "work"
    assert cli.main(["sample", "--xlsx", xlsx, "--out", str(out)]) == 0
    m = json.loads((out / "sample_manifest.json").read_text("utf-8"))
    assert CC.validate_manifest(m) == [] and m["dataset_sha256"] == CC.file_sha256(xlsx)
    assert len(list((out / "texts").rglob("*.txt"))) == 80
    for it in m["items"]:                       # byte-exact: offsets must index the hashed text on every OS
        raw = (out / "texts" / it["split"] / f"{it['doc_id']}.txt").read_bytes()
        assert CC.sha256(raw.decode("utf-8")) == it["text_sha256"] and b"\r\n" not in raw
    a1 = cli.read_jsonl([out / "templates" / "A1.jsonl"])
    a2 = cli.read_jsonl([out / "templates" / "A2.jsonl"])
    assert len(a1) + len(a2) == 100                                     # 60 single + 20 double x 2
    rep = CC.validate_collection(a1 + a2, m)
    assert rep["errors"] == [] and len(rep["missing"]) == 80 and rep["complete_docs"] == 0
    assert cli.main(["validate", "--manifest", str(out / "sample_manifest.json"),
                     "--records", str(out / "templates" / "A1.jsonl"), "--no-esco"]) == 0
    assert "complete docs: 0 / 80" in capsys.readouterr().out


def test_cli_refuses_to_write_inside_a_git_work_tree(tmp_path, cli):
    xlsx = write_xlsx(tmp_path / "cc.xlsx", synthetic_rows())
    with pytest.raises(PrivateDataLocationError):
        cli.main(["sample", "--xlsx", xlsx, "--out", str(ENGINE / "eval" / "careercorpus_tmp")])
    assert not (ENGINE / "eval" / "careercorpus_tmp").exists()


@pytest.mark.parametrize("cmd", ["predict", "evaluate"])
def test_cli_test_split_needs_explicit_final_test(cli, cmd):
    args = {"predict": ["--xlsx", "x.xlsx", "--manifest", "m.json", "--out", "p.json"],
            "evaluate": ["--manifest", "m.json", "--records", "r.jsonl", "--predictions", "p.json"]}[cmd]
    with pytest.raises(SystemExit, match="--final-test"):
        cli.main([cmd, *args, "--split", "test"])


def test_cli_rejects_invalid_jsonl_with_its_location(tmp_path, cli):
    p = tmp_path / "bad.jsonl"
    p.write_text('{"ok": 1}\n{broken\n', "utf-8")
    with pytest.raises(SystemExit, match="bad.jsonl:2"):
        cli.read_jsonl([p])


def test_cli_predict_then_evaluate_on_dev_with_a_stub_engine(tmp_path, cli, monkeypatch, capsys):
    """End-to-end plumbing only (stub linker, toy ESCO, hand-written gold): output format, the dev
    restriction and that predictions carry spans/ids but no text. Not a measurement of the engine."""
    from qoyn_career.analysis import esco_engine as EE
    from qoyn_career.evidence.model import Evidence
    from qoyn_career.linking.profile_linker import linkable_segments

    class EveryListLinker:
        system = "stub"

        def link(self, text):
            return {SK + "acc": [Evidence("semantic_link", "profile", f"{s.start}-{s.end}", s.text, 0.8)
                                 for s in linkable_segments(text) if s.text.startswith("Skill list")]}

    monkeypatch.setattr(EE, "build_default_engine", lambda: EE.EscoCareerEngine(STORE, EveryListLinker(), crosswalk={}))
    xlsx = write_xlsx(tmp_path / "cc.xlsx", synthetic_rows())
    w = tmp_path / "work"
    cli.main(["sample", "--xlsx", xlsx, "--out", str(w)])
    man = w / "sample_manifest.json"
    assert cli.main(["predict", "--xlsx", xlsx, "--manifest", str(man), "--out", str(w / "pred.json")]) == 0
    pred = json.loads((w / "pred.json").read_text("utf-8"))
    m = json.loads(man.read_text("utf-8"))
    dev = {it["doc_id"]: it for it in m["items"] if it["split"] == "dev"}
    assert pred["_meta"]["split"] == "dev" and set(pred["predictions"]) == set(dev)
    texts = {d["doc_id"]: d["text"] for d in CC.load_corpus(xlsx)}
    raw = json.dumps(pred)
    assert not any(texts[d] in raw for d in dev)                       # spans and ids only
    one = next(iter(pred["predictions"].values()))
    assert one["links"] and all(set(l) == {"esco_uri", "start", "end", "equivalent"} for l in one["links"])
    # hand-written gold: the skill line is "accounting" for every dev CV that is single-annotated
    recs = []
    for d, it in dev.items():
        start = texts[d].index("Skill list")
        rec = record(it, skills=[{"start": start, "end": start + 10, "esco_uri": SK + "acc", "evidence_type": "explicit_list"}])
        recs += [rec] if it["annotators_required"] == 1 else [rec, {**rec, "annotator_id": CC.ADJUDICATOR}]
    (w / "gold.jsonl").write_text("".join(json.dumps(r) + "\n" for r in recs), "utf-8")
    capsys.readouterr()
    assert cli.main(["evaluate", "--manifest", str(man), "--records", str(w / "gold.jsonl"),
                     "--predictions", str(w / "pred.json"), "--no-esco"]) == 0
    res = json.loads(capsys.readouterr().out)
    al = res["all"]
    assert al["docs_evaluated"] == len(dev) == 40 and res["_meta"]["gold_docs"] == 40
    assert al["extraction_recall"]["value"] == al["linking_recall"]["value"] == al["linking_precision"]["value"] == 100.0
    assert res["blind"]["docs_gold"] == 40 and res["assisted"]["docs_gold"] == 0        # hand-written: no [assisted] tag
    assert res["agreement"].startswith("unavailable") and res["errors"]["false_positive_links"]["total"] == 0
    with pytest.raises(SystemExit, match="not frozen"):                    # test needs the frozen engine
        cli.main(["evaluate", "--manifest", str(man), "--records", str(w / "gold.jsonl"),
                  "--predictions", str(w / "pred.json"), "--no-esco", "--split", "test", "--final-test"])
