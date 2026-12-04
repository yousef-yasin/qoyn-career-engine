"""HTTP contracts for project intelligence: Company Portal and Student Portal (API v1).

Plan, task and evaluation models mirror qoyn_projects (packages/project-intelligence) field for
field; like the engine, that package does not import this one. Requests reject unknown fields.
"""
from __future__ import annotations

from typing import Dict, List, Literal, Optional

from .contracts import AnalyzeResponse, RecommendResponse
from pydantic import BaseModel, ConfigDict, Field, field_validator

RoleKey = Literal["fullstack", "ml_engineer", "algorithm_engineer", "pentester"]
MAX_TEXT = 50_000
MAX_FILE_BYTES = 2 * 1024 * 1024


class _Out(BaseModel):
    model_config = ConfigDict(extra="ignore")


class _In(BaseModel):
    model_config = ConfigDict(extra="forbid")


# ------------------------------------------------------------------ company: brief and clarification
class ProjectBriefIn(_In):
    title: str = Field(..., min_length=3, max_length=200)
    brief: str = Field("", max_length=MAX_TEXT, description="What should be built and why.")
    business_objective: str = Field("", max_length=4000)
    target_users: str = Field("", max_length=4000)
    constraints: str = Field("", max_length=4000)
    existing_systems: str = Field("", max_length=4000)
    preferred_technologies: str = Field("", max_length=2000)
    deadline: str = Field("", max_length=40, description="ISO date (YYYY-MM-DD) or a duration such as '8 weeks'.")
    goals: List[str] = Field(default_factory=list, max_length=30)
    requirements: List[str] = Field(default_factory=list, max_length=60)
    required_skills: List[str] = Field(default_factory=list, max_length=40)
    expected_deliverables: List[str] = Field(default_factory=list, max_length=30)
    source_text: str = Field("", max_length=MAX_TEXT, description="Text of company documents (specs, notes).")


class Question(_Out):
    id: str
    source: str = Field(..., description="brief_check | agent_XX_*")
    field: Optional[str] = None
    question: str
    blocking: bool


class ClarificationAnswer(_In):
    question: str = Field(..., min_length=3, max_length=1000)
    answer: str = Field(..., min_length=1, max_length=4000)


class ClarificationsIn(_In):
    answers: List[ClarificationAnswer] = Field(..., min_length=1, max_length=30)


class AgentMetrics(_Out):
    """Measured per agent from the call trace of this run."""
    calls: int = Field(0, description="LLM calls including repair calls")
    repairs: int = 0
    retries: int = 0
    llm_ms: int = Field(0, description="time spent waiting on the model")
    prompt_chars: int = 0
    prompt_tokens: Optional[int] = Field(None, description="as counted by the provider (null when not reported)")
    output_tokens: Optional[int] = None
    valid_first_reply: Optional[bool] = Field(None, description="schema-valid on the first call (no repair/retry)")


class AgentStatus(_Out):
    agent_id: str
    title: str
    status: str = Field(..., description="pending | running | completed | failed | blocked")
    attempts: int = 0
    confidence: Optional[float] = None
    unknowns: List[str] = Field(default_factory=list)
    conflicts: List[str] = Field(default_factory=list)
    error: str = ""
    failure_kind: Optional[str] = None
    metrics: Optional[AgentMetrics] = None


class AnalysisRun(_Out):
    id: int
    status: str = Field(..., description="running | completed | failed | paused_due_to_quota")
    llm: str
    started_at: str
    finished_at: Optional[str] = None
    error: str = ""
    agents: List[AgentStatus] = Field(default_factory=list)
    trace_events: int = 0


# ------------------------------------------------------------------ plan
class RequiredSkill(_Out):
    name: str
    level: str = "intermediate"
    weight: float = 1.0
    esco_uri: Optional[str] = None
    esco_label: Optional[str] = None


class RequiredSkillIn(_In):
    name: str = Field(..., min_length=1, max_length=120)
    level: Literal["beginner", "intermediate", "advanced"] = "intermediate"
    weight: float = Field(1.0, ge=0, le=5)


class RubricCriterion(_Out):
    id: str
    kind: str = Field(..., description="acceptance | skill")
    description: str
    weight: float
    esco_uri: Optional[str] = None


class PlanTask(_Out):
    task_code: str
    title: str
    description: str = ""
    role_key: str
    role_name: str = ""
    milestone_key: str
    priority: str = "medium"
    estimated_effort: str = "medium"
    workload_hours: float
    difficulty: str = "intermediate"
    prerequisites: List[str] = Field(default_factory=list)
    dependencies: List[str] = Field(default_factory=list)
    required_skills: List[RequiredSkill] = Field(default_factory=list)
    deliverables: List[str] = Field(default_factory=list)
    affected_artifacts: List[str] = Field(default_factory=list)
    acceptance_criteria: List[str] = Field(default_factory=list)
    requirement_ids: List[str] = Field(default_factory=list)
    rubric: List[RubricCriterion] = Field(default_factory=list)
    sequence: int = 0
    due_date: Optional[str] = None


class Milestone(_Out):
    key: str
    title: str
    sequence: int = 0
    estimate_label: str = ""
    objective: str = ""
    dependencies: List[str] = Field(default_factory=list)
    deliverables: List[str] = Field(default_factory=list)
    exit_criteria: List[str] = Field(default_factory=list)


class PlanIssue(_Out):
    title: str
    severity: str
    where: str
    detail: str
    resolution: str


class ProjectPlan(_Out):
    version: int
    status: str = Field(..., description="draft | approved | superseded")
    summary: Dict[str, object] = Field(default_factory=dict)
    requirements: List[dict] = Field(default_factory=list)
    milestones: List[Milestone] = Field(default_factory=list)
    tasks: List[PlanTask] = Field(default_factory=list)
    team_roles: List[dict] = Field(default_factory=list)
    risks: List[dict] = Field(default_factory=list)
    deliverables: List[str] = Field(default_factory=list)
    issues: List[PlanIssue] = Field(default_factory=list)
    total_workload_hours: float = 0
    agent_confidence: Dict[str, float] = Field(default_factory=dict)
    skills: List[dict] = Field(default_factory=list, description="Project-level skills (original compiler): "
                               "name, weight (summed, max 10), source COMPANY_CONFIRMED | AI_DERIVED, esco_uri")
    source_facts: List[str] = Field(default_factory=list)
    derived_recommendations: List[str] = Field(default_factory=list)


class ProjectFit(_Out):
    """Student<->project fit on recorded skill evidence (the rule shared with task matching and team allocation):
    weighted share (0-100) of the project's skills the student has recorded evidence for (same ESCO concept, or a
    name matching exactly or more specifically). A role is never part of the fit; it only breaks ties."""
    fit_percent: float
    base_skill_fit: float = Field(..., description="Same value as fit_percent (kept for compatibility).")
    has_project_skills_data: bool
    role_alignment_bonus_applied: bool = Field(False, description="Always false: a role adds nothing to the fit (kept for compatibility).")
    matching_skills: List[str] = Field(default_factory=list)
    missing_skills: List[str] = Field(default_factory=list)
    verified_matches: int = Field(0, description="Matched project skills with verified evidence (tie-break).")
    role_alignment: Optional[str] = Field(None, description="match | mismatch | unknown: tie-break information only.")


class StudentProjectFit(_Out):
    student_id: int
    name: str
    path_role_key: str = ""
    fit: ProjectFit


class TaskEditIn(_In):
    """Company edits to a draft plan task; the rubric is rebuilt from the edited criteria/skills."""
    title: Optional[str] = Field(None, min_length=3, max_length=200)
    description: Optional[str] = Field(None, max_length=8000)
    role_key: Optional[RoleKey] = None
    workload_hours: Optional[float] = Field(None, gt=0, le=400)
    due_date: Optional[str] = Field(None, max_length=10, pattern=r"^\d{4}-\d{2}-\d{2}$")
    difficulty: Optional[Literal["beginner", "intermediate", "advanced"]] = None
    required_skills: Optional[List[RequiredSkillIn]] = Field(None, max_length=12)
    acceptance_criteria: Optional[List[str]] = Field(None, max_length=20)
    deliverables: Optional[List[str]] = Field(None, max_length=20)


class Progress(_Out):
    tasks_total: int
    by_status: Dict[str, int]
    workload_hours_total: float
    workload_hours_accepted: float
    percent_complete: float


class ProjectOut(_Out):
    id: int
    title: str
    status: str = Field(..., description="draft | analyzing | needs_clarification | plan_ready | analysis_failed | "
                                         "analysis_paused | approved | completed")
    brief: dict
    questions: List[Question] = Field(default_factory=list)
    latest_run: Optional[AnalysisRun] = None
    plan_version: Optional[int] = None
    progress: Optional[Progress] = None
    created_at: str
    updated_at: str


# ------------------------------------------------------------------ tasks, matching, assignment
class LinkedRequirement(_Out):
    key: str
    type: str = "FR"
    title: str = ""
    description: str = ""
    priority: str = "medium"
    acceptance_criteria: List[str] = Field(default_factory=list)


class BlueprintSection(BaseModel):
    """One section A-Y of the original Blueprint; the fields depend on `kind`."""
    model_config = ConfigDict(extra="allow")
    key: str
    title: str
    kind: str = Field(..., description="text | context | list | actors | requirements | usecases | entities | endpoints | "
                                       "screens | milestones | tasks | roles | skills | risks | traceability | validation")


class Blueprint(BaseModel):
    """The original QOYN Phase 3 Blueprint (lib/luma_blueprint_compiler.php), compiled deterministically from the
    11 agents' outputs. Top-level lists mirror the plan; sections A-Y are the document."""
    model_config = ConfigDict(extra="allow")
    plan_version: int
    plan_status: str
    generated_at: str
    project: Dict[str, object] = Field(default_factory=dict)
    sections: List[BlueprintSection]
    diagrams: List[Dict[str, str]] = Field(default_factory=list, description="Mermaid: erd, architecture, sitemap")
    validation: Dict[str, object] = Field(default_factory=dict,
                                          description="rules_checked, issues, passed, high_severity_count")
    open_decisions: List[str] = Field(default_factory=list)
    conflicts: List[str] = Field(default_factory=list)


class Task(_Out):
    id: int
    project_id: int
    project_title: str
    task_code: str
    title: str
    description: str = ""
    role_key: str
    status: str = Field(..., description="open | assigned | submitted | revision_requested | accepted")
    workload_hours: float
    due_date: Optional[str] = None
    difficulty: str = "intermediate"
    priority: str = "medium"
    dependencies: List[str] = Field(default_factory=list)
    deliverables: List[str] = Field(default_factory=list)
    acceptance_criteria: List[str] = Field(default_factory=list)
    required_skills: List[RequiredSkill] = Field(default_factory=list)
    rubric: List[RubricCriterion] = Field(default_factory=list)
    milestone_key: str = ""
    prerequisites: List[str] = Field(default_factory=list)
    requirements: List[LinkedRequirement] = Field(default_factory=list,
                                                   description="Blueprint requirements this task implements (why it exists)")
    assigned_student_id: Optional[int] = None
    assigned_student_name: str = ""


class MatchedSkill(_Out):
    label: str
    verified: bool


class Candidate(_Out):
    student_id: int
    name: str
    score: float
    components: Dict[str, float]
    matched_skills: List[MatchedSkill] = Field(default_factory=list)
    missing_skills: List[str] = Field(default_factory=list)
    available_hours_per_week: float
    required_hours_per_week: float
    has_track_record: bool
    interested: bool = False


class TaskRecommendation(_Out):
    task_id: int
    task_code: str
    role_key: str
    status: str
    top_candidates: List[Candidate] = Field(default_factory=list)
    recommended_student_id: Optional[int] = None
    reason: Optional[str] = None


class AutoAssignment(_Out):
    task_id: int
    task_code: str
    status: str = Field(..., description="assigned | unassigned")
    student_id: Optional[int] = None
    student_name: str = ""
    score: Optional[float] = None
    reason: Optional[str] = None


class AssignIn(_In):
    student_id: int = Field(..., gt=0)


# ------------------------------------------------------------------ student portal
class StudentProfileIn(_In):
    path_role_key: Optional[RoleKey] = Field(None, description="The QOYN learning path the student follows.")
    declared_role_key: Optional[RoleKey] = None
    weekly_hours: float = Field(0, ge=0, le=80, description="Hours per week available for project work.")
    profile_text: str = Field("", max_length=MAX_TEXT, description="CV / profile text (Career Engine reads it).")
    declared_skills: List[str] = Field(default_factory=list, max_length=60)


class SkillEvidenceItem(_Out):
    quote: str
    source: str = Field(..., description="profile | declared | submission:<id>")
    method: str = Field("", description="how the engine found it: profile_span | label_match | semantic_link | declared")


class PortfolioSkill(_Out):
    label: str
    esco_uri: Optional[str] = None
    status: str = Field(..., description="verified (accepted submission) | claimed (profile)")
    confidence: float = 0
    evidence: List[SkillEvidenceItem] = Field(default_factory=list)
    source_submission_id: Optional[int] = None


class Portfolio(_Out):
    student_id: int
    name: str
    path_role_key: str = ""
    declared_role_key: str = ""
    weekly_hours: float = 0
    committed_hours_per_week: float = 0
    skills: List[PortfolioSkill] = Field(default_factory=list)
    readiness: Optional[float] = Field(None, description="Average evaluated score (0-1) of accepted submissions.")
    acceptance_rate: Optional[float] = None
    completed_tasks: int = 0
    engine_available: bool = True


class ReadinessProfile(_Out):
    """Transparent readiness inputs -- no blended score (no outcome data exists to fit weights)."""
    verified_skills: int
    claimed_skills: int
    accepted_tasks: int
    reviewed_submissions: int
    average_accepted_score: Optional[float] = Field(None, description="0-1, mean evaluated score of accepted work")
    acceptance_rate: Optional[float] = None
    target_occupation: Optional[str] = None
    target_essential_demonstrated: Optional[int] = None
    target_essential_total: Optional[int] = None
    target_coverage: Optional[float] = Field(None, description="demonstrated / total essential skills of the target")


class StudentCareer(_Out):
    """Career direction (Career Engine, deterministic): ranked ESCO occupations for the student's
    evidence, the skill gap for the chosen target, and the readiness inputs. Inputs: profile text,
    declared skills, and skills VERIFIED by accepted submissions."""
    recommendation: RecommendResponse
    target: Optional[AnalyzeResponse] = None
    readiness: ReadinessProfile
    inputs: Dict[str, object] = Field(default_factory=dict)


class Opportunity(_Out):
    task: Task
    score: float
    components: Dict[str, float]
    matched_skills: List[MatchedSkill] = Field(default_factory=list)
    missing_skills: List[str] = Field(default_factory=list)
    interested: bool = False
    project_fit: Optional[ProjectFit] = None


class SubmissionFileIn(_In):
    name: str = Field(..., min_length=1, max_length=200)
    content_type: str = Field("application/octet-stream", max_length=100)
    content_base64: str = Field(..., max_length=(MAX_FILE_BYTES * 4) // 3 + 8)


class SubmissionIn(_In):
    summary: str = Field(..., min_length=20, max_length=MAX_TEXT, description="What was done, how, and where the evidence is.")
    links: List[str] = Field(default_factory=list, max_length=10)
    files: List[SubmissionFileIn] = Field(default_factory=list, max_length=5)

    @field_validator("links")
    @classmethod
    def _http_links(cls, v):
        for x in v:
            if not (x.startswith("https://") or x.startswith("http://")) or len(x) > 500:
                raise ValueError("links must be http(s) URLs of at most 500 characters")
        return v


class CriterionResult(_Out):
    id: str
    kind: str
    description: str
    weight: float
    status: str = Field(..., description="met | partial | not_met | insufficient_evidence | not_assessed")
    score: Optional[float] = None
    evidence: List[str] = Field(default_factory=list)
    rationale: str = ""


class SkillEvidence(_Out):
    name: str
    esco_uri: Optional[str] = None
    label: str = ""
    demonstrated: bool
    confidence: float = 0
    quotes: List[str] = Field(default_factory=list)


class Evaluation(_Out):
    score: Optional[float] = Field(None, description="0-100 over the assessed rubric weight only; null if nothing assessable.")
    assessed_weight: float = 0
    criteria: List[CriterionResult] = Field(default_factory=list)
    demonstrated_skills: List[SkillEvidence] = Field(default_factory=list)
    gaps: List[str] = Field(default_factory=list)
    other_skills: List[SkillEvidence] = Field(default_factory=list)
    reviewer_model: Optional[str] = None
    warnings: List[str] = Field(default_factory=list)


class SubmissionFile(_Out):
    name: str
    content_type: str
    size_bytes: int
    text_extracted: bool


class Submission(_Out):
    id: int
    task_id: int
    student_id: int
    status: str = Field(..., description="evaluated | accepted | revision_requested")
    summary: str
    links: List[str] = Field(default_factory=list)
    files: List[SubmissionFile] = Field(default_factory=list)
    evaluation: Evaluation
    company_feedback: str = ""
    created_at: str
    reviewed_at: Optional[str] = None


class ReviewIn(_In):
    decision: Literal["accept", "revise"]
    feedback: str = Field("", max_length=8000)
