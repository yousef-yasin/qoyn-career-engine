"""Skill taxonomy: canonical skills, aliases, and relations between skills.

The taxonomy is the single source of truth for what a "skill" is. Every
other module talks in canonical skill ids (e.g. ``"machine_learning"``),
never in raw user strings.
"""
from __future__ import annotations

import json
import re
from dataclasses import dataclass, field
from functools import lru_cache
from importlib import resources
from typing import Dict, FrozenSet, Iterable, List, Optional, Set

# Separators QOYN users actually type, including the Arabic comma.
_LIST_SEPARATORS = re.compile(r"[,\n\r;|،]+")


def normalize_term(term: object) -> str:
    """Lower-case and collapse whitespace while keeping skill punctuation (+ # . /)."""
    s = str(term or "").strip().lower()
    s = s.replace("_", " ")
    s = re.sub(r"[^\w+#./\- ]", " ", s)
    s = re.sub(r"\s+", " ", s)
    return s.strip(" .-/")


@dataclass(frozen=True)
class Skill:
    id: str
    name: str
    category: str
    aliases: tuple = ()
    ambiguous_aliases: tuple = ()
    implies: tuple = ()
    related: tuple = ()


@dataclass
class Taxonomy:
    skills: Dict[str, Skill]
    version: str = "unversioned"
    _alias_index: Dict[str, str] = field(default_factory=dict, repr=False)
    _ambiguous: Set[str] = field(default_factory=set, repr=False)

    def __post_init__(self) -> None:
        for sid, sk in self.skills.items():
            for ref in sk.implies + sk.related:
                if ref not in self.skills:
                    raise ValueError(f"skill {sid!r} references unknown skill {ref!r}")
            terms = [sid, sk.name, *sk.aliases]
            for t in terms:
                self._register(normalize_term(t), sid)
            for t in sk.ambiguous_aliases:
                n = normalize_term(t)
                self._register(n, sid)
                self._ambiguous.add(n)

    def _register(self, term: str, sid: str) -> None:
        if not term:
            return
        existing = self._alias_index.get(term)
        if existing and existing != sid:
            raise ValueError(f"alias {term!r} maps to both {existing!r} and {sid!r}")
        self._alias_index[term] = sid

    # ----- lookup -------------------------------------------------------
    def resolve(self, term: object) -> Optional[str]:
        """Map a user-typed skill string to a canonical id, or None."""
        n = normalize_term(term)
        if n in self._alias_index:
            return self._alias_index[n]
        # tolerate "-" vs " " differences, e.g. "machine-learning"
        alt = n.replace("-", " ")
        return self._alias_index.get(alt)

    def get(self, skill_id: str) -> Skill:
        return self.skills[skill_id]

    def surface_forms(self, include_ambiguous: bool = False) -> Dict[str, str]:
        """All matchable strings -> skill id (used by the text extractor)."""
        if include_ambiguous:
            return dict(self._alias_index)
        return {t: s for t, s in self._alias_index.items() if t not in self._ambiguous}

    # ----- relations ----------------------------------------------------
    def closure(self, skill_ids: Iterable[str]) -> FrozenSet[str]:
        """Skills plus everything they transitively imply (React -> JavaScript)."""
        out: Set[str] = set()
        stack = list(skill_ids)
        while stack:
            sid = stack.pop()
            if sid in out or sid not in self.skills:
                continue
            out.add(sid)
            stack.extend(self.skills[sid].implies)
        return frozenset(out)

    def related_to(self, skill_id: str) -> FrozenSet[str]:
        """Symmetric 'related' neighbours of a skill."""
        direct = set(self.skills[skill_id].related)
        reverse = {s.id for s in self.skills.values() if skill_id in s.related}
        return frozenset(direct | reverse)

    def split_and_resolve(self, value: object) -> tuple[List[str], List[str]]:
        """Parse a declared-skills list/string -> (canonical ids, unrecognized terms)."""
        if value is None:
            return [], []
        raw = value if isinstance(value, (list, tuple)) else _LIST_SEPARATORS.split(str(value))
        known: List[str] = []
        unknown: List[str] = []
        for item in raw:
            n = normalize_term(item)
            if len(n) < 1:
                continue
            sid = self.resolve(n)
            if sid:
                if sid not in known:
                    known.append(sid)
            elif n not in unknown:
                unknown.append(n)
        return known, unknown


def _skill_from_dict(d: dict) -> Skill:
    return Skill(
        id=d["id"],
        name=d["name"],
        category=d.get("category", "uncategorized"),
        aliases=tuple(d.get("aliases", ())),
        ambiguous_aliases=tuple(d.get("ambiguous_aliases", ())),
        implies=tuple(d.get("implies", ())),
        related=tuple(d.get("related", ())),
    )


def taxonomy_from_dict(data: dict) -> Taxonomy:
    skills = {d["id"]: _skill_from_dict(d) for d in data["skills"]}
    return Taxonomy(skills=skills, version=data.get("version", "unversioned"))


@lru_cache(maxsize=1)
def load_default_taxonomy() -> Taxonomy:
    text = resources.files("qoyn_skill_intelligence.data").joinpath("taxonomy.json").read_text("utf-8")
    return taxonomy_from_dict(json.loads(text))
