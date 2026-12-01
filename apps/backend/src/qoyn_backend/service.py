"""The backend's ONLY integration point with the AI engine.

Routes never import qoyn_career directly; they call EngineService. The service:
- builds the engine lazily (loading ESCO + the embedding model takes time and memory),
- calls the engine's public methods unchanged (profile_skills / recommend / analyze),
- converts engine dictionaries into the shared contract models (qoyn_shared).
Engine logic, thresholds and scoring live in packages/ai-engine and are not reimplemented here.
"""
from __future__ import annotations

import threading
from typing import Callable, Optional

from qoyn_shared import (AnalyzeResponse, AnswerLevel, OccupationMatch, ProfileSkillsResponse, RecommendResponse)

_ANSWER_FIELDS = tuple(AnswerLevel.model_fields)


class UnknownOccupation(LookupError):
    pass


class EngineUnavailable(RuntimeError):
    pass


def _default_factory():
    from qoyn_career.analysis.esco_engine import build_default_engine
    return build_default_engine()


class EngineService:
    def __init__(self, factory: Callable[[], object] = _default_factory):
        self._factory = factory
        self._engine = None
        self._onet_attached = False
        self._lock = threading.Lock()

    # ---------------------------------------------------------------- lifecycle
    @property
    def loaded(self) -> bool:
        return self._engine is not None

    @property
    def linker(self) -> Optional[str]:
        return getattr(getattr(self._engine, "linker", None), "system", None) if self._engine else None

    def engine(self):
        if self._engine is None:
            with self._lock:
                if self._engine is None:
                    try:
                        self._engine = self._factory()
                    except (FileNotFoundError, ImportError, OSError) as e:
                        raise EngineUnavailable(str(e)) from e
        return self._engine

    def _ensure_onet(self, eng) -> None:
        # Same opt-in behaviour as the CLI's `esco-recommend --scoring bm25+onet`.
        if not self._onet_attached:
            with self._lock:
                if not self._onet_attached:
                    from qoyn_career.kg import onet
                    eng.attach_onet(onet.build(eng.store.occupations, eng.lexical.tax.resolve))
                    self._onet_attached = True

    # ---------------------------------------------------------------- operations
    def profile_skills(self, text: str, declared, lang: str) -> ProfileSkillsResponse:
        return ProfileSkillsResponse.model_validate(self.engine().profile_skills(text, declared, lang))

    def recommend(self, text: str, declared, lang: str, top_k: int, scoring: str) -> RecommendResponse:
        eng = self.engine()
        if scoring == "bm25+onet":
            self._ensure_onet(eng)
        items = eng.recommend(text, declared, top_k=top_k, lang=lang, scoring=scoring)
        if not items:
            return RecommendResponse(abstained=True, answer=None, occupations=[])
        top = items[0]
        answer = AnswerLevel.model_validate({k: top[k] for k in _ANSWER_FIELDS if k in top}) \
            if "answer_level" in top else None
        return RecommendResponse(abstained=False, answer=answer,
                                 occupations=[OccupationMatch.model_validate(x) for x in items])

    def analyze(self, occupation_uri: str, text: str, declared, lang: str) -> AnalyzeResponse:
        out = self.engine().analyze(occupation_uri, text, declared, lang)
        if out.get("ok") is False:
            raise UnknownOccupation(out.get("error", "UNKNOWN_OCCUPATION"))
        return AnalyzeResponse.model_validate(out)
