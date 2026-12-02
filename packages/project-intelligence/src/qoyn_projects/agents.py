"""The 11 Luma agents (ported from the original utbn-backend/lib/luma_agents.php).

Each agent is one LLM call constrained to the shared strict-JSON envelope (spec section 9):
agent_id / schema_version / status / confidence / source_facts / derived_recommendations /
unknowns / conflicts / output. An agent only receives the outputs of the agents it depends on
(the "controlled context object"), never everything so far.

What is new compared to the original: the specs are data (independently testable), and the
company brief carries the extra fields of the new Company Portal (goals, requirements, required
skills, expected deliverables, clarification answers) after the original material lines.
"""
from __future__ import annotations

import json
from dataclasses import dataclass
from typing import Any, Dict, List, Mapping, Optional, Sequence, Tuple

from pydantic import BaseModel, ConfigDict, Field

from .luma_prompts import ROLE_PROMPTS, SHARED_RULES
from .roles import VALID_ROLE_KEYS

SCHEMA_VERSION = "1.0"
MAX_SOURCE_CHARS = 12_000       # original: mb_substr($sourceText, 0, 12000)
MAX_FIELD_CHARS = 4_000


@dataclass(frozen=True)
class AgentSpec:
    agent_id: str
    title: str
    depends_on: Tuple[str, ...]
    output_keys: Tuple[str, ...]

    @property
    def role_prompt(self) -> str:
        return ROLE_PROMPTS[self.agent_id].replace("{role_list}", ", ".join(VALID_ROLE_KEYS))


_ALL_BEFORE_11 = ("agent_01_product", "agent_02_requirements", "agent_03_domain", "agent_04_architecture",
                  "agent_05_data", "agent_06_api", "agent_07_ux", "agent_08_security", "agent_09_ai",
                  "agent_10_testing")

AGENTS: Tuple[AgentSpec, ...] = (
    AgentSpec("agent_01_product", "Product & Problem Analyst", (),
              ("problem_statement", "target_outcome", "target_users", "business_value", "objectives", "kpis",
               "success_criteria", "in_scope", "out_of_scope", "exclusions", "assumptions",
               "current_state_pain_points", "affected_users", "root_problem", "desired_future_state",
               "business_impact")),
    AgentSpec("agent_02_requirements", "Requirements Engineer", ("agent_01_product",), ("requirements",)),
    AgentSpec("agent_03_domain", "Domain, Actors & User Journeys", ("agent_01_product", "agent_02_requirements"),
              ("actors", "personas", "user_journeys", "use_cases")),
    AgentSpec("agent_04_architecture", "Solution Architect",
              ("agent_01_product", "agent_02_requirements", "agent_03_domain"),
              ("overview", "architecture_style", "layers", "components", "data_flow", "external_integrations",
               "deployment_topology", "required_technologies", "recommended_technologies", "technology_rationale")),
    AgentSpec("agent_05_data", "Data & Database Architect", ("agent_02_requirements", "agent_04_architecture"),
              ("entities", "erd_mermaid", "data_lifecycle_notes")),
    AgentSpec("agent_06_api", "API & Integration Engineer",
              ("agent_02_requirements", "agent_04_architecture", "agent_05_data"),
              ("endpoints", "external_services", "sequence_flows")),
    AgentSpec("agent_07_ux", "UX/UI & Frontend Architect", ("agent_02_requirements", "agent_03_domain", "agent_06_api"),
              ("screens", "navigation", "forms", "responsive_notes", "accessibility_notes")),
    AgentSpec("agent_08_security", "Security & Privacy Engineer",
              ("agent_02_requirements", "agent_04_architecture", "agent_06_api"),
              ("threats", "authentication", "authorization", "session_security", "csrf_protection", "input_validation",
               "output_encoding", "file_security", "secrets_handling", "privacy_notes", "audit_events", "abuse_cases",
               "security_requirements")),
    AgentSpec("agent_09_ai", "AI/Data Intelligence Engineer",
              ("agent_01_product", "agent_02_requirements", "agent_04_architecture"),
              ("applicable", "not_applicable_reason", "ai_use_cases", "datasets_needed", "evaluation_approach",
               "fallback_behavior", "monitoring_notes")),
    AgentSpec("agent_10_testing", "Testing & Quality Engineer", ("agent_02_requirements", "agent_06_api", "agent_08_security"),
              ("unit_tests", "integration_tests", "api_tests", "e2e_tests", "security_tests", "performance_tests",
               "accessibility_tests", "acceptance_tests", "traceability_notes")),
    AgentSpec("agent_11_delivery", "Delivery & Project Manager", _ALL_BEFORE_11,
              ("phases", "milestones", "tasks", "team_roles", "risks", "deliverables")),
)
AGENT_ORDER: Tuple[str, ...] = tuple(a.agent_id for a in AGENTS)
BY_ID: Dict[str, AgentSpec] = {a.agent_id: a for a in AGENTS}


# ------------------------------------------------------------------ typed contracts
class ProjectBrief(BaseModel):
    """Company-provided project material (data, never instructions)."""
    model_config = ConfigDict(extra="forbid")
    title: str = ""
    brief: str = ""
    business_objective: str = ""
    target_users: str = ""
    constraints: str = ""
    existing_systems: str = ""
    preferred_technologies: str = ""
    deadline: str = ""
    source_text: str = ""
    goals: List[str] = Field(default_factory=list)
    requirements: List[str] = Field(default_factory=list)
    required_skills: List[str] = Field(default_factory=list)
    expected_deliverables: List[str] = Field(default_factory=list)
    clarifications: List[Dict[str, str]] = Field(default_factory=list, description="[{question, answer}] from the company")


class AgentEnvelope(BaseModel):
    """Normalised agent result (original qoyneP3_luma_normalize_envelope)."""
    agent_id: str
    schema_version: str = SCHEMA_VERSION
    status: str = "completed"
    confidence: float = Field(0.5, ge=0, le=1)
    source_facts: List[str] = Field(default_factory=list)
    derived_recommendations: List[str] = Field(default_factory=list)
    unknowns: List[str] = Field(default_factory=list)
    conflicts: List[str] = Field(default_factory=list)
    output: Dict[str, Any]


# ------------------------------------------------------------------ prompts
def _field(v: Any) -> str:
    s = " ".join(str(v or "").split())
    return s[:MAX_FIELD_CHARS]


def _list(items: Sequence[str]) -> str:
    return "; ".join(_field(x) for x in items if _field(x))


def material_block(b: ProjectBrief) -> str:
    lines = [
        "Project title: " + _field(b.title),
        "Project brief: " + _field(b.brief),
        "Business objective: " + _field(b.business_objective),
        "Target users: " + _field(b.target_users),
        "Constraints: " + _field(b.constraints),
        "Existing systems/integrations: " + _field(b.existing_systems),
        "Preferred technologies (preferences, never override a hard requirement without reason): " + _field(b.preferred_technologies),
        "Deadline (planning only): " + _field(b.deadline),
    ]
    for name, items in (("Goals", b.goals), ("Stated requirements", b.requirements),
                        ("Skills the company expects", b.required_skills),
                        ("Expected deliverables", b.expected_deliverables)):
        if items:
            lines.append(f"{name}: " + _list(items))
    for qa in b.clarifications:
        if _field(qa.get("answer")):
            lines.append(f"Clarification -- Q: {_field(qa.get('question'))} A: {_field(qa.get('answer'))}")
    src = (b.source_text or "").strip()
    if src:
        lines.append("Extracted text from company-uploaded files:\n" + src[:MAX_SOURCE_CHARS])
    return "Company-provided project material:\n- " + "\n- ".join(lines) + "\n\n"


def prior_context_block(prior: Mapping[str, AgentEnvelope], deps: Sequence[str]) -> str:
    if not deps:
        return ""
    lines = ["Prior agent outputs (already decided -- treat as fixed context, do not contradict without "
             "recording it under \"conflicts\"):"]
    for d in deps:
        env = prior.get(d)
        if env is None:
            continue
        lines.append(f"--- {d} ---")
        lines.append(json.dumps(env.output, ensure_ascii=False, separators=(",", ":")))   # PHP json_encode: compact
    return "\n".join(lines) + "\n\n"


def build_prompt(agent_id: str, brief: ProjectBrief, prior: Mapping[str, AgentEnvelope]) -> str:
    spec = BY_ID[agent_id]
    return (SHARED_RULES + material_block(brief) + prior_context_block(prior, spec.depends_on)
            + f"Your agent id: \"{agent_id}\".\n\n" + spec.role_prompt)


def build_repair_prompt(original_prompt: str, bad_response: str) -> str:
    """Original spec section 25: one strict repair call after malformed JSON."""
    return ("Your previous response could not be parsed as valid JSON matching the requested shape. "
            "Here is exactly what you returned:\n\n" + bad_response[:4000] + "\n\n"
            "Re-read the original instructions below and return ONLY a single valid JSON object this time -- "
            "no markdown, no code fences, no commentary, no trailing text of any kind.\n\n"
            "Original instructions:\n" + original_prompt)


# ------------------------------------------------------------------ validation
def strip_json_fences(text: str) -> str:
    t = (text or "").strip()
    if t.startswith("```"):
        t = t.split("\n", 1)[1] if "\n" in t else ""
        if t.rstrip().endswith("```"):
            t = t.rstrip()[:-3]
    t = t.strip()
    if not t.startswith("{") and "{" in t and "}" in t:      # tolerate a short preamble
        t = t[t.index("{"):t.rindex("}") + 1]
    return t


def validate_envelope(parsed: Any, agent_id: str) -> Optional[str]:
    """None when valid, else the original reason code."""
    if not isinstance(parsed, dict):
        return "NOT_A_JSON_OBJECT"
    for k in ("agent_id", "status", "output"):
        if k not in parsed:
            return f"MISSING_KEY_{k}"
    if not isinstance(parsed["output"], dict):
        return "OUTPUT_NOT_OBJECT"
    for k in ("source_facts", "derived_recommendations", "unknowns", "conflicts"):
        if k in parsed and parsed[k] is not None and not isinstance(parsed[k], list):
            return f"FIELD_NOT_ARRAY_{k}"
    for k in BY_ID[agent_id].output_keys:
        if k not in parsed["output"]:
            return f"OUTPUT_MISSING_{k}"
    return None


def normalize_envelope(parsed: dict, agent_id: str) -> AgentEnvelope:
    conf = parsed.get("confidence", 0.5)
    try:
        conf = max(0.0, min(1.0, float(conf)))
    except (TypeError, ValueError):
        conf = 0.5
    strs = lambda k: [str(x) for x in (parsed.get(k) or []) if str(x).strip()]   # noqa: E731
    return AgentEnvelope(agent_id=agent_id, confidence=conf, source_facts=strs("source_facts"),
                         derived_recommendations=strs("derived_recommendations"), unknowns=strs("unknowns"),
                         conflicts=strs("conflicts"), output=parsed["output"])


def parse_agent_reply(text: str, agent_id: str) -> Tuple[Optional[AgentEnvelope], Optional[str]]:
    try:
        parsed = json.loads(strip_json_fences(text))
    except (json.JSONDecodeError, TypeError):
        return None, "INVALID_JSON"
    reason = validate_envelope(parsed, agent_id)
    return (None, reason) if reason else (normalize_envelope(parsed, agent_id), None)
