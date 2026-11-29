"""ESCO skill linkers: text -> ranked ESCO skill URIs.

All linkers share ``rank(texts, k) -> List[List[(uri, score)]]`` so they can be
benchmarked and swapped. Dense / rerank linkers need the optional
``semantic`` extra (sentence-transformers); embeddings are cached on disk
keyed by model + document-set hash.
"""
from __future__ import annotations

import hashlib
import os
from pathlib import Path
from typing import List, Optional, Sequence, Tuple

from ..retrieval.hybrid import BM25Retriever, Document

Ranked = List[Tuple[str, float]]
CACHE = Path(os.environ.get("QOYN_CACHE", Path(__file__).resolve().parents[3] / ".cache"))


class BM25Linker:
    name = "bm25"

    def __init__(self, docs: Sequence[Document], arabic_stem: bool = False):
        self.r = BM25Retriever(docs, arabic_stem=arabic_stem)
        self.name = self.r.name

    def rank(self, texts: Sequence[str], k: int = 20) -> List[Ranked]:
        return [[(h.doc.id, h.score) for h in self.r.search(t, k)] for t in texts]


class DenseLinker:
    """Bi-encoder retrieval. Prefixes follow each model's card (e5: 'query: '/'passage: ')."""

    def __init__(self, docs: Sequence[Document], model: str, query_prefix: str = "",
                 doc_prefix: str = "", batch_size: int = 64):
        from sentence_transformers import SentenceTransformer  # optional dependency
        import numpy as np
        self.np = np
        self.name = f"dense:{model.split('/')[-1]}"
        self.ids = [d.id for d in docs]
        self.model = SentenceTransformer(model, device="cpu")
        self.qp = query_prefix
        h = hashlib.sha256(("\n".join(d.id + d.text for d in docs) + model + doc_prefix).encode()).hexdigest()[:16]
        path = CACHE / f"emb_{model.replace('/', '_')}_{h}.npy"
        if path.exists():
            self.emb = np.load(path)
        else:
            self.emb = self.model.encode([doc_prefix + d.text for d in docs], batch_size=batch_size,
                                         normalize_embeddings=True, show_progress_bar=False).astype("float32")
            path.parent.mkdir(parents=True, exist_ok=True)
            np.save(path, self.emb)

    def rank(self, texts: Sequence[str], k: int = 20) -> List[Ranked]:
        q = self.model.encode([self.qp + t for t in texts], batch_size=64, normalize_embeddings=True,
                              show_progress_bar=False).astype("float32")
        sims = q @ self.emb.T
        out = []
        for row in sims:
            idx = self.np.argpartition(-row, min(k, len(row) - 1))[:k]
            idx = idx[self.np.argsort(-row[idx])]
            out.append([(self.ids[i], float(row[i])) for i in idx])
        return out


class RRFLinker:
    """Reciprocal Rank Fusion of several linkers (no score calibration needed)."""

    def __init__(self, linkers: Sequence, rrf_k: int = 60, depth: int = 50):
        self.linkers, self.rrf_k, self.depth = list(linkers), rrf_k, depth
        self.name = "rrf(" + "+".join(l.name for l in self.linkers) + ")"

    def rank(self, texts: Sequence[str], k: int = 20) -> List[Ranked]:
        runs = [l.rank(texts, self.depth) for l in self.linkers]
        out = []
        for qi in range(len(texts)):
            acc: dict = {}
            for run in runs:
                for r, (uri, _) in enumerate(run[qi], start=1):
                    acc[uri] = acc.get(uri, 0.0) + 1.0 / (self.rrf_k + r)
            out.append(sorted(acc.items(), key=lambda x: (-x[1], x[0]))[:k])
        return out


class RerankLinker:
    """Cross-encoder reranking of a first-stage linker's top-``depth`` candidates."""

    def __init__(self, first: object, docs: Sequence[Document], model: str = "BAAI/bge-reranker-v2-m3",
                 depth: int = 20):
        from sentence_transformers import CrossEncoder
        self.first, self.depth = first, depth
        self.text = {d.id: d.text for d in docs}
        self.ce = CrossEncoder(model, device="cpu", max_length=256)
        self.name = f"rerank:{model.split('/')[-1]}({first.name})"

    def rank(self, texts: Sequence[str], k: int = 20) -> List[Ranked]:
        cands = self.first.rank(texts, self.depth)
        out = []
        for t, cs in zip(texts, cands):
            if not cs:
                out.append([])
                continue
            scores = self.ce.predict([(t, self.text[u]) for u, _ in cs], show_progress_bar=False)
            out.append(sorted(((u, float(s)) for (u, _), s in zip(cs, scores)), key=lambda x: -x[1])[:k])
        return out


def e5(docs, size: str = "small") -> DenseLinker:
    return DenseLinker(docs, f"intfloat/multilingual-e5-{size}", "query: ", "passage: ")
