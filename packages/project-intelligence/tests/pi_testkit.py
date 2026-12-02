"""Shared test kit. Test-only LLM double (like the original QOYNE_LUMA_TEST_GEMINI_ASK seam): scripted replies,
never used in production code. Plus a real Career Engine on a toy ESCO store."""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
for p in (ROOT / "packages" / "ai-engine" / "src", ROOT / "packages" / "project-intelligence" / "src"):
    if str(p) not in sys.path:
        sys.path.insert(0, str(p))

from qoyn_projects import agents as A          # noqa: E402
from qoyn_projects.llm import LLMResult        # noqa: E402

AGENT_RE = re.compile(r'Your agent id: "(agent_\d\d_\w+)"')

OUTPUTS = {
    "agent_02_requirements": {"requirements": [
        {"key": "FR-1", "type": "FR", "title": "Upload invoices", "description": "Users upload PDF invoices.", "priority": "high",
         "acceptance_criteria": ["PDF accepted"], "source": "source_fact"},
        {"key": "FR-2", "type": "FR", "title": "Extract totals", "description": "Totals are extracted.", "priority": "high",
         "acceptance_criteria": ["Total within 1%"], "source": "source_fact"}]},
    "agent_11_delivery": {
        "phases": [{"key": "P1", "title": "Build", "sequence": 1}],
        "milestones": [{"key": "M1", "title": "API", "sequence": 1, "dependencies": []},
                       {"key": "M2", "title": "Model", "sequence": 2, "dependencies": ["M1"]}],
        "tasks": [
            {"task_code": "T-API", "title": "Upload API", "description": "Build the upload endpoint.", "role_key": "backend_developer",
             "milestone_key": "M1", "priority": "high", "estimated_effort": "medium", "difficulty": "intermediate",
             "dependencies": [], "required_skills": [{"name": "Python", "level": "intermediate", "weight": 2},
                                                     {"name": "SQL", "level": "beginner", "weight": 1}],
             "deliverables": ["REST endpoint"], "acceptance_criteria": ["Accepts PDF uploads", "Rejects files over 10 MB"],
             "requirement_ids": ["FR-1"]},
            {"task_code": "T-ML", "title": "Total extraction", "description": "Train an extractor.", "role_key": "data_scientist",
             "milestone_key": "M2", "estimated_effort": "large", "dependencies": ["T-API"],
             "required_skills": [{"name": "machine learning", "weight": 1}], "acceptance_criteria": ["F1 >= 0.9"],
             "requirement_ids": ["FR-2"]}],
        "team_roles": [{"role_key": "fullstack", "why": "API"}], "risks": [], "deliverables": ["Working prototype"]},
}


def envelope(agent_id, **kw):
    out = OUTPUTS.get(agent_id) or {k: [] for k in A.BY_ID[agent_id].output_keys}
    env = {"agent_id": agent_id, "schema_version": "1.0", "status": "completed", "confidence": 0.8,
           "source_facts": ["fact"], "derived_recommendations": [], "unknowns": kw.get("unknowns", []),
           "conflicts": [], "output": out}
    return json.dumps(env)


class ScriptedLLM:
    """reply(agent_id, attempt_no, prompt) -> LLMResult | str. Default: a valid envelope."""
    name = "scripted"

    def __init__(self, reply=None):
        self.reply, self.calls = reply, []

    def ask(self, prompt, timeout):
        m = AGENT_RE.search(prompt)
        aid = m.group(1) if m else "review"
        n = sum(1 for a, _ in self.calls if a == aid) + 1
        self.calls.append((aid, prompt))
        r = self.reply(aid, n, prompt) if self.reply else None
        if r is None:
            r = envelope(aid)
        return r if isinstance(r, LLMResult) else LLMResult(True, text=r, model=self.name)


def make_toy_engine():
    from qoyn_career.analysis.esco_engine import EscoCareerEngine
    from qoyn_career.kg.esco_store import EscoStore
    sk = [{"uri": "s:" + n, "label": {"en": lab}, "alt": {}, "broader": []} for n, lab in
          [("py", "Python"), ("sql", "SQL"), ("ml", "machine learning"), ("git", "Git"), ("docker", "Docker")]]
    occ = [{"uri": "o:dev", "label": {"en": "software developer"}, "isco_group": "2512.4",
            "essential_skills": ["s:py", "s:sql", "s:git"], "optional_skills": ["s:docker"]},
           {"uri": "o:ds", "label": {"en": "data scientist"}, "isco_group": "2511.4",
            "essential_skills": ["s:ml", "s:py"], "optional_skills": []}]
    return EscoCareerEngine(EscoStore(sk, occ, denylist=frozenset()), None, crosswalk={})
