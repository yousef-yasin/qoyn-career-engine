"""Minimal skill knowledge graph built from ESCO (in-memory, dependency-free).

Nodes: ESCO skills and occupations (with en/ar labels).
Edges: occupation -essential|optional-> skill;  canonical id -same_as-> ESCO skill.
The interface (``requirements``, ``esco_for``, ``canonical_for``) is what a
future graph store (e.g. Neo4j / RDF) must implement.
"""
from __future__ import annotations

import json
from dataclasses import dataclass
from functools import lru_cache
from importlib import resources
from typing import Dict, List, Optional, Set


@dataclass(frozen=True)
class Requirement:
    skill_uri: str
    label: str
    relation: str   # essential | optional


@dataclass(frozen=True)
class Occupation:
    uri: str
    key: str
    labels: dict
    isco_group: Optional[str]
    requirements: tuple


class SkillGraph:
    def __init__(self, data: dict):
        self.source_id = data.get("source_id", "esco")
        self.version = data.get("esco_version", "unknown")
        self.skill_labels: Dict[str, dict] = {u: s["labels"] for u, s in data["skills"].items()}
        self._same_as: Dict[str, List[str]] = {
            cid: [m["esco_uri"] for m in links] for cid, links in data["crosswalk"].items()}
        self._canonical: Dict[str, str] = {
            u: cid for cid, uris in self._same_as.items() for u in uris}
        self.occupations: Dict[str, Occupation] = {}
        for uri, o in data["occupations"].items():
            reqs = tuple(Requirement(s["uri"], s["title"], "essential") for s in o["essential_skills"]) + \
                   tuple(Requirement(s["uri"], s["title"], "optional") for s in o["optional_skills"])
            self.occupations[o["key"]] = Occupation(uri, o["key"], o["labels"], o.get("isco_group"), reqs)

    def occupation(self, key_or_uri: str) -> Optional[Occupation]:
        if key_or_uri in self.occupations:
            return self.occupations[key_or_uri]
        return next((o for o in self.occupations.values() if o.uri == key_or_uri), None)

    def esco_for(self, canonical_id: str) -> List[str]:
        return self._same_as.get(canonical_id, [])

    def canonical_for(self, esco_uri: str) -> Optional[str]:
        return self._canonical.get(esco_uri)

    def assessable(self, occ: Occupation) -> Set[str]:
        """Requirement URIs we can detect at all (i.e. present in the crosswalk)."""
        return {r.skill_uri for r in occ.requirements if r.skill_uri in self._canonical}

    def label(self, uri: str, lang: str = "en") -> str:
        lab = self.skill_labels.get(uri, {})
        return lab.get(lang) or lab.get("en") or uri


@lru_cache(maxsize=1)
def load_esco_graph() -> SkillGraph:
    txt = resources.files("qoyn_career.data").joinpath("esco_sample.json").read_text("utf-8")
    return SkillGraph(json.loads(txt))
