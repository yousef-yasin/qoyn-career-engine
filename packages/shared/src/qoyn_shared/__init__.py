"""Shared API contracts for QOYN Career Engine (backend <-> frontend).

Project intelligence (Company/Student Portal) contracts: ``qoyn_shared.projects``."""
from .contracts import (API_VERSION, AnalyzeRequest, AnalyzeResponse, AnswerLevel, Citation, ErrorResponse,
                        Evidence, HealthResponse, OccupationMatch, OccupationRef, ProfileRequest,
                        ProfileSkillsResponse, RecommendRequest, RecommendResponse, Requirement, Skill)

__all__ = ["API_VERSION", "AnalyzeRequest", "AnalyzeResponse", "AnswerLevel", "Citation", "ErrorResponse",
           "Evidence", "HealthResponse", "OccupationMatch", "OccupationRef", "ProfileRequest",
           "ProfileSkillsResponse", "RecommendRequest", "RecommendResponse", "Requirement", "Skill"]


from . import projects  # noqa: E402,F401  (Company/Student Portal contracts)
from . import allocation  # noqa: E402,F401  (GET /v1/allocation contract)
