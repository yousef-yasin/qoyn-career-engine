"""Skill evidence model: what is actually recorded about a student's skills, without inventing anything.

Semantics
- An evidence RECORD is one source row (legacy ``user_skills``): skill id + original label, student id, the
  source it came from, the proficiency level *if recorded*, and the verification status *if recorded*.
- Verification is never inferred. A record is VERIFIED only when it carries an explicit ``verified`` = true;
  otherwise it is UNVERIFIED. Legacy QOYN rows carry no verification field, so they are all UNVERIFIED.
- Proficiency is never inferred. A missing or unrecognised level is ``Proficiency.UNKNOWN`` (the raw value is
  kept); it is NOT Beginner.
- No record for a skill is ``EvidenceState.NO_RECORD``: "nothing recorded", never "the student lacks it".
  An explicit "does not have this skill" statement does not exist in the legacy data, so it is not modelled.
- Roles/learning paths are not skill evidence: this module only reads skill records.

Scoring bridge (kept separate and explicit): the current optimiser needs a number per (student, skill).
``scoring_level`` maps a summary to that number; an unknown level uses the documented
``UNKNOWN_LEVEL_SCORING_ASSUMPTION`` (same value the optimiser always used), and NO_RECORD contributes 0 to
scores. Those are scoring policies of the current model, not facts about the student.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from enum import Enum
from typing import Dict, Iterable, List, Mapping, Optional, Sequence, Tuple

from .matching import skill_key
from .skill_similarity import skill_names_similar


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
UNKNOWN_LEVEL_SCORING_ASSUMPTION = 50   # scoring policy for a record with unknown level (NOT a recorded level)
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
    best_known: Optional[Proficiency]            # highest RECORDED level; None if every record is UNKNOWN
    has_unknown_level: bool
    records: Tuple[SkillEvidenceRecord, ...] = field(default_factory=tuple)


NO_RECORD = SkillEvidenceSummary(key="", label="", state=EvidenceState.NO_RECORD, best_known=None,
                                 has_unknown_level=False, records=())


def normalize_record(student_id: int, row: Mapping) -> SkillEvidenceRecord:
    label = str(row.get("skill") or "")
    lvl = row.get("level")
    return SkillEvidenceRecord(student_id=student_id, skill_id=row.get("skill_id"), label=label, key=skill_key(label),
                               source=str(row.get("source") or ""), level_raw=None if lvl is None else str(lvl),
                               proficiency=parse_proficiency(lvl), verification=parse_verification(row))


def summarize(records: Sequence[SkillEvidenceRecord]) -> SkillEvidenceSummary:
    if not records:
        return NO_RECORD
    recs = tuple(sorted(records, key=SkillEvidenceRecord.sort_key))
    known = [r.proficiency for r in recs if r.proficiency is not Proficiency.UNKNOWN]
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


def evidence_for(evidence: Mapping[str, SkillEvidenceSummary], requirement: str) -> SkillEvidenceSummary:
    """Merged evidence for a requirement name (same fuzzy identity rule the optimiser uses); NO_RECORD if none."""
    recs = [r for s in evidence.values() for r in s.records if skill_names_similar(requirement, r.label)]
    return summarize(recs)


def scoring_level(summary: SkillEvidenceSummary) -> int:
    """Numeric level used by the current optimiser (0..100). Policy, not fact:
    best recorded level; if only unknown levels were recorded -> UNKNOWN_LEVEL_SCORING_ASSUMPTION;
    NO_RECORD -> 0 (contributes nothing to scores; it does NOT mean the student lacks the skill)."""
    if summary.state is EvidenceState.NO_RECORD:
        return 0
    known = PROFICIENCY_SCORE[summary.best_known] if summary.best_known else 0
    return max(known, UNKNOWN_LEVEL_SCORING_ASSUMPTION if summary.has_unknown_level else 0)
