"""Link a free-text profile to ESCO skills with span-level, calibrated evidence."""
from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Dict, List, Optional, Sequence

from ..evidence.model import Evidence
from . import calibration

_SPLIT = re.compile(r"[\n\r.;•·|]+|\s[-–]\s")


@dataclass(frozen=True)
class Segment:
    text: str
    start: int
    end: int


def segment(text: str, min_chars: int = 2) -> List[Segment]:
    """Sentences / lines; comma lists of short items ("Python, SQL, Docker") become items."""
    out: List[Segment] = []
    pos = 0
    for part in _SPLIT.split(text or "") + [""]:
        idx = text.find(part, pos) if part else -1
        if idx < 0:
            continue
        pos = idx + len(part)
        items = [p for p in re.split(r"[,،]", part)]
        if len(items) >= 3 and all(len(i.split()) <= 4 for i in items):
            off = idx
            for it in items:
                s = text.find(it, off)
                off = s + len(it)
                if len(it.strip()) >= min_chars:
                    lead = len(it) - len(it.lstrip())
                    out.append(Segment(it.strip(), s + lead, s + lead + len(it.strip())))
        elif len(part.strip()) >= min_chars:
            lead = len(part) - len(part.lstrip())
            out.append(Segment(part.strip(), idx + lead, idx + lead + len(part.strip())))
    return out


class ProfileLinker:
    """Wraps any linker (``rank(texts, k)``) + a rank-calibration table."""

    def __init__(self, linker, calib: Dict[int, float], top_k: int = 3, min_p: float = 0.15,
                 system: str = ""):
        self.linker, self.calib, self.top_k, self.min_p = linker, calib, top_k, min_p
        self.system = system or getattr(linker, "name", "linker")

    def link(self, text: str) -> Dict[str, List[Evidence]]:
        segs = segment(text)
        if not segs:
            return {}
        runs = self.linker.rank([s.text for s in segs], self.top_k)
        found: Dict[str, List[Evidence]] = {}
        for seg, run in zip(segs, runs):
            for rank, (uri, _score) in enumerate(run, start=1):
                p = calibration.apply(self.calib, rank)
                if p < self.min_p:
                    continue
                found.setdefault(uri, []).append(Evidence(
                    "semantic_link", "profile", f"{seg.start}-{seg.end}", seg.text, p))
        return found
