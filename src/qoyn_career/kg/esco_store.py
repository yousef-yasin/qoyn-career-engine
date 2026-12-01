"""Full ESCO vocabulary store (skills / occupations), loaded from the pinned dump.

Data is produced by ``scripts/fetch_esco_full.py`` into ``data/esco/<version>/``.
"""
from __future__ import annotations

import gzip
import json
import os
from functools import lru_cache
from pathlib import Path
from typing import Dict, List, Optional

from ..retrieval.hybrid import Document

VERSION = "v1.2.1"
DEFAULT_DIR = Path(os.environ.get("QOYN_ESCO_DIR", Path(__file__).resolve().parents[3] / "data" / "esco" / VERSION))


def _read(path: Path) -> List[dict]:
    with gzip.open(path, "rt", encoding="utf-8") as f:
        return [json.loads(line) for line in f if line.strip()]


class EscoStore:
    def __init__(self, skills: List[dict], occupations: Optional[List[dict]] = None, version: str = VERSION,
                 denylist: Optional[frozenset] = None):
        self.version = version
        # Fix 5 (CV audit): reviewed alternative labels attached to unrelated concepts are
        # excluded from retrieval documents and label lookup (ESCO data itself untouched).
        self.denylist = load_label_denylist() if denylist is None else denylist
        self.skills: Dict[str, dict] = {s["uri"]: s for s in skills}
        self.occupations: Dict[str, dict] = {o["uri"]: o for o in (occupations or [])}
        self._by_label: Dict[str, str] = {}
        for s in skills:  # preferred labels win over alternative labels
            for lab in self.alt_labels(s["uri"], "en"):
                self._by_label.setdefault(lab.lower(), s["uri"])
        for s in skills:
            if s.get("label", {}).get("en"):
                self._by_label[s["label"]["en"].lower()] = s["uri"]
        # every concept carrying a label (preferred first), for ambiguity checks
        self._all_by_label: Dict[str, List[str]] = {}
        for s in skills:
            if s.get("label", {}).get("en"):
                self._all_by_label.setdefault(s["label"]["en"].lower(), []).append(s["uri"])
        for s in skills:
            for lab in self.alt_labels(s["uri"], "en"):
                lst = self._all_by_label.setdefault(lab.lower(), [])
                if s["uri"] not in lst:
                    lst.append(s["uri"])

    def uris_for_label(self, label: str) -> List[str]:
        return list(self._all_by_label.get(" ".join((label or "").lower().split()), []))

    def alt_labels(self, uri: str, lang: str = "en") -> List[str]:
        s = self.skills.get(uri, {})
        return [a for a in (s.get("alt", {}).get(lang, []) or []) if (uri, lang, a.lower()) not in self.denylist]

    def uri_for_label(self, label: str) -> Optional[str]:
        return self._by_label.get((label or "").strip().lower())

    def label(self, uri: str, lang: str = "en") -> str:
        lab = self.skills.get(uri, {}).get("label", {})
        return lab.get(lang) or lab.get("en") or uri

    def documents(self, fields: str = "labels", langs=("en", "ar"), drop_ar: frozenset = frozenset()) -> List[Document]:
        """Skill documents for retrieval. fields: 'labels' | 'labels+desc'.
        ``drop_ar``: skill URIs whose Arabic labels are withheld (held-out evaluation)."""
        docs = []
        for uri, s in self.skills.items():
            parts = []
            for l in langs:
                if l == "ar" and uri in drop_ar:
                    continue
                if s.get("label", {}).get(l):
                    parts.append(s["label"][l])
                parts.extend(self.alt_labels(uri, l))
            if fields == "labels+desc" and s.get("description"):
                parts.append(s["description"])
            docs.append(Document(uri, " | ".join(parts), "esco", uri))
        return docs


@lru_cache(maxsize=2)
def load_esco_store(directory: str = str(DEFAULT_DIR)) -> EscoStore:
    d = Path(directory)
    if not (d / "skills.jsonl.gz").exists():
        raise FileNotFoundError(f"ESCO dump missing in {d}; run: python scripts/fetch_esco_full.py skill")
    occ = _read(d / "occupations.jsonl.gz") if (d / "occupations.jsonl.gz").exists() else []
    return EscoStore(_read(d / "skills.jsonl.gz"), occ)


@lru_cache(maxsize=1)
def load_label_denylist() -> frozenset:
    """{(uri, lang, lowercased label)} from data/esco_label_denylist.json (reviewed entries only)."""
    from importlib import resources
    d = json.loads(resources.files("qoyn_career.data").joinpath("esco_label_denylist.json").read_text("utf-8"))
    return frozenset((e["uri"], e["lang"], e["label"].lower()) for e in d["entries"] if e.get("reviewed"))
