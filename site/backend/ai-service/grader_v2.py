# grader_v2.py
from __future__ import annotations
from dataclasses import dataclass
from pathlib import Path
import subprocess, time, json, socket
from typing import Dict, Any, List, Optional, Iterable, Tuple
import re
import os
import requests
import platform
import tempfile
import signal

# Optional CV stack
try:
    from playwright.sync_api import sync_playwright
except Exception:
    sync_playwright = None

try:
    import pytesseract
    from PIL import Image
    
except Exception:
    pytesseract = None
    Image = None


def _free_port() -> int:
    s = socket.socket()
    s.bind(("127.0.0.1", 0))
    port = s.getsockname()[1]
    s.close()
    return port


def _run(cmd: List[str], cwd: Optional[str] = None, timeout: int = 120) -> Dict[str, Any]:
    """
    Safer subprocess runner (UTF-8 output, cross-platform friendly).
    """
    try:
        env = dict(**os.environ)
        env["PYTHONIOENCODING"] = "utf-8"
        env["PYTHONUTF8"] = "1"
        env["LC_ALL"] = env.get("LC_ALL", "C.UTF-8")

        p = subprocess.run(
            cmd,
            cwd=cwd,
            capture_output=True,
            text=True,
            timeout=timeout,
            encoding="utf-8",
            errors="replace",
            env=env
        )
        return {
            "ok": p.returncode == 0,
            "code": p.returncode,
            "out": (p.stdout or "")[-4000:],
            "err": (p.stderr or "")[-4000:],
        }
    except Exception as e:
        return {"ok": False, "code": -1, "out": "", "err": str(e)}


def detect_stack(root: Path) -> str:
    if (root / "index.php").exists() or any(root.rglob("*.php")):
        return "php"
    if (root / "package.json").exists():
        return "node"
    if (root / "requirements.txt").exists() or (root / "app.py").exists():
        return "python"
    return "unknown"


def php_lint(root: Path, max_files: int = 200) -> List[Dict[str, Any]]:
    issues = []
    files = list(root.rglob("*.php"))[:max_files]
    for f in files:
        res = _run(["php", "-l", str(f)], timeout=25)
        if not res["ok"]:
            issues.append({
                "severity": "error",
                "type": "php_lint",
                "file": str(f),
                "message": (res["out"] + "\n" + res["err"]).strip()[:2000]
            })
    return issues


def _semgrep_cmd(root: Path, tmp_out: Path) -> List[str]:
    """
    Cross-platform semgrep command.

    Security hardening (QOYN Security Audit - Finding M14): the previous
    Windows branch built one big shell string via an f-string embedding
    `root`/`tmp_out` between escaped quotes, then ran it through
    `cmd /c "<string>"`. `root` is the submission's own app_root
    (find_app_root() walks the extracted ZIP's own directory tree), so its
    name is attacker-controlled -- e.g. a submission folder literally named
    `%SOME_ENV_VAR%` gets expanded by cmd.exe's own parser even inside the
    double-quoted string (confirmed live on this environment), which could
    smuggle a server-side environment value into the path cmd.exe hands to
    semgrep, into semgrep's own error output, or into the on-disk
    `_ai_semgrep.json` path. A plain argument list run directly (no `cmd`,
    no shell string) is passed straight to CreateProcess with no
    re-interpretation at all -- identical on every platform, matching the
    already-safe non-Windows branch and the existing pipx-fallback call
    below, which never needed a shell either.
    """
    return ["semgrep", "--config=auto", "--json", "--output", str(tmp_out), str(root)]



def semgrep_scan(root: Path) -> List[Dict[str, Any]]:

    tmp_out = root / "_ai_semgrep.json"
    if tmp_out.exists():
        try:
            tmp_out.unlink()
        except Exception:
            pass

    # Security hardening (QOYN Security Audit - Finding M14): this replaces
    # the old "chcp 65001 && semgrep ..." single shell string. chcp here is
    # a fully static command with no interpolated data, so it stays safe to
    # run via cmd /c on its own; semgrep itself now always runs as a plain
    # argument list (see _semgrep_cmd), never through a shell.
    if platform.system().lower().startswith("win"):
        _run(["cmd", "/c", "chcp", "65001"], timeout=10)

    # 1) Try semgrep from PATH
    res = _run(_semgrep_cmd(root, tmp_out), timeout=240)

    # 2) Optional fallback path on Windows (pipx)
    if not res["ok"] and platform.system().lower().startswith("win"):
        alt = r"C:\Users\User\.local\bin\semgrep.exe"
        res2 = _run([alt, "--config=auto", "--json", "--output", str(tmp_out), str(root)], timeout=240)
        if res2["ok"]:
            res = res2

    if not res["ok"]:
        return [{
            "severity": "warn",
            "type": "semgrep",
            "message": "semgrep failed or not installed",
            "detail": (res["err"] or res["out"])[:800]
        }]

    try:
        if not tmp_out.exists():
            return [{"severity": "warn", "type": "semgrep", "message": "semgrep output missing"}]

        data = json.loads(tmp_out.read_text(encoding="utf-8", errors="replace"))
        out: List[Dict[str, Any]] = []
        for r in data.get("results", [])[:200]:
            out.append({
                "severity": "warn",
                "type": "semgrep",
                "file": r.get("path"),
                "line": (r.get("start", {}) or {}).get("line"),
                "message": (r.get("extra", {}) or {}).get("message"),
                "rule": r.get("check_id"),
            })
        return out
    except Exception as e:
        return [{"severity": "warn", "type": "semgrep", "message": f"semgrep json parse failed: {e}"}]


@dataclass
class RunningServer:
    proc: subprocess.Popen
    base_url: str
    port: int
    stack: str

    def stop(self):
        # Security hardening (QOYN Security Audit - Finding M9): terminate()/
        # kill() above only ever signaled the direct php -S process itself --
        # any subprocess IT spawned (e.g. a detached long-running child) kept
        # running after this returned, accumulating orphaned processes across
        # submissions. start_php_server() below now launches this process as
        # the leader of its own process group/job object, so stop() can
        # signal the WHOLE tree in one call. This is defense-in-depth on top
        # of (not a replacement for) the C1 disable_functions list, which
        # already removes every function PHP has to spawn a subprocess in
        # the first place -- kept even though disable_functions makes the
        # original attack scenario unreachable today, in case that list is
        # ever loosened later.
        try:
            if platform.system().lower().startswith("win"):
                # taskkill /T kills the whole process tree rooted at pid;
                # CREATE_NEW_PROCESS_GROUP at Popen time (below) is what
                # lets Windows track that tree as a distinguishable job.
                subprocess.run(
                    ["taskkill", "/F", "/T", "/PID", str(self.proc.pid)],
                    stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                    timeout=5,
                )
            else:
                pgid = os.getpgid(self.proc.pid)
                os.killpg(pgid, signal.SIGTERM)
                try:
                    self.proc.wait(timeout=3)
                except Exception:
                    os.killpg(pgid, signal.SIGKILL)
        except Exception:
            # Process (or its group) may already be gone, or platform-specific
            # group tracking unavailable -- fall back to the original,
            # single-process signaling so stop() never raises either way.
            try:
                self.proc.terminate()
                try:
                    self.proc.wait(timeout=3)
                except Exception:
                    try:
                        self.proc.kill()
                    except Exception:
                        pass
            except Exception:
                pass



def start_php_server(docroot: Path, extra_roots: Iterable[Path] = ()) -> RunningServer:
    port = _free_port()

    # Security hardening (QOYN Security Audit - Finding C1, remaining risk):
    # the submission being graded is untrusted code. Confine what it can
    # read/write to its own docroot plus the OS temp dir (needed for PHP's
    # default session storage), and remove the handful of functions that
    # let it shell out to the host. This does not change -t (still the same
    # docroot, so routing/grading behavior is identical) or the evidence
    # shape returned to callers - only what the submitted code itself can
    # reach on the filesystem/process level.
    #
    # fsockopen/pfsockopen/stream_socket_client/stream_socket_server added
    # after live-testing this exact disable_functions list against this
    # exact PHP build: exec()-family calls were correctly blocked, but a
    # raw PHP socket loop (fsockopen() + fwrite()/fread(), a well-known
    # "disable_functions bypass" reverse/bind shell that needs none of the
    # functions above) was still fully callable -- open_basedir restricts
    # filesystem paths only, never network sockets, so it provides no
    # backstop here either. Confirmed submitted code has no legitimate need
    # for raw sockets during a single smoke-tested GET /index.php.
    #
    # extra_roots: the whole unzipped submission, not only the served
    # docroot. Projects routinely serve public/ and include ../config.php or
    # ../vendor/autoload.php; confining them to public/ made every such
    # project print "open_basedir restriction in effect" warnings, which the
    # grader then scored as the student's own runtime errors.
    open_basedir = os.pathsep.join([str(docroot), *(str(r) for r in extra_roots), tempfile.gettempdir()])
    disable_functions = (
        "exec,shell_exec,system,passthru,proc_open,proc_close,popen,pcntl_exec,dl,"
        "fsockopen,pfsockopen,stream_socket_client,stream_socket_server"
    )

    # Security hardening (QOYN Security Audit - Finding M9): launch as the
    # leader of its own process group (POSIX) / job (Windows) so
    # RunningServer.stop() can terminate the whole tree, not just this one
    # process -- see stop() above for the corresponding kill logic.
    _group_kwargs = (
        {"creationflags": subprocess.CREATE_NEW_PROCESS_GROUP}
        if platform.system().lower().startswith("win")
        else {"start_new_session": True}
    )
    proc = subprocess.Popen(
        [
            "php",
            # Quoted: on Windows the separator is ";", which an unquoted -d value
            # treats as an INI comment, silently dropping every path after the first.
            "-d", f"open_basedir=\"{open_basedir}\"",
            "-d", f"disable_functions={disable_functions}",
            "-d", "max_execution_time=30",
            "-S", f"127.0.0.1:{port}", "-t", str(docroot),
        ],
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True,
        encoding="utf-8",
        errors="replace",
        bufsize=1,
        **_group_kwargs,
    )
    base_url = f"http://127.0.0.1:{port}"
    time.sleep(2)
    return RunningServer(proc=proc, base_url=base_url, port=port, stack="php")


def smoke_http(base_url: str) -> Dict[str, Any]:
    out = {"base_url": base_url, "checks": []}


    paths = ["/index.php", "/"]
    for p in paths:
        try:
            r = requests.get(base_url + p, timeout=8)
            out["checks"].append({
                "path": p,
                "status": r.status_code,
                "snippet": (r.text or "")[:300]
            })
        except Exception as e:
            out["checks"].append({"path": p, "error": str(e)})

    out["ok"] = any(c.get("path") == "/index.php" and c.get("status") in (200, 301, 302) for c in out["checks"]) \
                or any(c.get("path") == "/" and c.get("status") in (200, 301, 302) for c in out["checks"])
    return out


def _maybe_configure_tesseract():
    """
    Optional Windows configuration for pytesseract.
    If not found, OCR will still be disabled safely.
    """
    if pytesseract is None:
        return

    if platform.system().lower().startswith("win"):
        win_path = r"C:\Program Files\Tesseract-OCR\tesseract.exe"
        if os.path.exists(win_path):
            pytesseract.pytesseract.tesseract_cmd = win_path


def take_screenshots_and_ocr(base_url: str, out_dir: Path) -> Dict[str, Any]:
    out = {"enabled": False, "screenshots": [], "ocr_findings": []}
    if sync_playwright is None:
        out["reason"] = "playwright not installed"
        return out

    out_dir.mkdir(parents=True, exist_ok=True)
    out["enabled"] = True

    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        page = browser.new_page()
        page.set_viewport_size({"width": 1280, "height": 720})
        try:
            # ✅ جرّب index.php ثم /
            for path, name in [("/index.php", "index.png"), ("/", "home.png")]:
                try:
                    page.goto(base_url + path, wait_until="domcontentloaded", timeout=15000)
                    time.sleep(1)
                    shot = out_dir / name
                    page.screenshot(path=str(shot), full_page=True)
                    out["screenshots"].append(str(shot))
                except Exception as e:
                    out["ocr_findings"].append({"type": "nav_error", "path": path, "message": str(e)})
        finally:
            browser.close()

    _maybe_configure_tesseract()

    if pytesseract is None or Image is None:
        out["reason_ocr"] = "tesseract/pillow not installed"
        return out

    patterns = ["warning", "undefined", "fatal", "error", "exception", "500", "sql", "notice"]
    for sp in out["screenshots"]:
        try:
            img = Image.open(sp)
            text = (pytesseract.image_to_string(img) or "").lower()
            hits = [w for w in patterns if w in text]
            if hits:
                out["ocr_findings"].append({"file": sp, "hits": hits, "sample": text[:500]})
        except Exception as e:
            out["ocr_findings"].append({"file": sp, "error": str(e)})

    return out


def find_app_root(root: Path) -> Path:

    candidates = [p.parent for p in root.rglob("index.php")]
    if not candidates:
        return root

    def score(dirp: Path) -> int:
        s = 0
        parts = [p.lower() for p in dirp.parts]
        if "public" in parts:  s += 50
        if "backend" in parts: s += 40


        if (dirp / "assets").exists(): s += 10
        if (dirp / "style.css").exists(): s += 5
        if (dirp / "my_project.php").exists(): s += 6
        if (dirp / "my_courses.php").exists(): s += 6


        try:
            depth = len(dirp.relative_to(root).parts)
        except Exception:
            depth = 999
        s += max(0, 8 - depth)
        return s

    candidates.sort(key=score, reverse=True)
    return candidates[0]


def build_evidence(project: Dict[str, Any], submission: Dict[str, Any]) -> Dict[str, Any]:
    artifact_dir_abs = (submission or {}).get("artifact_dir_abs") or ""
    root = Path(artifact_dir_abs).resolve()
    if not artifact_dir_abs or not root.exists():
        return {"ok": False, "error": "MISSING_ARTIFACT_DIR_ABS", "artifact_dir_abs": artifact_dir_abs}


    app_root = find_app_root(root)


    stack = detect_stack(app_root)

    evidence: Dict[str, Any] = {
        "ok": True,
        "stack": stack,
        "artifact_dir_abs": str(root),
        "app_root": str(app_root),
        "static_issues": [],
        "runtime": {},
        "vision": {},
    }

    # Static analysis
    if stack == "php":
        evidence["static_issues"].extend(php_lint(app_root))
    evidence["static_issues"].extend(semgrep_scan(app_root))

    # Runtime + Vision
    server: Optional[RunningServer] = None
    try:
        if stack == "php":

            server = start_php_server(app_root, extra_roots=[root])

            evidence["runtime"] = smoke_http(server.base_url)
            evidence["vision"] = take_screenshots_and_ocr(server.base_url, root / "_ai_shots")
    finally:
        if server:
            server.stop()

    strip_sandbox_noise(evidence)
    return evidence


# Messages produced by the grading sandbox itself (open_basedir /
# disable_functions above), not by the student's code. They are removed from
# the evidence before it is judged, and recorded under "sandbox_notices".
_SANDBOX_NOISE = re.compile(
    r"open_basedir restriction in effect"
    r"|has been disabled for security reasons"
    r"|call to undefined function (?:exec|shell_exec|system|passthru|proc_open|popen|pcntl_exec|dl|fsockopen|pfsockopen|stream_socket_client|stream_socket_server)\b",
    re.IGNORECASE,
)
_OCR_PATTERNS = ["warning", "undefined", "fatal", "error", "exception", "500", "sql", "notice"]


def _without_sandbox_lines(text: str) -> Tuple[str, int]:
    kept, dropped = [], 0
    for line in (text or "").splitlines():
        if _SANDBOX_NOISE.search(line):
            dropped += 1
        else:
            kept.append(line)
    return "\n".join(kept), dropped


def strip_sandbox_noise(evidence: Dict[str, Any]) -> Dict[str, Any]:
    notices = 0
    vision = evidence.get("vision") or {}
    findings = []
    for f in vision.get("ocr_findings") or []:
        if isinstance(f, dict) and isinstance(f.get("sample"), str):
            text, n = _without_sandbox_lines(f["sample"])
            if n:
                notices += n
                hits = [w for w in _OCR_PATTERNS if w in text.lower()]
                if not hits:
                    continue  # the only problem on the page was the sandbox
                f = {**f, "sample": text, "hits": hits}
        findings.append(f)
    if vision:
        vision["ocr_findings"] = findings
    for c in (evidence.get("runtime") or {}).get("checks") or []:
        if isinstance(c, dict) and isinstance(c.get("snippet"), str):
            text, n = _without_sandbox_lines(c["snippet"])
            if n:
                notices += n
                c["snippet"] = text
                if c.get("status") == 500 and not text.strip():
                    c["sandbox_caused"] = True
    if notices:
        evidence["sandbox_notices"] = notices
    return evidence


def _project_files(root: Path) -> set:
    names = set()
    try:
        for p in root.rglob("*"):
            if p.is_file() and "_ai_shots" not in p.parts:
                names.add(p.relative_to(root).as_posix().lower())
                names.add(p.name.lower())
    except Exception:
        pass
    return names


_FILE_REF = re.compile(r"[\w./\\-]+\.(?:php|js|ts|jsx|tsx|py|css|html|sql|json|env)\b", re.IGNORECASE)


def ground_grade(grade: Dict[str, Any], evidence: Dict[str, Any]) -> Dict[str, Any]:
    """Drop model output that is not grounded in the submission: issues or
    fixes about the grading sandbox, and issues/fixes naming a file that does
    not exist in the project (the model invented it). Returns the grade with
    "dropped_ungrounded" counting what was removed."""
    if not isinstance(grade, dict):
        return grade
    root_s = str(evidence.get("artifact_dir_abs") or "")
    root = Path(root_s)
    files = _project_files(root) if root_s and root.is_dir() else None

    def refs_missing_file(text: str) -> bool:
        if files is None:
            return False
        for ref in _FILE_REF.findall(text or ""):
            r = ref.replace("\\", "/").lstrip("./").lower()
            if r not in files and r.rsplit("/", 1)[-1] not in files:
                return True
        return False

    dropped = 0
    issues = []
    for i in grade.get("issues") or []:
        if not isinstance(i, dict):
            continue
        blob = " ".join(str(i.get(k) or "") for k in ("file", "title", "details"))
        if _SANDBOX_NOISE.search(blob) or refs_missing_file(str(i.get("file") or "")):
            dropped += 1
            continue
        issues.append(i)
    fixes = []
    for f in grade.get("fixes") or []:
        if not isinstance(f, str) or _SANDBOX_NOISE.search(f) or re.search(r"open_basedir|disable_functions", f, re.I) or refs_missing_file(f):
            dropped += 1
            continue
        fixes.append(f)
    if "issues" in grade:
        grade["issues"] = issues
    if "fixes" in grade:
        grade["fixes"] = fixes
    if dropped:
        grade["dropped_ungrounded"] = dropped
    return grade


