"""Fetch the full ESCO skill (or occupation) vocabulary via the public API (stdlib only).

Keeps only what the engine uses: en/ar preferred + alternative labels, English
description, skill type / reuse level, hierarchy and occupation links.
Resumable (page cache) and version-pinned. Output is gzip JSON-lines:

    python scripts/fetch_esco_full.py skill       -> data/esco/v1.2.1/skills.jsonl.gz
    python scripts/fetch_esco_full.py occupation  -> data/esco/v1.2.1/occupations.jsonl.gz

ESCO is reused under Commission Decision 2011/833/EU (attribution required).
"""
from __future__ import annotations

import gzip
import hashlib
import json
import sys
import time
import urllib.parse
import urllib.request
from pathlib import Path

API = "https://ec.europa.eu/esco/api/search"
VERSION = "v1.2.1"
LANGS = ("en", "ar")
PAGE = 100
WORKERS = 4
ROOT = Path(__file__).resolve().parents[1] / "data" / "esco" / VERSION


def fetch(kind: str, page: int) -> dict:
    # NB: the ESCO API's ``offset`` is a PAGE INDEX, not a record offset.
    q = urllib.parse.urlencode({"type": kind, "language": "en", "full": "true", "limit": PAGE,
                                "offset": page, "selectedVersion": VERSION})
    for attempt in range(5):
        try:
            with urllib.request.urlopen(f"{API}?{q}", timeout=120) as r:
                return json.load(r)
        except Exception as e:  # pragma: no cover - network
            if attempt == 4:
                raise
            print(f"retry page {page}: {e}", file=sys.stderr)
            time.sleep(5 * (attempt + 1))
    raise RuntimeError


def _uris(links: dict, key: str) -> list:
    return [x["uri"] for x in links.get(key, []) or []]


def compact(r: dict) -> dict:
    pref, alt, desc = r.get("preferredLabel") or {}, r.get("alternativeLabel") or {}, r.get("description") or {}
    links = r.get("_links", {})
    d = desc.get("en")
    rec = {
        "uri": r["uri"],
        "label": {l: pref.get(l) for l in LANGS if pref.get(l)},
        "alt": {l: alt.get(l) for l in LANGS if alt.get(l)},
        "description": (d.get("literal") if isinstance(d, dict) else d) or "",
        "broader": _uris(links, "broaderHierarchyConcept") + _uris(links, "broaderSkill") + _uris(links, "broaderOccupation"),
    }
    if r.get("className") == "Skill" or "hasSkillType" in links:
        rec["skill_type"] = (_uris(links, "hasSkillType") or [None])[0]
        rec["reuse_level"] = (_uris(links, "hasReuseLevel") or [None])[0]
        rec["essential_for"] = _uris(links, "isEssentialForOccupation")
        rec["optional_for"] = _uris(links, "isOptionalForOccupation")
    else:
        rec["isco_group"] = r.get("code")
        rec["essential_skills"] = _uris(links, "hasEssentialSkill")
        rec["optional_skills"] = _uris(links, "hasOptionalSkill")
    return rec


def main(kind: str = "skill") -> int:
    cache = ROOT / f".pages_{kind}"
    cache.mkdir(parents=True, exist_ok=True)
    from concurrent.futures import ThreadPoolExecutor

    def get_page(idx: int) -> dict:
        page_file = cache / f"{idx:05d}.json"
        if page_file.exists():
            return json.loads(page_file.read_text("utf-8"))
        d = fetch(kind, idx)
        page = {"total": d["total"], "items": [compact(r) for r in d["_embedded"]["results"]]}
        page_file.write_text(json.dumps(page, ensure_ascii=False), "utf-8")
        print(f"{kind} page {idx} ({len(page['items'])} items)", flush=True)
        return page

    total = get_page(0)["total"]
    with ThreadPoolExecutor(max_workers=WORKERS) as pool:   # modest concurrency for a public API
        list(pool.map(get_page, range((total + PAGE - 1) // PAGE)))
    seen, rows = set(), []
    for f in sorted(cache.glob("*.json")):
        for it in json.loads(f.read_text("utf-8"))["items"]:
            if it["uri"] not in seen:
                seen.add(it["uri"])
                rows.append(it)
    rows.sort(key=lambda x: x["uri"])
    out = ROOT / f"{kind}s.jsonl.gz"
    payload = "".join(json.dumps(r, ensure_ascii=False, sort_keys=True) + "\n" for r in rows).encode("utf-8")
    with gzip.GzipFile(out, "wb", mtime=0) as g:   # mtime=0 -> byte-reproducible
        g.write(payload)
    if len(rows) != total:
        print(f"WARNING: {len(rows)} unique records but API reports {total}", file=sys.stderr)
    manifest = {"source_id": "esco", "version": VERSION, "kind": kind, "count": len(rows),
                "api_total": total, "sha256_uncompressed": hashlib.sha256(payload).hexdigest(),
                "retrieved_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())}
    (ROOT / f"{kind}s.manifest.json").write_text(json.dumps(manifest, indent=1) + "\n", "utf-8")
    print(json.dumps(manifest))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "skill"))
