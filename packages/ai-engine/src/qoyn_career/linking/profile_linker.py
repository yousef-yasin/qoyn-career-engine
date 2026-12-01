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


# ---------------------------------------------------------------- Fix 2 (CV audit)
# Section headings, date-only fragments, list labels ("Technologies:") and placement
# phrases ("1st Place -") carry no skill evidence but were linked to ESCO concepts.
_HEADER_SET = frozenset(h.strip() for h in """summary|professional summary|profile|about me|objective|
career objective|experience|work experience|professional experience|employment history|education|skills|
technical skills|key skills|core skills|projects|certifications|certifications & courses|courses|training|
achievements|awards|honors|languages|references|interests|hobbies|volunteering|volunteer experience|
publications|contact|contact information|الملخص|ملخص|نبذة|الخبرات|الخبرة|الخبرة العملية|التعليم|المؤهلات|
المؤهلات العلمية|المهارات|المشاريع|الشهادات|الدورات|الدورات التدريبية|الإنجازات|الجوائز|اللغات|الهوايات|
المراجع|معلومات الاتصال""".replace("\n", "").split("|"))
_MONTHS = (r"jan(uary)?|feb(ruary)?|mar(ch)?|apr(il)?|may|june?|july?|aug(ust)?|sep(t(ember)?)?|oct(ober)?|"
           r"nov(ember)?|dec(ember)?|يناير|فبراير|مارس|أبريل|ابريل|مايو|يونيو|يوليو|أغسطس|اغسطس|سبتمبر|أكتوبر|"
           r"اكتوبر|نوفمبر|ديسمبر|كانون|شباط|آذار|نيسان|أيار|حزيران|تموز|آب|أيلول|تشرين")
_DATE_TOKENS = re.compile(rf"\b({_MONTHS})\b|\b(19|20)\d\d\b|\b(present|current|now|expected|to|till|until)\b|"
                          r"(حتى الآن|حاليا|حالياً|متوقع)|[\d/.\-–—,:()\s]", re.I)
_PLACEMENT = re.compile(r"^\s*((\d+\s*(st|nd|rd|th)|first|second|third|fourth|fifth)\s+place|winner|runner[\s-]?up|"
                        r"finalist|honou?rable mention|المركز\s+\S+)\s*[–—\-:|,]?\s*", re.I)
_LIST_LABEL = re.compile(r"^\s*([^\d:\n]{2,40}?)\s*:\s*(?=\S)")


def is_header(text: str) -> bool:
    t = re.sub(r"[:•|·\-–—]+", " ", text).strip().lower()
    t = re.sub(r"\s+", " ", t)
    if t in _HEADER_SET:
        return True
    words = text.strip(" :").split()
    return 2 <= len(words) <= 4 and all(w.isalpha() and w.isupper() and len(w) >= 3 for w in words)


def is_date_only(text: str) -> bool:
    return bool(text.strip()) and not _DATE_TOKENS.sub("", text).strip()


# Post-fix issue 5: two-item comma lists ("Tools: Git, Docker" / "Python, Docker").
# segment() only splits lists of >=3 items, so items of a 2-item list were never matched alone.
# Always prose: pronouns, auxiliaries, discourse markers. Function words (prepositions, articles)
# are also prose on UNLABELLED lines but may appear in labelled list items ("Ruby on Rails").
_PROSE_WORDS = frozenset("""i we you he she they it my our your their this that these those is are was were be been
am has have had do does did will would can could should may might however therefore although because while
also then than so but not no yes""".split())
_FUNCTION_WORDS = frozenset("""the a an of to for with by from as at on in into about after before during when where
which who or and""".split())


def _term_like(item: str, max_words: int, labelled: bool) -> bool:
    words = item.split()
    if not 1 <= len(words) <= max_words or item[-1:] in "?!":
        return False
    blocked = _PROSE_WORDS if labelled else _PROSE_WORDS | _FUNCTION_WORDS
    if any(w.lower().strip("()") in blocked for w in words):
        return False                                   # ordinary prose ("However, it works")
    if not re.search(r"[A-Za-z]", item) or re.fullmatch(r"[\d\s.,%]+", item):
        return False
    return labelled or bool(re.match(r"[A-Z0-9.#+]", item))


def split_pair(body: str, labelled: bool) -> Optional[List[tuple]]:
    """(start, end) of the two items of a 2-item comma list in ``body``, or None.

    Split only when both sides are short term-like items: a labelled line ("Tools: A, B") allows
    up to 4 words per item; an unlabelled one needs 1-3 words, each item starting with a capital
    letter, digit or symbol. Never splits digit groups ("1,000"), prose, or 3+ item lists (segment())."""
    if body.count(",") != 1 or re.search(r"\d,\d", body) or _AR.search(body):
        return None
    i = body.index(",")
    left, right = body[:i].strip(), body[i + 1:].strip()
    lim = 4 if labelled else 3
    if not (_term_like(left, lim, labelled) and _term_like(right, lim, labelled)):
        return None
    ls = len(body[:i]) - len(body[:i].lstrip())
    rs = i + 1 + (len(body[i + 1:]) - len(body[i + 1:].lstrip()))
    return [(ls, ls + len(left)), (rs, rs + len(right))]


def linkable_segments(text: str) -> List[Segment]:
    """segment() minus headings/dates; list labels and placement phrases stripped; 2-item comma
    lists split (issue 5). Offsets always index the original text."""
    out: List[Segment] = []
    for s in segment(text):
        if is_header(s.text) or is_date_only(s.text):
            continue
        start, body, labelled = s.start, s.text, False
        for pat in (_PLACEMENT, _LIST_LABEL):
            m = pat.match(body)
            if m and (pat is _PLACEMENT or len(m.group(1).split()) <= 4):
                labelled = labelled or pat is _LIST_LABEL
                start, body = start + m.end(), body[m.end():]
        pair = split_pair(body, labelled)
        pieces = [(start + a, body[a:b]) for a, b in pair] if pair else [(start, body)]
        for p0, piece in pieces:
            stripped = piece.strip()
            if len(stripped) < 2 or is_header(stripped) or is_date_only(stripped):
                continue
            lead = len(piece) - len(piece.lstrip())
            out.append(Segment(stripped, p0 + lead, p0 + lead + len(stripped)))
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
        segs = linkable_segments(text)   # Fix 2: no headings, dates, list labels or placements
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
