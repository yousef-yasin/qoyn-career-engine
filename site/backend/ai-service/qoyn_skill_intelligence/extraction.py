"""Extract canonical skills from free text (CVs, bios, job descriptions).

Design notes (fixes vs. the legacy ``cv_engine.extract_skills_spacy``):

* Token-boundary matching: "java" no longer fires inside "javascript".
* Longest alias wins at a position: "react native" beats "react".
* Ambiguous one-letter / common-word aliases ("C", "R", "Go", "CV") are only
  accepted from explicit skill lists, never from prose.
* Every hit carries evidence (matched text + character span) so the UI can
  explain *why* a skill was detected.
"""
from __future__ import annotations

import re
from dataclasses import dataclass, field
from typing import Dict, List, Optional

from .taxonomy import Taxonomy, load_default_taxonomy

# A skill mention must not be glued to other word characters or skill symbols.
_LEFT = r"(?<![\w+#])"
_RIGHT = r"(?![\w+#]|\.\w)"


@dataclass
class SkillMention:
    skill_id: str
    name: str
    count: int
    evidence: List[dict] = field(default_factory=list)

    def to_dict(self) -> dict:
        return {"skill_id": self.skill_id, "name": self.name,
                "count": self.count, "evidence": self.evidence}


class SkillExtractor:
    def __init__(self, taxonomy: Optional[Taxonomy] = None, max_evidence: int = 3):
        self.taxonomy = taxonomy or load_default_taxonomy()
        self.max_evidence = max_evidence
        forms: Dict[str, str] = self.taxonomy.surface_forms(include_ambiguous=False)
        self._form_to_id = forms
        # Longest first so alternation prefers the most specific alias.
        ordered = sorted(forms, key=len, reverse=True)
        alternation = "|".join(self._form_pattern(f) for f in ordered)
        self._pattern = re.compile(f"{_LEFT}(?:{alternation}){_RIGHT}", re.IGNORECASE)

    @staticmethod
    def _form_pattern(form: str) -> str:
        # Let a space in an alias match any run of spaces/hyphens ("machine-learning").
        parts = [re.escape(p) for p in form.split(" ")]
        return r"[\s\-]+".join(parts)

    @staticmethod
    def _key(text: str) -> str:
        return re.sub(r"[\s\-]+", " ", text.lower())

    def extract(self, text: str) -> List[SkillMention]:
        """Return skills found in ``text``, most-mentioned first."""
        found: Dict[str, SkillMention] = {}
        for m in self._pattern.finditer(text or ""):
            raw = m.group(0)
            sid = self._form_to_id.get(self._key(raw)) or self.taxonomy.resolve(raw)
            if not sid:
                continue
            mention = found.get(sid)
            if mention is None:
                mention = found[sid] = SkillMention(sid, self.taxonomy.get(sid).name, 0)
            mention.count += 1
            if len(mention.evidence) < self.max_evidence:
                mention.evidence.append({"text": raw, "start": m.start(), "end": m.end()})
        return sorted(found.values(), key=lambda x: (-x.count, x.evidence[0]["start"]))

    def extract_ids(self, text: str) -> List[str]:
        return [m.skill_id for m in self.extract(text)]


def extract_skills(text: str, taxonomy: Optional[Taxonomy] = None) -> List[SkillMention]:
    return SkillExtractor(taxonomy).extract(text)
