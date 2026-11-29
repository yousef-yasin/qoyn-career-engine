"""O*NET 31.0 technology skills joined to ESCO occupations via the official crosswalk.

Includes information from the O*NET 31.0 Database by USDOL/ETA, used under CC BY 4.0.
Crosswalk: ESCO-O*NET (ESCO Secretariat with USDOL/ETA, v1, Sep-22; ESCO v1.1.0 side).
"""
from __future__ import annotations

import csv
import os
from dataclasses import dataclass, field
from pathlib import Path
from typing import Dict, Iterable, List, Optional, Set

DATA = Path(os.environ.get("QOYN_DATA_DIR", Path(__file__).resolve().parents[3] / "data"))
USE_MATCH_TYPES = ("exactMatch", "closeMatch")   # broad/narrow excluded: different granularity


def _crosswalk_rows(path: Path) -> List[dict]:
    with open(path, encoding="utf-8-sig") as f:
        lines = f.read().splitlines()
    start = next(i for i, l in enumerate(lines) if l.startswith("O*NET Id,"))
    return list(csv.DictReader(lines[start:]))


@dataclass
class OnetTech:
    """ESCO occupation URI -> canonical tech skill ids (via qoyn-skill-intelligence aliases)."""
    by_esco: Dict[str, Set[str]] = field(default_factory=dict)
    hot: Dict[str, Set[str]] = field(default_factory=dict)
    stats: dict = field(default_factory=dict)

    def skills_for(self, esco_uri: str) -> Set[str]:
        return self.by_esco.get(esco_uri, set())


def build(esco_occupations: Iterable[str], resolve, data_dir: Path = DATA) -> OnetTech:
    """``resolve(term) -> canonical id | None`` (exact alias resolution only, no guessing)."""
    esco_occ = set(esco_occupations)
    cw = _crosswalk_rows(data_dir / "crosswalks" / "esco_onet.csv")
    onet_to_esco: Dict[str, Set[str]] = {}
    match_types: Dict[str, int] = {}
    for r in cw:
        mt = (r.get("Type of Match") or "").strip()
        match_types[mt] = match_types.get(mt, 0) + 1
        if mt in USE_MATCH_TYPES and r["ESCO or ISCO URI"] in esco_occ:
            onet_to_esco.setdefault(r["O*NET Id"], set()).add(r["ESCO or ISCO URI"])
    tech: Dict[str, Set[str]] = {}
    hot: Dict[str, Set[str]] = {}
    examples = resolved = 0
    with open(data_dir / "onet" / "31.0" / "software_skills.csv", encoding="utf-8-sig") as f:
        for row in csv.DictReader(f):
            examples += 1
            sid = resolve(row["Workplace Example"]) or resolve(row["Element Name"])
            if not sid:
                continue
            resolved += 1
            tech.setdefault(row["O*NET-SOC Code"], set()).add(sid)
            if row.get("Hot Technology") == "Y":
                hot.setdefault(row["O*NET-SOC Code"], set()).add(sid)
    out = OnetTech()
    for code, uris in onet_to_esco.items():
        for u in uris:
            out.by_esco.setdefault(u, set()).update(tech.get(code, set()))
            out.hot.setdefault(u, set()).update(hot.get(code, set()))
    cw_uris = {r["ESCO or ISCO URI"] for r in cw if "/occupation/" in r["ESCO or ISCO URI"]}
    out.stats = {
        "crosswalk_rows": len(cw), "match_types": match_types,
        "crosswalk_esco_occupation_uris": len(cw_uris),
        "resolved_in_esco_v1_2_1": len(cw_uris & esco_occ),
        "onet_codes_used": len(onet_to_esco),
        "onet_codes_with_tech": sum(1 for c in onet_to_esco if tech.get(c)),
        "software_examples": examples, "examples_resolved_to_canonical": resolved,
        "esco_occupations_with_onet_tech": sum(1 for v in out.by_esco.values() if v),
    }
    return out
