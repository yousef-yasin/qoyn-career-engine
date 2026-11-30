"""Retrieval with citations: BM25 (lexical) + pluggable dense retrievers, fused by RRF.

Every hit carries the document's ``source_id`` and ``locator`` so any
generated answer can cite exactly what it used. Dense retrieval plugs in as
any object with ``search(query, k) -> List[Hit]`` (e.g. a multilingual
embedding index); fusion is Reciprocal Rank Fusion, which needs no score
calibration across retrievers.
"""
from __future__ import annotations

import math
import re
from collections import Counter
from dataclasses import dataclass
from typing import Dict, List, Protocol, Sequence

_TASHKEEL = re.compile(r"[ؗ-ًؚ-ْـ]")
_TOKEN = re.compile(r"[\w+#]+", re.UNICODE)


_VARIANTS = str.maketrans({"ک": "ك", "ی": "ي", "ہ": "ه",  # ک ی ہ
                           **{chr(0x0660 + i): str(i) for i in range(10)},             # ٠-٩
                           **{chr(0x06F0 + i): str(i) for i in range(10)}})            # ۰-۹


def normalize(text: str) -> str:
    """Lower-case; Arabic: strip diacritics/tatweel, unify alef/ya/ta-marbuta."""
    t = _TASHKEEL.sub("", (text or "").lower())
    t = re.sub("[أإآ]", "ا", t)   # أ إ آ -> ا
    t = t.replace("ى", "ي").replace("ة", "ه")  # ى->ي, ة->ه
    t = t.translate(_VARIANTS)   # Persian-form letters, Arabic-Indic / Eastern digits (M4)
    return t


def tokenize(text: str) -> List[str]:
    return _TOKEN.findall(normalize(text))


_AR = re.compile(r"[؀-ۿ]")
# Light stemming in the spirit of Larkey et al. "light10": strip frequent
# prefixes/suffixes, never below 3 letters. Applied to Arabic-script tokens only.
_AR_PREFIXES = ("وال", "بال", "كال", "فال", "لل", "ال", "و")
_AR_SUFFIXES = ("ها", "ان", "ات", "ون", "ين", "يه", "ه", "ي")


def light_stem_ar(tok: str) -> str:
    if not _AR.search(tok):
        return tok
    for p in _AR_PREFIXES:
        if tok.startswith(p) and len(tok) - len(p) >= 3:
            tok = tok[len(p):]
            break
    for s in _AR_SUFFIXES:
        if tok.endswith(s) and len(tok) - len(s) >= 3:
            tok = tok[: -len(s)]
            break
    return tok


def tokenize_stemmed(text: str) -> List[str]:
    return [light_stem_ar(t) for t in tokenize(text)]


@dataclass(frozen=True)
class Document:
    id: str
    text: str
    source_id: str
    locator: str


@dataclass(frozen=True)
class Hit:
    doc: Document
    score: float
    retriever: str


class Retriever(Protocol):
    name: str

    def search(self, query: str, k: int = 10) -> List[Hit]: ...


class BM25Retriever:
    name = "bm25"

    def __init__(self, docs: Sequence[Document], k1: float = 1.2, b: float = 0.75, arabic_stem: bool = False):
        self.docs = list(docs)
        self.k1, self.b = k1, b
        self._tok = tokenize_stemmed if arabic_stem else tokenize
        if arabic_stem:
            self.name = "bm25+arstem"
        tfs = [Counter(self._tok(d.text)) for d in self.docs]
        lens = [sum(tf.values()) for tf in tfs]
        avg = (sum(lens) / len(lens)) if lens else 1.0
        n = len(self.docs)
        # Inverted index: term -> [(doc_idx, precomputed BM25 term weight without idf)]
        self._post: Dict[str, List[tuple]] = {}
        for i, tf in enumerate(tfs):
            norm = self.k1 * (1 - self.b + self.b * lens[i] / (avg or 1))
            for t, f in tf.items():
                self._post.setdefault(t, []).append((i, f * (self.k1 + 1) / (f + norm)))
        self._idf = {t: math.log(1 + (n - len(p) + 0.5) / (len(p) + 0.5)) for t, p in self._post.items()}

    def search(self, query: str, k: int = 10) -> List[Hit]:
        acc: Dict[int, float] = {}
        for t in set(self._tok(query)):
            idf = self._idf.get(t)
            if idf is None:
                continue
            for i, w in self._post[t]:
                acc[i] = acc.get(i, 0.0) + idf * w
        top = sorted(acc.items(), key=lambda x: (-x[1], self.docs[x[0]].id))[:k]
        return [Hit(self.docs[i], round(s, 4), self.name) for i, s in top]


class HybridRetriever:
    name = "hybrid_rrf"

    def __init__(self, retrievers: Sequence[Retriever], rrf_k: int = 60):
        self.retrievers = list(retrievers)
        self.rrf_k = rrf_k

    def search(self, query: str, k: int = 10) -> List[Hit]:
        fused: Dict[str, float] = {}
        docs: Dict[str, Document] = {}
        for r in self.retrievers:
            for rank, h in enumerate(r.search(query, k=max(k, 20)), start=1):
                fused[h.doc.id] = fused.get(h.doc.id, 0.0) + 1.0 / (self.rrf_k + rank)
                docs[h.doc.id] = h.doc
        ranked = sorted(fused.items(), key=lambda x: (-x[1], x[0]))[:k]
        return [Hit(docs[i], round(s, 6), self.name) for i, s in ranked]


def esco_skill_documents(graph) -> List[Document]:
    """One document per ESCO skill: English + Arabic labels, cited by URI."""
    out = []
    for uri, lab in graph.skill_labels.items():
        text = " | ".join(v for v in (lab.get("en"), lab.get("ar")) if v)
        out.append(Document(uri, text, graph.source_id, uri))
    return out
