"""Fetch a small, reproducible ESCO sample via the public ESCO API (stdlib only).

Produces src/qoyn_career/data/esco_sample.json containing:
  * a crosswalk from qoyn-skill-intelligence canonical ids -> ESCO skill URIs
    (ONLY exact, case-insensitive preferred-label matches are accepted;
    everything else is left unmapped rather than guessed),
  * a handful of ESCO occupations with essential/optional skill links,
  * English + Arabic preferred labels,
  * provenance: API base, pinned ESCO version, retrieval time.

Usage:  python scripts/fetch_esco_sample.py
ESCO is reused under Commission Decision 2011/833/EU (attribution required).
"""
from __future__ import annotations

import json
import sys
import time
import urllib.parse
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

from qoyn_skill_intelligence import load_default_taxonomy

API = "https://ec.europa.eu/esco/api"
ESCO_VERSION = "v1.2.1"  # pinned; API rejects unknown versions
OUT = Path(__file__).resolve().parents[1] / "src" / "qoyn_career" / "data" / "esco_sample.json"

# ESCO occupations relevant to QOYN's current role catalogue (searched by title).
OCCUPATION_QUERIES = {
    "data_scientist": "data scientist",
    "software_developer": "software developer",
    "web_developer": "web developer",
    "data_analyst": "data analyst",
    "ict_security": "ICT security consultant",
}


def get(path: str, **params) -> dict:
    url = f"{API}/{path}?{urllib.parse.urlencode({**params, 'selectedVersion': ESCO_VERSION})}"
    for attempt in range(3):
        try:
            with urllib.request.urlopen(url, timeout=30) as r:
                return json.load(r)
        except Exception:  # pragma: no cover - network
            if attempt == 2:
                raise
            time.sleep(2)
    raise RuntimeError("unreachable")


def search(text: str, typ: str, limit: int = 5) -> list:
    d = get("search", text=text, type=typ, language="en", limit=limit, full="false")
    return d.get("_embedded", {}).get("results", [])


def labels(kind: str, uri: str) -> tuple[dict, dict]:
    en = get(f"resource/{kind}", uri=uri, language="en")
    pref = en.get("preferredLabel", {})
    return en, {"en": pref.get("en") or en.get("title"), "ar": pref.get("ar")}


def main() -> int:
    tax = load_default_taxonomy()
    crosswalk, skills = {}, {}

    for sid, sk in sorted(tax.skills.items()):
        hit = None
        for r in search(sk.name, "skill"):
            if r["title"].strip().lower() in {sk.name.lower(), f"{sk.name.lower()} (computer programming)"}:
                hit = r
                break
        if not hit:
            continue
        doc, lab = labels("skill", hit["uri"])
        crosswalk.setdefault(sid, []).append(
            {"esco_uri": hit["uri"], "method": "esco_api_exact_preferred_label", "review": "auto"})
        skills[hit["uri"]] = {"labels": lab, "skill_type": doc.get("skillType")}

    occupations = {}
    for key, q in OCCUPATION_QUERIES.items():
        res = search(q, "occupation", limit=1)
        if not res:
            continue
        doc, lab = labels("occupation", res[0]["uri"])
        links = doc.get("_links", {})
        occupations[res[0]["uri"]] = {
            "key": key,
            "labels": lab,
            "isco_group": (links.get("broaderIscoGroup") or [{}])[0].get("code"),
            "essential_skills": [{"uri": s["uri"], "title": s["title"]}
                                 for s in links.get("hasEssentialSkill", [])],
            "optional_skills": [{"uri": s["uri"], "title": s["title"]}
                                for s in links.get("hasOptionalSkill", [])],
        }
        for s in occupations[res[0]["uri"]]["essential_skills"] + occupations[res[0]["uri"]]["optional_skills"]:
            skills.setdefault(s["uri"], {"labels": {"en": s["title"]}})

    # Second exact-only pass: ESCO labels that resolve through the taxonomy's alias table.
    for uri, rec in skills.items():
        sid = tax.resolve(rec["labels"].get("en") or "")
        if sid and uri not in {m["esco_uri"] for m in crosswalk.get(sid, [])}:
            crosswalk.setdefault(sid, []).append(
                {"esco_uri": uri, "method": "taxonomy_alias_exact", "review": "auto"})

    out = {
        "source_id": "esco",
        "api": API,
        "retrieved_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "esco_version": ESCO_VERSION,
        "license": "Commission Decision 2011/833/EU - reuse with attribution, no distortion",
        "crosswalk": crosswalk,
        "skills": skills,
        "occupations": occupations,
    }
    OUT.write_text(json.dumps(out, indent=1, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"crosswalk {len(crosswalk)} of {len(tax.skills)} ids / {sum(map(len, crosswalk.values()))} links  occupations {len(occupations)}  skills {len(skills)}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
