"""Role profiles: which skills a target role requires and how much each matters."""
from __future__ import annotations

import json
from dataclasses import dataclass
from functools import lru_cache
from importlib import resources
from typing import Dict, List, Optional

from .taxonomy import Taxonomy, load_default_taxonomy

DEFAULT_WEIGHTS = {"core": 3.0, "important": 2.0, "nice_to_have": 1.0}


@dataclass(frozen=True)
class Requirement:
    skill_id: str
    importance: str
    weight: float


@dataclass(frozen=True)
class RoleProfile:
    key: str
    title: str
    requirements: tuple  # of Requirement

    @property
    def total_weight(self) -> float:
        return sum(r.weight for r in self.requirements)


class RoleCatalog:
    def __init__(self, roles: Dict[str, RoleProfile]):
        self._roles = roles

    def get(self, key: str) -> Optional[RoleProfile]:
        return self._roles.get((key or "").strip().lower())

    def keys(self) -> List[str]:
        return sorted(self._roles)

    def __iter__(self):
        return iter(self._roles.values())


def catalog_from_dict(data: dict, taxonomy: Taxonomy) -> RoleCatalog:
    weights = {**DEFAULT_WEIGHTS, **data.get("importance_weights", {})}
    roles: Dict[str, RoleProfile] = {}
    for r in data["roles"]:
        reqs = []
        for q in r["requirements"]:
            sid = taxonomy.resolve(q["skill"])
            if sid is None:
                raise ValueError(f"role {r['key']!r} requires unknown skill {q['skill']!r}")
            imp = q.get("importance", "important")
            weight = float(q.get("weight", weights[imp]))
            reqs.append(Requirement(sid, imp, weight))
        roles[r["key"].lower()] = RoleProfile(r["key"].lower(), r.get("title", r["key"]), tuple(reqs))
    return RoleCatalog(roles)


@lru_cache(maxsize=1)
def load_default_roles() -> RoleCatalog:
    text = resources.files("qoyn_skill_intelligence.data").joinpath("roles.json").read_text("utf-8")
    return catalog_from_dict(json.loads(text), load_default_taxonomy())
