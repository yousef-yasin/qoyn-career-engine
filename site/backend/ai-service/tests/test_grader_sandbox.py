"""Phase 2 grader sandbox + grounded feedback (grader_v2.py).

    python -m unittest discover -s tests -p "test_grader_sandbox.py" -v

Bugs:
 1. open_basedir confined the submission to its served docroot, so a project
    serving public/ that includes ../config.php printed "open_basedir
    restriction in effect" warnings, which were graded as the student's errors.
 2. Sandbox messages in the evidence and model-invented fixes (sandbox advice,
    files that do not exist in the project) reached the student.
"""
from __future__ import annotations

import os
import shutil
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import grader_v2 as G  # noqa: E402


def make_project() -> Path:
    root = Path(tempfile.mkdtemp(prefix="qoyn_grader_"))
    (root / "public").mkdir()
    (root / "config.php").write_text("<?php $GREETING = 'hello from config';\n", encoding="utf-8")
    (root / "public" / "index.php").write_text(
        "<?php require __DIR__ . '/../config.php'; echo $GREETING;\n", encoding="utf-8")
    return root


class TestSandboxRoot(unittest.TestCase):
    @unittest.skipUnless(shutil.which("php"), "php not on PATH")
    def test_public_docroot_can_include_project_files(self):
        root = make_project()
        try:
            server = G.start_php_server(root / "public", extra_roots=[root])
            try:
                out = G.smoke_http(server.base_url)
            finally:
                server.stop()
            body = " ".join(c.get("snippet", "") for c in out["checks"])
            self.assertTrue(out["ok"], out)
            self.assertIn("hello from config", body)
            self.assertNotIn("open_basedir", body)
        finally:
            shutil.rmtree(root, ignore_errors=True)

    @unittest.skipUnless(shutil.which("php"), "php not on PATH")
    def test_sandbox_still_blocks_outside_and_shell(self):
        root = make_project()
        (root / "public" / "index.php").write_text(
            "<?php echo @file_get_contents(" + repr(str(Path(tempfile.gettempdir()).parent / "x")) + ") === false ? 'BLOCKED' : 'READ';"
            " echo function_exists('shell_exec') && is_callable('shell_exec') ? '' : ''; echo @shell_exec('echo hi') ? 'SHELL' : 'NOSHELL';\n",
            encoding="utf-8")
        try:
            server = G.start_php_server(root / "public", extra_roots=[root])
            try:
                body = " ".join(c.get("snippet", "") for c in G.smoke_http(server.base_url)["checks"])
            finally:
                server.stop()
            self.assertIn("BLOCKED", body)
            self.assertNotIn("SHELL", body.replace("NOSHELL", ""))
        finally:
            shutil.rmtree(root, ignore_errors=True)


class TestStripSandboxNoise(unittest.TestCase):
    def test_sandbox_only_finding_is_removed(self):
        ev = {"vision": {"ocr_findings": [{"file": "a.png", "hits": ["warning"],
              "sample": "warning: require(): open_basedir restriction in effect. file(/x) is not within the allowed path(s)"}]},
              "runtime": {"checks": [{"path": "/", "status": 500, "snippet": "Fatal error: Call to undefined function shell_exec()"}]}}
        G.strip_sandbox_noise(ev)
        self.assertEqual(ev["vision"]["ocr_findings"], [])
        self.assertTrue(ev["runtime"]["checks"][0]["sandbox_caused"])
        self.assertEqual(ev["sandbox_notices"], 2)

    def test_real_errors_are_kept(self):
        ev = {"vision": {"ocr_findings": [{"file": "a.png", "hits": ["warning", "fatal"],
              "sample": "warning: open_basedir restriction in effect\nfatal error: uncaught pdoexception in db.php"}]},
              "runtime": {"checks": [{"path": "/", "status": 500, "snippet": "Parse error: syntax error in index.php"}]}}
        G.strip_sandbox_noise(ev)
        f = ev["vision"]["ocr_findings"][0]
        self.assertIn("fatal", f["hits"])
        self.assertNotIn("open_basedir", f["sample"])
        self.assertNotIn("sandbox_caused", ev["runtime"]["checks"][0])


class TestGroundGrade(unittest.TestCase):
    def test_invented_and_sandbox_feedback_dropped(self):
        root = make_project()
        try:
            grade = {"score": 60, "decision": "NEEDS_FIX",
                     "issues": [{"severity": "error", "file": "public/index.php", "title": "Missing input validation", "details": ""},
                                {"severity": "error", "file": "src/Controller.php", "title": "Bug", "details": ""},
                                {"severity": "warn", "file": "", "title": "open_basedir restriction in effect", "details": ""}],
                     "fixes": ["Validate input in public/index.php.", "Fix routing in app/routes.php.",
                               "Remove open_basedir from php.ini.", "Add a README with setup steps."]}
            g = G.ground_grade(grade, {"artifact_dir_abs": str(root)})
            self.assertEqual([i["file"] for i in g["issues"]], ["public/index.php"])
            self.assertEqual(g["fixes"], ["Validate input in public/index.php.", "Add a README with setup steps."])
            self.assertEqual(g["dropped_ungrounded"], 4)
            self.assertEqual((g["score"], g["decision"]), (60, "NEEDS_FIX"))
        finally:
            shutil.rmtree(root, ignore_errors=True)

    def test_unknown_root_keeps_file_refs(self):
        g = G.ground_grade({"fixes": ["Fix app/routes.php"], "issues": []}, {"artifact_dir_abs": ""})
        self.assertEqual(g["fixes"], ["Fix app/routes.php"])


if __name__ == "__main__":
    unittest.main()
