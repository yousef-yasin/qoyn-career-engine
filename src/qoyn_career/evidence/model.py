"""Evidence and claims: nothing is asserted without a citable source.

Evidence strengths are *priors*, not calibrated probabilities. They are
fixed, documented constants so that the evaluation harness can measure
calibration (ECE) and replace them with fitted values later.
"""
from __future__ import annotations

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

    def to_dict(self) -> dict:
        return asdict(self)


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
