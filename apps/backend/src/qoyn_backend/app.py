"""FastAPI application: HTTP routes only. All engine access goes through EngineService.

Run:  python -m qoyn_backend            (host/port from QOYN_API_HOST / QOYN_API_PORT)
  or: uvicorn qoyn_backend.app:app
Interactive docs: http://127.0.0.1:8000/docs
"""
from __future__ import annotations

import os
from contextlib import asynccontextmanager
from typing import Optional

from fastapi import Depends, FastAPI
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from qoyn_shared import (API_VERSION, AnalyzeRequest, AnalyzeResponse, ErrorResponse, HealthResponse,
                         ProfileRequest, ProfileSkillsResponse, RecommendRequest, RecommendResponse)

from . import __version__
from .auth import Principal, require_role
from .db import Database
from .portal_api import PortalState, co, st, workflow_error_handler
from .service import EngineService, EngineUnavailable, UnknownOccupation
from .workflow import Workflow, WorkflowError

_ERRORS = {404: {"model": ErrorResponse}, 503: {"model": ErrorResponse}}


def create_app(service: Optional[EngineService] = None, portal: Optional[PortalState] = None) -> FastAPI:
    svc = service or EngineService()
    portal = portal or PortalState(lambda: Database(), lambda db: Workflow(db, svc))

    @asynccontextmanager
    async def lifespan(_app):
        if os.environ.get("QOYN_ENGINE_PRELOAD") == "1":   # load ESCO + model at startup, not on first request
            svc.engine()
        yield

    app = FastAPI(title="QOYN Career Engine API", version=__version__, lifespan=lifespan,
                  description="Evidence-based skill and occupation analysis over ESCO. "
                              "Contracts: packages/shared (qoyn_shared).")
    app.state.service = svc
    app.state.portal = portal

    origins = [o.strip() for o in os.environ.get("QOYN_CORS_ORIGINS", "").split(",") if o.strip()]
    if origins:
        app.add_middleware(CORSMiddleware, allow_origins=origins, allow_methods=["GET", "POST", "PUT", "PATCH"],
                           allow_headers=["Content-Type", "Authorization"])

    @app.exception_handler(EngineUnavailable)
    async def _unavailable(_, exc):
        return JSONResponse(status_code=503, content={"error": "ENGINE_UNAVAILABLE", "detail": str(exc)})

    app.add_exception_handler(WorkflowError, workflow_error_handler)

    @app.exception_handler(UnknownOccupation)
    async def _unknown(_, exc):
        return JSONResponse(status_code=404, content={"error": str(exc) or "UNKNOWN_OCCUPATION", "detail": ""})

    @app.get("/health", response_model=HealthResponse, tags=["service"])
    def health():
        return HealthResponse(status="ok", api_version=API_VERSION, engine_loaded=svc.loaded, linker=svc.linker)

    @app.post(f"/{API_VERSION}/profile/skills", response_model=ProfileSkillsResponse, responses=_ERRORS,
              tags=["profile"], summary="Skills found in a profile, explicit vs inferred, with evidence")
    def profile_skills(req: ProfileRequest):
        return svc.profile_skills(req.text, req.declared_skills, req.lang)

    @app.post(f"/{API_VERSION}/occupations/recommend", response_model=RecommendResponse, responses=_ERRORS,
              tags=["occupations"], summary="Rank ESCO occupations for a profile")
    def recommend(req: RecommendRequest):
        return svc.recommend(req.text, req.declared_skills, req.lang, req.top_k, req.scoring)

    @app.post(f"/{API_VERSION}/occupations/analyze", response_model=AnalyzeResponse, responses=_ERRORS,
              tags=["occupations"], summary="Readiness of a profile for one ESCO occupation, with gaps")
    def analyze(req: AnalyzeRequest):
        return svc.analyze(req.occupation_uri, req.text, req.declared_skills, req.lang)

    _alloc_cache: dict = {}

    @app.get(f"/{API_VERSION}/allocation", tags=["allocation"],
             responses={401: {"model": ErrorResponse}, 403: {"model": ErrorResponse}, 404: {"model": ErrorResponse}},
             summary="Optimised student-to-project team allocation (OR-Tools CP-SAT) over the legacy QOYN data")
    def allocation(_p: Principal = Depends(require_role("company", "admin"))):   # student data: never public
        from qoyn_projects import allocation as AL   # lazy: OR-Tools is only loaded when this route is used
        path = AL.DEFAULT_SNAPSHOT
        if not path.exists():
            return JSONResponse(status_code=404, content={"error": "LEGACY_SNAPSHOT_MISSING", "detail": path.name})
        key = (str(path), path.stat().st_mtime)
        if key not in _alloc_cache:                  # deterministic: same snapshot -> same result
            _alloc_cache.clear()
            _alloc_cache[key] = AL.run(path)
        return _alloc_cache[key]

    app.include_router(co)
    app.include_router(st)
    return app


app = create_app()
