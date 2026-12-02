"""Company Portal and Student Portal routes (/v1/company/*, /v1/student/*). Bearer auth, role-checked.

Routes are thin: validation by the qoyn_shared.projects contracts, all logic in workflow.Workflow.
"""
from __future__ import annotations

import threading
from typing import Callable, List, Optional

from fastapi import APIRouter, Depends, Request
from fastapi.responses import JSONResponse, PlainTextResponse

from qoyn_shared import API_VERSION, ErrorResponse
from qoyn_shared import projects as P

from .auth import Principal, company, student
from .db import Database
from .workflow import Workflow, WorkflowError


class PortalState:
    """Builds the database and workflow on first use (no side effects at import time)."""

    def __init__(self, make_db: Callable[[], Database], make_workflow: Callable[[Database], Workflow]):
        self._make_db, self._make_wf = make_db, make_workflow
        self._db: Optional[Database] = None
        self._wf: Optional[Workflow] = None
        self._lock = threading.Lock()

    @property
    def db(self) -> Database:
        if self._db is None:
            with self._lock:
                if self._db is None:
                    self._db = self._make_db()
        return self._db

    @property
    def workflow(self) -> Workflow:
        if self._wf is None:
            db = self.db
            with self._lock:
                if self._wf is None:
                    self._wf = self._make_wf(db)
        return self._wf


def wf(request: Request) -> Workflow:
    return request.app.state.portal.workflow


async def workflow_error_handler(_, exc: WorkflowError):
    detail = exc.detail if isinstance(exc.detail, str) else ""
    body = {"error": exc.code, "detail": detail}
    if isinstance(exc.detail, list):
        body["questions"] = exc.detail
    return JSONResponse(status_code=exc.status, content=body)


_E = {s: {"model": ErrorResponse} for s in (401, 403, 404, 409, 422)}
co = APIRouter(prefix=f"/{API_VERSION}/company", tags=["company portal"], responses=_E)
st = APIRouter(prefix=f"/{API_VERSION}/student", tags=["student portal"], responses=_E)


# ------------------------------------------------------------------ company
@co.post("/projects", response_model=P.ProjectOut, status_code=201, summary="Submit a project brief (draft)")
def create_project(body: P.ProjectBriefIn, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.create_project(p, body)


@co.get("/projects", response_model=List[P.ProjectOut], summary="Projects of my organisation")
def list_projects(p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.list_projects(p)


@co.get("/projects/{pid}", response_model=P.ProjectOut, summary="Project, open questions, analysis status, progress")
def get_project(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.get_project(p, pid)


@co.put("/projects/{pid}/brief", response_model=P.ProjectOut, summary="Edit the brief (before approval)")
def update_brief(pid: int, body: P.ProjectBriefIn, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.update_brief(p, pid, body)


@co.post("/projects/{pid}/clarifications", response_model=P.ProjectOut, summary="Answer clarification questions")
def clarify(pid: int, body: P.ClarificationsIn, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.add_clarifications(p, pid, body)


@co.post("/projects/{pid}/analysis", response_model=P.AnalysisRun, status_code=202,
         responses={503: {"model": ErrorResponse}}, summary="Run the 11 agents (background); 409 lists blocking questions")
def start_analysis(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.start_analysis(p, pid)


@co.get("/projects/{pid}/analysis", response_model=P.AnalysisRun, summary="Latest analysis run: per-agent status")
def analysis_status(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.analysis_status(p, pid)


@co.get("/projects/{pid}/analysis/trace", response_model=List[dict], summary="Trace of every agent call (latest run)")
def analysis_trace(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.analysis_trace(p, pid)


@co.get("/projects/{pid}/blueprint", response_model=P.Blueprint,
        summary="The original Blueprint: sections A-Y, diagrams, validation (deterministic, no LLM call)")
def get_blueprint(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.blueprint(p, pid)


@co.get("/projects/{pid}/blueprint.md", response_class=PlainTextResponse,
        summary="The Blueprint as Markdown (the original renderer)")
def get_blueprint_markdown(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return PlainTextResponse(w.blueprint_markdown(p, pid), media_type="text/markdown; charset=utf-8")


@co.get("/projects/{pid}/plan", response_model=P.ProjectPlan, summary="Compiled plan: milestones, tasks, rubrics, issues")
def get_plan(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.get_plan(p, pid)


@co.patch("/projects/{pid}/plan/tasks/{task_code}", response_model=P.ProjectPlan, summary="Edit a task of the draft plan")
def edit_task(pid: int, task_code: str, body: P.TaskEditIn, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.edit_task(p, pid, task_code, body)


@co.post("/projects/{pid}/plan/approve", response_model=P.ProjectOut, summary="Approve the plan; tasks open to students")
def approve(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.approve_plan(p, pid)


@co.get("/projects/{pid}/tasks", response_model=List[P.Task], summary="Tasks of an approved project")
def project_tasks(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.project_tasks(p, pid)


@co.get("/projects/{pid}/recommendations", response_model=List[P.TaskRecommendation],
        summary="Ranked students per task and a capacity-aware assignment recommendation")
def recommendations(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.recommendations(p, pid)


@co.post("/tasks/{task_id}/assignment", response_model=P.Task, summary="Assign a student (role and capacity checked)")
def assign(task_id: int, body: P.AssignIn, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.assign(p, task_id, body.student_id)


@co.get("/projects/{pid}/student-fit", response_model=List[P.StudentProjectFit],
        summary="Every student's fit to this project (original skill_fit.php formula), best first")
def student_fit(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.student_project_fit(p, pid)


@co.post("/projects/{pid}/assignments/auto", response_model=List[P.AutoAssignment],
         summary="Assign every open task to its recommended student (same role and capacity checks)")
def auto_assign(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.auto_assign(p, pid)


@co.get("/projects/{pid}/progress", response_model=P.Progress, summary="Progress by task status and workload")
def progress(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.progress(p, pid)


@co.get("/projects/{pid}/submissions", response_model=List[P.Submission], summary="Submissions with AI evaluation")
def submissions(pid: int, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.project_submissions(p, pid)


@co.post("/submissions/{sid}/review", response_model=P.Submission, summary="Accept (skills become verified) or request revision")
def review(sid: int, body: P.ReviewIn, p: Principal = Depends(company), w: Workflow = Depends(wf)):
    return w.review(p, sid, body.decision, body.feedback)


# ------------------------------------------------------------------ student
@st.get("/portfolio", response_model=P.Portfolio, summary="Verified and claimed skills, readiness, history")
def portfolio(p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.portfolio(p)


@st.put("/profile", response_model=P.Portfolio, summary="Role path, availability and profile text (Career Engine reads it)")
def update_profile(body: P.StudentProfileIn, p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.update_profile(p, body)


@st.get("/career", response_model=P.StudentCareer,
        summary="Career direction: ranked ESCO occupations, skill gap for the target, readiness inputs")
def career(occupation_uri: Optional[str] = None, p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.career(p, occupation_uri)


@st.get("/opportunities", response_model=List[P.Opportunity], summary="Open tasks that fit my role path and availability")
def opportunities(p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.opportunities(p)


@st.post("/opportunities/{task_id}/interest", response_model=P.Opportunity, summary="Tell the company I am interested")
def interest(task_id: int, p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.express_interest(p, task_id)


@st.get("/tasks", response_model=List[P.Task], summary="My assigned tasks")
def my_tasks(p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.my_tasks(p)


@st.post("/tasks/{task_id}/submissions", response_model=P.Submission, status_code=201,
         responses={413: {"model": ErrorResponse}}, summary="Submit work; returns the AI evaluation")
def submit(task_id: int, body: P.SubmissionIn, p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.submit(p, task_id, body)


@st.get("/submissions", response_model=List[P.Submission], summary="My submissions and their reviews")
def my_submissions(p: Principal = Depends(student), w: Workflow = Depends(wf)):
    return w.my_submissions(p)
