"""Local review server for CareerCorpus annotation (127.0.0.1 only, stdlib only).

Every click is saved to the PRIVATE work folder at once - no download/import step:
* ``review/state/<page>.json``            page state (decisions, incl. rejections)
* ``review/state/<page>.journal.jsonl``   append-only log of every save (nothing is ever lost)
* ``records/<annotator>.jsonl``           validated schema records (complete CVs; reopened = in_progress)
* ``records/history/<annotator>.jsonl``   every earlier version a save displaced (append-only)
A complete record that this page did not write (hand-edited or imported) is shown read-only and
never overwritten. Progress that earlier static pages kept in the browser is recovered once, into
documents that have no decisions yet; anything conflicting is kept aside, untouched.
"""
from __future__ import annotations

import json
import threading
import time
import urllib.parse
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Callable, Dict, List, Optional

from . import careercorpus as CC
from . import review_state as RS
from .core import private_path

STATE_KEYS = ("status", "no_skills", "notes", "decisions", "et", "added", "chunks_done", "occ", "legacy")


def _read_jsonl(p: Path) -> List[dict]:
    if not p.exists():
        return []
    return [json.loads(x) for x in p.read_text("utf-8").splitlines() if x.strip()]


def _write_atomic(p: Path, text: str) -> None:
    p = private_path(p)
    p.parent.mkdir(parents=True, exist_ok=True)
    tmp = p.with_suffix(p.suffix + ".tmp")
    tmp.write_text(text, "utf-8", newline="")
    tmp.replace(p)


def _append(p: Path, obj: dict) -> None:
    p = private_path(p)
    p.parent.mkdir(parents=True, exist_ok=True)
    with p.open("a", encoding="utf-8", newline="") as f:
        f.write(json.dumps(obj, ensure_ascii=False) + "\n")


class ReviewSession:
    """One annotator's review of one split. ``docs`` come from the CLI (text, proposals, blind)."""

    def __init__(self, work: Path, manifest: dict, docs: List[dict], annotator: str, page: str,
                 source: str = "engine", store=None, proposals: Optional[Dict[str, dict]] = None,
                 on_all_complete: Optional[Callable[[], str]] = None, title: str = ""):
        self.work = private_path(work)
        self.items = {it["doc_id"]: it for it in manifest["items"]}
        self.docs = RS.ordered(docs)
        self.by_id = {d["doc_id"]: d for d in self.docs}
        self.annotator, self.page, self.source, self.store, self.title = annotator, page, source, store, title
        self.proposals = proposals or {}
        self.on_all_complete = on_all_complete
        self.lock = threading.Lock()
        self.state_file = self.work / "review" / "state" / f"{page}.json"
        self.journal = self.work / "review" / "state" / f"{page}.journal.jsonl"
        self.records_file = self.work / "records" / f"{annotator}.jsonl"
        self.history_file = self.work / "records" / "history" / f"{annotator}.jsonl"
        self.state: Dict[str, dict] = json.loads(self.state_file.read_text("utf-8")) if self.state_file.exists() else {}
        self.report = {"status": "not started"}
        self.rescue_note = ""
        # complete records written outside this page are read-only here
        self.external = {r["doc_id"] for r in _read_jsonl(self.records_file)
                         if r.get("status") == "complete" and r["doc_id"] in self.by_id and RS.is_empty(self.state.get(r["doc_id"]))}

    # ------------------------------------------------------------ queries
    def st(self, doc_id: str) -> dict:
        return {**RS.empty_state(), **(self.state.get(doc_id) or {})}

    def progress(self) -> dict:
        done = sum(1 for d in self.docs if d["doc_id"] in self.external or self.st(d["doc_id"])["status"] == "complete")
        blind = [d for d in self.docs if d.get("blind")]
        bdone = sum(1 for d in blind if d["doc_id"] in self.external or self.st(d["doc_id"])["status"] == "complete")
        return {"done": done, "total": len(self.docs), "blind_done": bdone, "blind_total": len(blind)}

    def data(self) -> dict:
        docs = []
        for d in self.docs:
            pl = RS.plan(d)
            docs.append({**d, "plan": pl, "external": d["doc_id"] in self.external})
        return {"page": self.page, "title": self.title, "annotator": self.annotator, "source": self.source,
                "docs": docs, "state": {d["doc_id"]: self.st(d["doc_id"]) for d in self.docs},
                "progress": self.progress(), "report": self.report, "rescue": self.rescue_note,
                "records_file": str(self.records_file)}

    # ------------------------------------------------------------ writes
    def _persist(self, doc_id: str, why: str) -> None:
        _write_atomic(self.state_file, json.dumps(self.state, ensure_ascii=False, indent=0))
        _append(self.journal, {"t": time.strftime("%Y-%m-%dT%H:%M:%S"), "doc_id": doc_id, "why": why,
                               "state": self.state.get(doc_id)})

    def _write_record(self, rec: dict) -> None:
        old = _read_jsonl(self.records_file)
        new, displaced = RS.upsert_record(old, rec)
        if displaced is not None:
            _append(self.history_file, {"t": time.strftime("%Y-%m-%dT%H:%M:%S"), "displaced_by": self.page, "record": displaced})
        _write_atomic(self.records_file, "".join(json.dumps(r, ensure_ascii=False) + "\n" for r in new))

    def save(self, doc_id: str, incoming: dict) -> dict:
        with self.lock:
            d = self.by_id.get(doc_id)
            if d is None:
                return {"ok": False, "problems": [f"{doc_id} is not on this page"]}
            if doc_id in self.external:
                return {"ok": False, "problems": ["a complete record made outside this page exists; it is never overwritten here"]}
            st = {**RS.empty_state(), **{k: v for k, v in (incoming or {}).items() if k in STATE_KEYS}}
            was = self.st(doc_id)["status"]
            probs: List[str] = []
            if st["status"] == "complete":
                probs = RS.problems(d, st)
                if not probs:
                    rec = RS.to_record(d, self.items[doc_id], self.annotator, st, self.source)
                    probs = CC.validate_record(rec, self.items[doc_id], self.store)
                if probs:
                    st["status"] = "in_progress"
            self.state[doc_id] = st
            self._persist(doc_id, "complete" if st["status"] == "complete" else "edit")
            if st["status"] == "complete" or was == "complete":
                # reopened: the record stays, marked in_progress (ignored for scoring); old version -> history
                self._write_record(RS.to_record(d, self.items[doc_id], self.annotator, st, self.source))
            prog = self.progress()
            if prog["done"] == prog["total"] and self.on_all_complete and self.report["status"] in ("not started", "failed"):
                self.report = {"status": "running"}
                threading.Thread(target=self._finish, daemon=True).start()
            return {"ok": not probs, "status": st["status"], "problems": probs, "progress": prog}

    def _finish(self) -> None:
        try:
            self.report = {"status": "done", "path": self.on_all_complete()}
        except BaseException as e:          # noqa: BLE001 - shown on the page, never swallowed silently
            self.report = {"status": "failed", "error": f"{type(e).__name__}: {e}"}

    def rescue(self, items: Dict[str, object]) -> str:
        """Progress from earlier browser-only pages (localStorage dump {key: json})."""
        with self.lock:
            stamp = time.strftime("%Y%m%d-%H%M%S")
            if not items:
                return ""
            _write_atomic(self.work / "review" / "rescued" / f"localstorage-{stamp}.json",
                          json.dumps(items, ensure_ascii=False, indent=1))
            conv: Dict[str, dict] = {}
            for k, v in items.items():
                if not k.endswith(":" + self.annotator):
                    continue
                val = json.loads(v) if isinstance(v, str) else v
                for doc_id, st in RS.from_legacy(k, val, self.proposals).items():
                    if doc_id in self.by_id and doc_id not in self.external:
                        conv[doc_id] = st
            for doc_id, st in conv.items():            # old "complete" must pass today's checks too
                if st["status"] == "complete" and RS.problems(self.by_id[doc_id], st):
                    st["status"] = "in_progress"
            self.state, adopted, conflicts = RS.merge_rescued(self.state, conv)
            for doc_id in adopted:
                self._persist(doc_id, "recovered from earlier page")
                if self.state[doc_id]["status"] == "complete":
                    self._write_record(RS.to_record(self.by_id[doc_id], self.items[doc_id], self.annotator,
                                                    self.state[doc_id], self.source))
            self.rescue_note = (f"Recovered earlier work for {len(adopted)} CV(s)." if adopted else "") + \
                (f" {len(conflicts)} CV(s) already had decisions here; the older browser copy was kept aside, unused." if conflicts else "")
            return self.rescue_note.strip()


def make_handler(session: ReviewSession, page_html: str, esco_js: Path):
    class H(BaseHTTPRequestHandler):
        def log_message(self, *a):          # quiet console
            pass

        def _send(self, code: int, body: bytes, ctype: str, extra: Optional[dict] = None):
            self.send_response(code)
            self.send_header("Content-Type", ctype)
            self.send_header("Content-Length", str(len(body)))
            self.send_header("Cache-Control", "no-store")
            for k, v in (extra or {}).items():
                self.send_header(k, v)
            self.end_headers()
            self.wfile.write(body)

        def do_GET(self):
            path = urllib.parse.urlparse(self.path).path
            if path in ("/", "/index.html"):
                self._send(200, page_html.encode("utf-8"), "text/html; charset=utf-8")
            elif path == "/esco_index.js":
                self._send(200, esco_js.read_bytes(), "application/javascript; charset=utf-8",
                           {"Cache-Control": "max-age=86400"})
            elif path == "/api/data":
                self._send(200, json.dumps(session.data(), ensure_ascii=False).encode("utf-8"), "application/json")
            else:
                self._send(404, b"not found", "text/plain")

        def do_POST(self):
            path = urllib.parse.urlparse(self.path).path
            raw = self.rfile.read(int(self.headers.get("Content-Length") or 0))
            if path == "/api/save":
                body = json.loads(raw or b"{}")
                res = session.save(body.get("doc_id"), body.get("state"))
                self._send(200, json.dumps(res).encode("utf-8"), "application/json")
            elif path == "/rescue":                 # form post from the local opener page
                form = urllib.parse.parse_qs(raw.decode("utf-8"))
                try:
                    items = json.loads((form.get("data") or ["{}"])[0])
                except json.JSONDecodeError:
                    items = {}
                session.rescue({k: v for k, v in items.items() if str(k).startswith("qoyn-cc-review")})
                self._send(303, b"", "text/plain", {"Location": "/"})
            else:
                self._send(404, b"not found", "text/plain")
    return H


def opener_html(url: str) -> str:
    """A local file page: hands any progress earlier static pages kept in this browser's file://
    storage to the server (a plain form post), then the server redirects to the review page."""
    return f"""<!doctype html><meta charset="utf-8"><title>Opening review…</title>
<body style="font:15px system-ui;padding:2em">Opening the review page… If nothing happens, open <a href="{url}">{url}</a>.
<form id="f" method="post" action="{url}rescue"><input type="hidden" name="data" id="d"></form>
<script>
var o = {{}};
try {{ for (var i = 0; i < localStorage.length; i++) {{ var k = localStorage.key(i);
  if (k.indexOf("qoyn-cc-review") === 0) o[k] = localStorage.getItem(k); }} }} catch (e) {{}}
document.getElementById("d").value = JSON.stringify(o); document.getElementById("f").submit();
</script></body>"""


def serve(session: ReviewSession, page_html: str, esco_js: Path, port: int = 8765) -> ThreadingHTTPServer:
    return ThreadingHTTPServer(("127.0.0.1", port), make_handler(session, page_html, esco_js))
