"""Link a free-text profile to ESCO skills with span-level, calibrated evidence."""
from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Dict, List, Optional, Sequence

from ..evidence.model import Evidence
from . import calibration

_SPLIT = re.compile(r"[\n\r.;؛؟•·|]+|\s[-–]\s")
_AR = re.compile(r"[؀-ۿ]")
# Fixed a priori (M4), NOT tuned on evaluation data: common Arabic words whose first
# letter و is a root letter, not the conjunction.
WAW_STOPWORDS = frozenset("""ويب وظيفة وظائف واجهة واجهات وحدة وحدات وصف وقت وزارة ورشة ورش وسائل
وسائط وثائق وثيقة وكيل وكالة وسط ورقة وارد واقع وضع ولاية وطني وطنية ورد وزن ولاء واضح وجود وجه""".split())
SEGMENT_MODES = ("m3", "conservative", "aggressive", "aggressive+en")


@dataclass(frozen=True)
class Segment:
    text: str
    start: int
    end: int


def _trimmed(text: str, s: int, e: int) -> Optional[tuple]:
    while s < e and text[s].isspace():
        s += 1
    while e > s and text[e - 1].isspace():
        e -= 1
    return (s, e) if e > s else None


def _waw_split_points(seg: str, mode: str) -> List[tuple]:
    """(cut_start, cut_end) ranges inside an Arabic-containing segment to remove as separators."""
    cuts = []
    for m in re.finditer(r"(^|\s+)و(\s+|(?=\S))", seg):
        rest = seg[m.end():]
        word = rest.split()[0] if rest.split() else ""
        standalone = bool(m.group(2)) and m.group(2).isspace()
        latin = bool(re.match(r"[A-Za-z0-9#+]", rest))
        article = rest.startswith("ال")
        if mode == "conservative":
            ok = standalone or latin or article
        else:  # aggressive
            ok = standalone or latin or (len(word) >= 3 and ("و" + word) not in WAW_STOPWORDS)
        if ok:
            cuts.append((m.start(), m.end()))
    return cuts


def segment(text: str, min_chars: int = 2, mode: str = "aggressive+en") -> List[Segment]:
    """Sentences / lines; comma lists become items; Arabic "و"/"،" split per ``mode``.

    m3: M3 behaviour (Latin/Arabic comma lists of >=3 short items only).
    conservative: + standalone " و ", "و" glued to Latin terms, "و" before "ال"; "،" always splits.
    aggressive: + any "و"-prefixed word of >=3 letters not in WAW_STOPWORDS.
    aggressive+en: + English lists: a segment with >=2 commas splits on every comma and on
    " and "/" & " (item-length limit dropped).
    Offsets always index the original ``text``.
    """
    text = text or ""
    spans: List[tuple] = []
    pos = 0
    for m in list(_SPLIT.finditer(text)) + [None]:
        end = m.start() if m else len(text)
        t = _trimmed(text, pos, end)
        if t:
            spans.append(t)
        pos = m.end() if m else len(text)
    out: List[Segment] = []
    for s, e in spans:
        part = text[s:e]
        arabic = mode != "m3" and bool(_AR.search(part))
        wmode = "aggressive" if mode == "aggressive+en" else mode
        seps = list(re.finditer(r"[,،]", part)) if not arabic else list(re.finditer(r"[,،]", part))
        items, p0 = [], 0
        for sm in seps + [None]:
            items.append((p0, sm.start() if sm else len(part)))
            p0 = sm.end() if sm else len(part)
        listlike = len(items) >= 3 and all(len(part[a:b].split()) <= 4 for a, b in items)
        en_list = mode == "aggressive+en" and not arabic and len(items) >= 3
        if en_list:
            items2 = []
            for a, b in items:
                c0 = a
                for am in re.finditer(r"\s+(?:and|&)\s+", part[a:b]):
                    items2.append((c0, a + am.start()))
                    c0 = a + am.end()
                items2.append((c0, b))
            items = items2
        elif not (listlike or (arabic and "،" in part)):
            items = [(0, len(part))]
        for a, b in items:
            sub = part[a:b]
            pieces = [(0, len(sub))]
            if arabic:
                cuts = _waw_split_points(sub, wmode)
                pieces, c0 = [], 0
                for cs, ce in cuts:
                    pieces.append((c0, cs))
                    c0 = ce
                pieces.append((c0, len(sub)))
            for x, y in pieces:
                t = _trimmed(text, s + a + x, s + a + y)
                if t and t[1] - t[0] >= min_chars:
                    out.append(Segment(text[t[0]:t[1]], t[0], t[1]))
    return out


class ProfileLinker:
    """Wraps a linker + calibration.

    M4 default: ``calibrator`` (per-link logistic, linking/scored.py) with a ``threshold``
    frozen on validation; requires a linker with ``rank_features``. Otherwise the M3
    rank table ``calib`` with ``min_p``.
    """

    def __init__(self, linker, calib: Optional[Dict[int, float]] = None, top_k: int = 3, min_p: float = 0.15,
                 system: str = "", calibrator=None, threshold: Optional[float] = None):
        self.linker, self.calib, self.top_k, self.min_p = linker, calib or {}, top_k, min_p
        self.calibrator, self.threshold = calibrator, threshold
        self.system = system or getattr(linker, "name", "linker")

    def _scored_runs(self, texts: List[str]):
        if self.calibrator is not None and hasattr(self.linker, "rank_features"):
            return [[(u, self.calibrator.prob(f)) for u, f in row]
                    for row in self.linker.rank_features(texts, self.top_k)], self.threshold
        runs = self.linker.rank(texts, self.top_k)
        return [[(u, calibration.apply(self.calib, r)) for r, (u, _) in enumerate(run, 1)] for run in runs], self.min_p

    def link(self, text: str) -> Dict[str, List[Evidence]]:
        segs = segment(text)
        if not segs:
            return {}
        runs, keep = self._scored_runs([s.text for s in segs])
        found: Dict[str, List[Evidence]] = {}
        for seg, run in zip(segs, runs):
            for uri, p in run:
                if p < keep:
                    continue
                found.setdefault(uri, []).append(Evidence(
                    "semantic_link", "profile", f"{seg.start}-{seg.end}", seg.text, round(p, 4)))
        return found
