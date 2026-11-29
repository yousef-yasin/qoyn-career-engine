"""QOYN Skill Intelligence: skill taxonomy, extraction and gap analysis."""
from .extraction import SkillExtractor, SkillMention, extract_skills
from .gap import SkillGapAnalyzer, analyze_skill_gap, readiness_band
from .roles import RoleCatalog, RoleProfile, load_default_roles
from .taxonomy import Taxonomy, load_default_taxonomy, normalize_term

__version__ = "0.1.0"
__all__ = [
    "SkillExtractor", "SkillMention", "extract_skills",
    "SkillGapAnalyzer", "analyze_skill_gap", "readiness_band",
    "RoleCatalog", "RoleProfile", "load_default_roles",
    "Taxonomy", "load_default_taxonomy", "normalize_term",
]
