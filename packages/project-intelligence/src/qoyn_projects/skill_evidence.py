"""Skill evidence model: what is actually recorded about a student's skills, without inventing anything.

Semantics
- An evidence RECORD is one source row (legacy ``user_skills``): skill id + original label, student id, the
  source it came from, the proficiency level *if recorded*, and the verification status *if recorded*.
- Verification is never inferred. A record is VERIFIED only when it carries an explicit ``verified`` = true;
  otherwise it is UNVERIFIED. Legacy QOYN rows carry no verification field, so they are all UNVERIFIED.
- Proficiency is never inferred. A missing or unrecognised level is ``Proficiency.UNKNOWN`` (the raw value is
  kept); it is NOT Beginner.
- Proficiency comes from VERIFIED evidence only. A level written on an unverified record is kept as recorded data
  (``level_raw``, ``proficiency`` of the record) but never becomes the skill's proficiency (``best_known``): an
  unverified skill's proficiency is unknown.
- An unverified record still IS evidence that the skill was recorded (eligibility counts it, always labelled
  unverified); verified evidence ranks above it (see ``eligibility``).
- No record for a skill is ``EvidenceState.NO_RECORD``: "nothing recorded", never "the student lacks it".
  An explicit "does not have this skill" statement does not exist in the legacy data, so it is not modelled.
- Roles/learning paths are not skill evidence: this module only reads skill records.

Numbers: ``PROFICIENCY_SCORE`` exists only for RECORDED levels. There is deliberately no number for an unknown
level; consumers report it as unknown instead of assuming one.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from functools import lru_cache
from enum import Enum
from typing import Dict, Iterable, List, Mapping, Optional, Sequence, Tuple

import re

from .matching import skill_key
from .skill_similarity import _jaccard_half, bounded_in, canonical_skill_name, normalize_role_text, skill_token_set


class Proficiency(str, Enum):
    BEGINNER = "beginner"
    INTERMEDIATE = "intermediate"
    ADVANCED = "advanced"
    UNKNOWN = "unknown"          # a record exists but no (recognised) level was recorded


class Verification(str, Enum):
    VERIFIED = "verified"        # the source row explicitly says so
    UNVERIFIED = "unverified"    # no verification recorded (all legacy rows)


class EvidenceState(str, Enum):
    VERIFIED = "verified"        # at least one verified record
    UNVERIFIED = "unverified"    # only unverified records
    NO_RECORD = "no_record"      # nothing recorded: unknown, not absent


PROFICIENCY_SCORE = {Proficiency.BEGINNER: 50, Proficiency.INTERMEDIATE: 75, Proficiency.ADVANCED: 100}
_ORDER = {Proficiency.UNKNOWN: 0, Proficiency.BEGINNER: 1, Proficiency.INTERMEDIATE: 2, Proficiency.ADVANCED: 3}


def parse_proficiency(raw) -> Proficiency:
    try:
        return Proficiency((raw or "").strip().lower())
    except ValueError:
        return Proficiency.UNKNOWN


def parse_verification(record: Mapping) -> Verification:
    v = record.get("verified")
    return Verification.VERIFIED if v is True or (isinstance(v, (int, str)) and str(v).strip().lower() in ("1", "true")) \
        else Verification.UNVERIFIED


@dataclass(frozen=True)
class SkillEvidenceRecord:
    student_id: int
    skill_id: Optional[int]
    label: str                    # original label, unchanged
    key: str                      # normalised identity (matching.skill_key)
    source: str                   # original source string, unchanged
    level_raw: Optional[str]      # original level value, unchanged (None when not recorded)
    proficiency: Proficiency
    verification: Verification

    def sort_key(self) -> Tuple:
        return (self.key, self.skill_id if self.skill_id is not None else -1, self.source, self.level_raw or "", self.label)


@dataclass(frozen=True)
class SkillEvidenceSummary:
    """All records of one student for one skill identity."""
    key: str
    label: str                                   # label of the first record (deterministic order)
    state: EvidenceState
    best_known: Optional[Proficiency]            # highest level on a VERIFIED record; None if there is none
    has_unknown_level: bool                      # some record carries no (recognised) level
    records: Tuple[SkillEvidenceRecord, ...] = field(default_factory=tuple)


NO_RECORD = SkillEvidenceSummary(key="", label="", state=EvidenceState.NO_RECORD, best_known=None,
                                 has_unknown_level=False, records=())


def normalize_record(student_id: int, row: Mapping) -> SkillEvidenceRecord:
    """One source row -> record. Optional ``esco_uri``: the record's ESCO concept (native QOYN skills); the
    record's identity is then that concept, otherwise the normalised label."""
    label = str(row.get("skill") or "")
    lvl = row.get("level")
    return SkillEvidenceRecord(student_id=student_id, skill_id=row.get("skill_id"), label=label,
                               key=skill_key(label, row.get("esco_uri") or None),
                               source=str(row.get("source") or ""), level_raw=None if lvl is None else str(lvl),
                               proficiency=parse_proficiency(lvl), verification=parse_verification(row))


def summarize(records: Sequence[SkillEvidenceRecord]) -> SkillEvidenceSummary:
    if not records:
        return NO_RECORD
    recs = tuple(sorted(records, key=SkillEvidenceRecord.sort_key))
    known = [r.proficiency for r in recs                       # proficiency: verified records only
             if r.verification is Verification.VERIFIED and r.proficiency is not Proficiency.UNKNOWN]
    return SkillEvidenceSummary(
        key=recs[0].key, label=recs[0].label,
        state=EvidenceState.VERIFIED if any(r.verification is Verification.VERIFIED for r in recs) else EvidenceState.UNVERIFIED,
        best_known=max(known, key=_ORDER.__getitem__) if known else None,
        has_unknown_level=any(r.proficiency is Proficiency.UNKNOWN for r in recs), records=recs)


def normalize_student_evidence(student_id: int, rows: Iterable[Mapping]) -> Dict[str, SkillEvidenceSummary]:
    """Records grouped by skill identity, deterministic (sorted keys, sorted records)."""
    groups: Dict[str, List[SkillEvidenceRecord]] = {}
    for r in rows:
        rec = normalize_record(student_id, r)
        groups.setdefault(rec.key, []).append(rec)
    return {k: summarize(groups[k]) for k in sorted(groups)}


# ------------------------------------------------------------------ matching a requirement to recorded skills
# Match types, from strongest to weakest. Only COUNTED types are evidence for a requirement:
#   exact    -- same canonical skill (incl. the documented aliases, e.g. "ml" = "machine learning")
#   specific -- the recorded skill names the requirement plus a qualifier ("Python (computer programming)" for "Python")
#   broader  -- the recorded skill is a broader name than the requirement ("React" for "React Router"): NOT evidence
#   related  -- at least half the words overlap ("Unity UI Development" vs "Unity UI Event Handling"): NOT evidence
COUNTED_MATCHES = ("exact", "specific")
_GENERIC_ALIAS_TARGETS = {"api"}          # "rest api" -> "api" (legacy alias) is too generic to identify a skill
_NON_SKILL = re.compile(r"[^a-z0-9+#.\s]")


def _canon(s) -> str:
    c = canonical_skill_name(s)
    if c in _GENERIC_ALIAS_TARGETS:
        raw = re.sub(r"\s+", " ", _NON_SKILL.sub(" ", normalize_role_text(s))).strip()
        return raw or c
    return c


@lru_cache(maxsize=65536)
def match_type(requirement: str, label: str) -> Optional[str]:
    a, b = _canon(requirement), _canon(label)
    if not a or not b:
        return None
    if a == b:
        return "exact"
    if len(a) >= 3 and bounded_in(a, b):
        return "specific"
    if len(b) >= 3 and bounded_in(b, a):
        return "broader"
    if _jaccard_half(skill_token_set(a), skill_token_set(b)):
        return "related"
    return None


def counts_for(requirement: str, record: SkillEvidenceRecord, esco_uri: Optional[str] = None) -> bool:
    """A record is evidence for a requirement when it is the same ESCO concept, or its name matches the
    requirement exactly or more specifically."""
    return bool(esco_uri and record.key == esco_uri) or match_type(requirement, record.label) in COUNTED_MATCHES


def evidence_for(evidence: Mapping[str, SkillEvidenceSummary], requirement: str,
                 esco_uri: Optional[str] = None) -> SkillEvidenceSummary:
    """Merged evidence for a requirement: records that count for it (``counts_for``); NO_RECORD if none."""
    recs = [r for s in evidence.values() for r in s.records if counts_for(requirement, r, esco_uri)]
    return summarize(recs)


def related_for(evidence: Mapping[str, SkillEvidenceSummary], requirement: str,
                esco_uri: Optional[str] = None) -> List[Tuple[SkillEvidenceRecord, str]]:
    """Records that only loosely match a requirement (broader/related): shown as hints, never counted."""
    out = []
    for s in evidence.values():
        for r in s.records:
            if counts_for(requirement, r, esco_uri):
                continue
            t = match_type(requirement, r.label)
            if t and t not in COUNTED_MATCHES:
                out.append((r, t))
    return sorted(out, key=lambda x: x[0].sort_key())
