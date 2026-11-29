"""Fetch O*NET 31.0 files + the official ESCO-O*NET occupation crosswalk (stdlib only).

    python scripts/fetch_onet.py

Writes data/onet/31.0/*.csv and data/crosswalks/esco_onet.csv, each with a
manifest (url, licence, sha256, bytes, retrieved_at). Licences verified 2026-11-30:
  O*NET 31.0 Database - CC BY 4.0 (https://www.onetcenter.org/license_db.html)
  ESCO-O*NET crosswalk - ESCO reuse policy, Commission Decision 2011/833/EU
"""
from __future__ import annotations

import hashlib
import json
import sys
import time
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1] / "data"
ONET = "https://www.onetcenter.org/dl_files/database/db_31_0_csv/{}"
FILES = {
    ROOT / "onet" / "31.0" / "occupation_data.csv": (ONET.format("occupation_data.csv"), "onet"),
    ROOT / "onet" / "31.0" / "software_skills.csv": (ONET.format("software_skills.csv"), "onet"),
    ROOT / "onet" / "31.0" / "sample_of_reported_titles.csv": (ONET.format("sample_of_reported_titles.csv"), "onet"),
    ROOT / "crosswalks" / "esco_onet.csv": (
        "https://esco.ec.europa.eu/system/files/2023-08/ONET_%28Occupations%29_0_updated.csv", "esco"),
}
LICENCE = {"onet": "CC BY 4.0 (O*NET 31.0 Database, USDOL/ETA)",
           "esco": "Commission Decision 2011/833/EU (ESCO reuse policy)"}


def main() -> int:
    for path, (url, src) in FILES.items():
        path.parent.mkdir(parents=True, exist_ok=True)
        req = urllib.request.Request(url, headers={"User-Agent": "qoyn-career-engine/0.1 (research)"})
        with urllib.request.urlopen(req, timeout=120) as r:
            data = r.read()
        path.write_bytes(data)
        man = {"url": url, "source_id": src, "licence": LICENCE[src], "bytes": len(data),
               "sha256": hashlib.sha256(data).hexdigest(),
               "retrieved_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())}
        path.with_suffix(".manifest.json").write_text(json.dumps(man, indent=1) + "\n", "utf-8")
        print(path.name, man["bytes"], man["sha256"][:12])
    return 0


if __name__ == "__main__":
    sys.exit(main())
