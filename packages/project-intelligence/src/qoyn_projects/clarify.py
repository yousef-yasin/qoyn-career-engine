"""Missing-information detection for a company brief.

Two sources, both real:
1. completeness of the brief itself, checked deterministically BEFORE any agent runs (a project
   with no description or no deliverables cannot be decomposed reliably);
2. the agents' own "unknowns" (original spec rule 4: missing or ambiguous material goes to
   unknowns instead of being guessed), collected after a run and deduplicated.
The company answers questions; answers are added to the brief as clarifications for the next run.
"""
from __future__ import annotations

import re
from typing import Dict, List, Mapping

from .agents import AGENT_ORDER, AgentEnvelope, ProjectBrief

MIN_BRIEF_CHARS = 80

_CHECKS = (
    ("brief", "Describe the project: what should be built and why?", True),
    ("goals", "What are the project's goals (measurable outcomes)?", True),
    ("expected_deliverables", "What deliverables do you expect at the end (code, report, prototype, ...)?", True),
    ("deadline", "What is the deadline or expected duration?", True),
    ("requirements", "List the key functional requirements the solution must meet.", False),
    ("required_skills", "Which skills or technologies do you expect the team to use?", False),
    ("constraints", "Are there constraints (budget, technology, data access, compliance)?", False),
    ("target_users", "Who will use the result?", False),
)


def brief_questions(b: ProjectBrief) -> List[Dict[str, object]]:
    answered = {re.sub(r"\W+", " ", (qa.get("question") or "").lower()).strip()
                for qa in b.clarifications if (qa.get("answer") or "").strip()}
    out = []
    for field, q, blocking in _CHECKS:
        v = getattr(b, field)
        empty = not v if isinstance(v, list) else not str(v).strip()
        if field == "brief" and not empty and len(b.brief.strip()) < MIN_BRIEF_CHARS and not b.source_text.strip():
            empty, q = True, "The description is very short. Describe the project in more detail (scope, users, expected result)."
        if empty and re.sub(r"\W+", " ", q.lower()).strip() not in answered:
            out.append({"id": f"brief:{field}", "source": "brief_check", "field": field, "question": q, "blocking": blocking})
    return out


def agent_questions(envelopes: Mapping[str, AgentEnvelope], limit: int = 15) -> List[Dict[str, object]]:
    seen, out = set(), []
    for aid in AGENT_ORDER:
        env = envelopes.get(aid)
        for u in (env.unknowns if env else []):
            key = re.sub(r"\W+", " ", u.lower()).strip()
            if key and key not in seen:
                seen.add(key)
                out.append({"id": f"{aid}:{len(out) + 1}", "source": aid, "field": None, "question": u, "blocking": False})
    return out[:limit]
