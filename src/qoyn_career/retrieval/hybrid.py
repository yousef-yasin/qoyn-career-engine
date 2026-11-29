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


def normalize(text: str) -> str:
    """Lower-case; Arabic: strip diacritics/tatweel, unify alef/ya/ta-marbuta."""
    t = _TASHKEEL.sub("", (text or "").lower())
    t = re.sub("[أإآ]", "ا", t)   # أ إ آ -> ا
    t = t.replace("ى", "ي").replace("ة", "ه")  # ى->ي, ة->ه
    return t


def tokenize(text: str) -> List[str]:
    return _TOKEN.findall(normalize(text))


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

    def __init__(self, docs: Sequence[Document], k1: float = 1.2, b: float = 0.75):
        self.docs = list(docs)
        self.k1, self.b = k1, b
        self._tf = [Counter(tokenize(d.text)) for d in self.docs]
        self._len = [sum(tf.values()) for tf in self._tf]
        self._avg = (sum(self._len) / len(self._len)) if self._len else 0.0
        df: Counter = Counter()
        for tf in self._tf:
            df.update(tf.keys())
        n = len(self.docs)
        self._idf = {t: math.log(1 + (n - c + 0.5) / (c + 0.5)) for t, c in df.items()}

    def search(self, query: str, k: int = 10) -> List[Hit]:
        q = tokenize(query)
        scored = []
        for i, tf in enumerate(self._tf):
            s = 0.0
            for t in q:
                f = tf.get(t)
                if f:
                    norm = self.k1 * (1 - self.b + self.b * self._len[i] / (self._avg or 1))
                    s += self._idf[t] * f * (self.k1 + 1) / (f + norm)
            if s > 0:
                scored.append(Hit(self.docs[i], round(s, 4), self.name))
        scored.sort(key=lambda h: (-h.score, h.doc.id))
        return scored[:k]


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
