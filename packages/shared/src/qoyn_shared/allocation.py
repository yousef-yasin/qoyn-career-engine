"""HTTP contract for GET /v1/allocation (team allocation proposal over recorded skill evidence).

Mirrors ``qoyn_projects.allocation.run`` field for field; like the other contracts, this package does not import
the engine. A test in packages/project-intelligence checks that the engine output round-trips through this model
without losing a field.
"""
from __future__ import annotations

from typing import Dict, List, Literal, Optional

from pydantic import BaseModel, ConfigDict, Field

EvidenceStateOut = Literal["verified", "unverified"]
ProficiencyOut = Literal["beginner", "intermediate", "advanced", "unknown"]


class _Out(BaseModel):
    model_config = ConfigDict(extra="ignore")


class EvidenceRecordOut(_Out):
    legacy_skill: str
    skill_id: Optional[int] = None
    source: str
    level: Optional[str] = None                      # as recorded; None = no level recorded
    verification: EvidenceStateOut


class MatchedRequirement(_Out):
    requirement: str
    weight: int
    critical: bool
    state: EvidenceStateOut
    proficiency: ProficiencyOut                      # highest level on a VERIFIED record, or "unknown"
    records: List[EvidenceRecordOut]


class RelatedHint(_Out):
    requirement: str
    legacy_skill: str
    match: Literal["broader", "related"]             # shown only; never counted as evidence


class MemberFit(_Out):
    score: float                                     # weighted share of requirements with recorded evidence
    matched: List[MatchedRequirement]
    related: List[RelatedHint]
    verified_matches: int
    known_level_matches: int
    unknown_level_matches: int
    known_level_avg: Optional[float] = None
    role_alignment: Literal["match", "mismatch", "unknown"]


class TeamMember(_Out):
    student_id: int
    roles: List[str]
    major: Optional[str] = None
    fit: MemberFit
    tasks: List[str]


class TeamTask(_Out):
    code: str
    skills: List[str]
    owner: int
    owner_evidence: List[str]
    owner_has_evidence: bool
    owner_role_aligned: bool


class RequirementHolder(_Out):
    student_id: int
    state: EvidenceStateOut
    proficiency: ProficiencyOut


class TeamRequirement(_Out):
    skill: str
    weight: int
    critical: bool
    holders: List[RequirementHolder]
    status: Literal["verified", "unverified", "no_recorded_evidence"]
    best_known_level: Optional[int] = None
    pool_has_evidence: bool


class TeamMetrics(_Out):
    breadth_pct: float
    coverage_points: int
    critical_points: int
    requirements_total: int
    requirements_covered: int
    critical_total: int
    critical_covered: int
    verified_share_pct: Optional[float] = None
    known_level_share_pct: Optional[float] = None
    known_level_avg: Optional[float] = None
    no_evidence: List[str]
    critical_no_evidence: List[str]
    no_evidence_in_pool: List[str]


class ProposedTeam(_Out):
    project_id: int
    title: str
    status: Optional[str] = None
    task_count: int
    warnings: List[str]
    metrics: TeamMetrics
    requirements: List[TeamRequirement]
    tasks: List[TeamTask]
    members: List[TeamMember]


class UnplacedStudent(_Out):
    student_id: int
    best_fit: float
    best_projects: List[int]
    eligible_projects: int
    forced_status: str
    forced_teams: Dict[int, List[int]]
    code: str
    reason: str


class NotEligibleStudent(_Out):
    student_id: int
    code: Literal["NO_MATCHING_EVIDENCE", "ROLE_ONLY_NO_EVIDENCE", "NO_PROFILE_DATA"]
    reason: str
    roles: List[str]
    skill_records: int
    related_hints: List[RelatedHint]


class NotReadyProject(_Out):
    project_id: int
    title: str
    status: Optional[str] = None
    codes: List[Literal["ORPHAN_TASKS", "PROJECT_DRAFT", "NO_TASKS", "NO_SKILL_REQUIREMENTS", "TOO_FEW_TASKS"]]
    reasons: List[str]


class UnstaffedProject(_Out):
    project_id: int
    title: str
    code: Literal["TOO_FEW_STUDENTS_WITH_EVIDENCE", "DUPLICATE_TITLE_STAFFED", "STUDENTS_PROPOSED_ELSEWHERE"]
    reason: str
    students_with_evidence: int


class ProjectWarnings(_Out):
    project_id: int
    title: str
    warnings: List[str]


class AllocationData(_Out):
    students_in_snapshot: int
    eligible_students: int
    student_status_counts: Dict[str, int]
    skill_records: int
    verified_records: int
    unverified_records: int
    unknown_level_records: int
    projects_ready: int
    projects_not_ready: List[NotReadyProject]
    ready_project_warnings: List[ProjectWarnings]
    tasks: int


class ObjectiveLevel(_Out):
    name: str
    meaning: str


class AllocationModel(_Out):
    solver: str
    variables: List[str]
    constraints: List[str]
    objective_levels: List[ObjectiveLevel]
    fit: str
    stage2: str
    critical: str


class SolverInfo(_Out):
    status: str
    levels: Dict[str, int]
    level_status: Dict[str, str]
    wall_s: float
    variables: int
    constraints: int
    eligible_pairs: int
    all_pairs: int


class ProjectRef(_Out):
    id: int
    title: str


class FitMatrix(_Out):
    students: List[int]
    projects: List[ProjectRef]
    scores: List[List[float]]


class AllocationMetrics(_Out):
    students_placed: int
    eligible_students: int
    students_total: int
    projects_ready: int
    projects_staffed: int
    avg_breadth_pct: float
    min_breadth_pct: float
    portfolio_breadth_pct: float
    coverage_points: int
    critical_points: int
    critical_covered: int
    critical_total: int
    requirements_covered: int
    requirements_total: int
    requirements_total_ready: int        # denominator shared by every allocation (all ready projects)
    critical_total_ready: int
    students_on_several_projects: int
    constraint_violations: int
    violations: List[str]


class AllocationComparison(_Out):
    optimised: AllocationMetrics
    greedy_baseline: AllocationMetrics
    legacy_assignments: AllocationMetrics


class AllocationChecks(_Out):
    optimum_constraint_violations: List[str]
    solver_vs_evaluator: Dict[str, List[Optional[int]]]
    consistent: bool


class AllocationDecision(_Out):
    status: Literal["PROPOSAL"]
    final_decision_by: Literal["company"]
    note: str


class AllocationScope(_Out):
    """What the caller may see. Filtering is done by the server before the response is built."""
    viewer_role: Literal["admin", "company"]
    organization_id: Optional[int] = None
    project_ids: List[int]                           # ready projects the caller may see (admin: all)
    locked_projects: int                             # projects with an accepted team, excluded from this analysis
    locked_students: int                             # students in accepted teams, excluded from this analysis
    redacted: List[str]                              # sections withheld from this caller


class AllocationResponse(_Out):
    generated_at: str
    source: str
    policies: List[str]
    decision: AllocationDecision
    data: AllocationData
    model: AllocationModel
    solver: SolverInfo
    teams: List[ProposedTeam]
    unplaced: List[UnplacedStudent]
    not_eligible: List[NotEligibleStudent]
    unstaffed_projects: List[UnstaffedProject]
    fit_matrix: FitMatrix
    comparison: AllocationComparison
    checks: AllocationChecks
    scope: Optional[AllocationScope] = None          # set by the API; absent from the offline engine output


# ------------------------------------------------------------------ company review of proposals
class _In(BaseModel):
    model_config = ConfigDict(extra="forbid")


ProposalStatus = Literal["pending", "accepted", "rejected", "superseded"]


class ProposalEvidence(_Out):
    requirement: str
    state: EvidenceStateOut
    proficiency: ProficiencyOut


class ProposalMember(_Out):
    student_id: int
    fit_score: float
    evidence: List[ProposalEvidence]


class ProposalTaskOwner(_Out):
    task_code: str
    student_id: int
    has_evidence: bool


class ProposalDecision(_Out):
    decision: Literal["accepted", "rejected"]
    decided_by_user_id: int
    decided_by: str
    organization_id: int
    decided_at: str
    rejection_reason: Optional[str] = None


class AllocationProposal(_Out):
    id: int
    project_id: int                                  # legacy project id
    project_title: str
    version: int                                     # per project; quote it when deciding
    status: ProposalStatus
    run_id: int
    snapshot_sha256: str
    created_at: str
    superseded_at: Optional[str] = None
    members: List[ProposalMember]
    task_owners: List[ProposalTaskOwner]
    metrics: TeamMetrics
    warnings: List[str]
    decision: Optional[ProposalDecision] = None
    conflicts: List[int]                             # members already accepted on another project
    can_decide: bool                                 # viewer is a company user of the owning organisation


class ProposalList(_Out):
    viewer_role: str
    proposals: List[AllocationProposal]
    unlinked_project_ids: List[int]                  # admin only: proposals no company can review yet


class ProposalRefresh(_Out):
    run_id: int
    snapshot_sha256: str
    solver_status: str
    created: int
    superseded: int
    unchanged: int
    locked_projects: List[int]                       # projects with an accepted team (not re-proposed)
    locked_students: List[int]                       # students in accepted teams (not re-proposed)


class AcceptIn(_In):
    version: int = Field(..., ge=1)


class RejectIn(_In):
    version: int = Field(..., ge=1)
    reason: Optional[str] = Field(None, max_length=2000)
