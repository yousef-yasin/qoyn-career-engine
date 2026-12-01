"""HTTP API contracts between the backend (apps/backend) and any frontend.

These models describe the JSON that crosses the network. They mirror the AI engine's
existing outputs field-for-field (see packages/ai-engine/src/qoyn_career/analysis/esco_engine.py);
the engine itself does NOT import this package, so it stays usable on its own.

Change policy: adding an optional field is backwards compatible; renaming/removing a field or
changing its type is a breaking change and needs a new API version prefix (/v2) plus an update of
docs/API_CONTRACTS.md and packages/shared/schemas/openapi.json.
"""
from __future__ import annotations

from typing import Dict, List, Literal, Optional

from pydantic import BaseModel, ConfigDict, Field

API_VERSION = "v1"
Lang = Literal["en", "ar"]
Scoring = Literal["bm25", "bm25+onet", "coverage", "idf_coverage"]
MAX_TEXT_CHARS = 50_000


class _Model(BaseModel):
    # Responses ignore unknown engine fields; requests reject unknown fields (typos surface early).
    model_config = ConfigDict(extra="ignore")


class _Request(BaseModel):
    model_config = ConfigDict(extra="forbid")


# ------------------------------------------------------------------ requests
class ProfileRequest(_Request):
    text: str = Field("", max_length=MAX_TEXT_CHARS, description="Free-text profile / CV text (en or ar).")
    declared_skills: List[str] = Field(default_factory=list, description="Skills the user declared explicitly.")
    lang: Lang = Field("en", description="Language for returned labels.")


class RecommendRequest(ProfileRequest):
    top_k: int = Field(10, ge=1, le=100)
    scoring: Scoring = Field("bm25", description="bm25 is the default; bm25+onet is opt-in (see engine docs).")


class AnalyzeRequest(ProfileRequest):
    occupation_uri: str = Field(..., min_length=1, description="ESCO occupation URI.")


# ------------------------------------------------------------------ shared pieces
class Evidence(_Model):
    kind: str = Field(..., description="profile_span | declared | label_match | alt_label_match | semantic_link | hierarchy ...")
    source_id: str
    locator: str = Field(..., description="Character span 'start-end' in the submitted text, or a URI.")
    quote: str = ""
    strength: float
    evidence_type: str = ""


class Citation(_Model):
    source_id: str
    attribution: str
    url: str


# ------------------------------------------------------------------ /v1/profile/skills
class Skill(_Model):
    esco_uri: str
    label: str
    also_matches: List[str] = Field(default_factory=list, description="Equivalent/implied ESCO concepts folded into this entry.")
    confidence: float
    demonstrated: bool
    explicit: bool
    status: Literal["explicit", "inferred"]
    cautions: List[str] = Field(default_factory=list)
    evidence: List[Evidence] = Field(default_factory=list)


class ProfileSkillsResponse(_Model):
    skills: List[Skill]
    distinct_skills: int
    linked_concepts: int
    calibration_domain: str


# ------------------------------------------------------------------ /v1/occupations/recommend
class OccupationMatch(_Model):
    occupation_uri: str
    label: str
    isco_group: Optional[str] = None
    score: float
    essential_demonstrated: int
    essential_total: int
    sources: List[str]
    onet_tech_matched: Optional[List[str]] = None


class AnswerLevel(_Model):
    answer_level: Literal["exact", "family", "abstain"]
    top1_margin: float
    family_isco4: Optional[str] = None
    family_share_top10: float
    answer_reason: str
    top1_demonstrated_essentials: int = 0
    equally_consistent_in_family: Optional[List[str]] = None
    equally_consistent_count: Optional[int] = None


class RecommendResponse(_Model):
    abstained: bool = Field(..., description="True when the profile has too little evidence; occupations is then empty.")
    answer: Optional[AnswerLevel] = Field(None, description="How confidently the engine names the top result.")
    occupations: List[OccupationMatch]


# ------------------------------------------------------------------ /v1/occupations/analyze
class OccupationRef(_Model):
    uri: str
    label: str
    isco_group: Optional[str] = None


class Requirement(_Model):
    esco_uri: str
    label: str
    relation: Literal["essential", "optional"]
    status: Literal["demonstrated", "weak_evidence", "not_demonstrated"]
    confidence: Optional[float] = None
    evidence: List[Evidence] = Field(default_factory=list)


class AnalyzeResponse(_Model):
    ok: bool = True
    occupation: OccupationRef
    verdict: Literal["assessed", "insufficient_evidence"]
    expected_coverage: float
    counts: Dict[str, int]
    gaps: List[str]
    requirements: List[Requirement]
    linked_skills: int
    distinct_skills: int
    linker: str
    citations: List[Citation]
    caveats: List[str]


# ------------------------------------------------------------------ service
class HealthResponse(_Model):
    status: Literal["ok"]
    api_version: str = API_VERSION
    engine_loaded: bool
    linker: Optional[str] = Field(None, description="Linker in use once loaded (e.g. rrf:e5-base, rrf-small, or null = lexical-only).")


class ErrorResponse(_Model):
    error: str = Field(..., description="Machine-readable code, e.g. UNKNOWN_OCCUPATION, ENGINE_UNAVAILABLE.")
    detail: str = ""
