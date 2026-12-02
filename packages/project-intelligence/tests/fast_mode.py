"""FAST_TEST_MODE: deterministic, schema-valid fixture replies for the 11 agents and the reviewer.

TEST-ONLY. This module lives under tests/ (not in the installed qoyn_projects package), production's
``client_from_env`` has no provider that can reach it, and ``FastModeLLM`` refuses to start unless
QOYN_FAST_TEST_MODE=1 and QOYN_ENV is not production. Its outputs are fixtures: they prove wiring,
contracts and workflow behaviour, never the quality of real LLM output.
"""
import json
import os
import re

from pi_testkit import AGENT_RE           # noqa: F401  (same agent-id seam as the scripted double)
from qoyn_projects import agents as A
from qoyn_projects.llm import LLMResult

PRODUCTION_ENVS = {"production", "prod", "live"}


class FastModeRefused(RuntimeError):
    pass


def ensure_fast_mode_allowed(env=None) -> None:
    env = os.environ if env is None else env
    if (env.get("QOYN_ENV") or "").strip().lower() in PRODUCTION_ENVS:
        raise FastModeRefused("FAST_TEST_MODE is never allowed when QOYN_ENV is production")
    if env.get("QOYN_FAST_TEST_MODE") != "1":
        raise FastModeRefused("FAST_TEST_MODE requires QOYN_FAST_TEST_MODE=1 (tests only)")


# A realistic synthetic project (small clinic booking). Agent 11 decomposes it into student tasks and
# deliberately includes one non-canonical role and one dangling dependency so the compiler's original
# repair rules are exercised.
FAST_OUTPUTS = {
    "agent_01_product": {
        "problem_statement": "Phone booking causes double bookings and untracked no-shows.",
        "target_outcome": "Patients self-book; the clinic sees and reduces no-shows.",
        "target_users": "Patients and receptionists", "business_value": "Fewer lost slots.",
        "objectives": ["Online self-booking", "No-show tracking"],
        "kpis": [{"name": "No-show rate", "target": "-20% in 3 months"}], "success_criteria": ["Zero double bookings"],
        "in_scope": ["Booking", "No-show tracking"], "out_of_scope": ["Billing"], "exclusions": [],
        "assumptions": ["One clinic location"], "current_state_pain_points": ["Double bookings"],
        "affected_users": ["Patients", "Receptionists"], "root_problem": "No shared, locked slot calendar.",
        "desired_future_state": "A locked online calendar.", "business_impact": "Recovered appointment revenue."},
    "agent_03_domain": {
        "actors": [{"name": "Patient", "description": "Books visits", "responsibilities": ["Book", "Cancel"]},
                   {"name": "Receptionist", "description": "Runs the front desk", "permissions": ["Mark no-shows"]}],
        "personas": [{"name": "Busy parent", "goals": ["Book after hours"], "pain_points": ["Phone queues"]}],
        "user_journeys": [{"name": "Book a visit", "actor": "Patient", "steps": ["Pick slot", "Confirm"]}],
        "use_cases": [{"name": "Book slot", "actor": "Patient", "happy_path": ["Choose", "Confirm"], "related_requirements": ["FR-1"]}]},
    "agent_04_architecture": {
        "overview": "Web front end over a REST API and a relational database.", "architecture_style": "Layered monolith",
        "layers": [{"name": "API", "description": "REST endpoints"}],
        "components": [{"name": "Web UI", "connects_to": ["Booking API"]}, {"name": "Booking API", "connects_to": ["Database"]},
                       {"name": "Database"}],
        "data_flow": ["UI -> API -> DB"], "external_integrations": [], "deployment_topology": "Single VM",
        "required_technologies": ["Python", "PostgreSQL"], "recommended_technologies": ["Docker"],
        "technology_rationale": "Matches the clinic's existing skills."},
    "agent_05_data": {
        "entities": [{"name": "Slot", "purpose": "A bookable 20-minute period", "attributes": [{"name": "starts_at", "type": "timestamp", "required": True}]},
                     {"name": "Booking", "purpose": "A patient's reservation of a slot",
                      "attributes": [{"name": "slot_id", "type": "int", "required": True}],
                      "foreign_keys": [{"field": "slot_id", "references_entity": "Slot"}]}],
        "erd_mermaid": "erDiagram\n  Slot ||--o| Booking : reserves", "data_lifecycle_notes": "Bookings kept 2 years."},
    "agent_06_api": {
        "endpoints": [{"method": "POST", "path": "/bookings", "purpose": "Book a free slot", "requirement_ids": ["FR-1"],
                       "related_entities": ["Booking"], "success_responses": [{"code": "201", "description": "booked"}],
                       "error_responses": [{"code": "409", "description": "slot taken"}]},
                      {"method": "POST", "path": "/bookings/{id}/no-show", "purpose": "Receptionist marks a no-show",
                       "requirement_ids": ["FR-2"], "related_entities": ["Booking"]}],
        "external_services": [], "sequence_flows": []},
    "agent_07_ux": {
        "screens": [{"name": "Slot picker", "purpose": "Choose a free slot", "user": "Patient", "empty_state": "No free slots this week"},
                    {"name": "Front desk", "purpose": "Today's bookings and no-shows", "user": "Receptionist"}],
        "navigation": ["Home -> Slot picker"], "forms": [], "responsive_notes": "Mobile first.", "accessibility_notes": "WCAG 2.1 AA."},
    "agent_08_security": {
        "threats": [{"name": "Data exposure", "description": "Patient data leaks", "mitigation": "Role-based access"}],
        "authentication": "Email login for staff", "authorization": "Receptionists only see their clinic",
        "session_security": "", "csrf_protection": "", "input_validation": "Server-side validation", "output_encoding": "",
        "file_security": "", "secrets_handling": "Environment variables", "privacy_notes": "Patient data stays private; minimal fields.",
        "audit_events": ["no-show marked"], "abuse_cases": [], "security_requirements": ["Encrypt data at rest"]},
    "agent_09_ai": {"applicable": True, "not_applicable_reason": "",
                    "ai_use_cases": [{"name": "No-show risk", "inputs": "booking history", "outputs": "risk score",
                                      "model_approach": "logistic regression baseline"}],
                    "datasets_needed": ["Past bookings with attendance"], "evaluation_approach": "Beat the base rate",
                    "fallback_behavior": "No score shown", "monitoring_notes": ""},
    "agent_10_testing": {
        "unit_tests": ["slot locking"], "integration_tests": [], "api_tests": ["double booking returns 409"], "e2e_tests": [],
        "security_tests": ["patient data privacy review"], "performance_tests": [], "accessibility_tests": [],
        "acceptance_tests": [{"requirement_ref": "FR-1", "method": "Book the same slot twice", "expected_result": "second gets 409"}],
        "traceability_notes": ""},
    "agent_02_requirements": {"requirements": [
        {"key": "FR-1", "type": "FR", "title": "Book a slot", "description": "Patients book a free 20-minute slot.",
         "priority": "high", "acceptance_criteria": ["No double booking"], "source": "source_fact"},
        {"key": "FR-2", "type": "FR", "title": "Track no-shows", "description": "Receptionist marks no-shows.",
         "priority": "medium", "acceptance_criteria": ["Monthly no-show rate"], "source": "source_fact"},
        {"key": "NFR-1", "type": "NFR", "title": "Privacy", "description": "Patient data stays private.",
         "priority": "high", "acceptance_criteria": ["OWASP review"], "source": "source_fact"}]},
    "agent_11_delivery": {
        "phases": [{"key": "P1", "title": "Build", "sequence": 1}],
        "milestones": [{"key": "M1", "title": "Booking core", "sequence": 1, "dependencies": []},
                       {"key": "M2", "title": "Hardening and insight", "sequence": 2, "dependencies": ["M1"]}],
        "tasks": [
            {"task_code": "T-DB", "title": "Booking database schema", "description": "Design slots and bookings tables.",
             "role_key": "fullstack", "milestone_key": "M1", "priority": "high", "estimated_effort": "small",
             "difficulty": "beginner", "dependencies": [],
             "required_skills": [{"name": "SQL", "level": "intermediate", "weight": 2}, {"name": "Python", "weight": 1}],
             "deliverables": ["Migration scripts"],
             "acceptance_criteria": ["slot rows are locked before booking", "migrations run on PostgreSQL"],
             "requirement_ids": ["FR-1"]},
            {"task_code": "T-API", "title": "Booking REST API", "description": "Endpoints to book and cancel slots.",
             "role_key": "backend_developer", "milestone_key": "M1", "priority": "high", "estimated_effort": "medium",
             "dependencies": ["T-DB"], "required_skills": [{"name": "Python", "weight": 2}, {"name": "Git", "weight": 1}],
             "deliverables": ["REST endpoints", "API tests"],
             "acceptance_criteria": ["double booking returns 409", "cancellation frees the slot"], "requirement_ids": ["FR-1"]},
            {"task_code": "T-SEC", "title": "Security review", "description": "Review the app against OWASP Top 10.",
             "role_key": "pentester", "milestone_key": "M2", "estimated_effort": "small", "dependencies": ["T-API"],
             "required_skills": [{"name": "Docker", "weight": 1}], "deliverables": ["Findings report"],
             "acceptance_criteria": ["findings mapped to OWASP Top 10"], "requirement_ids": ["NFR-1"]},
            {"task_code": "T-NOSHOW", "title": "No-show prediction", "description": "Model the no-show risk.",
             "role_key": "data_scientist", "milestone_key": "M2", "estimated_effort": "medium",
             "dependencies": ["T-API", "T-GHOST"], "required_skills": [{"name": "machine learning", "weight": 1}],
             "deliverables": ["Notebook"], "acceptance_criteria": ["model beats the base rate"], "requirement_ids": ["FR-2"]}],
        "team_roles": [{"role_key": "fullstack", "why": "core"}, {"role_key": "pentester", "why": "privacy"}],
        "risks": [{"name": "Too little attendance history", "probability": "medium", "impact": "high",
                   "mitigation": "Ship booking first; model later"}],
        "deliverables": ["Working booking app"]},
}


def fixture_output(agent_id: str) -> dict:
    if agent_id in FAST_OUTPUTS:
        return FAST_OUTPUTS[agent_id]
    # schema-valid placeholder: every output key the original agent must return, tagged with its producer
    return {k: [{"key": f"{agent_id[6:8]}-{k}-1", "fixture_of": agent_id}] for k in A.BY_ID[agent_id].output_keys}


def fixture_envelope(agent_id: str) -> str:
    return json.dumps({"agent_id": agent_id, "schema_version": "1.0", "status": "completed", "confidence": 0.8,
                       "source_facts": [f"fixture fact for {agent_id}"], "derived_recommendations": [],
                       "unknowns": [], "conflicts": [], "output": fixture_output(agent_id)})


_CRIT = re.compile(r"^- (AC\d+): (.+)$", re.M)


def fixture_review(prompt: str) -> str:
    """Deterministic reviewer: a criterion is 'met' only when its wording appears in the submission,
    quoting that wording; otherwise 'not_met' with no quote. Exercises the verbatim-quote gate."""
    sub = prompt.split("\nSubmission:\n", 1)[-1].lower()
    out = []
    for cid, desc in _CRIT.findall(prompt):
        hit = desc.strip().lower() in sub
        out.append({"id": cid, "status": "met" if hit else "not_met", "quotes": [desc.strip()] if hit else [],
                    "rationale": "fixture"})
    return json.dumps({"criteria": out})


class FastModeLLM:
    name = "fast-test-mode:fixture"
    default_timeout = 5

    def __init__(self, env=None):
        ensure_fast_mode_allowed(env)
        self.calls = []

    def ask(self, prompt, timeout):
        m = AGENT_RE.search(prompt)
        aid = m.group(1) if m else "review"
        self.calls.append((aid, prompt))
        text = fixture_envelope(aid) if m else fixture_review(prompt)
        return LLMResult(True, text=text, model=self.name)
