"""Evidence and claims: nothing is asserted without a citable source.

Evidence strengths are *priors*, not calibrated probabilities. They are
fixed, documented constants so that the evaluation harness can measure
calibration (ECE) and replace them with fitted values later.
"""
from __future__ import annotations

import re
from dataclasses import asdict, dataclass, field
from typing import List, Optional

# Prior strength of one piece of evidence that a person HAS a skill.
STRENGTH = {
    "profile_span": 0.60,      # skill named in free text (CV/bio); span quoted
    "declared": 0.50,          # self-declared in a skill list
    "implied": 0.45,           # implied by another evidenced skill (Django -> Python)
    "llm_span": 0.40,          # LLM-proposed mention, span-verified (never unverified)
    "source_requirement": 1.0  # an authoritative source states an occupation requires X
}


@dataclass(frozen=True)
class Evidence:
    kind: str
    source_id: str
    locator: str                 # URI, char span "123-130", or file:line
    quote: str = ""
    strength: float = 0.0
    evidence_type: str = ""      # M4: declared | explicit_list | project_usage | weak_claim | contextual

    def to_dict(self) -> dict:
        return asdict(self)


# M4 evidence-type cues (descriptive only; they do NOT change confidence until human-labelled
# data can calibrate them). English + Arabic.
_USAGE = re.compile(r"\b(built|build|developed|develop|implemented|designed|deployed|created|wrote|written|"
                    r"trained|automated|migrated|optimi[sz]ed|led|delivered|used|using|maintained)\b|"
                    r"(طورت|بنيت|استخدمت|صممت|نفذت|برمجت|أنشأت|دربت|باستخدام|قمت ب)", re.I)
# Fix 1 (CV audit): the bare word "learning" matched "Machine/Deep Learning". Weak-claim cues are
# now multi-word phrases that express limited familiarity, never a single topic word.
_WEAK = re.compile(r"\b(familiar with|basic knowledge|basic understanding|some exposure|exposure to|interested in|"
                   r"currently learning|still learning|learning to|eager to learn|beginner level|beginner in|"
                   r"novice)\b|(لدي إلمام|إلمام ب|مهتم ب|أتعلم|مبتدئ|معرفة أساسية)", re.I)


def evidence_type_for(segment_text: str, list_like: bool) -> str:
    if _WEAK.search(segment_text or ""):
        return "weak_claim"
    if _USAGE.search(segment_text or ""):
        return "project_usage"
    if list_like:
        return "explicit_list"
    return "contextual"


def combine(strengths: List[float]) -> float:
    """Noisy-OR: independent pieces of evidence reinforce but never reach 1.0."""
    p_none = 1.0
    for s in strengths:
        p_none *= (1.0 - max(0.0, min(s, 0.99)))
    return round(1.0 - p_none, 4)


@dataclass
class Claim:
    statement: str
    evidence: List[Evidence] = field(default_factory=list)
    confidence: Optional[float] = None

    def to_dict(self) -> dict:
        return {"statement": self.statement, "confidence": self.confidence,
                "evidence": [e.to_dict() for e in self.evidence]}


import re as _re

_SPAN = _re.compile(r"^(\d+)-(\d+)")


def _span(e: "Evidence"):
    m = _SPAN.match(e.locator or "")
    return (int(m.group(1)), int(m.group(2))) if m else None


def combine_distinct(evidence: List["Evidence"]) -> float:
    """Noisy-OR over DISTINCT text spans (M4).

    Evidence items whose profile spans overlap describe the same words (e.g. the lexical
    match "Python" inside a semantically linked segment, or hierarchy evidence derived from
    it), so they count once at their maximum strength. Items without a span (declared,
    implied) each count as their own cluster.
    """
    clusters: List[List[float]] = []   # [start, end, max_strength]
    loose: List[float] = []
    for e in evidence:
        sp = _span(e)
        if sp is None:
            loose.append(e.strength)
            continue
        for c in clusters:
            if sp[0] < c[1] and c[0] < sp[1]:
                c[0], c[1], c[2] = min(c[0], sp[0]), max(c[1], sp[1]), max(c[2], e.strength)
                break
        else:
            clusters.append([sp[0], sp[1], e.strength])
    return combine([c[2] for c in clusters] + loose)
