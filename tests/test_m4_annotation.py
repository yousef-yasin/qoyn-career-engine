"""Annotation tooling tests. All records here are SYNTHETIC toy data (no person, no CV)."""
import json

import pytest

from qoyn_career.annotation.core import (REPO, PrivateDataLocationError, agreement_report, cohen_kappa,
                                         person_split, private_path, scrub, span_f1, validate_record)

SK = "http://data.europa.eu/esco/skill/"
OC = "http://data.europa.eu/esco/occupation/"


def rec(annot, skills, occ="o1", isco="2511", doc="toy-1", lang="en"):
    return {"doc_id": doc, "person_id": "p-" + doc, "consent_id": "c-" + doc, "language": lang,
            "annotator_id": annot, "text_sha256": "a" * 64,
            "skills": [{"esco_uri": SK + u, "start": s, "end": e, "evidence_type": t} for u, s, e, t in skills],
            "occupation": {"esco_uri": OC + occ, "isco4": isco}}


def test_private_path_refuses_repo_and_any_git_tree(tmp_path):
    with pytest.raises(PrivateDataLocationError):
        private_path(REPO / "private" / "cv.txt")
    git_tree = tmp_path / "proj"
    (git_tree / ".git").mkdir(parents=True)
    with pytest.raises(PrivateDataLocationError):
        private_path(git_tree / "data")
    assert private_path(tmp_path / "outside") == (tmp_path / "outside").resolve()


def test_scrub_removes_contact_pii():
    text = "Reach me at toy.person@example.com or +962 79 123 4567, site www.example.com, ID 9981234567."
    out, counts = scrub(text)
    assert "@" not in out and "962" not in out and "example" not in out and "9981234567" not in out
    assert counts["EMAIL"] == 1 and counts["URL"] == 1 and counts["PHONE"] >= 1 and counts["ID"] == 1
    assert scrub("خبرة 3 سنوات في Python")[0] == "خبرة 3 سنوات في Python"   # short numbers untouched


def test_validate_record():
    assert validate_record(rec("A", [("py", 0, 6, "explicit_list")])) == []
    bad = rec("A", [("py", 5, 2, "listed")], isco="25")
    errs = validate_record(bad)
    assert any("bad span" in e for e in errs) and any("evidence_type" in e for e in errs)
    assert any("isco4" in e for e in errs)
    assert "missing consent_id" in validate_record({k: v for k, v in rec("A", []).items() if k != "consent_id"})


def test_person_split_is_deterministic_and_person_level():
    assert person_split("p-1") == person_split("p-1")
    dev = sum(person_split(f"p-{i}") == "dev" for i in range(2000)) / 2000
    assert 0.25 < dev < 0.35


def test_agreement_metrics():
    a = rec("A", [("py", 0, 6, "explicit_list"), ("sql", 10, 13, "project_usage")])
    b = rec("B", [("py", 2, 8, "explicit_list"), ("git", 20, 23, "contextual")])
    assert span_f1(a["skills"], b["skills"], "overlap") == pytest.approx(0.5)
    assert span_f1(a["skills"], b["skills"], "exact") == 0.0
    assert cohen_kappa(["x", "y", "x", "y"], ["x", "y", "x", "y"]) == 1.0
    assert cohen_kappa(["x", "x", "y", "y"], ["x", "y", "x", "y"]) == 0.0
    r = agreement_report([(a, b)])
    assert r["docs"] == 1 and r["skill_span_f1_overlap"] == 0.5
    with pytest.raises(AssertionError, match="independent"):
        agreement_report([(a, rec("A", []))])


def test_schema_file_matches_validator_vocab():
    from pathlib import Path
    schema = json.loads((Path(__file__).resolve().parents[1] / "eval" / "annotation" / "schema.json").read_text("utf-8"))
    ev = schema["properties"]["skills"]["items"]["properties"]["evidence_type"]["enum"]
    from qoyn_career.annotation.core import EVIDENCE_TYPES
    assert tuple(ev) == EVIDENCE_TYPES
    assert set(schema["required"]) >= {"consent_id", "text_sha256", "person_id"}


def test_pipeline_end_to_end_outside_repo(tmp_path):
    import subprocess
    import sys
    raw, scr, ann = tmp_path / "raw", tmp_path / "scrubbed", tmp_path / "ann"
    raw.mkdir()
    ann.mkdir()
    (raw / "toy-1.txt").write_text("Toy profile. Email toy@example.com. Skills: Python", "utf-8")
    script = str(REPO / "scripts" / "annotation_pipeline.py")
    assert subprocess.run([sys.executable, script, "scrub", "--in", str(raw), "--out", str(scr)]).returncode == 0
    assert "@" not in (scr / "toy-1.txt").read_text("utf-8")
    for who in ("A", "B"):
        (ann / f"toy-1.{who}.json").write_text(json.dumps(rec(who, [("py", 0, 6, "explicit_list")])), "utf-8")
    assert subprocess.run([sys.executable, script, "validate", "--ann", str(ann)]).returncode == 0
    p = subprocess.run([sys.executable, script, "agree", "--ann", str(ann)], capture_output=True, text=True)
    assert json.loads(p.stdout)["overall"]["skill_span_f1_exact"] == 1.0
    bad = subprocess.run([sys.executable, script, "validate", "--ann", str(REPO / "eval")], capture_output=True, text=True)
    assert bad.returncode != 0 and "refusing private data" in (bad.stderr + bad.stdout)
