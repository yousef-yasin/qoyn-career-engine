"""Project plan compiler: agent envelopes -> the original Blueprint + a validated, student-ready plan.

`luma_compiler.compile_blueprint` is the faithful port of the original
lib/luma_blueprint_compiler.php (requirements, milestones, tasks, dependency repair, roles, skills,
risks, entities, endpoints, consistency rules, diagrams, sections A-Y, validation). This module
turns its output into the platform's plan and adds, on top of the original:
workload hours (planning estimate per effort size), an evaluation rubric per task (acceptance criteria
+ required-skill demonstration), skills mapped to ESCO by an injected normaliser (the Career Engine in
production), and one extra check: requirement ids a task gave that match no requirement are reported
("Dangling requirement reference on task"; the original drops them silently).
"""
from __future__ import annotations

from collections import deque
from typing import Callable, Dict, List, Mapping, Optional, Sequence, Tuple

from pydantic import BaseModel, Field

from . import luma_compiler as LC
from .agents import AGENT_ORDER, AgentEnvelope
from .roles import ROLE_NAMES, VALID_ROLE_KEYS, normalize_role_key

EFFORT_HOURS = {"small": 8, "medium": 20, "large": 40}   # planning defaults; the company can edit hours
LEVELS = ("beginner", "intermediate", "advanced")
CRITERIA_SHARE = 0.7                                       # rubric: acceptance criteria 70 %, skill evidence 30 %


class RequiredSkill(BaseModel):
    name: str
    level: str = "intermediate"
    weight: float = 1.0
    esco_uri: Optional[str] = None
    esco_label: Optional[str] = None


class RubricCriterion(BaseModel):
    id: str
    kind: str                       # acceptance | skill
    description: str
    weight: float
    esco_uri: Optional[str] = None


class PlanTask(BaseModel):
    task_code: str
    title: str
    description: str = ""
    role_key: str
    role_name: str = ""
    milestone_key: str
    priority: str = "medium"
    estimated_effort: str = "medium"
    workload_hours: float = 20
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


class Milestone(BaseModel):
    key: str
    title: str
    sequence: int = 0
    estimate_label: str = ""
    objective: str = ""
    dependencies: List[str] = Field(default_factory=list)
    deliverables: List[str] = Field(default_factory=list)
    exit_criteria: List[str] = Field(default_factory=list)


class PlanIssue(BaseModel):
    title: str
    severity: str
    where: str
    detail: str
    resolution: str


class ProjectPlan(BaseModel):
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
    # original compiler: project-level skills (dedupe by canonical name, summed weight capped at 10,
    # COMPANY_CONFIRMED when named in preferred technologies) and per-agent facts / recommendations
    skills: List[dict] = Field(default_factory=list)
    source_facts: List[str] = Field(default_factory=list)
    derived_recommendations: List[str] = Field(default_factory=list)
    # the original Blueprint: sections A-Y, diagrams, endpoints, entity names, open decisions, conflicts,
    # validation (rules checked, issues, passed, high-severity count). Sections R/S/T/X follow task edits.
    blueprint: Dict[str, object] = Field(default_factory=dict)


def project_skills(tasks: Sequence["PlanTask"], preferred_technologies: str = "") -> List[dict]:
    """Port of the original 'Project-level skills' block of luma_blueprint_compiler.php."""
    from .skill_similarity import canonical_skill_name
    pref = (preferred_technologies or "").lower()
    agg: Dict[str, dict] = {}
    for t in tasks:
        for sk in t.required_skills:
            canon = canonical_skill_name(sk.name)
            if not canon:
                continue
            if canon not in agg:
                agg[canon] = {"name": sk.name, "weight": 0, "esco_uri": sk.esco_uri,
                              "source": "COMPANY_CONFIRMED" if pref and sk.name.lower() in pref else "AI_DERIVED"}
            agg[canon]["weight"] += int(sk.weight)
    out = [{**v, "category": "technical", "weight": min(10, v["weight"])} for v in agg.values()]
    out.sort(key=lambda x: -x["weight"])            # usort is stable in PHP 8 as well
    return out


SkillNormalizer = Callable[[Sequence[str]], Dict[str, Tuple[str, str]]]   # names -> {name: (esco_uri, label)}


def _s(v, n: int = 2000) -> str:
    return " ".join(str(v or "").split())[:n]


def _l(v, n: int = 60) -> List[str]:
    return [_s(x) for x in (v if isinstance(v, list) else []) if _s(x)][:n]


def topo_sort(codes: Sequence[str], deps: Mapping[str, Sequence[str]]) -> Tuple[List[str], List[str]]:
    """Kahn's algorithm in original order; on a cycle, the remaining nodes keep their order and
    every edge among them is reported as dropped (original qoyneP3_luma_topo_sort)."""
    indeg = {c: 0 for c in codes}
    adj: Dict[str, List[str]] = {c: [] for c in codes}
    for c in codes:
        for d in deps.get(c, []):
            if d in adj:
                adj[d].append(c)
                indeg[c] += 1
    q = deque(c for c in codes if indeg[c] == 0)
    out: List[str] = []
    while q:
        n = q.popleft()
        out.append(n)
        for m in adj[n]:
            indeg[m] -= 1
            if indeg[m] == 0:
                q.append(m)
    dropped: List[str] = []
    if len(out) < len(codes):
        rem = [c for c in codes if c not in set(out)]
        dropped = [f"{c} -> {d}" for c in rem for d in deps.get(c, []) if d in rem]
        out += rem
    return out, dropped


def build_rubric(task: PlanTask) -> List[RubricCriterion]:
    crit = task.acceptance_criteria or [f"Delivers: {d}" for d in task.deliverables] or [task.title]
    skills = task.required_skills
    c_share = CRITERIA_SHARE if skills else 1.0
    out = [RubricCriterion(id=f"AC{i + 1}", kind="acceptance", description=c, weight=round(c_share / len(crit), 4))
           for i, c in enumerate(crit)]
    tw = sum(max(s.weight, 0.0) for s in skills) or 1.0
    out += [RubricCriterion(id=f"SK{i + 1}", kind="skill", description=f"Demonstrates {s.name} ({s.level})",
                            weight=round((1 - c_share) * max(s.weight, 0.0) / tw, 4), esco_uri=s.esco_uri)
            for i, s in enumerate(skills)]
    return out


ADDED_ISSUES = ("Dangling requirement reference on task",)     # checks this engine adds to the original


def _task_dict(t: "PlanTask") -> dict:
    """A plan task in the original Blueprint task shape (section R)."""
    return {"task_code": t.task_code, "title": t.title, "description": t.description, "role_key": t.role_key,
            "role_name": t.role_name, "milestone_key": t.milestone_key, "priority": t.priority,
            "estimated_effort": t.estimated_effort, "difficulty": t.difficulty, "prerequisites": list(t.prerequisites),
            "dependencies": list(t.dependencies),
            "required_skills": [{"name": x.name, "level": x.level,
                                 "weight": int(x.weight) if float(x.weight).is_integer() else x.weight} for x in t.required_skills],
            "deliverables": list(t.deliverables), "affected_artifacts": list(t.affected_artifacts),
            "acceptance_criteria": list(t.acceptance_criteria), "requirement_ids": list(t.requirement_ids)}


def refresh_blueprint(plan: ProjectPlan) -> None:
    """After a company edits tasks: rebuild the task-derived parts (R tasks, S roles, T skill matrix,
    X traceability, Y summary) with the original rules, so the Blueprint never disagrees with the plan."""
    bp = plan.blueprint
    if not bp:
        return
    tasks = [_task_dict(t) for t in plan.tasks]
    by_role: Dict[str, List[str]] = {}
    for t in tasks:
        by_role.setdefault(t["role_key"], []).append(t["task_code"])
    roles = [dict(r, task_codes=by_role[r["role_key"]]) for r in plan.team_roles if r.get("role_key") in by_role]
    have = {r["role_key"] for r in roles}
    roles += [{"role_key": rk, "role_name": LC.role_name(rk), "why": "", "collaboration_notes": "", "dependencies": [],
               "task_codes": codes} for rk, codes in by_role.items() if rk not in have]
    plan.team_roles = roles
    LC.skill_matrix(plan.skills, tasks)
    y = next((x for x in bp["sections"] if x["key"] == "Y"), {})
    for sec in bp["sections"]:
        if sec["key"] == "R":
            sec["tasks"] = tasks
        elif sec["key"] == "S":
            sec["roles"] = roles
        elif sec["key"] == "T":
            sec["skills"] = plan.skills
        elif sec["key"] == "X":
            sec["rows"] = LC.traceability_rows(plan.requirements, tasks, bp.get("_trace_links") or {})
        elif sec["key"] == "Y":
            sec["summary"] = LC.validation_summary(y.get("issues", []), plan.requirements, tasks,
                                                   bp.get("entities") or [], bp.get("endpoints") or [])


def full_blueprint(plan: ProjectPlan) -> dict:
    """The original blueprint document shape (top-level lists + sections), private keys removed."""
    bp = {k: v for k, v in plan.blueprint.items() if not k.startswith("_")}
    bp.update(requirements=plan.requirements, milestones=[m.model_dump() for m in plan.milestones],
              tasks=[_task_dict(t) for t in plan.tasks], roles=plan.team_roles, skills=plan.skills, risks=plan.risks)
    return bp


def compile_plan(envelopes: Mapping[str, AgentEnvelope], normalize_skills: Optional[SkillNormalizer] = None,
                 preferred_technologies: str = "", ctx: Optional[Mapping] = None) -> ProjectPlan:
    """ctx: {brief: {...}, title, company_name, source_files} -- what the original read from its database."""
    ctx = dict(ctx or {})
    ctx.setdefault("brief", {"preferred_technologies": preferred_technologies})
    prior = {aid: envelopes[aid].model_dump() for aid in AGENT_ORDER if aid in envelopes}
    core = LC.compile_blueprint(prior, ctx)

    issues = [PlanIssue(title=i["issue"], severity=i["severity"], where=i["affected_artifact"], detail=i["explanation"],
                        resolution=i["resolution"]) for i in core["validation"]["issues"]]
    for code, bad in core["_unmatched_requirement_ids"].items():
        issues.append(PlanIssue(title=ADDED_ISSUES[0], severity="medium", where=f"Task {code}",
                                detail=f"requirement_ids {bad} do not exist in the requirements.", resolution="auto-resolved: removed"))

    tasks = [PlanTask(**{k: v for k, v in t.items() if k != "required_skills"},
                      required_skills=[RequiredSkill(**x) for x in t["required_skills"]],
                      workload_hours=EFFORT_HOURS[t["estimated_effort"]]) for t in core["tasks"]]
    if normalize_skills:
        names = sorted({x.name for t in tasks for x in t.required_skills})
        mapped = normalize_skills(names) if names else {}
        for t in tasks:
            for x in t.required_skills:
                if x.name in mapped:
                    x.esco_uri, x.esco_label = mapped[x.name]
    for i, t in enumerate(tasks):
        t.sequence = i + 1
        t.rubric = build_rubric(t)
    uri: Dict[str, Optional[str]] = {}
    for t in tasks:
        for x in t.required_skills:
            uri.setdefault(LC.canonical_skill_name(x.name), x.esco_uri)
    skills = [dict(sk, esco_uri=uri.get(LC.canonical_skill_name(sk["name"]))) for sk in core["skills"]]
    p01 = envelopes["agent_01_product"].output if "agent_01_product" in envelopes else {}
    p11 = envelopes["agent_11_delivery"].output if "agent_11_delivery" in envelopes else {}
    ctx_b = core["sections"][1]["context"]
    blueprint = {k: core[k] for k in ("project", "sections", "diagrams", "endpoints", "entities", "open_decisions",
                                      "conflicts", "validation", "_trace_links")}
    return ProjectPlan(
        summary={k: p01.get(k) for k in ("problem_statement", "target_outcome", "objectives", "success_criteria",
                                         "in_scope", "out_of_scope", "assumptions")},
        requirements=core["requirements"], milestones=[Milestone(**m) for m in core["milestones"]], tasks=tasks,
        team_roles=core["roles"], risks=core["risks"], deliverables=LC.l(p11.get("deliverables")), issues=issues,
        total_workload_hours=sum(t.workload_hours for t in tasks),
        agent_confidence={k: e.confidence for k, e in envelopes.items()}, skills=skills,
        source_facts=ctx_b["source_facts"], derived_recommendations=ctx_b["recommendations"], blueprint=blueprint)
