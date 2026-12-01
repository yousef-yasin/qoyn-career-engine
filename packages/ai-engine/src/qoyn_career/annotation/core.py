"""Human-annotation tooling (M4). NO personal data is ever stored in this repository.

* ``PrivatePath``      - refuses any location inside the git repo (or any git work tree)
* ``scrub``            - removes emails, phone numbers (incl. Jordanian formats), URLs, long digit IDs
* ``validate_record``  - checks one annotation record against eval/annotation/schema.json rules
* ``person_split``     - deterministic person-level dev/test split (no person in two splits)
* ``span_f1`` / ``cohen_kappa`` - inter-annotator agreement
Names cannot be removed reliably by regex; the protocol requires manual review of every
scrubbed CV before annotation (docs/ai-engine/annotation/GUIDELINES.md).
"""
from __future__ import annotations

import hashlib
import re
from collections import Counter
from pathlib import Path
from typing import Dict, Iterable, List, Sequence, Tuple

REPO = Path(__file__).resolve().parents[3]          # the engine package (packages/ai-engine)
_WORK_TREE = REPO.parents[1]                         # the repository root that contains it
EVIDENCE_TYPES = ("explicit_list", "project_usage", "contextual", "weak_claim")
LANGS = ("ar", "en", "mixed")


class PrivateDataLocationError(ValueError):
    pass


def private_path(p) -> Path:
    """Return a resolved path for private data, refusing anything inside a git work tree."""
    path = Path(p).resolve()
    for parent in [path, *path.parents]:
        if (parent / ".git").exists() or parent in (REPO, _WORK_TREE):
            raise PrivateDataLocationError(f"refusing private data inside a git work tree: {parent}")
    return path


_PATTERNS = [
    ("EMAIL", re.compile(r"[\w.+-]+@[\w-]+(\.[\w-]+)+")),
    ("URL", re.compile(r"(https?://|www\.)[^\s,;)\]]+", re.I)),
    ("PHONE", re.compile(r"(\+?962|00962|0)[\s-]?7[789][\s-]?\d{3}[\s-]?\d{4}")),           # Jordanian mobiles
    ("ID", re.compile(r"\b\d{10,}\b")),                                                          # national IDs etc.
    ("PHONE", re.compile(r"\+?\d[\d\s().-]{8,}\d")),                                            # generic
]


def scrub(text: str) -> Tuple[str, Counter]:
    """Replace PII-like tokens with [TYPE]; returns (text, counts). Offsets change - scrub BEFORE annotating."""
    counts: Counter = Counter()
    for name, pat in _PATTERNS:
        text, n = pat.subn(f"[{name}]", text)
        counts[name] += n
    return text, counts


def person_split(person_id: str, dev_fraction: float = 0.3, salt: str = "qoyn-m4") -> str:
    h = int(hashlib.sha256((salt + person_id).encode()).hexdigest(), 16) % 10_000
    return "dev" if h < dev_fraction * 10_000 else "test"


def validate_record(rec: dict) -> List[str]:
    """Return a list of problems (empty = valid). Mirrors eval/annotation/schema.json."""
    errs = []
    for k in ("doc_id", "person_id", "consent_id", "language", "annotator_id", "text_sha256", "skills", "occupation"):
        if k not in rec:
            errs.append(f"missing {k}")
    if errs:
        return errs
    if rec["language"] not in LANGS:
        errs.append(f"language must be one of {LANGS}")
    if not re.fullmatch(r"[0-9a-f]{64}", rec["text_sha256"]):
        errs.append("text_sha256 must be a sha256 hex digest of the scrubbed text")
    for i, s in enumerate(rec["skills"]):
        for k in ("esco_uri", "start", "end", "evidence_type"):
            if k not in s:
                errs.append(f"skills[{i}] missing {k}")
        if "start" in s and "end" in s and not (0 <= s["start"] < s["end"]):
            errs.append(f"skills[{i}] bad span")
        if s.get("evidence_type") not in EVIDENCE_TYPES:
            errs.append(f"skills[{i}] evidence_type must be one of {EVIDENCE_TYPES}")
        if not str(s.get("esco_uri", "")).startswith("http://data.europa.eu/esco/skill/") and s.get("esco_uri") != "NO_ESCO_MATCH":
            errs.append(f"skills[{i}] esco_uri must be an ESCO skill URI or NO_ESCO_MATCH")
    occ = rec["occupation"]
    if not (str(occ.get("esco_uri", "")).startswith("http://data.europa.eu/esco/occupation/") or occ.get("esco_uri") == "UNSURE"):
        errs.append("occupation.esco_uri must be an ESCO occupation URI or UNSURE")
    if not re.fullmatch(r"\d{4}", str(occ.get("isco4", ""))):
        errs.append("occupation.isco4 must be 4 digits")
    return errs


def span_f1(a: Iterable[dict], b: Iterable[dict], mode: str = "overlap") -> float:
    """Pairwise agreement on (esco_uri, span). mode: 'exact' span or any 'overlap'."""
    a, b = list(a), list(b)

    def match(x, y):
        if x["esco_uri"] != y["esco_uri"]:
            return False
        if mode == "exact":
            return x["start"] == y["start"] and x["end"] == y["end"]
        return x["start"] < y["end"] and y["start"] < x["end"]

    used, tp = set(), 0
    for x in a:
        for j, y in enumerate(b):
            if j not in used and match(x, y):
                used.add(j)
                tp += 1
                break
    if not a and not b:
        return 1.0
    p = tp / len(a) if a else 0.0
    r = tp / len(b) if b else 0.0
    return 2 * p * r / (p + r) if p + r else 0.0


def cohen_kappa(x: Sequence[str], y: Sequence[str]) -> float:
    assert len(x) == len(y) and x, "need paired, non-empty labels"
    n = len(x)
    po = sum(1 for a, b in zip(x, y) if a == b) / n
    cx, cy = Counter(x), Counter(y)
    pe = sum(cx[k] * cy[k] for k in set(cx) | set(cy)) / (n * n)
    return 1.0 if pe == 1 else round((po - pe) / (1 - pe), 4)


def agreement_report(pairs: Sequence[Tuple[dict, dict]]) -> Dict[str, float]:
    """pairs: (annotator A record, annotator B record) for the same doc_id."""
    for a, b in pairs:
        assert a["doc_id"] == b["doc_id"] and a["annotator_id"] != b["annotator_id"], "need two independent annotators"
    f1o = [span_f1(a["skills"], b["skills"], "overlap") for a, b in pairs]
    f1e = [span_f1(a["skills"], b["skills"], "exact") for a, b in pairs]
    return {"docs": len(pairs),
            "skill_span_f1_overlap": round(sum(f1o) / len(f1o), 4),
            "skill_span_f1_exact": round(sum(f1e) / len(f1e), 4),
            "occupation_kappa_exact": cohen_kappa([a["occupation"]["esco_uri"] for a, _ in pairs],
                                                  [b["occupation"]["esco_uri"] for _, b in pairs]),
            "occupation_kappa_isco4": cohen_kappa([a["occupation"]["isco4"] for a, _ in pairs],
                                                  [b["occupation"]["isco4"] for _, b in pairs])}
