"""Company Portal and Student Portal use cases (company project -> plan -> assignment -> evaluation).

Security model: every company query is filtered by the caller's organisation (another
organisation's project is reported as 404, not 403, so ids do not leak); every student query is
filtered by the caller's own user id; students only see tasks of APPROVED projects.
AI integration: the 11 agents, plan compiler, matching and evaluation come from qoyn_projects;
skills are normalised and evidenced by the Career Engine through EngineService. Without an LLM the
analysis is refused (503) instead of producing anything invented.
"""
from __future__ import annotations

import base64
import binascii
import datetime as dt
import hashlib
import json
import logging
import re
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from typing import Callable, Dict, List, Optional

from qoyn_projects import agents as A
from qoyn_projects import blueprint as B
from qoyn_projects import clarify as C
from qoyn_projects import eligibility as EL
from qoyn_projects import evaluation as E
from qoyn_projects import matching as M
from qoyn_projects import orchestrator as O
from qoyn_projects.llm import LLMClient, LLMUnavailable, client_from_env
from qoyn_shared import projects as P

from .auth import Principal
from .db import Database, default_data_dir
from .service import EngineService, EngineUnavailable

log = logging.getLogger("qoyn.workflow")
EDITABLE_BRIEF = {"draft", "needs_clarification", "plan_ready", "analysis_failed", "analysis_paused"}
TEXT_EXT = {".txt", ".md", ".py", ".js", ".ts", ".tsx", ".jsx", ".java", ".kt", ".go", ".rs", ".c", ".cpp", ".h", ".cs",
            ".php", ".rb", ".sql", ".json", ".yaml", ".yml", ".csv", ".html", ".css", ".ipynb", ".sh", ".toml", ".xml"}


class WorkflowError(Exception):
    def __init__(self, status: int, code: str, detail=""):
        super().__init__(code)
        self.status, self.code, self.detail = status, code, detail


def _now() -> str:
    return dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def _j(v) -> str:
    return json.dumps(v, ensure_ascii=False)


# A profile skill is stored as CLAIMED only when the profile states it (explicit: span or label match)
# or the Career Engine's confidence reaches its own demonstration threshold (esco_engine.SHOW = 0.5).
# Weaker semantic guesses ("no time because of exams" -> "administer exams") are not claims.
CLAIM_MIN_CONFIDENCE = 0.5


def claim_supported(skill: dict) -> bool:
    if skill.get("explicit") or skill.get("status") == "explicit":
        return True
    return float(skill.get("confidence") or 0) >= CLAIM_MIN_CONFIDENCE


class ThreadRunner:
    """Runs analyses in the background (one at a time per worker)."""

    def __init__(self, workers: int = 2):
        self._pool = ThreadPoolExecutor(max_workers=workers, thread_name_prefix="qoyn-analysis")

    def submit(self, fn: Callable[[], None]) -> None:
        self._pool.submit(fn)


class Workflow:
    def __init__(self, db: Database, engine: EngineService, *, llm_factory: Callable[[], LLMClient] = client_from_env,
                 runner=None, upload_dir: Optional[str] = None, orchestrator_kw: Optional[dict] = None):
        self.db, self.engine_svc, self.llm_factory = db, engine, llm_factory
        self.runner = runner or ThreadRunner()
        self.upload_dir = Path(upload_dir or (default_data_dir() / "uploads"))
        self.orchestrator_kw = orchestrator_kw or {}
        self._recover_interrupted_runs()

    # ================================================================ helpers
    def _audit(self, c, p: Optional[Principal], action: str, entity: str, eid, detail=None) -> None:
        c.execute("INSERT INTO audit_log(user_id, action, entity, entity_id, detail_json) VALUES (?, ?, ?, ?, ?)",
                  (p.user_id if p else None, action, entity, eid, _j(detail or {})))

    def _engine(self):
        try:
            return self.engine_svc.engine()
        except EngineUnavailable:
            return None

    def _normalize_skills(self, names) -> Dict[str, tuple]:
        """Skill names -> (ESCO URI, label) via the Career Engine's declared-skill linking."""
        eng, out = self._engine(), {}
        if eng is None:
            return out
        for n in names:
            key = " ".join(n.lower().split())
            try:   # the name as a declared skill (taxonomy crosswalk) AND as text (ESCO label matching)
                sk = eng.profile_skills(n, [n]).get("skills", [])
            except Exception:          # noqa: BLE001 - one bad name must not fail the plan
                log.exception("skill normalisation failed for %r", n)
                continue
            exact = [s for s in sk if s.get("explicit") and any(
                e.get("kind") == "declared" or (e.get("kind") == "label_match" and " ".join(e.get("quote", "").lower().split()) == key)
                for e in s.get("evidence", []))]
            if exact:
                best = max(exact, key=lambda s: s.get("confidence", 0))
                out[n] = (best["esco_uri"], best["label"])
        return out

    def _recover_interrupted_runs(self) -> None:
        stale = self.db.q("SELECT id, project_id FROM analysis_runs WHERE status = 'running'")
        if stale:
            with self.db.tx() as c:
                for r in stale:
                    c.execute("UPDATE analysis_runs SET status = 'failed', error = 'INTERRUPTED: server restarted', "
                              "finished_at = ? WHERE id = ?", (_now(), r["id"]))
                    c.execute("UPDATE projects SET status = 'analysis_failed' WHERE id = ?", (r["project_id"],))

    # ================================================================ company: projects
    def _project(self, p: Principal, pid: int) -> dict:
        row = self.db.one("SELECT * FROM projects WHERE id = ? AND organization_id = ?", (pid, p.organization_id))
        if not row:
            raise WorkflowError(404, "PROJECT_NOT_FOUND")
        row["brief"] = json.loads(row.pop("brief_json"))
        return row

    def _questions(self, proj: dict, run_id: Optional[int]) -> List[dict]:
        brief = A.ProjectBrief(**proj["brief"])
        qs = C.brief_questions(brief)
        if run_id and proj["status"] in ("plan_ready", "approved", "needs_clarification"):
            answered = {" ".join(x["question"].lower().split()) for x in brief.clarifications if x.get("answer")}
            qs += [q for q in C.agent_questions(self._envelopes(run_id)) if " ".join(q["question"].lower().split()) not in answered]
        return qs

    def _envelopes(self, run_id: int) -> Dict[str, A.AgentEnvelope]:
        return {r["agent_id"]: A.AgentEnvelope(**json.loads(r["envelope_json"]))
                for r in self.db.q("SELECT agent_id, envelope_json FROM agent_runs WHERE run_id = ? AND status = 'completed' "
                                   "AND envelope_json IS NOT NULL", (run_id,))}

    def _latest_run(self, pid: int) -> Optional[dict]:
        return self.db.one("SELECT * FROM analysis_runs WHERE project_id = ? ORDER BY id DESC LIMIT 1", (pid,))

    def _run_out(self, run: dict) -> P.AnalysisRun:
        rows = {r["agent_id"]: r for r in self.db.q("SELECT * FROM agent_runs WHERE run_id = ?", (run["id"],))}
        metrics = O.agent_metrics(json.loads(run["trace_json"] or "[]"))
        agents = []
        for aid in A.AGENT_ORDER:
            r = rows.get(aid) or {"status": "pending", "attempts": 0, "error": "", "failure_kind": None, "envelope_json": None}
            env = json.loads(r["envelope_json"]) if r.get("envelope_json") else {}
            agents.append(P.AgentStatus(agent_id=aid, title=A.BY_ID[aid].title, status=r["status"], attempts=r["attempts"],
                                        confidence=env.get("confidence"), unknowns=env.get("unknowns", []),
                                        conflicts=env.get("conflicts", []), error=r["error"] or "", failure_kind=r["failure_kind"],
                                        metrics=metrics.get(aid)))
        return P.AnalysisRun(id=run["id"], status=run["status"], llm=run["llm"], started_at=run["started_at"],
                             finished_at=run["finished_at"], error=run["error"], agents=agents,
                             trace_events=len(json.loads(run["trace_json"] or "[]")))

    def _project_out(self, proj: dict) -> P.ProjectOut:
        run = self._latest_run(proj["id"])
        plan = self.db.one("SELECT version FROM plans WHERE project_id = ? AND status != 'superseded' ORDER BY version DESC LIMIT 1",
                           (proj["id"],))
        last_ok = self.db.one("SELECT id FROM analysis_runs WHERE project_id = ? AND status = 'completed' ORDER BY id DESC LIMIT 1",
                              (proj["id"],))
        return P.ProjectOut(id=proj["id"], title=proj["title"], status=proj["status"], brief=proj["brief"],
                            questions=[P.Question(**q) for q in self._questions(proj, last_ok["id"] if last_ok else None)],
                            latest_run=self._run_out(run) if run else None, plan_version=plan["version"] if plan else None,
                            progress=self._progress(proj["id"]) if proj["status"] in ("approved", "completed") else None,
                            created_at=proj["created_at"], updated_at=proj["updated_at"])

    def create_project(self, p: Principal, b: P.ProjectBriefIn) -> P.ProjectOut:
        brief = A.ProjectBrief(**b.model_dump()).model_dump()
        with self.db.tx() as c:
            pid = c.execute("INSERT INTO projects(organization_id, created_by, title, brief_json) VALUES (?, ?, ?, ?)",
                            (p.organization_id, p.user_id, b.title, _j(brief))).lastrowid
            self._audit(c, p, "project.create", "project", pid)
        return self._project_out(self._project(p, pid))

    def list_projects(self, p: Principal) -> List[P.ProjectOut]:
        rows = self.db.q("SELECT id FROM projects WHERE organization_id = ? ORDER BY id DESC", (p.organization_id,))
        return [self._project_out(self._project(p, r["id"])) for r in rows]

    def get_project(self, p: Principal, pid: int) -> P.ProjectOut:
        return self._project_out(self._project(p, pid))

    def update_brief(self, p: Principal, pid: int, b: P.ProjectBriefIn) -> P.ProjectOut:
        proj = self._project(p, pid)
        if proj["status"] not in EDITABLE_BRIEF:
            raise WorkflowError(409, "BRIEF_LOCKED", f"status {proj['status']}")
        brief = A.ProjectBrief(**b.model_dump(), clarifications=proj["brief"].get("clarifications", [])).model_dump()
        with self.db.tx() as c:
            c.execute("UPDATE projects SET title = ?, brief_json = ?, status = CASE WHEN status = 'needs_clarification' "
                      "THEN 'draft' ELSE status END, updated_at = ? WHERE id = ?", (b.title, _j(brief), _now(), pid))
            self._audit(c, p, "project.brief_update", "project", pid)
        return self.get_project(p, pid)

    def add_clarifications(self, p: Principal, pid: int, inp: P.ClarificationsIn) -> P.ProjectOut:
        proj = self._project(p, pid)
        if proj["status"] not in EDITABLE_BRIEF:
            raise WorkflowError(409, "BRIEF_LOCKED", f"status {proj['status']}")
        brief = proj["brief"]
        known = {" ".join(x["question"].lower().split()): i for i, x in enumerate(brief.get("clarifications", []))}
        for a in inp.answers:
            k = " ".join(a.question.lower().split())
            item = {"question": a.question, "answer": a.answer}
            if k in known:
                brief["clarifications"][known[k]] = item
            else:
                brief.setdefault("clarifications", []).append(item)
        with self.db.tx() as c:
            c.execute("UPDATE projects SET brief_json = ?, status = CASE WHEN status = 'needs_clarification' THEN 'draft' "
                      "ELSE status END, updated_at = ? WHERE id = ?", (_j(brief), _now(), pid))
            self._audit(c, p, "project.clarify", "project", pid, {"answers": len(inp.answers)})
        return self.get_project(p, pid)

    # ================================================================ company: analysis (11 agents)
    def start_analysis(self, p: Principal, pid: int) -> P.AnalysisRun:
        proj = self._project(p, pid)
        if proj["status"] not in EDITABLE_BRIEF:
            raise WorkflowError(409, "ANALYSIS_NOT_ALLOWED", f"status {proj['status']}")
        brief = A.ProjectBrief(**proj["brief"])
        blocking = [q for q in C.brief_questions(brief) if q["blocking"]]
        if blocking:
            with self.db.tx() as c:
                c.execute("UPDATE projects SET status = 'needs_clarification', updated_at = ? WHERE id = ?", (_now(), pid))
            raise WorkflowError(409, "CLARIFICATION_REQUIRED", blocking)
        try:
            llm = self.llm_factory()
        except LLMUnavailable as e:
            raise WorkflowError(503, "LLM_UNAVAILABLE", str(e)) from e
        bhash = hashlib.sha256(_j(proj["brief"]).encode("utf-8")).hexdigest()
        prev = self._latest_run(pid)
        resume = prev["id"] if prev and prev["status"] in ("failed", "paused_due_to_quota") and prev["brief_sha256"] == bhash else None
        try:
            with self.db.tx() as c:
                rid = c.execute("INSERT INTO analysis_runs(project_id, status, llm, brief_sha256) VALUES (?, 'running', ?, ?)",
                                (pid, getattr(llm, "name", "llm"), bhash)).lastrowid
                c.executemany("INSERT INTO agent_runs(run_id, agent_id, status) VALUES (?, ?, 'pending')",
                              [(rid, a) for a in A.AGENT_ORDER])
                c.execute("UPDATE projects SET status = 'analyzing', updated_at = ? WHERE id = ?", (_now(), pid))
                self._audit(c, p, "analysis.start", "project", pid, {"run_id": rid, "resumed_from": resume})
        except Exception as e:     # unique index: one running analysis per project
            if "UNIQUE" in str(e):
                raise WorkflowError(409, "ANALYSIS_ALREADY_RUNNING") from e
            raise
        completed = self._envelopes(resume) if resume else {}
        if completed:
            with self.db.tx() as c:
                for aid, env in completed.items():
                    c.execute("UPDATE agent_runs SET status = 'completed', envelope_json = ? WHERE run_id = ? AND agent_id = ?",
                              (env.model_dump_json(), rid, aid))
        started = self._run_out(self.db.one("SELECT * FROM analysis_runs WHERE id = ?", (rid,)))
        self.runner.submit(lambda: self._execute(rid, pid, brief, completed, llm))
        return started

    def _execute(self, rid: int, pid: int, brief: A.ProjectBrief, completed, llm: LLMClient) -> None:
        def save(st: O.AgentState):
            with self.db.tx() as c:
                c.execute("UPDATE agent_runs SET status = ?, attempts = ?, envelope_json = ?, error = ?, failure_kind = ?, "
                          "updated_at = ? WHERE run_id = ? AND agent_id = ?",
                          (st.status, st.attempts, st.envelope.model_dump_json() if st.envelope else None, st.error[:500],
                           st.failure_kind, _now(), rid, st.agent_id))
        try:
            live_trace: list = []

            def stream(ev: dict) -> None:              # persist the trace as it grows (kept if the process dies)
                live_trace.append(ev)
                if ev.get("event") in ("call", "repair", O.COMPLETED, O.FAILED):
                    with self.db.tx() as c:
                        c.execute("UPDATE analysis_runs SET trace_json = ? WHERE id = ?", (_j(live_trace), rid))

            res = O.Orchestrator(llm, on_update=save, on_trace=stream, **self.orchestrator_kw).run(brief, completed=completed)
            for st in res.agents.values():
                if st.status == O.BLOCKED:
                    save(st)
            plan = (B.compile_plan(res.envelopes, self._normalize_skills, brief.preferred_technologies,
                                   ctx=self._blueprint_ctx(pid, brief)) if res.status == O.RUN_COMPLETED else None)
            proj_status = {O.RUN_COMPLETED: "plan_ready", O.RUN_PAUSED: "analysis_paused"}.get(res.status, "analysis_failed")
            err = "; ".join(f"{k}: {s.error}" for k, s in res.agents.items() if s.status == O.FAILED)[:1000]
            with self.db.tx() as c:
                c.execute("UPDATE analysis_runs SET status = ?, error = ?, trace_json = ?, finished_at = ? WHERE id = ?",
                          (res.status, err, _j(res.trace), _now(), rid))
                if plan is not None:
                    ver = (c.execute("SELECT MAX(version) FROM plans WHERE project_id = ?", (pid,)).fetchone()[0] or 0) + 1
                    c.execute("UPDATE plans SET status = 'superseded' WHERE project_id = ? AND status = 'draft'", (pid,))
                    c.execute("INSERT INTO plans(project_id, run_id, version, plan_json) VALUES (?, ?, ?, ?)",
                              (pid, rid, ver, plan.model_dump_json()))
                c.execute("UPDATE projects SET status = ?, updated_at = ? WHERE id = ?", (proj_status, _now(), pid))
                self._audit(c, None, "analysis.finish", "project", pid, {"run_id": rid, "status": res.status})
        except Exception as e:     # noqa: BLE001 - a crash must leave a visible, failed run
            log.exception("analysis %s crashed", rid)
            with self.db.tx() as c:
                c.execute("UPDATE analysis_runs SET status = 'failed', error = ?, finished_at = ? WHERE id = ?",
                          (f"INTERNAL_ERROR: {type(e).__name__}: {e}"[:1000], _now(), rid))
                c.execute("UPDATE projects SET status = 'analysis_failed', updated_at = ? WHERE id = ?", (_now(), pid))

    def analysis_status(self, p: Principal, pid: int) -> P.AnalysisRun:
        self._project(p, pid)
        run = self._latest_run(pid)
        if not run:
            raise WorkflowError(404, "NO_ANALYSIS")
        return self._run_out(run)

    def analysis_trace(self, p: Principal, pid: int) -> list:
        self._project(p, pid)
        run = self._latest_run(pid)
        if not run:
            raise WorkflowError(404, "NO_ANALYSIS")
        return json.loads(run["trace_json"] or "[]")

    # ================================================================ company: plan
    def _blueprint_ctx(self, pid: int, brief: A.ProjectBrief) -> dict:
        """What the original compiler read from MySQL: brief, source file names, title, company name."""
        r = self.db.one("SELECT p.title, o.name FROM projects p JOIN organizations o ON o.id = p.organization_id WHERE p.id = ?", (pid,))
        return {"brief": brief.model_dump(), "source_files": [], "title": r["title"] if r else "",
                "company_name": r["name"] if r else ""}

    def blueprint(self, p: Principal, pid: int) -> dict:
        self._project(p, pid)
        row = self._plan_row(pid)
        plan = B.ProjectPlan(**json.loads(row["plan_json"]))
        if not plan.blueprint:
            raise WorkflowError(404, "NO_BLUEPRINT", "this plan was compiled before the Blueprint port; re-run the analysis")
        return {"plan_version": row["version"], "plan_status": row["status"], "generated_at": row["created_at"],
                **B.full_blueprint(plan)}

    def blueprint_markdown(self, p: Principal, pid: int) -> str:
        bp = self.blueprint(p, pid)
        return B.LC.render_markdown(bp, bp["generated_at"])

    def _plan_row(self, pid: int) -> dict:
        row = self.db.one("SELECT * FROM plans WHERE project_id = ? AND status != 'superseded' ORDER BY version DESC LIMIT 1", (pid,))
        if not row:
            raise WorkflowError(404, "NO_PLAN")
        return row

    def get_plan(self, p: Principal, pid: int) -> P.ProjectPlan:
        self._project(p, pid)
        row = self._plan_row(pid)
        return P.ProjectPlan(version=row["version"], status=row["status"], **json.loads(row["plan_json"]))

    def edit_task(self, p: Principal, pid: int, code: str, edit: P.TaskEditIn) -> P.ProjectPlan:
        self._project(p, pid)
        row = self._plan_row(pid)
        if row["status"] != "draft":
            raise WorkflowError(409, "PLAN_NOT_EDITABLE", "approved plans are frozen")
        plan = B.ProjectPlan(**json.loads(row["plan_json"]))
        task = next((t for t in plan.tasks if t.task_code == code), None)
        if task is None:
            raise WorkflowError(404, "TASK_NOT_FOUND")
        ch = edit.model_dump(exclude_none=True)
        if "required_skills" in ch:
            mapped = self._normalize_skills([s["name"] for s in ch["required_skills"]])
            ch["required_skills"] = [B.RequiredSkill(**s, esco_uri=mapped.get(s["name"], (None, None))[0],
                                                     esco_label=mapped.get(s["name"], (None, None))[1]) for s in ch["required_skills"]]
        if "role_key" in ch:
            ch["role_name"] = B.ROLE_NAMES[ch["role_key"]]
        due = ch.pop("due_date", None)
        for k, v in ch.items():
            setattr(task, k, v)
        task.rubric = B.build_rubric(task)
        plan.total_workload_hours = sum(t.workload_hours for t in plan.tasks)
        proj = self._project(p, pid)
        plan.skills = B.project_skills(plan.tasks, proj["brief"].get("preferred_technologies") or "")
        B.refresh_blueprint(plan)                                  # sections R/S/T/X follow the edit
        data = json.loads(plan.model_dump_json())
        if due:
            next(t for t in data["tasks"] if t["task_code"] == code)["due_date"] = due
        for t in json.loads(row["plan_json"])["tasks"]:            # keep earlier due-date edits
            if t.get("due_date") and t["task_code"] != code:
                next(x for x in data["tasks"] if x["task_code"] == t["task_code"])["due_date"] = t["due_date"]
        with self.db.tx() as c:
            c.execute("UPDATE plans SET plan_json = ? WHERE id = ?", (_j(data), row["id"]))
            self._audit(c, p, "plan.task_edit", "plan", row["id"], {"task_code": code, "fields": sorted(edit.model_dump(exclude_none=True))})
        return self.get_plan(p, pid)

    def approve_plan(self, p: Principal, pid: int) -> P.ProjectOut:
        proj = self._project(p, pid)
        row = self._plan_row(pid)
        if row["status"] != "draft" or proj["status"] != "plan_ready":
            raise WorkflowError(409, "PLAN_NOT_APPROVABLE", f"plan {row['status']}, project {proj['status']}")
        data = json.loads(row["plan_json"])
        if not data["tasks"]:
            raise WorkflowError(422, "PLAN_HAS_NO_TASKS")
        deadline = proj["brief"].get("deadline", "")
        default_due = deadline if re.fullmatch(r"\d{4}-\d{2}-\d{2}", deadline or "") else None
        with self.db.tx() as c:
            c.execute("UPDATE plans SET status = 'approved', approved_at = ?, approved_by = ? WHERE id = ?", (_now(), p.user_id, row["id"]))
            reqs = {r["key"]: {k: r.get(k) for k in ("key", "type", "title", "description", "priority", "acceptance_criteria")}
                    for r in data.get("requirements", []) if isinstance(r, dict) and r.get("key")}
            for t in data["tasks"]:
                spec = {k: t.get(k) for k in ("description", "difficulty", "priority", "dependencies", "deliverables",
                                              "acceptance_criteria", "required_skills", "rubric", "milestone_key", "requirement_ids",
                                              "prerequisites", "affected_artifacts")}
                spec["requirements"] = [reqs[k] for k in t.get("requirement_ids") or [] if k in reqs]
                c.execute("INSERT INTO tasks(project_id, plan_id, task_code, title, role_key, workload_hours, due_date, sequence, spec_json) "
                          "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", (pid, row["id"], t["task_code"], t["title"], t["role_key"],
                                                                 t["workload_hours"], t.get("due_date") or default_due, t["sequence"], _j(spec)))
            c.execute("UPDATE projects SET status = 'approved', updated_at = ? WHERE id = ?", (_now(), pid))
            self._audit(c, p, "plan.approve", "plan", row["id"], {"tasks": len(data["tasks"])})
        return self.get_project(p, pid)

    # ================================================================ tasks, matching, assignment
    def _task_out(self, t: dict) -> P.Task:
        spec = json.loads(t["spec_json"])
        a = self.db.one("SELECT a.student_id, u.display_name FROM assignments a JOIN users u ON u.id = a.student_id "
                        "WHERE a.task_id = ? AND a.status IN ('active', 'completed') ORDER BY a.id DESC LIMIT 1", (t["id"],))
        title = t.get("project_title") or self.db.one("SELECT title FROM projects WHERE id = ?", (t["project_id"],))["title"]
        return P.Task(id=t["id"], project_id=t["project_id"], project_title=title, task_code=t["task_code"], title=t["title"],
                      description=spec.get("description") or "", role_key=t["role_key"], status=t["status"],
                      workload_hours=t["workload_hours"], due_date=t["due_date"], difficulty=spec.get("difficulty") or "intermediate",
                      priority=spec.get("priority") or "medium", dependencies=spec.get("dependencies") or [],
                      deliverables=spec.get("deliverables") or [], acceptance_criteria=spec.get("acceptance_criteria") or [],
                      required_skills=spec.get("required_skills") or [], rubric=spec.get("rubric") or [],
                      milestone_key=spec.get("milestone_key") or "", prerequisites=spec.get("prerequisites") or [],
                      requirements=spec.get("requirements") or [],
                      assigned_student_id=a["student_id"] if a else None,
                      assigned_student_name=a["display_name"] if a else "")

    @staticmethod
    def _need(t: dict) -> M.TaskNeed:
        spec = json.loads(t["spec_json"])
        weeks = 4.0
        if t.get("due_date"):
            try:
                days = (dt.date.fromisoformat(t["due_date"]) - dt.date.today()).days
                weeks = max(1.0, days / 7)
            except ValueError:
                pass
        skills = [{"key": M.skill_key(s["name"], s.get("esco_uri")), "label": s.get("esco_label") or s["name"],
                   "name": s["name"], "weight": s.get("weight", 1.0)} for s in spec.get("required_skills") or []]
        return M.TaskNeed(t["id"], t["task_code"], t["role_key"], skills, t["workload_hours"], weeks)

    def _student_profile(self, uid: int) -> M.StudentProfile:
        u = self.db.one("SELECT u.id, u.display_name, sp.* FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = ?", (uid,))
        skills = [M.StudentSkill(r["skill_key"], r["label"], r["status"] == "verified")
                  for r in self.db.q("SELECT skill_key, label, status FROM student_skills WHERE user_id = ?", (uid,))]
        committed = self.db.one("SELECT COALESCE(SUM(weekly_hours), 0) AS h FROM assignments WHERE student_id = ? AND status = 'active'", (uid,))["h"]
        ev = self.db.q("SELECT status, evaluation_json FROM submissions WHERE student_id = ? AND status IN ('accepted', 'revision_requested')", (uid,))
        acc = [json.loads(r["evaluation_json"]).get("score") for r in ev if r["status"] == "accepted"]
        scores = [s / 100 for s in acc if s is not None]
        return M.StudentProfile(uid, u["display_name"], u["path_role_key"], u["declared_role_key"], skills, u["weekly_hours"],
                                committed, readiness=sum(scores) / len(scores) if scores else None,
                                acceptance_rate=(len(acc) / len(ev)) if ev else None)

    def _org_task(self, p: Principal, task_id: int) -> dict:
        t = self.db.one("SELECT t.*, p.title AS project_title FROM tasks t JOIN projects p ON p.id = t.project_id "
                        "WHERE t.id = ? AND p.organization_id = ?", (task_id, p.organization_id))
        if not t:
            raise WorkflowError(404, "TASK_NOT_FOUND")
        return t

    def project_tasks(self, p: Principal, pid: int) -> List[P.Task]:
        self._project(p, pid)
        return [self._task_out(t) for t in self.db.q("SELECT * FROM tasks WHERE project_id = ? ORDER BY sequence", (pid,))]

    def recommendations(self, p: Principal, pid: int) -> List[P.TaskRecommendation]:
        proj = self._project(p, pid)
        if proj["status"] not in ("approved", "completed"):
            raise WorkflowError(409, "PLAN_NOT_APPROVED")
        tasks = self.db.q("SELECT * FROM tasks WHERE project_id = ? ORDER BY sequence", (pid,))
        students = [self._student_profile(r["user_id"]) for r in self.db.q("SELECT user_id FROM student_profiles")]
        open_tasks = [t for t in tasks if t["status"] == "open"]
        rec = {r["task_id"]: r for r in M.recommend_assignments(students, [self._need(t) for t in open_tasks])}
        out = []
        for t in tasks:
            interested = {r["student_id"] for r in self.db.q("SELECT student_id FROM task_interests WHERE task_id = ?", (t["id"],))}
            r = rec.get(t["id"]) or {"top_candidates": [], "recommended_student_id": None,
                                     "reason": f"task is {t['status']}"}
            cands = [P.Candidate(**c, interested=c["student_id"] in interested) for c in r["top_candidates"]]
            out.append(P.TaskRecommendation(task_id=t["id"], task_code=t["task_code"], role_key=t["role_key"], status=t["status"],
                                            top_candidates=cands, recommended_student_id=r["recommended_student_id"], reason=r["reason"]))
        return out

    def assign(self, p: Principal, task_id: int, student_id: int) -> P.Task:
        t = self._org_task(p, task_id)
        if t["status"] != "open":
            raise WorkflowError(409, "TASK_NOT_OPEN", t["status"])
        if not self.db.one("SELECT 1 FROM users WHERE id = ? AND role = 'student'", (student_id,)):
            raise WorkflowError(404, "STUDENT_NOT_FOUND")
        s, need = self._student_profile(student_id), self._need(t)
        fit = M.task_fit(s, need)
        blocked = M.ineligibility(s, need, fit)      # recorded skill evidence first, then capacity; a role never qualifies
        if blocked:
            raise WorkflowError(422, *blocked)
        match = M.score(s, need, fit)
        with self.db.tx() as c:
            c.execute("INSERT INTO assignments(task_id, student_id, weekly_hours, match_json, assigned_by) VALUES (?, ?, ?, ?, ?)",
                      (task_id, student_id, M.weekly_load(need), _j(match), p.user_id))
            c.execute("UPDATE tasks SET status = 'assigned' WHERE id = ?", (task_id,))
            self._audit(c, p, "task.assign", "task", task_id, {"student_id": student_id, "score": match["score"]})
        return self._task_out(self._org_task(p, task_id))

    def auto_assign(self, p: Principal, pid: int) -> List[P.AutoAssignment]:
        """Assign every open task to its recommended student (role gate + capacity, greedy in plan order).
        Each assignment goes through ``assign`` so the same checks apply as for a manual assignment."""
        out = []
        for r in self.recommendations(p, pid):
            if r.status != "open":
                continue
            if r.recommended_student_id is None:
                out.append(P.AutoAssignment(task_id=r.task_id, task_code=r.task_code, status="unassigned", reason=r.reason))
                continue
            best = next(c for c in r.top_candidates if c.student_id == r.recommended_student_id)
            try:
                self.assign(p, r.task_id, best.student_id)
                out.append(P.AutoAssignment(task_id=r.task_id, task_code=r.task_code, status="assigned",
                                            student_id=best.student_id, student_name=best.name, score=best.score))
            except WorkflowError as e:
                out.append(P.AutoAssignment(task_id=r.task_id, task_code=r.task_code, status="unassigned", reason=e.code))
        return out

    def _progress(self, pid: int) -> P.Progress:
        rows = self.db.q("SELECT status, workload_hours FROM tasks WHERE project_id = ?", (pid,))
        by: Dict[str, int] = {}
        for r in rows:
            by[r["status"]] = by.get(r["status"], 0) + 1
        total = sum(r["workload_hours"] for r in rows)
        done = sum(r["workload_hours"] for r in rows if r["status"] == "accepted")
        return P.Progress(tasks_total=len(rows), by_status=by, workload_hours_total=total, workload_hours_accepted=done,
                          percent_complete=round(100 * done / total, 1) if total else 0.0)

    def progress(self, p: Principal, pid: int) -> P.Progress:
        self._project(p, pid)
        return self._progress(pid)

    # ================================================================ submissions and review
    def _submission_out(self, s: dict) -> P.Submission:
        files = [P.SubmissionFile(name=f["name"], content_type=f["content_type"], size_bytes=f["size_bytes"],
                                  text_extracted=bool(f["text_extracted"]))
                 for f in self.db.q("SELECT * FROM submission_files WHERE submission_id = ?", (s["id"],))]
        return P.Submission(id=s["id"], task_id=s["task_id"], student_id=s["student_id"], status=s["status"], summary=s["summary"],
                            links=json.loads(s["links_json"]), files=files, evaluation=json.loads(s["evaluation_json"]),
                            company_feedback=s["company_feedback"], created_at=s["created_at"], reviewed_at=s["reviewed_at"])

    def project_submissions(self, p: Principal, pid: int) -> List[P.Submission]:
        self._project(p, pid)
        return [self._submission_out(s) for s in self.db.q(
            "SELECT s.* FROM submissions s JOIN tasks t ON t.id = s.task_id WHERE t.project_id = ? ORDER BY s.id DESC", (pid,))]

    def review(self, p: Principal, sub_id: int, decision: str, feedback: str) -> P.Submission:
        s = self.db.one("SELECT s.* FROM submissions s JOIN tasks t ON t.id = s.task_id JOIN projects pr ON pr.id = t.project_id "
                        "WHERE s.id = ? AND pr.organization_id = ?", (sub_id, p.organization_id))
        if not s:
            raise WorkflowError(404, "SUBMISSION_NOT_FOUND")
        latest = self.db.one("SELECT MAX(id) AS m FROM submissions WHERE task_id = ?", (s["task_id"],))["m"]
        if s["status"] != "evaluated" or s["id"] != latest:
            raise WorkflowError(409, "SUBMISSION_ALREADY_REVIEWED")
        ev = json.loads(s["evaluation_json"])
        with self.db.tx() as c:
            if decision == "accept":
                c.execute("UPDATE submissions SET status = 'accepted', company_feedback = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ?",
                          (feedback, _now(), p.user_id, sub_id))
                c.execute("UPDATE tasks SET status = 'accepted' WHERE id = ?", (s["task_id"],))
                c.execute("UPDATE assignments SET status = 'completed' WHERE task_id = ? AND status = 'active'", (s["task_id"],))
                for k in ev.get("demonstrated_skills", []):
                    if not (k.get("demonstrated") and k.get("quotes")):
                        continue
                    key = M.skill_key(k["name"], k.get("esco_uri"))
                    evidence = [{"quote": q, "source": f"submission:{sub_id}"} for q in k["quotes"]]
                    c.execute("INSERT INTO student_skills(user_id, skill_key, esco_uri, label, status, confidence, evidence_json, "
                              "source_submission_id) VALUES (?, ?, ?, ?, 'verified', ?, ?, ?) ON CONFLICT(user_id, skill_key, status) "
                              "DO UPDATE SET confidence = MAX(confidence, excluded.confidence), evidence_json = excluded.evidence_json, "
                              "source_submission_id = excluded.source_submission_id, updated_at = datetime('now')",
                              (s["student_id"], key, k.get("esco_uri"), k.get("label") or k["name"], k.get("confidence", 0),
                               _j(evidence), sub_id))
                left = c.execute("SELECT COUNT(*) FROM tasks t JOIN tasks me ON me.project_id = t.project_id "
                                 "WHERE me.id = ? AND t.status != 'accepted'", (s["task_id"],)).fetchone()[0]
                if left == 0:
                    c.execute("UPDATE projects SET status = 'completed', updated_at = ? WHERE id = (SELECT project_id FROM tasks WHERE id = ?)",
                              (_now(), s["task_id"]))
            else:
                c.execute("UPDATE submissions SET status = 'revision_requested', company_feedback = ?, reviewed_at = ?, reviewed_by = ? "
                          "WHERE id = ?", (feedback, _now(), p.user_id, sub_id))
                c.execute("UPDATE tasks SET status = 'revision_requested' WHERE id = ?", (s["task_id"],))
            self._audit(c, p, f"submission.{decision}", "submission", sub_id)
        return self._submission_out(self.db.one("SELECT * FROM submissions WHERE id = ?", (sub_id,)))

    # ================================================================ student portal
    def portfolio(self, p: Principal) -> P.Portfolio:
        s = self._student_profile(p.user_id)
        rows = self.db.q("SELECT * FROM student_skills WHERE user_id = ? ORDER BY status DESC, confidence DESC", (p.user_id,))
        skills = [P.PortfolioSkill(label=r["label"], esco_uri=r["esco_uri"], status=r["status"], confidence=r["confidence"],
                                   evidence=json.loads(r["evidence_json"]), source_submission_id=r["source_submission_id"]) for r in rows]
        done = self.db.one("SELECT COUNT(*) AS n FROM assignments WHERE student_id = ? AND status = 'completed'", (p.user_id,))["n"]
        return P.Portfolio(student_id=p.user_id, name=s.name, path_role_key=s.path_role_key, declared_role_key=s.declared_role_key,
                           weekly_hours=s.weekly_hours, committed_hours_per_week=round(s.committed_hours, 2), skills=skills,
                           readiness=s.readiness, acceptance_rate=s.acceptance_rate, completed_tasks=done,
                           engine_available=self.engine_svc.loaded or self._engine() is not None)

    def update_profile(self, p: Principal, inp: P.StudentProfileIn) -> P.Portfolio:
        eng = self._engine()
        found = []
        if eng is not None and (inp.profile_text.strip() or inp.declared_skills):
            found = [s for s in eng.profile_skills(inp.profile_text, inp.declared_skills).get("skills", [])
                     if claim_supported(s)]
        with self.db.tx() as c:
            c.execute("UPDATE student_profiles SET path_role_key = ?, declared_role_key = ?, weekly_hours = ?, profile_text = ?, "
                      "declared_skills_json = ?, updated_at = ? WHERE user_id = ?",
                      (inp.path_role_key or "", inp.declared_role_key or "", inp.weekly_hours, inp.profile_text,
                       _j(inp.declared_skills), _now(), p.user_id))
            c.execute("DELETE FROM student_skills WHERE user_id = ? AND status = 'claimed'", (p.user_id,))
            for s in found:
                ev = [{"quote": e.get("quote", ""), "source": "profile" if e.get("kind") != "declared" else "declared",
                       "method": e.get("kind") or ""} for e in s.get("evidence", [])[:3] if e.get("quote")]
                c.execute("INSERT OR IGNORE INTO student_skills(user_id, skill_key, esco_uri, label, status, confidence, evidence_json) "
                          "VALUES (?, ?, ?, ?, 'claimed', ?, ?)", (p.user_id, s["esco_uri"], s["esco_uri"], s["label"],
                                                                   s.get("confidence", 0), _j(ev)))
            if eng is None:                 # no engine: keep declared names as claimed skills, unmapped
                for n in inp.declared_skills:
                    c.execute("INSERT OR IGNORE INTO student_skills(user_id, skill_key, label, status, evidence_json) "
                              "VALUES (?, ?, ?, 'claimed', ?)", (p.user_id, M.skill_key(n), n, _j([{"quote": n, "source": "declared"}])))
            self._audit(c, p, "student.profile_update", "user", p.user_id, {"claimed_skills": len(found)})
        return self.portfolio(p)

    # ---------------------------------------------------------------- career direction + readiness
    _CAREER_CACHE_MAX = 256

    def _career_inputs(self, uid: int):
        u = self.db.one("SELECT profile_text, declared_skills_json FROM student_profiles WHERE user_id = ?", (uid,))
        verified = [r["label"] for r in self.db.q("SELECT label FROM student_skills WHERE user_id = ? AND status = 'verified' "
                                                  "ORDER BY label", (uid,))]
        declared = sorted(set(json.loads(u["declared_skills_json"] or "[]")) | set(verified))
        return (u["profile_text"] or ""), declared, verified

    def _cached(self, key: tuple, fn):
        cache = self.__dict__.setdefault("_career_cache", {})
        if key not in cache:
            if len(cache) >= self._CAREER_CACHE_MAX:
                cache.pop(next(iter(cache)))
            cache[key] = fn()
        return cache[key]

    def career(self, p: Principal, occupation_uri: Optional[str] = None, top_k: int = 5) -> P.StudentCareer:
        """Deterministic: the same inputs always give the same output, so results are cached by input."""
        text, declared, verified = self._career_inputs(p.user_id)
        if not text.strip() and not declared:
            raise WorkflowError(409, "PROFILE_EMPTY", "add profile text or skills first")
        try:
            rec = self._cached(("rec", text, tuple(declared), top_k),
                               lambda: self.engine_svc.recommend(text, declared, "en", top_k, "bm25"))
            # auto-target only when the engine itself is confident in its top result ("exact");
            # a "family"-level answer is a list to choose from, not a direction to present as fact
            confident = rec.answer is not None and rec.answer.answer_level == "exact"
            target_uri = occupation_uri or (rec.occupations[0].occupation_uri if rec.occupations and confident else None)
            target = self._cached(("ana", text, tuple(declared), target_uri),
                                  lambda: self.engine_svc.analyze(target_uri, text, declared, "en")) if target_uri else None
        except WorkflowError:
            raise
        except Exception as e:                                    # engine missing or unknown occupation
            unknown = type(e).__name__ == "UnknownOccupation"
            raise WorkflowError(404 if unknown else 503, "UNKNOWN_OCCUPATION" if unknown else "ENGINE_UNAVAILABLE", str(e)[:200])
        pf = self.portfolio(p)
        reviewed = self.db.one("SELECT COUNT(*) AS n FROM submissions WHERE student_id = ? AND status IN ('accepted', 'revision_requested')",
                               (p.user_id,))["n"]
        ess = [r for r in (target.requirements if target else []) if r.relation == "essential"]
        dem = sum(1 for r in ess if r.status == "demonstrated")
        ready = P.ReadinessProfile(
            verified_skills=sum(1 for s in pf.skills if s.status == "verified"),
            claimed_skills=sum(1 for s in pf.skills if s.status == "claimed"),
            accepted_tasks=pf.completed_tasks, reviewed_submissions=reviewed, average_accepted_score=pf.readiness,
            acceptance_rate=pf.acceptance_rate, target_occupation=target.occupation.label if target else None,
            target_essential_demonstrated=dem if target else None, target_essential_total=len(ess) if target else None,
            target_coverage=round(dem / len(ess), 4) if ess else None)
        return P.StudentCareer(recommendation=rec, target=target, readiness=ready,
                               inputs={"profile_text_chars": len(text), "declared_skills": declared, "verified_skills": verified})

    # ---------------------------------------------------------------- project fit (shared evidence rules)
    def _project_fit_inputs(self, pid: int):
        row = self.db.one("SELECT plan_json FROM plans WHERE project_id = ? AND status != 'superseded' ORDER BY version DESC LIMIT 1", (pid,))
        if not row:
            return [], []
        plan = json.loads(row["plan_json"])
        skills = plan.get("skills")
        if skills is None:                                         # plans compiled before project skills existed
            skills = B.project_skills([B.PlanTask(**t) for t in plan.get("tasks", [])])
        families = {M.role_family(t.get("role_key") or "") for t in plan.get("tasks", [])} - {""}
        return skills, families

    def _project_fit(self, uid: int, pid: int, cache: Optional[dict] = None) -> P.ProjectFit:
        """Weighted share of the project's skills with recorded evidence (``eligibility.skill_fit``, the same rule as
        task matching and team allocation). The role is reported for tie-breaking only; it adds nothing to the fit."""
        skills, families = (cache.setdefault(pid, self._project_fit_inputs(pid)) if cache is not None
                            else self._project_fit_inputs(pid))
        me = self._student_profile(uid)
        reqs = [{"skill": x.get("name") or "", "weight": x.get("weight") or 1, "esco_uri": x.get("esco_uri")}
                for x in skills if x.get("name")]
        f = EL.skill_fit(M.student_evidence(me), reqs, M.student_families(me), families)
        return P.ProjectFit(fit_percent=f["score"], base_skill_fit=f["score"], has_project_skills_data=bool(reqs),
                            role_alignment_bonus_applied=False, matching_skills=[m["requirement"] for m in f["matched"]],
                            missing_skills=f["missing"], verified_matches=f["verified_matches"],
                            role_alignment=f["role_alignment"])

    def student_project_fit(self, p: Principal, pid: int) -> List[P.StudentProjectFit]:
        """Company view (original api/phase3/company_project_matches.php): every student, ranked by fit."""
        self._project(p, pid)
        cache: dict = {}
        out = [P.StudentProjectFit(student_id=r["user_id"], name=r["display_name"], path_role_key=r["path_role_key"] or "",
                                   fit=self._project_fit(r["user_id"], pid, cache))
               for r in self.db.q("SELECT sp.user_id, sp.path_role_key, u.display_name FROM student_profiles sp "
                                  "JOIN users u ON u.id = sp.user_id WHERE u.role = 'student'")]
        return sorted(out, key=lambda x: (-x.fit.fit_percent, -x.fit.verified_matches,
                                          0 if x.fit.role_alignment == "match" else 1, x.student_id))

    def opportunities(self, p: Principal) -> List[P.Opportunity]:
        me = self._student_profile(p.user_id)
        rows = self.db.q("SELECT t.*, pr.title AS project_title FROM tasks t JOIN projects pr ON pr.id = t.project_id "
                         "WHERE t.status = 'open' AND pr.status = 'approved' ORDER BY t.id")
        mine = {r["task_id"] for r in self.db.q("SELECT task_id FROM task_interests WHERE student_id = ?", (p.user_id,))}
        out, fit_cache = [], {}
        for t in rows:
            need = self._need(t)
            fit = M.task_fit(me, need)
            if M.ineligibility(me, need, fit) is None:          # recorded evidence + capacity; a role never qualifies
                s = M.score(me, need, fit)
                out.append((EL.rank_key(fit, t["id"]),
                            P.Opportunity(task=self._task_out(t), score=s["score"], components=s["components"],
                                          matched_skills=s["matched_skills"], missing_skills=s["missing_skills"],
                                          interested=t["id"] in mine,
                                          project_fit=self._project_fit(p.user_id, t["project_id"], fit_cache))))
        return [o for _, o in sorted(out, key=lambda x: x[0])]

    def express_interest(self, p: Principal, task_id: int) -> P.Opportunity:
        t = self.db.one("SELECT t.*, pr.title AS project_title FROM tasks t JOIN projects pr ON pr.id = t.project_id "
                        "WHERE t.id = ? AND t.status = 'open' AND pr.status = 'approved'", (task_id,))
        if not t:
            raise WorkflowError(404, "TASK_NOT_FOUND")
        me, need = self._student_profile(p.user_id), self._need(t)
        fit = M.task_fit(me, need)
        if not M.is_eligible(me, need, fit):
            raise WorkflowError(422, *M.ineligibility(me, need, fit))
        with self.db.tx() as c:
            c.execute("INSERT OR IGNORE INTO task_interests(task_id, student_id) VALUES (?, ?)", (task_id, p.user_id))
            self._audit(c, p, "task.interest", "task", task_id)
        s = M.score(me, need, fit)
        return P.Opportunity(task=self._task_out(t), score=s["score"], components=s["components"], matched_skills=s["matched_skills"],
                             missing_skills=s["missing_skills"], interested=True)

    def my_tasks(self, p: Principal) -> List[P.Task]:
        rows = self.db.q("SELECT DISTINCT t.*, pr.title AS project_title FROM tasks t JOIN projects pr ON pr.id = t.project_id "
                         "JOIN assignments a ON a.task_id = t.id WHERE a.student_id = ? AND a.status IN ('active', 'completed') "
                         "ORDER BY t.id", (p.user_id,))
        return [self._task_out(t) for t in rows]

    def _store_files(self, sub_dir: Path, files: List[P.SubmissionFileIn]) -> List[dict]:
        out = []
        for f in files:
            try:
                raw = base64.b64decode(f.content_base64, validate=True)
            except (binascii.Error, ValueError) as e:
                raise WorkflowError(422, "INVALID_FILE_ENCODING", f.name) from e
            if len(raw) > P.MAX_FILE_BYTES:
                raise WorkflowError(413, "FILE_TOO_LARGE", f.name)
            name = re.sub(r"[^A-Za-z0-9._-]+", "_", Path(f.name).name)[:120] or "file"
            sha = hashlib.sha256(raw).hexdigest()
            text = None
            if Path(name).suffix.lower() in TEXT_EXT:
                try:
                    text = raw.decode("utf-8")
                except UnicodeDecodeError:
                    text = None
            out.append({"name": name, "content_type": f.content_type, "raw": raw, "sha": sha, "text": text})
        return out

    def submit(self, p: Principal, task_id: int, inp: P.SubmissionIn) -> P.Submission:
        t = self.db.one("SELECT t.* FROM tasks t JOIN assignments a ON a.task_id = t.id WHERE t.id = ? AND a.student_id = ? "
                        "AND a.status = 'active'", (task_id, p.user_id))
        if not t:
            raise WorkflowError(404, "TASK_NOT_ASSIGNED_TO_YOU")
        if t["status"] not in ("assigned", "revision_requested"):
            raise WorkflowError(409, "SUBMISSION_NOT_ALLOWED", t["status"])
        files = self._store_files(Path(), inp.files)
        spec = json.loads(t["spec_json"])
        try:
            llm = self.llm_factory()
        except LLMUnavailable:
            llm = None
        eng = self._engine()
        ev = E.evaluate({"title": t["title"], **spec}, inp.summary, inp.links,
                        [{"name": f["name"], "text": f["text"]} for f in files],
                        extractor=(lambda text: eng.profile_skills(text).get("skills", [])) if eng else None, llm=llm)
        for f in files:
            if f["text"] is None:
                ev.warnings.append(f"file {f['name']}: stored, but not read as evidence (binary or unsupported type)")
        with self.db.tx() as c:
            sid = c.execute("INSERT INTO submissions(task_id, student_id, summary, links_json, evaluation_json) VALUES (?, ?, ?, ?, ?)",
                            (task_id, p.user_id, inp.summary, _j(inp.links), ev.model_dump_json())).lastrowid
            d = self.upload_dir / f"submission_{sid}"
            for f in files:
                d.mkdir(parents=True, exist_ok=True)
                path = d / f"{f['sha'][:16]}_{f['name']}"
                path.write_bytes(f["raw"])
                c.execute("INSERT INTO submission_files(submission_id, name, content_type, size_bytes, sha256, storage_path, text_extracted) "
                          "VALUES (?, ?, ?, ?, ?, ?, ?)", (sid, f["name"], f["content_type"], len(f["raw"]), f["sha"], str(path),
                                                           int(f["text"] is not None)))
            c.execute("UPDATE tasks SET status = 'submitted' WHERE id = ?", (task_id,))
            self._audit(c, p, "submission.create", "submission", sid, {"task_id": task_id, "score": ev.score})
        return self._submission_out(self.db.one("SELECT * FROM submissions WHERE id = ?", (sid,)))

    def my_submissions(self, p: Principal) -> List[P.Submission]:
        return [self._submission_out(s) for s in self.db.q("SELECT * FROM submissions WHERE student_id = ? ORDER BY id DESC", (p.user_id,))]
