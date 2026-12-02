"""CareerCorpus review workflow: PROPOSED labels -> human decisions -> validated records, the local
review server (saves, history, locks, recovery of earlier browser progress), and the freeze /
run-once guards of the test split. Synthetic text and a toy ESCO store only - no corpus content."""
import argparse
import json
import sys
import threading
import time
import urllib.parse
import urllib.request
from pathlib import Path

import pytest

from qoyn_career.annotation import careercorpus as CC
from qoyn_career.annotation import review_state as RS
from qoyn_career.annotation import review_server as RV
from test_careercorpus_annotation import ENGINE, OC, SK, STORE, record, synthetic_rows, write_xlsx

TEXT = "Python, accounting\nMember of club\nLed audits"
#       0     6 8        18 19           33 34      44


def doc(doc_id="d1", text=TEXT, blind=False):
    return {"doc_id": doc_id, "domain": "ACCOUNTANT", "split": "dev", "text": text, "blind": blind,
            "skills": [] if blind else [
                {"esco_uri": SK + "py", "label": "Python", "confidence": 0.95, "tier": "strong", "flags": [],
                 "also_matches": [], "cautions": [], "spans": [{"start": 0, "end": 6, "evidence_type": "explicit_list"}]},
                {"esco_uri": SK + "acc", "label": "accounting", "confidence": 0.7, "tier": "likely", "flags": ["ambiguous"],
                 "also_matches": [], "cautions": [], "spans": [{"start": 8, "end": 18, "evidence_type": "explicit_list"}]},
                {"esco_uri": SK + "acc", "label": "accounting", "confidence": 0.3, "tier": "uncertain",
                 "flags": ["uncertain", "inferred"], "also_matches": [], "cautions": [],
                 "spans": [{"start": 34, "end": 44, "evidence_type": "project_usage"}]}],
            "unlinked": [] if blind else [[19, 33]], "occupations": [], "answer_level": "exact", "answer_reason": ""}


def item(d):
    return {"doc_id": d["doc_id"], "split": "dev", "text_sha256": CC.sha256(d["text"]), "chars": len(d["text"]),
            "annotators_required": 2 if d["blind"] else 1, "domain": d["domain"]}


OCC = [{"esco_uri": OC + "acct", "isco4": "2411", "label": "accountant"}]


def finished(d):
    st = RS.empty_state()
    st["decisions"] = {RS.key(SK + "py", 0, 6): True, RS.key(SK + "acc", 8, 18): False, RS.key(SK + "acc", 34, 44): True}
    st["chunks_done"] = ["19-33"]
    st["occ"] = list(OCC)
    st["status"] = "complete"
    return st


# ------------------------------------------------------------------ pure rules
def test_plan_separates_confident_proposals_from_text_to_check():
    pl = RS.plan(doc())
    assert pl["confident"] == [0, 1]                                    # strong + likely: must be decided
    assert [(c["start"], c["end"]) for c in pl["chunks"]] == [(19, 33), (34, 44)]
    assert pl["chunks"][0]["hints"] == [] and pl["chunks"][1]["hints"] == [{"i": 2, "spans": [[34, 44]]}]
    assert RS.plan(doc(blind=True)) == {"confident": [], "chunks": []}  # blind: no engine output at all
    d = doc()
    d["skills"][2]["spans"].append({"start": 9, "end": 18, "evidence_type": "explicit_list"})   # under a confident one
    assert [(c["start"], c["end"]) for c in RS.plan(d)["chunks"]] == [(19, 33), (34, 44)]


def test_every_proposal_and_chunk_needs_a_human_decision():
    d = doc()
    st = RS.empty_state()
    p = RS.problems(d, st)
    assert any("2 proposed skill(s) not decided" in x for x in p) and any("2 unlabelled text chunk" in x for x in p)
    assert any("no skills kept" in x for x in p) and any("occupations" in x for x in p)
    st = finished(d)
    assert RS.problems(d, st) == []
    st2 = {**st, "decisions": {k: v for k, v in st["decisions"].items() if "|8|" not in k}}
    assert RS.problems(d, st2) == ["1 proposed skill(s) not decided"]


def test_chunk_is_resolved_by_none_by_an_added_skill_or_by_a_hint():
    d = doc()
    c0, c1 = RS.plan(d)["chunks"]
    st = RS.empty_state()
    assert not RS.chunk_resolved(c0, d, st)
    assert RS.chunk_resolved(c0, d, {**st, "chunks_done": ["19-33"]})
    assert RS.chunk_resolved(c0, d, {**st, "added": [{"start": 20, "end": 25, "esco_uri": CC.NO_ESCO}]})
    assert RS.chunk_resolved(c1, d, {**st, "decisions": {RS.key(SK + "acc", 34, 44): False}})   # rejected hint = checked


def test_record_holds_only_human_confirmed_labels_and_is_tagged_assisted():
    d = doc()
    rec = RS.to_record(d, item(d), "A1", finished(d))
    assert CC.validate_record(rec, item(d), STORE) == []
    assert [(s["start"], s["end"], s["esco_uri"]) for s in rec["skills"]] == [(0, 6, SK + "py"), (34, 44, SK + "acc")]
    assert all(s["note"] == "engine-suggested, accepted" for s in rec["skills"])
    assert rec["skills"][1]["evidence_type"] == "project_usage"         # the span's evidence type is kept
    assert CC.is_assisted(rec) and "rejected 1" in rec["notes"]
    assert "text" not in rec and TEXT not in json.dumps(rec)


def test_blind_record_is_not_tagged_and_overlapping_labels_merge():
    d = doc("d2", blind=True)
    st = {**RS.empty_state(), "occ": list(OCC), "added": [
        {"start": 8, "end": 14, "esco_uri": SK + "acc", "evidence_type": "explicit_list"},
        {"start": 10, "end": 18, "esco_uri": SK + "acc", "evidence_type": "explicit_list"}]}
    rec = RS.to_record(d, item(d), "A1", {**st, "status": "complete"})
    assert not CC.is_assisted(rec) and rec["notes"] == ""
    assert [(s["start"], s["end"]) for s in rec["skills"]] == [(8, 18)] and "note" not in rec["skills"][0]
    assert CC.validate_record(rec, item(d), STORE) == []


def test_blind_documents_come_first():
    assert [d["doc_id"] for d in RS.ordered([doc("a"), doc("b", blind=True), doc("c")])] == ["b", "a", "c"]


def test_earlier_browser_progress_converts_and_never_overwrites():
    v1 = {"d1": {"status": "complete", "no_skills": False, "notes": "n",
                 "skills": [{"start": 0, "end": 6, "esco_uri": SK + "py", "evidence_type": "explicit_list", "source": "engine", "decision": True},
                            {"start": 8, "end": 18, "esco_uri": SK + "acc", "evidence_type": "explicit_list", "source": "engine", "decision": None},
                            {"start": 34, "end": 44, "esco_uri": SK + "acc", "evidence_type": "contextual", "source": "human"}],
                 "occupations": OCC},
          "d9": {"status": "in_progress", "skills": [], "occupations": []}}             # nothing decided: dropped
    st = RS.from_legacy("qoyn-cc-review:batch1:A1", v1, {})
    assert set(st) == {"d1"} and st["d1"]["decisions"] == {RS.key(SK + "py", 0, 6): True}
    assert st["d1"]["added"][0]["esco_uri"] == SK + "acc" and st["d1"]["occ"][0]["isco4"] == "2411"
    v2 = {"d1": {"dec": {"0": True, "1": False, "2": None}, "et": {"0": "contextual"}, "added": [], "miss_done": [0], "occ": []}}
    props = {"d1": {"skills": doc()["skills"], "unlinked_segments": [[19, 33]]}}
    st2 = RS.from_legacy("qoyn-cc-review2:dev_assisted:A1", v2, props)["d1"]
    assert st2["decisions"] == {RS.key(SK + "py", 0, 6): True, RS.key(SK + "acc", 8, 18): False}
    assert st2["et"] == {RS.key(SK + "py", 0, 6): "contextual"} and st2["chunks_done"] == ["19-33"]
    cur = {"d1": finished(doc())}
    new, adopted, conflicts = RS.merge_rescued(cur, {"d1": st2, "d3": st2})
    assert new["d1"] is cur["d1"] and adopted == ["d3"] and conflicts == ["d1"]


def test_upsert_record_reports_the_displaced_version():
    a = {"doc_id": "d1", "annotator_id": "A1", "notes": "a"}
    b = {**a, "notes": "b"}
    recs, old = RS.upsert_record([a, {"doc_id": "d0", "annotator_id": "A1"}], b)
    assert old == a and [r["doc_id"] for r in recs] == ["d0", "d1"] and recs[1] == b
    assert RS.upsert_record([b], b)[1] is None


# ------------------------------------------------------------------ server session
def session(tmp_path, docs, **kw):
    m = {"items": [item(d) for d in docs]}
    return RV.ReviewSession(tmp_path / "w", m, docs, "A1", "dev_assisted_A1", store=STORE, **kw)


def wait_for(cond, s=5.0):
    t = time.time()
    while time.time() - t < s and not cond():
        time.sleep(0.02)
    return cond()


def test_session_saves_validated_records_keeps_history_and_locks_outside_records(tmp_path):
    d1, d2 = doc("d1"), doc("d2", blind=True)
    w = tmp_path / "w"
    (w / "records").mkdir(parents=True)
    outside = record(item(d2), skills=[{"start": 0, "end": 6, "esco_uri": SK + "py", "evidence_type": "explicit_list"}])
    (w / "records" / "A1.jsonl").write_text(json.dumps(outside) + "\n", "utf-8")
    calls = []
    s = session(tmp_path, [d1, d2], on_all_complete=lambda: calls.append(1) or "report.md")
    assert [x["doc_id"] for x in s.data()["docs"]] == ["d2", "d1"] and s.data()["docs"][0]["external"]
    r = s.save("d2", {**RS.empty_state(), "occ": OCC, "status": "complete"})
    assert not r["ok"] and "never overwritten" in r["problems"][0]
    recs = lambda: [json.loads(x) for x in (w / "records" / "A1.jsonl").read_text("utf-8").splitlines()]   # noqa: E731
    assert recs() == [outside]
    r = s.save("d1", {**finished(d1), "occ": []})                        # complete but invalid -> stays in progress
    assert not r["ok"] and r["status"] == "in_progress" and "choose 1-3 occupations" in r["problems"]
    assert recs() == [outside]
    r = s.save("d1", finished(d1))
    assert r["ok"] and r["progress"] == {"done": 2, "total": 2, "blind_done": 1, "blind_total": 1}
    assert wait_for(lambda: s.report.get("status") == "done") and calls == [1] and s.report["path"] == "report.md"
    got = {x["doc_id"]: x for x in recs()}
    assert got["d2"] == outside and got["d1"]["status"] == "complete" and CC.is_assisted(got["d1"])
    s.save("d1", {**finished(d1), "notes": "rechecked"})                 # a changed decision: old one -> history
    s.save("d1", {**finished(d1), "notes": "rechecked", "status": "in_progress"})   # reopened
    got = {x["doc_id"]: x for x in recs()}
    assert got["d1"]["status"] == "in_progress" and got["d1"]["notes"].endswith("rechecked")
    hist = [json.loads(x) for x in (w / "records" / "history" / "A1.jsonl").read_text("utf-8").splitlines()]
    assert [h["record"]["status"] for h in hist] == ["complete", "complete"]
    assert len((w / "review" / "state" / "dev_assisted_A1.journal.jsonl").read_text("utf-8").splitlines()) == 4
    s2 = session(tmp_path, [d1, d2])                                     # restart: state is reloaded
    assert s2.st("d1")["notes"] == "rechecked" and s2.external == {"d2"}


def test_session_recovers_earlier_browser_progress_only_into_empty_documents(tmp_path):
    d1, d3 = doc("d1"), doc("d3")
    s = session(tmp_path, [d1, d3])
    s.save("d1", {**RS.empty_state(), "notes": "mine"})
    legacy = {"d1": {"status": "in_progress", "notes": "old", "skills": [], "occupations": OCC},
              "d3": {"status": "complete", "notes": "", "occupations": OCC,
                     "skills": [{"start": 0, "end": 6, "esco_uri": SK + "py", "evidence_type": "explicit_list",
                                 "source": "engine", "decision": True}]}}
    note = s.rescue({"qoyn-cc-review:batch1:A1": json.dumps(legacy), "qoyn-cc-review:batch1:A2": json.dumps(legacy)})
    assert "1 CV(s)" in note and "already had decisions" in note
    assert s.st("d1")["notes"] == "mine"                                  # never overwritten
    assert s.st("d3")["decisions"] == {RS.key(SK + "py", 0, 6): True}
    assert s.st("d3")["status"] == "in_progress"                          # old 'complete' must pass today's checks
    assert len(list((tmp_path / "w" / "review" / "rescued").glob("*.json"))) == 1


def test_http_server_round_trip(tmp_path):
    d1 = doc("d1")
    s = session(tmp_path, [d1])
    esco = tmp_path / "w" / "esco_index.js"
    esco.parent.mkdir(parents=True, exist_ok=True)
    esco.write_text("const ESCO = {};", "utf-8")
    srv = RV.serve(s, "<html>page</html>", esco, port=0)
    threading.Thread(target=srv.serve_forever, daemon=True).start()
    base = f"http://127.0.0.1:{srv.server_address[1]}"
    try:
        assert urllib.request.urlopen(base + "/").read() == b"<html>page</html>"
        data = json.loads(urllib.request.urlopen(base + "/api/data").read())
        assert data["docs"][0]["plan"]["confident"] == [0, 1] and data["progress"]["total"] == 1
        req = urllib.request.Request(base + "/api/save", json.dumps({"doc_id": "d1", "state": finished(d1)}).encode(),
                                     {"Content-Type": "application/json"})
        assert json.loads(urllib.request.urlopen(req).read())["ok"]
        body = urllib.parse.urlencode({"data": json.dumps({"other-key": "x"})}).encode()
        res = urllib.request.urlopen(urllib.request.Request(base + "/rescue", body))   # follows the 303
        assert res.geturl().rstrip("/") == base
    finally:
        srv.shutdown()
    assert '"status": "complete"' in (tmp_path / "w" / "records" / "A1.jsonl").read_text("utf-8")
    assert 'action="http://127.0.0.1:8765/rescue"' in RV.opener_html("http://127.0.0.1:8765/")


# ------------------------------------------------------------------ freeze and the run-once test split
@pytest.fixture
def cli():
    sys.path.insert(0, str(ENGINE / "scripts"))
    import careercorpus_annotation as cli
    return cli


@pytest.fixture
def work(tmp_path, cli):
    xlsx = write_xlsx(tmp_path / "cc.xlsx", synthetic_rows())
    cli.main(["sample", "--xlsx", xlsx, "--out", str(tmp_path / "w")])
    return tmp_path / "w"


def label_split(work, split):
    m = json.loads((work / "sample_manifest.json").read_text("utf-8"))
    (work / "records").mkdir(exist_ok=True)
    rs = [record(it) for it in m["items"] if it["split"] == split]
    with (work / "records" / "A1.jsonl").open("a", encoding="utf-8") as f:
        f.write("".join(json.dumps(r) + "\n" for r in rs))


def test_fingerprint_covers_engine_files_but_not_the_annotation_tooling(tmp_path, cli, monkeypatch):
    root = tmp_path / "eng"
    (root / "src" / "qoyn_career" / "annotation").mkdir(parents=True)
    (root / "data").mkdir()
    (root / "src" / "qoyn_career" / "linker.py").write_text("a = 1", "utf-8")
    (root / "src" / "qoyn_career" / "annotation" / "report.py").write_text("x", "utf-8")
    (root / "data" / "cal.json").write_text("{}", "utf-8")
    monkeypatch.setattr(cli, "ROOT", root)
    f0 = cli.engine_fingerprint()
    (root / "src" / "qoyn_career" / "annotation" / "report.py").write_text("y", "utf-8")
    assert cli.engine_fingerprint()["sha256"] == f0["sha256"] and f0["files"] == 2
    (root / "data" / "cal.json").write_text('{"t": 0.5}', "utf-8")
    assert cli.engine_fingerprint()["sha256"] != f0["sha256"]


def test_test_split_needs_a_frozen_unchanged_engine_and_runs_once(work, cli, monkeypatch):
    man = str(work / "sample_manifest.json")
    for cmd in (["propose", "--manifest", man, "--out", str(work / "p.json"), "--split", "test", "--final-test"],
                ["serve", "--manifest", man, "--split", "test", "--no-browser"],
                ["final-test", "--manifest", man]):
        with pytest.raises(SystemExit, match="not frozen"):
            cli.main(cmd)
    with pytest.raises(SystemExit, match="dev is not fully labelled"):
        cli.main(["freeze", "--manifest", man])
    label_split(work, "dev")
    fp = {"sha256": "a" * 64, "files": 1, "versions": {}}
    monkeypatch.setattr(cli, "engine_fingerprint", lambda: dict(fp))
    assert cli.main(["freeze", "--manifest", man]) == 0
    assert cli.check_freeze(man)["engine"]["sha256"] == "a" * 64
    with pytest.raises(SystemExit, match="test labels incomplete"):
        cli.main(["final-test", "--manifest", man])
    fp["sha256"] = "b" * 64                                              # engine edited after the freeze
    with pytest.raises(SystemExit, match="engine changed since it was frozen"):
        cli.main(["final-test", "--manifest", man])
    (work / "reports").mkdir(exist_ok=True)
    (work / "reports" / "test_final.json").write_text("{}", "utf-8")
    with pytest.raises(SystemExit, match="already scored once"):
        cli.main(["final-test", "--manifest", man])
    with pytest.raises(SystemExit, match="freeze is final"):
        cli.main(["freeze", "--manifest", man])


def test_diagnostic_only_freeze_and_a_test_run_lock_make_the_freeze_final(work, cli, monkeypatch):
    man = str(work / "sample_manifest.json")
    monkeypatch.setattr(cli, "engine_fingerprint", lambda: {"sha256": "c" * 64, "files": 1, "versions": {}})
    with pytest.raises(SystemExit, match="--diagnostic-only"):
        cli.main(["freeze", "--manifest", man])
    assert cli.main(["freeze", "--manifest", man, "--diagnostic-only"]) == 0
    fr = json.loads((work / "freeze.json").read_text("utf-8"))
    assert fr["basis"].startswith("automated diagnostics") and cli.check_freeze(man)["engine"]["sha256"] == "c" * 64
    assert cli.main(["freeze", "--manifest", man, "--diagnostic-only"]) == 0         # re-freeze before any test run: allowed
    assert len((work / "reports" / "freeze_history.jsonl").read_text("utf-8").splitlines()) == 1
    (work / "reports" / "test_run.lock").write_text("{}", "utf-8")                   # the test split has been run
    with pytest.raises(SystemExit, match="freeze is final"):
        cli.main(["freeze", "--manifest", man, "--diagnostic-only"])


def test_status_names_the_next_action(work, cli, capsys):
    man = str(work / "sample_manifest.json")
    cli.main(["status", "--manifest", man])
    out = capsys.readouterr().out
    assert "dev: gold 0/40" in out and "agreement: unavailable" in out and "next: python scripts/careercorpus_annotation.py serve" in out
    label_split(work, "dev")
    cli.main(["status", "--manifest", man])
    assert "finish-dev" in capsys.readouterr().out


def test_report_shows_blind_and_assisted_columns_and_missing_agreement(work, cli, monkeypatch):
    import qoyn_career.kg.esco_store as ES
    monkeypatch.setattr(ES, "load_esco_store", lambda *a, **k: STORE)
    m = json.loads((work / "sample_manifest.json").read_text("utf-8"))
    dev = [it for it in m["items"] if it["split"] == "dev"]
    (work / "records").mkdir()
    recs = [record(it, notes="[assisted: x]" if k % 2 else "") for k, it in enumerate(dev)]
    (work / "records" / "A1.jsonl").write_text("".join(json.dumps(r) + "\n" for r in recs), "utf-8")
    pred = {"_meta": {"split": "dev", "linker": "stub"}, "predictions": {
        it["doc_id"]: {"segments": [[0, 7]], "links": [{"esco_uri": SK + "acc", "start": 0, "end": 7}],
                       "occupations": [{"esco_uri": OC + "acct", "isco_group": "2411.1"}]} for it in dev}}
    (work / "engine").mkdir()
    (work / "engine" / "predictions_dev_baseline.json").write_text(json.dumps(pred), "utf-8")
    rep = Path(cli.finish_dev(str(work / "sample_manifest.json"))).read_text("utf-8")
    assert "| Metric | All | Blind (unbiased) | Assisted |" in rep and "unavailable" in rep
    assert "| exact@1 | 100.0 [100.0, 100.0] (n=40) | 100.0 [100.0, 100.0] (n=20) | 100.0 [100.0, 100.0] (n=20) |" in rep
    res = json.loads((work / "reports" / "dev_eval.json").read_text("utf-8"))
    assert res["_meta"]["blind_docs"] == 20 and res["_meta"]["assisted_docs"] == 20
    assert res["_meta"]["missing_annotation"] == 0 and res["_meta"]["awaiting_second_annotator"] == 12
    assert "unlabelled 0 · awaiting 2nd annotator 12" in rep


def test_import_review_writes_only_validated_human_decisions(work, cli, monkeypatch, capsys):
    """The by-hand route (exported review JSONL) still validates and never replaces a complete record."""
    import qoyn_career.kg.esco_store as ES
    monkeypatch.setattr(ES, "load_esco_store", lambda *a, **k: STORE)
    man = str(work / "sample_manifest.json")
    m = json.loads(Path(man).read_text("utf-8"))
    dev = [it for it in m["items"] if it["split"] == "dev"]
    ok = {"doc_id": dev[0]["doc_id"], "annotator_id": "A1", "source": "engine", "status": "complete", "no_skills": False,
          "notes": "", "blind": False, "undecided": 0, "suggestions_total": 2,
          "skills": [{"start": 0, "end": 7, "esco_uri": SK + "acc", "evidence_type": "explicit_list", "source": "engine"}],
          "occupations": [{"esco_uri": OC + "acct", "isco4": "2411"}]}
    rv = work / "r.jsonl"
    rv.write_text("".join(json.dumps(x) + "\n" for x in (ok, {**ok, "doc_id": dev[1]["doc_id"], "undecided": 1})), "utf-8")
    assert cli.main(["import-review", "--manifest", man, "--review", str(rv), "--records-dir", str(work / "records")]) == 1
    assert "imported 1 records (1 complete); rejected 1" in capsys.readouterr().out
    rec = cli.read_jsonl([work / "records" / "A1.jsonl"])[0]
    assert CC.is_assisted(rec) and rec["skills"][0]["note"] == "engine-suggested, accepted"
    rv.write_text(json.dumps({**ok, "notes": "changed"}) + "\n", "utf-8")
    cli.main(["import-review", "--manifest", man, "--review", str(rv), "--records-dir", str(work / "records")])
    assert "kept it" in capsys.readouterr().out and cli.read_jsonl([work / "records" / "A1.jsonl"])[0] == rec
