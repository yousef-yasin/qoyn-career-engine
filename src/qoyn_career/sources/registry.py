"""Source registry: every citation must point at an audited source."""
from __future__ import annotations

import json
from dataclasses import dataclass
from functools import lru_cache
from importlib import resources
from typing import Dict, Tuple


@dataclass(frozen=True)
class Source:
    id: str
    name: str
    publisher: str
    version: str
    url: str
    license: str
    attribution: str
    status: str  # selected | candidate | deferred | rejected
    license_conditions: Tuple[str, ...] = ()
    kind: str = "dataset"
    license_verified: str = "no"

    @property
    def usable(self) -> bool:
        """Only selected, licence-verified data sources may back claims shown to users."""
        return (self.status == "selected" and self.license_verified != "no"
                and self.kind in ("dataset", "user_data"))


class SourceRegistry:
    def __init__(self, sources: Dict[str, Source]):
        self._s = sources

    def get(self, source_id: str) -> Source:
        return self._s[source_id]

    def __contains__(self, source_id: str) -> bool:
        return source_id in self._s

    def usable(self, source_id: str) -> bool:
        return source_id in self._s and self._s[source_id].usable

    def all(self):
        return list(self._s.values())


def registry_from_dict(data: dict) -> SourceRegistry:
    out = {}
    for d in data["sources"]:
        out[d["id"]] = Source(
            id=d["id"], name=d["name"], publisher=d["publisher"], version=d["version"],
            url=d["url"], license=d["license"], attribution=d["attribution"],
            status=d["status"], license_conditions=tuple(d.get("license_conditions", ())),
            kind=d.get("kind", "dataset"), license_verified=d.get("license_verified", "no"))
    return SourceRegistry(out)


@lru_cache(maxsize=1)
def load_registry() -> SourceRegistry:
    txt = resources.files("qoyn_career.data").joinpath("sources.json").read_text("utf-8")
    return registry_from_dict(json.loads(txt))
