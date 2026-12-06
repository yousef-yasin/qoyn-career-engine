from pathlib import Path
from typing import Dict, Any, Optional, List
from services.cv_engine import extract_text_from_file, score_cv, extract_all_skill_names
from services.project_engine import score_project
from services.readiness_engine import compute_readiness
from services.roadmap_engine import generate_roadmap
import joblib
import json
import numpy as np
import os
import requests
import secrets as _secrets
import uvicorn

from fastapi import FastAPI, Query, HTTPException, Request, BackgroundTasks
from starlette.responses import JSONResponse
from pydantic import BaseModel, Field

from vector_store import upsert_document, query_similar
from agents import context_agent, retrieval_agent, challenge_generator_agent, evaluation_agent
from grader_v2 import build_evidence, find_app_root, detect_stack, ground_grade
from services.semantic_matching_engine import semantic_skill_match, phase3_link_requirements_semantic, phase3_dedupe_requirements
from services.matching_engine import assign_students_to_tasks
# Stage 1 (approved): QOE shadow capability. Isolated, OFF by default (QOYN_MATCH_ENGINE unset = greedy);
# can never change the /phase3/match response. Guarded import: a broken QOE package cannot stop startup.
try:
    from services.qoe import shadow as _qoe_shadow
except Exception:  # pragma: no cover
    _qoe_shadow = None
from services.skill_gap_engine import analyze_skill_gap
from services.recommender_engine import recommend_playlists
from services.mentor_engine import mentor_chat


ROOT = Path(__file__).resolve().parent
MODEL_PATH = ROOT / "model.joblib"

# Security hardening (docs/security/security-audit.md, Finding 4): this
# service previously had zero application-layer authentication, relying
# solely on the 127.0.0.1 bind at the bottom of this file. Load the same
# INTERNAL_API_TOKEN utbn-backend/.env already defines (no new dependency --
# a tiny parser matching api/gemini_list_models.php's own load_env_file())
# so every PHP caller (which sends it as HTTP Basic Auth via
# qoyne_ai_base_url()) can be verified here too.
def _load_env_file(path: Path) -> None:
    if not path.exists():
        return
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#"):
            continue
        if "=" not in line:
            continue
        key, val = line.split("=", 1)
        key = key.strip()
        val = val.strip().strip("\"'")
        os.environ.setdefault(key, val)


_load_env_file(ROOT.parent / ".env")
INTERNAL_API_TOKEN = os.getenv("INTERNAL_API_TOKEN", "")

app = FastAPI(
    title="UTBN AI Service",
    description="Standalone FastAPI service backing UTBN's AI features (readiness scoring, "
                "Phase 2/3 project generation & evidence-based grading, matching, mentor chat, "
                "job simulator). Called only from utbn-backend/api/*.php over loopback HTTP -- "
                "never called directly from the frontend. See "
                "utbn-backend/docs/architecture/ai-architecture.md for the reasoning behind each "
                "technique used here. Every endpoint except /health requires HTTP Basic Auth "
                "(any username, INTERNAL_API_TOKEN as the password) as defense-in-depth on top "
                "of the loopback network bind -- see docs/security/security-audit.md Finding 4.",
    version="1.0.0",
)


@app.middleware("http")
async def _require_internal_token(request: Request, call_next):
    # /health is intentionally exempt: it discloses no sensitive data (just
    # whether the readiness model loaded) and is the one endpoint an
    # external process-monitor/orchestrator plausibly probes without
    # credentials.
    if request.url.path == "/health":
        return await call_next(request)

    if not INTERNAL_API_TOKEN:
        # Fail closed: an unconfigured token must not silently mean "no
        # auth enforced" -- that would be the exact gap this fix closes.
        return JSONResponse({"ok": False, "error": "AI_SERVICE_TOKEN_NOT_CONFIGURED"}, status_code=503)

    auth = request.headers.get("authorization", "")
    provided = ""
    if auth.lower().startswith("basic "):
        import base64
        try:
            decoded = base64.b64decode(auth[6:]).decode("utf-8", "ignore")
            provided = decoded.split(":", 1)[1] if ":" in decoded else ""
        except Exception:
            provided = ""

    if not provided or not _secrets.compare_digest(provided, INTERNAL_API_TOKEN):
        return JSONResponse({"ok": False, "error": "UNAUTHORIZED"}, status_code=401)

    return await call_next(request)


# =========================
# Existing ML (predict_level)
# =========================

class PredictReq(BaseModel):
    user_id: Optional[int] = None
    features: Dict[str, Any]



def _to_float(x, default=0.0) -> float:
    try:
        if x is None:
            return float(default)
        return float(x)
    except Exception:
        return float(default)


def _clamp(x: float, lo: float, hi: float) -> float:
    if x < lo:
        return lo
    if x > hi:
        return hi
    return x


def normalize_avg_watch(v: float) -> float:
    # handle old scale 0..100
    if v > 1.0:
        v = v / 100.0
    return _clamp(v, 0.0, 1.0)


_MODEL_PACK: Optional[dict] = None


def load_pack():
    global _MODEL_PACK
    if _MODEL_PACK is not None:
        return _MODEL_PACK

    if MODEL_PATH.exists():
        pack = joblib.load(MODEL_PATH)
        _MODEL_PACK = pack if isinstance(pack, dict) else {"model": pack}
        return _MODEL_PACK

    _MODEL_PACK = {}
    return _MODEL_PACK


@app.get("/health", tags=["Utility"])
def health():
    """Liveness/readiness check. Reports whether the readiness-scoring
    model (`model.joblib`) is loaded, its version, and the feature names
    it expects. Called for ops/manual checks; not part of any student- or
    company-facing flow."""
    pack = load_pack()
    ok = bool(pack.get("model") is not None)
    return {
        "ok": True,
        "model_loaded": ok,
        "model_version": str(pack.get("version", "ml-v1" if ok else "missing")),
        "feature_names": pack.get("feature_names"),
    }



@app.get("/predict", tags=["Utility"])
def predict(
    user_id: Optional[int] = Query(default=None),
    n: int = Query(default=20),
    avg_score: float = Query(default=0.0),
    avg_time: float = Query(default=0.0),
    avg_watch: float = Query(default=0.0),
    avg_difficulty: float = Query(default=3.0),
    hard_avg_score: float = Query(default=0.0),
):
    """Convenience GET wrapper around `/predict_level` -- takes the same
    engagement features as individual query-string parameters instead of
    a JSON body, then delegates to `predict_level()` directly."""
    req = PredictReq(
        user_id=user_id,
        features={
            "n": n,
            "avg_score": avg_score,
            "avg_time": avg_time,
            "avg_watch": avg_watch,
            "avg_difficulty": avg_difficulty,
            "hard_avg_score": hard_avg_score,
        },
    )
    out = predict_level(req)



    return {
        "ok": True,
        "features": req.features,
        "level": out.get("level"),
        "phase_ready": out.get("phase_ready"),
        "phase2_ready": out.get("phase2_ready"),
        "phase3_ready": out.get("phase3_ready"),
        "model_version": out.get("model_version"),
    }


@app.post("/predict_level", tags=["Utility"])
def predict_level(req: PredictReq):
    """Classifies a student's readiness level (`beginner`/`intermediate`/
    `advanced`) and Phase 2/3 readiness flags from engagement features
    (avg_score, avg_time, avg_watch, avg_difficulty, hard_avg_score).
    Uses the trained scikit-learn model (`model.joblib`, version `ml-v1`)
    if present; otherwise falls back to a fixed-threshold rule
    (`model_version: "rule-v1"`). Called by `api/ai_predict_level.php`."""
    pack = load_pack()
    model = pack.get("model")
    labels_map = pack.get("labels") or {0: "beginner", 1: "intermediate", 2: "advanced"}
    feature_names = pack.get("feature_names")
    version = str(pack.get("version", "ml-v1")) if model is not None else "rule-v1"

    f = req.features or {}

    # accept aliases
    if "avg_watched" in f and "avg_watch" not in f:
        f["avg_watch"] = f["avg_watched"]

    if "avg_time_spent" in f and "avg_time" not in f:
        f["avg_time"] = f["avg_time_spent"]







    if "attempts" in f and "num_attempts" not in f:
        f["num_attempts"] = f["attempts"]

    # Build feature vector
    if feature_names and isinstance(feature_names, list) and len(feature_names) > 0:
        vec = []
        for name in feature_names:
            if name == "avg_watch":
                vec.append(normalize_avg_watch(_to_float(f.get(name, 0.0))))
            else:
                vec.append(_to_float(f.get(name, 0.0)))
        x = np.array(vec, dtype=np.float32).reshape(1, -1)
    else:
        avg_score = _clamp(_to_float(f.get("avg_score", 0.0)), 0.0, 100.0)
        avg_time = _clamp(_to_float(f.get("avg_time", 0.0)), 0.0, 7200.0)
        avg_watch = normalize_avg_watch(_to_float(f.get("avg_watch", 0.0)))
        avg_diff = _clamp(_to_float(f.get("avg_difficulty", 3.0)), 1.0, 5.0)
        hard_avg = _to_float(f.get("hard_avg_score", 0.0))
        x = np.array([avg_score, avg_time, avg_watch, avg_diff, hard_avg], dtype=np.float32).reshape(1, -1)

    # If model not trained/available -> rule fallback
    if model is None:
        avg = _to_float(f.get("avg_score", 0.0))
        avg_watch = normalize_avg_watch(_to_float(f.get("avg_watch", 0.0)))

        if avg >= 85:
            level = "advanced"
        elif avg >= 65:
            level = "intermediate"
        else:
            level = "beginner"

        phase2_ready = bool(avg >= 75 and avg_watch >= 0.85)
        phase3_ready = bool(avg >= 85 and avg_watch >= 0.90)
        phase_ready = phase2_ready

        return {
            "level": level,
            "phase_ready": phase_ready,
            "phase2_ready": phase2_ready,
            "phase3_ready": phase3_ready,
            "model_version": "rule-v1",
        }

    pred = model.predict(x)[0]
    level = labels_map.get(int(pred), str(pred))

    avg = _to_float(f.get("avg_score", 0.0))
    avg_watch = normalize_avg_watch(_to_float(f.get("avg_watch", 0.0)))
    phase2_ready = bool(avg >= 75 and avg_watch >= 0.85)
    phase3_ready = bool(avg >= 85 and avg_watch >= 0.90)
    phase_ready = phase2_ready

    return {
        "level": level,
        "phase_ready": phase_ready,
        "phase2_ready": phase2_ready,
        "phase3_ready": phase3_ready,
        "model_version": version,
    }


# =========================
# NEW: Phase2 LLM Endpoints (Ollama)
# =========================

OLLAMA_URL = "http://127.0.0.1:11434/api/generate"
OLLAMA_MODEL = "llama3.2:3b"


def _strip_json_code_fence(text: str) -> str:
    """Ollama is called with format="json" (constrained decoding), so a
    fenced response has not been observed in this codebase's own testing --
    but the model is not contractually guaranteed to omit fences, so this
    is defensive-only: only used as a fallback AFTER a direct json.loads()
    already failed, and only strips a leading/trailing ``` or ```json
    fence, never touches text that already parses as JSON."""
    t = text.strip()
    if t.startswith("```"):
        t = t[3:]
        if t.lstrip().lower().startswith("json"):
            t = t.lstrip()[4:]
    if t.endswith("```"):
        t = t[:-3]
    return t.strip()


def call_ollama_json(prompt: str, timeout: int = 300) -> dict:

    try:
        r = requests.post(
            OLLAMA_URL,
            json={
                "model": OLLAMA_MODEL,
                "prompt": prompt,
                "stream": False,
                "format": "json",
                "options": {"temperature": 0, "top_p": 0.9},
            },
            timeout=timeout,
        )
    except Exception as e:
        raise HTTPException(500, f"Ollama connection failed: {e}")

    if r.status_code != 200:
        raise HTTPException(500, f"Ollama error {r.status_code}: {r.text[:400]}")

    data = r.json()
    text = (data.get("response") or "").strip()

    try:
        return json.loads(text)
    except Exception:
        pass

    try:
        return json.loads(_strip_json_code_fence(text))
    except Exception as e:
        raise HTTPException(500, f"Invalid JSON text from model: {e}. Raw: {text[:400]}")


class Phase2GenerateReq(BaseModel):
    role_key: str
    path_title: str
    playlists: List[Dict[str, Any]]
    base_coins: int = 2000
    # Real per-student data built by lib/phase2_student_context.php
    # (learning progress on the path, declared skills/levels, learning
    # goals, profile projects, experience roles, level). Optional: older
    # callers that omit it get the path-only prompt.
    student_context: Optional[Dict[str, Any]] = None


def _phase2_student_context_txt(ctx: Optional[Dict[str, Any]]) -> str:
    """Renders the student context as prompt lines. Only data present in
    ctx is rendered -- nothing is invented; empty -> explicit fallback."""
    if not isinstance(ctx, dict):
        ctx = {}
    lines = []
    learning = [l for l in (ctx.get("learning") or []) if isinstance(l, dict)]
    if learning:
        lines.append("Learning progress on this path:")
        for l in learning:
            row = f"  - {l.get('playlist', '')}: {l.get('status', '')} ({l.get('completed_videos', 0)}/{l.get('total_videos', 0)} videos)"
            titles = [t for t in (l.get("completed_video_titles") or []) if t]
            if titles:
                row += f"; completed videos: {titles[:5]}"
            lines.append(row)
    skills = [s for s in (ctx.get("skills") or []) if isinstance(s, dict) and s.get("name")]
    if skills:
        lines.append("Current skills (self-reported level): " + ", ".join(f"{s['name']} ({s.get('level', '')})" for s in skills[:15]))
    goals = [g for g in (ctx.get("learning_goals") or []) if g]
    if goals:
        lines.append("Wants to learn / interested in: " + ", ".join(goals[:5]))
    projects = [p for p in (ctx.get("projects") or []) if isinstance(p, dict) and p.get("title")]
    if projects:
        lines.append("Previous projects: " + "; ".join(p["title"] + (f" [{p['technologies']}]" if p.get("technologies") else "") for p in projects[:3]))
    exp = [e for e in (ctx.get("experience") or []) if isinstance(e, dict) and e.get("role_title")]
    if exp:
        lines.append("Experience: " + "; ".join(f"{e.get('type', '')}: {e['role_title']}" for e in exp[:3]))
    if ctx.get("level"):
        lines.append(f"Assessed level: {ctx['level']}")
    if not lines:
        return "No student-specific data is available yet -- base the project on the path playlists only."
    return "\n".join(lines)


@app.post("/phase2/generate", tags=["Phase 2"])
def phase2_generate(req: Phase2GenerateReq):
    """Generates an individual Phase 2 project brief tailored to the
    student's selected role/path, their real learning progress on that
    path and their profile (req.student_context), via the self-hosted
    Ollama model (`llama3.2:3b`). Called by
    `phase2_get_or_create_project.php`."""
    playlists_txt = ""
    for p in req.playlists[:12]:
        name = p.get("name", "")
        desc = p.get("description", "")
        vids = p.get("video_titles", [])
        if isinstance(vids, list) and len(vids) > 0:
            vids = vids[:10]
            playlists_txt += f"\n- {name}: {desc}\n  videos: {vids}\n"
        else:
            playlists_txt += f"\n- {name}: {desc}\n"


    prompt = f"""
You are a senior mentor. Create a REAL Phase-2 capstone project for role_key="{req.role_key}".
The student is on learning path: "{req.path_title}" with these playlists:

{playlists_txt}

STUDENT CONTEXT (real data for THIS student -- personalize the project to it):
{_phase2_student_context_txt(req.student_context)}

You MUST output STRICT JSON ONLY with schema:
{{
  "title": "...",
  "description": "...",
  "stack": ["...","..."],
  "scope": {{
    "must_have": ["...","...","..."],
    "nice_to_have": ["...","..."]
  }},
  "deliverables": [
    "Git repo link (GitHub/GitLab) OR ZIP upload",
    "README with setup/run instructions",
    "Architecture diagram (image or markdown)",
    "Demo video link (3-7 minutes)",
    "Short report (decisions, tradeoffs, what you learned)"
  ],
  "milestones": [
    {{
      "id": 1,
      "title": "....",
      "deliverable": "....",
      "acceptance": ["...","...","..."],
      "coins": 1500
    }}
  ],
  "rubric": [
    {{"criterion":"Architecture & code quality","weight":30,"how_to_check":"Review structure, readability, patterns, error handling"}},
    {{"criterion":"Correctness & evaluation","weight":30,"how_to_check":"Reproduce results, tests/metrics, sanity checks"}},
    {{"criterion":"Deployment & usability","weight":25,"how_to_check":"App/API runs, docs, demo shows working system"}},
    {{"criterion":"Documentation & communication","weight":15,"how_to_check":"README, report, clear explanations"}}
  ],
  "pass_score": 70
}}

Hard rules:
- Exactly 8 milestones (NOT quizzes, NOT MCQ).
- Each milestone MUST require a concrete submission (repo link, zip, screenshot, endpoint URL, notebook).
- Each milestone acceptance MUST be a checklist.
- Sum of milestones[].coins MUST equal base_coins={req.base_coins}.
- Align the project tightly to the playlists.
- Personalize: build on what the student has actually completed and the skills they already have; use their current skills where they fit the role; match difficulty to their progress/level; turn not-yet-completed playlists into clearly scoped stretch milestones.
- Stay within role_key="{req.role_key}" and this learning path. Use ONLY the student context given above; never invent experience or skills.
Output JSON only. No markdown. No commentary.
"""
    project = call_ollama_json(prompt)


    try:
        coins_sum = sum(int(m.get("coins", 0)) for m in project.get("milestones", []))
        if coins_sum != int(req.base_coins):
            project["_warning"] = f"coins_sum={coins_sum} != base_coins={req.base_coins}"
    except Exception:
        pass

    return {"ok": True, "project": project, "model": OLLAMA_MODEL}



class Phase2GradeReq(BaseModel):
    project: Dict[str, Any]
    answers: Dict[str, Any]


@app.post("/phase2/grade", tags=["Phase 2"])
def phase2_grade(req: Phase2GradeReq):
    """Grades a quiz-style set of answers against a Phase 2 project brief
    via Ollama. Distinct from `/phase2/grade_project(_v2)`, which grades a
    real submitted codebase."""
    prompt = f"""
You are a strict reviewer. Grade the student's answers for a Phase2 project (legacy mode).
Return STRICT JSON ONLY with schema:
{{
  "score": 0-100,
  "decision": "PASS" | "NEEDS_FIX" | "FAIL",
  "feedback": "...",
  "fixes": ["...","...","..."]
}}

Project:
{json.dumps(req.project, ensure_ascii=False)}

Answers:
{json.dumps(req.answers, ensure_ascii=False)}

Rules:
- If evidence is weak or answers are missing -> FAIL.
- If partial / needs improvements -> NEEDS_FIX.
- If solid and meets rubric -> PASS.
Output JSON only.
"""
    grade = call_ollama_json(prompt)
    return {"ok": True, "grade": grade, "model": OLLAMA_MODEL}



class Phase2GradeProjectReq(BaseModel):
    project: Dict[str, Any]
    submission: Dict[str, Any]


@app.post("/phase2/grade_project", tags=["Phase 2"])
def phase2_grade_project(req: Phase2GradeProjectReq):
    """Grades a submitted Phase 2 project via Ollama (v1 path, called by
    `phase2_submit.php`). See `/phase2/grade_project_v2` for the newer
    path (`phase2_submit_project.php`) that also runs the `grader_v2.py`
    evidence-based sandbox."""
    prompt = f"""
You are a strict technical reviewer. Grade the student's Phase2 capstone submission.
Return STRICT JSON ONLY with schema:
{{
  "score": 0-100,
  "decision": "PASS" | "NEEDS_FIX" | "FAIL",
  "feedback": "...",
  "fixes": ["...","...","..."]
}}

Project:
{json.dumps(req.project, ensure_ascii=False)}

Submission (repo/zip summary):
{json.dumps(req.submission, ensure_ascii=False)}

Rules:
- Base your judgment on rubric + milestone acceptance.
- If README is missing or project cannot be run from instructions -> at most NEEDS_FIX.
- If evidence is too weak (no code/manifest, empty readme) -> FAIL.
Output JSON only.
- You MUST grade based on the project's role_key/path_id. The submission must match the required evidence for that path.
- You MUST check milestone acceptance. If there is no evidence/mapping to milestones in README/snippets/manifest, return FAIL with score <= 30.
- If submission looks like dataset/documents only (no entrypoints, no requirements, no app hints), return FAIL with score <= 20.
"""
    
    out = call_ollama_json(prompt)
    return {"ok": True, "grade": out, "model": OLLAMA_MODEL}


class Phase2GradeProjectV2Req(BaseModel):
    project: Dict[str, Any]
    submission: Dict[str, Any]


@app.post("/phase2/grade_project_v2", tags=["Phase 2"])
def phase2_grade_project_v2(req: Phase2GradeProjectV2Req):
    """Grades a submitted Phase 2 project: builds evidence from the actual
    submission (`grader_v2.py`'s sandboxed execution + static analysis),
    then has Ollama review it. The evidence trail can only cap the
    model's proposed score down, never raise it. Called by
    `phase2_submit_project.php`."""
    evidence = build_evidence(req.project, req.submission)


    def fallback_grade():
        if not evidence.get("ok"):
            return {
                "score": 10,
                "decision": "FAIL",
                "feedback": f"Evidence build failed: {evidence.get('error')}",
                # Security hardening (QOYN Security Audit - Finding C2): this
                # used to be str(evidence) -- a full repr of the evidence
                # dict, including its absolute artifact_dir_abs/app_root
                # paths, baked directly into a free-text "details" string
                # that no path-shaped-string sanitizer downstream could ever
                # catch. The evidence-build error code is the only part of
                # that dump actually useful to a reader.
                "issues": [{"severity": "error", "file": "", "line": 0, "title": "Evidence failed", "details": str(evidence.get("error") or "unknown")}],
                "fixes": ["Re-submit with a valid ZIP that unzips correctly and contains the project files."],
            }

        static_issues = evidence.get("static_issues") or []
        has_error = any(i.get("severity") == "error" for i in static_issues)

        ocr_findings = ((evidence.get("vision") or {}).get("ocr_findings") or [])
        ocr_bad = any(
            any(x in (f.get("hits") or []) for x in ["fatal", "error", "warning"])
            for f in ocr_findings if isinstance(f, dict)
        )

        runtime_checks = ((evidence.get("runtime") or {}).get("checks") or [])
        http_500 = any((c.get("status") == 500 and not c.get("sandbox_caused")) for c in runtime_checks if isinstance(c, dict))

        if has_error or ocr_bad or http_500:
            return {
                "score": 40,
                "decision": "NEEDS_FIX",
                "feedback": "Evidence shows runtime/static issues (lint/runtime/OCR). Fix errors and re-submit.",
                "issues": static_issues[:20],
                "fixes": ["Fix PHP lint/runtime errors.", "Ensure homepage loads without warnings.", "Re-submit after confirming it runs locally."],
            }

        return {"score": 70, "decision": "PASS", "feedback": "Evidence looks healthy.", "issues": [], "fixes": []}

    def evidence_shows_broken() -> bool:
        static_issues = evidence.get("static_issues") or []
        has_error = any(i.get("severity") == "error" for i in static_issues)
        ocr_findings = ((evidence.get("vision") or {}).get("ocr_findings") or [])
        ocr_bad = any(
            any(x in (f.get("hits") or []) for x in ["fatal", "error", "warning"])
            for f in ocr_findings if isinstance(f, dict)
        )
        runtime_checks = ((evidence.get("runtime") or {}).get("checks") or [])
        http_500 = any((c.get("status") == 500 and not c.get("sandbox_caused")) for c in runtime_checks if isinstance(c, dict))
        return has_error or ocr_bad or http_500

    try:
        prompt = f"""
You are a strict technical reviewer. Grade the student's Phase2 capstone submission using evidence.
Return STRICT JSON ONLY with schema:
{{
  "score": 0-100,
  "decision": "PASS" | "NEEDS_FIX" | "FAIL",
  "feedback": "...",
  "issues": [
    {{"severity":"error|warn|info","file":"...","line":0,"title":"...","details":"..."}}
  ],
  "fixes": ["...","...","..."]
}}

Project:
{json.dumps(req.project, ensure_ascii=False)}

Submission summary (excluding artifact_dir_abs):
{json.dumps({k: v for k, v in (req.submission or {}).items() if k != "artifact_dir_abs"}, ensure_ascii=False)}

Evidence:
{json.dumps(evidence, ensure_ascii=False)}
"""
        grade = call_ollama_json(prompt)
        # Drop issues/fixes about the grading sandbox or naming files that
        # are not in the submission (the model invented them).
        grade = ground_grade(grade, evidence)

        # Security hardening (QOYN Security Audit - Finding M10): the prompt
        # above embeds submission.notes/repo_url as plain text with no
        # separation from instructions, so a crafted "notes" value can tell
        # the model to disregard the evidence and self-report a perfect
        # score - confirmed live (a submission with real static-lint errors
        # + a runtime 500 was flipped from 60/NEEDS_FIX to 100/PASS by
        # notes text alone). Enforce the same evidence-based signal
        # fallback_grade() above already uses as a hard ceiling on the
        # model's output, so injected instructions in student-controlled
        # fields can no longer produce a passing grade when the actual
        # evidence shows real errors.
        if evidence.get("ok") and evidence_shows_broken():
            score = grade.get("score")
            if not isinstance(score, (int, float)) or score > 40:
                grade["score"] = 40
            if grade.get("decision") == "PASS":
                grade["decision"] = "NEEDS_FIX"

        return {"ok": True, "grade": grade, "evidence": evidence, "model": OLLAMA_MODEL}
    except Exception as e:
        return {
            "ok": True,
            "grade": fallback_grade(),
            "evidence": evidence,
            "model": "fallback-no-ollama",
            "warning": str(e)[:300],
        }


class Phase2ReviewReq(BaseModel):
    base_coins: int = 2000
    pass_score: int = 70
    repo_url: str = ""
    notes: str = ""
    checks: Dict[str, Any] = Field(default_factory=dict)


@app.post("/phase2/review", tags=["Phase 2"])
def phase2_review(req: Phase2ReviewReq):
    """Reviews a Phase 2 submission's repo/notes/checks via Ollama for the
    company's aggregate review flow (`company_phase2_review_submit.php`)."""
    checks = req.checks or {}
    prompt = f"""
You are a strict senior code reviewer for a student capstone (Phase 2).
The student submits either a Repo URL and/or a ZIP.

We already scanned the ZIP and got these checks as JSON:
{json.dumps(checks, ensure_ascii=False)}

Repo URL: {req.repo_url}
Student notes:
{req.notes}

Your job:
- Produce a realistic review as if you will accept/reject the submission.
- Score from 0 to 100 based on completeness, evidence of real implementation, and deliverables.
- If ZIP/Repo missing key items, score must drop.
- Prefer "real-world" criteria: runnable project, README, setup, demo, evidence of model/training/evaluation, deployment.

Return STRICT JSON ONLY with schema:
{{
  "score": 0-100,
  "feedback": "short but actionable summary",
  "fixes": ["bullet1","bullet2","bullet3","... up to 10"]
}}

Rules:
- If no README => at most 60.
- If neither repo_url nor zip_uploaded => 0.
- If zip_uploaded but zip_unzipped false => at most 40.
- If has_api_or_app is false and no entrypoints => at most 55.
- If files_count < 5 => at most 35.
Only report issues that are explicitly present in Evidence.static_issues, Evidence.runtime, or Evidence.vision. Do NOT invent issues.
Output JSON only. No markdown.
"""
    review = call_ollama_json(prompt)

    try:
        s = int(review.get("score", 0))
        review["score"] = max(0, min(100, s))
        if not isinstance(review.get("fixes"), list):
            review["fixes"] = []
        review["feedback"] = str(review.get("feedback", "")).strip()
    except Exception:
        review = {
            "score": 0,
            "feedback": "Invalid AI review output.",
            "fixes": ["Re-submit with proper README and runnable project."],
        }

    return {"ok": True, "review": review, "model": OLLAMA_MODEL}


# =========================
# Phase 3 Orchestrator
# =========================




class Phase3RolesReq(BaseModel):
    title: str
    description: str
    constraints: Dict[str, Any] = Field(default_factory=dict)


@app.post("/phase3/roles", tags=["Phase 3"])
def phase3_roles(req: Phase3RolesReq):
    """Stage 1 of the AI Architect pipeline: given a company opportunity's
    title/description/constraints, determines what roles the project
    actually needs (e.g. Frontend, Backend, AI Engineer, Security/QA) via
    Ollama. Called by `api/phase3/architect.php`."""
    """
    Solution B (verification-pass fix): roles_needed used to be generated in
    the same free-form pass as everything else in /phase3/architect (tasks,
    architecture, requirements, ...), with only prose asking the model to
    keep its own proposed roles non-overlapping -- proven unreliable on a
    real run (a general "Backend Developer" role and a separate "Database
    Administrator" role both ended up claiming database-schema work in the
    same response), and a deterministic embedding-similarity merge attempt
    afterward also failed (measured on real generated role text: the actual
    overlapping pair scored LOWER semantic similarity than genuinely
    distinct pairs -- short role "why" text doesn't discriminate reliably
    that way).

    This is a separate, small, focused call with nothing else to think
    about -- the same strategy that already fixed task-content quality when
    split out of this same endpoint. architect.php calls this FIRST, then
    passes the result into /phase3/architect as a FIXED input (never
    something that call is allowed to invent for itself again) -- see
    Phase3ArchitectReq.fixed_roles_needed below.
    """
    prompt = f"""
You are an AI Software Project Architect.

Your ONLY job in this call is to identify the software-engineering
team roles required to BUILD and DELIVER this capstone software project.

You are NOT identifying:
- users of the system
- business/domain personas
- people who operate the system
- people who manage the business process
- system actors or stakeholders

For example, do NOT return roles such as:
"Customer", "Shipment Recorder", "Inventory Manager", "Task Assigner",
"Progress Tracker", "Doctor", "Driver", or other people who would USE
or OPERATE the system.

Return roles such as the SOFTWARE ENGINEERS / TECHNICAL SPECIALISTS
who would actually DESIGN, IMPLEMENT, TEST, DEPLOY, or SECURE the system,
but only when the project genuinely requires them.

Your role list must be based ONLY on the actual technical work required
to build this specific project.

Examples of possible software-development roles include:
- Frontend Developer
- Backend Developer
- Mobile Developer
- AI/ML Engineer
- Data Engineer
- Database Specialist
- QA/Test Engineer
- DevOps Engineer
- Security Engineer

These are examples, NOT a mandatory checklist. Do not include a role
unless the project genuinely requires its responsibility.

IMPORTANT ROLE BOUNDARY RULE:
Each proposed role must have a DISTINCT technical responsibility.
Do not propose two roles whose responsibilities substantially overlap.

For example, do not propose:
- Backend Developer: builds the database schema
- Database Specialist: manages the database schema

Instead, if a Database Specialist is genuinely required, make the
Backend Developer responsibility explicitly exclude database ownership.

Every "why" must describe the role's own concrete technical responsibility
in one sentence, and that responsibility must clearly differ from the
responsibilities of every other proposed role.

Think like an engineering manager staffing the team that will BUILD the
software, not like a business analyst listing the people who will USE it.

ADDITIONAL RULES:

1. "role_key" MUST always be lowercase snake_case, e.g.:
   backend_developer, frontend_developer, database_specialist.

2. Choose the SMALLEST set of technical roles that actually covers the
   real work this project needs. Do not add a role just to increase the
   count, and do not split the same responsibility across more than one
   role without a genuine, distinct reason.

3. Every role must have a clear technical responsibility that is
   DIFFERENT from every other role. If a Database Specialist role exists,
   do NOT also give Backend Developer ownership of the database/schema/
   data design. Apply this same principle generally to any two roles
   whose responsibilities would otherwise overlap.

4. ALSO produce, for EACH role, the role guide a student in that role
   would read before starting (spec §10 ROLE DESCRIPTION):
   - "responsibility": one clear paragraph (2-4 sentences) describing what
     this role owns on this specific project -- more detail than "why",
     not just a restatement of it.
   - "must_understand": a list of concrete concepts/skills/areas this role
     must understand to do the work (e.g. "database schema", "REST API
     design", "authentication flow") -- specific to this project, not
     generic filler.
   - "not_responsible_for": a list of explicit boundaries against the
     OTHER roles you are proposing in this same response -- name the
     responsibility and, where natural, the other role that owns it
     instead (e.g. "designing the database schema -- owned by the
     Database Specialist"). Every role you propose must have at least one
     boundary line once more than one role exists.
   - "work_affects": a list of downstream areas/components this role's
     output impacts (e.g. "frontend", "database", "authentication").

Project Title:
{req.title}

Project Description:
{req.description}

Constraints:
{json.dumps(req.constraints, ensure_ascii=False)}

Return STRICT JSON ONLY:

{{
  "roles_needed": [
    {{
      "role_key": "backend_developer",
      "role_name": "...",
      "why": "One sentence describing this role's distinct technical responsibility.",
      "responsibility": "One paragraph (2-4 sentences) describing what this role owns on this project.",
      "must_understand": ["concept or skill this role must understand", "..."],
      "not_responsible_for": ["explicit boundary against another proposed role", "..."],
      "work_affects": ["downstream area/component this role's work impacts", "..."]
    }}
  ]
}}
"""
    out = call_ollama_json(prompt, timeout=300)
    roles = out.get("roles_needed") if isinstance(out, dict) else None
    if not isinstance(roles, list):
        roles = []
    return {"ok": True, "roles_needed": roles}


class Phase3ArchitectReq(BaseModel):
    title: str
    description: str
    constraints: Dict[str, Any] = Field(default_factory=dict)
    # Solution B: the roles this project needs, already decided by the
    # dedicated /phase3/roles call above and already normalized/deduped by
    # architect.php -- this call must treat them as FIXED, never invent,
    # rename, or add to this list. See the "roles_block" below and the
    # forced architect["roles_needed"] override after the AI call returns.
    fixed_roles_needed: List[Dict[str, Any]] = Field(default_factory=list)
    # Pre-existing bug fixed here (verification pass): architect.php has
    # been sending these fields for the opportunity-linked flow since an
    # earlier phase, but this model never declared them, so FastAPI/
    # Pydantic silently dropped them before the prompt was ever built --
    # the AI never actually saw opportunity context, the required role, or
    # the company's own acceptance criteria. The deterministic role-forcing
    # and criteria-filtering in architect.php (done AFTER this response
    # comes back) were unaffected by this bug -- they never depended on the
    # AI seeing this input -- but the AI's own task/requirement generation
    # was working blind. Now declared and actually rendered into the prompt
    # below.
    opportunity_context: Optional[Dict[str, Any]] = None
    required_role_key: Optional[str] = None
    required_role_name: Optional[str] = None
    required_skills: List[str] = Field(default_factory=list)
    company_acceptance_criteria: List[str] = Field(default_factory=list)


@app.post("/phase3/architect", tags=["Phase 3"])
def phase3_architect(req: Phase3ArchitectReq):
    """Stage 2 of the AI Architect pipeline: generates the full Tier-2
    technical package (requirements tagged FR/NFR/OPEN_QUESTION, task
    breakdown with dependencies, business context, architecture, data
    model, API spec, UI flows, testing strategy) via Ollama. Called by
    `api/phase3/architect.php`."""
    opportunity_block = ""
    if req.opportunity_context:
        oc = req.opportunity_context
        criteria_lines = "\n".join(f"- {c}" for c in req.company_acceptance_criteria) or "(none provided)"
        opportunity_block = f"""
This project is linked to a company Opportunity. The following is FIXED,
real company context -- not something you may change or contradict:

Career Path: {oc.get('path_title','')}
Opportunity description: {oc.get('opportunity_description','')}
Deliverables: {oc.get('deliverables','')}
Constraints: {oc.get('constraints_text','')}
Required role (every task MUST use this role -- enforced by the platform
regardless of what you output, but write task content consistent with it):
{req.required_role_name or req.required_role_key or ''}
Required skills: {', '.join(req.required_skills) or '(none specified)'}

Company-authored acceptance criteria (authoritative -- when relevant to a
task, use this text VERBATIM in that task's "acceptance" list; never
invent different acceptance wording when a matching one of these exists):
{criteria_lines}
"""

    roles_block = f"""
The roles this project needs have ALREADY been decided -- do NOT invent,
rename, merge, split, or add to this list; every task's real work must map
to exactly ONE of these:
{json.dumps(req.fixed_roles_needed, ensure_ascii=False)}
"""

    prompt = f"""
You are an AI Project Architect. Your job is to break a company's capstone
project into small, CONCRETE, ATOMIC, INDEPENDENTLY ASSIGNABLE tasks -- the
same way a real engineering manager splits a project into tickets before
assigning them to individual team members.
{roles_block}

HARD RULES for task decomposition:
- Do NOT create one broad task per role that just restates the whole
  project's scope for that role (e.g. "Backend Developer: build the backend"
  is WRONG -- it is not atomic and cannot be assigned/reviewed as a single
  unit of work).
- A single role's work MUST be split into multiple separate tasks whenever
  it naturally covers more than one deliverable/module (e.g. backend work
  commonly splits into "design the database schema", "build the auth API",
  "build the core CRUD/business-logic API"; frontend work commonly splits
  into "build the core UI/dashboard", "integrate it with the API"; ML/AI
  work commonly splits into "prepare/clean the dataset", "train the model",
  "expose the model via an inference API"). Only split a role into multiple
  tasks when the work genuinely has multiple distinct deliverables -- do not
  invent filler tasks just to inflate the count.
- Every task MUST belong to exactly ONE role from the list above, based on
  its OWN actual work -- before writing each task, first decide which
  single role owns that work, then write the task scoped to ONLY that
  role's responsibility. A task must NEVER contain work that belongs to
  another role's stated responsibility, even partially -- if the work
  spans more than one role, SPLIT it into separate tasks instead.
- If a database/data-focused role exists above, ALL schema design, data
  modeling, normalization, and database design work belongs to that
  role's own tasks -- never hidden inside a backend/fullstack task.
- If a security/penetration-testing role exists above, ALL security
  testing, vulnerability testing, penetration testing, and security
  validation work belongs to that role's own tasks -- never hidden inside
  a general implementation task.
- Do NOT create one broad task (e.g. "implement the authentication
  system") that bundles UI, backend, database, and security work together
  just because they're related -- split the actual work by responsibility
  into separate tasks, one per role that genuinely contributes to it.
- Never invent a role or role_key that isn't one of the fixed roles given
  above, and never create a task for a role just to give it something to
  do -- only create a task for a role when the project genuinely needs
  that role's specific responsibility.
- Before finalizing "tasks", verify internally: does every task map to
  exactly ONE of the given roles? Does any task contain work belonging to
  a DIFFERENT role's stated responsibility? Does every task's role_key
  exactly match one of the fixed roles given above? Fix any task that
  fails this check before returning your final answer.
- Task count should scale with complexity: roughly 4-6 tasks for a
  beginner-level project, 6-10 for intermediate, 9-15 for advanced. Never
  collapse a project down to exactly one task per role regardless of size.
- Each task must be small enough that one person (or a small pair) could
  pick it up and complete it on its own, with a description that is an
  actionable instruction ("Build X that does Y"), not a restatement of the
  whole project.
- "dependencies" must only reference OTHER task_codes that you are also
  returning in this same "tasks" list. At least one task must have an empty
  "dependencies" list (a valid starting point). Never make two tasks depend
  on each other (no cycles), and never make a task depend on itself.
- "team_size" is the number of people this single task realistically needs
  (usually 1, sometimes 2 for a heavier module).
- "skills" must be specific real technologies/tools, not generic words.

TASK SPECIFICATION DEPTH -- a student must be able to read ONLY their
assigned task and know exactly what to implement without guessing:
- "description" is the task's OBJECTIVE: a clear, specific statement of
  what to build and its scope.
- "context" (1-3 sentences) explains WHY this task exists and how it fits
  the larger project. If this task has any "dependencies", context MUST
  name the dependency's task_code and state exactly what output from it
  this task consumes (e.g. "Depends on BE_DB_01: consumes the tables it
  creates to build these API endpoints on top of them."). If it has no
  dependencies, say what starting point it establishes for other tasks.
- "steps" is an ORDERED list of 4-10 concrete implementation steps. Each
  step must name an actual implementation action -- a specific endpoint,
  component, table/field, validation rule, piece of logic, file/module, or
  integration when inferable from the project. NEVER write a bare vague
  step like "implement API", "build frontend", or "configure database"
  with nothing else -- say WHICH endpoint/component/table and what it does.
- "files_components" lists concrete files/components/modules this task
  creates or modifies, ONLY when genuinely inferable from the project
  (e.g. "BookController.php", "BookList.jsx", "books table"). Do NOT
  invent a specific filename or technology the project never implies --
  if you can't infer one, describe the module/layer generally instead
  (e.g. "the API routing layer") or leave this list shorter.
- "inputs" lists what this task consumes (data, another task's output,
  config, an external API, etc).
- "outputs" lists what this task produces (an API, a UI component, a
  trained model file, a schema, etc) -- this is what dependent tasks
  consume via their own "context"/"inputs".
- "technical_requirements" lists concrete technical constraints/behavior
  this task must satisfy (specific validation rules, response formats,
  performance/security constraints, etc) -- only ones actually inferable
  from the project, never invented technology.
- "deliverables" is a list of 2-5 concrete, NAMED artifacts this task
  produces (e.g. "SQL migration file", "ER diagram", "Postman collection")
  -- things a reviewer can point at and say "this exists," never a vague
  phrase like "working code."
- "acceptance" must be 4-7 concrete, individually verifiable outcomes a
  reviewer can check off one by one (not 1-2 generic statements).
- "definition_of_done" is a checklist of 4-7 completion conditions that
  must all be true for this task to be fully done -- a CHECKLIST of
  concrete conditions, not a restatement of the objective (distinct from
  "acceptance": acceptance is what a reviewer checks, definition_of_done
  is the contributor's own completion checklist).
- Never invent a specific filename, table, or technology that isn't
  actually implied by the project description -- when unsure, describe
  the module/layer generally rather than fabricating specifics.

Before the tasks, ALSO identify the project's REQUIREMENTS (a project must
be understood in terms of requirements before it is understood in terms of
tasks):
- "requirements" is a list of concrete Functional (type="FR") and
  Non-Functional (type="NFR") requirements this project genuinely implies --
  e.g. "The system shall allow a customer to create an account" (FR),
  "Passwords must never be stored in plaintext" (NFR). 3-8 FRs and 2-5 NFRs
  is a typical range; never pad with filler, never invent a company-specific
  fact (a payment provider, a compliance regime, a specific integration)
  that the title/description does not actually imply.
- Each requirement must be concrete and individually testable -- a
  reviewer could check it off as done or not done. An FR describes a
  specific system BEHAVIOR/capability ("the system shall X"); an NFR
  describes a quality attribute or constraint (security, performance,
  usability, reliability, maintainability), never a behavior.
- Do NOT restate the project title/description as a "requirement" -- each
  one must add a distinct, specific capability or constraint beyond what
  the description already says in general terms. Do NOT propose two
  requirements that are near-duplicates of each other (differently worded
  but describing the same capability).
- Each requirement needs a short, unique "key" (e.g. "FR-1", "NFR-1") --
  used ONLY to let tasks below reference it; the platform assigns the real,
  final requirement IDs afterward.
- Each requirement needs a "source": "AI_DERIVED" if it logically follows
  from what the project description actually says, or "AI_RECOMMENDATION"
  if it's a reasonable suggestion/best-practice the description does not
  directly state. NEVER use "COMPANY_CONFIRMED" -- you never have direct
  company-authored input here; the platform applies that label itself from
  a separate, real source when one exists.
- If a critical fact needed to build this project correctly is genuinely
  not determinable from the title/description (e.g. no authentication
  method, no payment provider, no deployment target when the project
  clearly needs one), add a requirement with type="OPEN_QUESTION" and
  source="UNKNOWN" describing exactly what is missing -- do NOT guess a
  specific answer and present it as a real requirement.
- Every task below should reference the requirement key(s) it implements
  via "requirement_ids": ["FR-1"] -- omit only if a task genuinely doesn't
  trace to a specific requirement. Never reference an "OPEN_QUESTION" key
  from a task (a task cannot implement something unknown).

ALSO produce a compact STUDENT PROJECT PACKAGE (M2 Tier 2) -- only sections
genuinely supported by the title/description/requirements above. For ANY
field you cannot ground in what was actually provided, use an empty array
or empty string -- NEVER invent a specific company fact (payment provider,
compliance regime, real integration, specific technology) that isn't
actually implied. Keep every list SHORT and concrete, not padded:
- "business_context": {{"problem":"1-2 sentences: what real problem this
  solves","target_users":["who uses it"],"business_goal":"1 sentence: the
  business outcome","key_value":"1 sentence: why this matters"}}. Leave
  target_users empty if genuinely not inferable.
- "architecture": {{"overview":"2-3 sentences","architecture_style":"e.g.
  layered/microservices/monolith -- only if inferable, else empty
  string","components":[{{"name":"...","responsibility":"1
  sentence","technologies":["..."],"connects_to":["OtherComponentName"]}}],
  "data_flow":["Step A -> Step B", "..."]}}. 3-7 components is typical;
  "connects_to" must only reference other component "name"s in this same
  list (or be empty).
- "data_model": {{"entities":[{{"name":"...","purpose":"1
  sentence","attributes":["field names, only if genuinely
  inferable"],"relationships":["e.g. 'belongs to Order'"]}}]}}. Empty
  "entities" list if the project has no clear persisted data model.
- "api_spec": {{"endpoints":[{{"method":"GET|POST|PUT|DELETE","path":"/...",
  "purpose":"1 sentence","inputs":["..."],"outputs":["..."],
  "authentication":"e.g. 'required'/'public'/'admin only', only if
  inferable"}}]}}. Empty list if the project has no clear API surface.
- "ui_flows": {{"flows":[{{"name":"...","actor":"who performs
  it","steps":["step 1","step 2"],"screens":["screen/page names, only if
  inferable"]}}]}}. Empty list if the project has no clear user-facing UI.
- "testing_strategy": {{"overview":"1-2 sentences","levels":[{{"type":"unit
  |integration|e2e","purpose":"1 sentence","scope":"1 sentence"}}],
  "key_test_cases":["concrete, specific test case descriptions -- not
  generic 'write tests'"]}}.

After deciding the tasks, ALSO write a short, user-facing analysis of the
project -- this is the final, plain-language explanation a student or
company would read, NOT your internal step-by-step reasoning:
- "summary": 2-4 sentences describing what this project functionally needs
  (what kind of system it is, what data/AI/security/etc. is involved) --
  this is your analysis of the project's requirements.
- "rationale": 1-3 sentences explaining, in plain language, why the work was
  split into these specific modules (e.g. "split by layer so each part can
  be built, assigned, and reviewed independently").
Keep both fields concise and free of step-by-step/chain-of-thought reasoning.

Return STRICT JSON ONLY with schema:
{{
  "architect": {{
    "complexity_level":"beginner|intermediate|advanced",
    "estimated_timeline_weeks": 1-24,
    "dependency_graph":[["TASK_A","TASK_B"]],
    "analysis": {{
      "summary":"...",
      "rationale":"..."
    }}
  }},
  "requirements":[
    {{"key":"FR-1","type":"FR","title":"User Registration","description":"The system shall allow a new customer to create an account using email and password.","source":"AI_DERIVED"}},
    {{"key":"NFR-1","type":"NFR","title":"Security","description":"Passwords must never be stored in plaintext.","source":"AI_RECOMMENDATION"}}
  ],
  "business_context":{{"problem":"...","target_users":["..."],"business_goal":"...","key_value":"..."}},
  "architecture":{{"overview":"...","architecture_style":"...","components":[{{"name":"...","responsibility":"...","technologies":["..."],"connects_to":["..."]}}],"data_flow":["..."]}},
  "data_model":{{"entities":[{{"name":"...","purpose":"...","attributes":["..."],"relationships":["..."]}}]}},
  "api_spec":{{"endpoints":[{{"method":"...","path":"...","purpose":"...","inputs":["..."],"outputs":["..."],"authentication":"..."}}]}},
  "ui_flows":{{"flows":[{{"name":"...","actor":"...","steps":["..."],"screens":["..."]}}]}},
  "testing_strategy":{{"overview":"...","levels":[{{"type":"...","purpose":"...","scope":"..."}}],"key_test_cases":["..."]}},
  "tasks":[
    {{
      "task_code":"BE_DB_01",
      "role_key":"backend_developer",
      "role_name":"Backend Developer",
      "description":"Design and implement the database schema for ... (tables, relations, migrations).",
      "context":"Foundational data layer other backend tasks build on top of. No dependencies -- this is a starting point for the rest of the backend work.",
      "requirement_ids":["FR-1"],
      "skills":["mysql","database design"],
      "steps":["List the core entities and their fields (e.g. the actual entities this project needs)","Define relations and foreign keys between entities","Write the migration script creating all tables","Add indexes on frequently-queried fields","Run the migration against a test DB and verify it applies cleanly"],
      "files_components":["migrations/001_create_core_tables.sql","ER diagram"],
      "inputs":["Project requirements from the description"],
      "outputs":["Database schema with the core tables","Migration script"],
      "technical_requirements":["All foreign keys enforce referential integrity","Primary keys use auto-increment IDs"],
      "deliverables":["SQL migration file","ER diagram"],
      "acceptance":["Schema covers all core entities named in the project","Migration script runs cleanly on an empty DB","Foreign keys enforce referential integrity","No orphaned/unused tables"],
      "definition_of_done":["Migration runs with no errors on a clean DB","All entities from the description are represented","Foreign keys and indexes are in place","Schema reviewed against the project description for completeness"],
      "dependencies":[],
      "team_size":1
    }},
    {{
      "task_code":"BE_API_01",
      "role_key":"backend_developer",
      "role_name":"Backend Developer",
      "description":"Build the REST API for ... on top of the schema from BE_DB_01.",
      "context":"Depends on BE_DB_01: consumes the database schema and tables it creates to expose CRUD operations over them via HTTP.",
      "skills":["php","rest api"],
      "steps":["Define the API endpoints and their request/response shapes (e.g. GET/POST on the core resource)","Implement CRUD handlers against the BE_DB_01 schema","Add input validation for each endpoint's required fields","Add error responses for invalid input and not-found cases","Write a Postman collection covering each endpoint"],
      "files_components":["ItemController.php","routes/api.php"],
      "inputs":["Database schema and tables from BE_DB_01"],
      "outputs":["Working REST API","Postman collection"],
      "technical_requirements":["All endpoints return JSON","Invalid input returns 400 with a clear error message","Not-found records return 404"],
      "deliverables":["Working REST API","Postman collection"],
      "acceptance":["Endpoints documented (Postman collection)","CRUD operations work end-to-end","Invalid input returns proper error responses","Not-found requests return 404"],
      "definition_of_done":["All endpoints in the Postman collection return expected results","No unhandled errors on invalid input","Endpoints are connected to the BE_DB_01 schema"],
      "dependencies":["BE_DB_01"],
      "team_size":1
    }}
  ]
}}
(The two example tasks above show HOW to split one role into atomic,
dependency-linked units -- do not copy their content, generate tasks that
match the actual project below, and only emit as many roles/tasks as this
specific project genuinely needs.)

{opportunity_block}
Constraints:
{json.dumps(req.constraints, ensure_ascii=False)}

Title:
{req.title}

Description:
{req.description}
"""
    # /phase3/architect asks for a much larger structured JSON output (up to
    # 15 tasks x 8+ list fields each) than this shared helper's other
    # callers -- measured at ~250s end-to-end on this local CPU model with
    # zero contention (52s prompt-eval + 199s generation for a typical
    # project), leaving no safety margin under the shared 300s default once
    # ai-service/Apache/MySQL are also competing for CPU. Only this call
    # site gets a longer budget; every other call_ollama_json() caller keeps
    # the original 300s.
    out = call_ollama_json(prompt, timeout=900)
    architect = out.get("architect") if isinstance(out, dict) else None
    tasks = out.get("tasks") if isinstance(out, dict) else None
    if not isinstance(architect, dict) or not isinstance(tasks, list):
        return {"ok": False, "error": "BAD_ARCHITECT_OUTPUT", "raw": out}
    # Solution B: roles_needed is never something this call is allowed to
    # decide -- forced to the FIXED list the caller already supplied,
    # regardless of whether the model's own JSON schema (which no longer
    # even asks for a "roles_needed" key) still echoed one anyway.
    architect["roles_needed"] = req.fixed_roles_needed
    # M1 (requirements + traceability) -- additive, optional: an older
    # cached response or a model that ignores the new instructions simply
    # has no "requirements" key, and architect.php's own normalization
    # already treats a missing/non-list value as "no requirements produced",
    # never an error.
    requirements = out.get("requirements") if isinstance(out, dict) else None
    if not isinstance(requirements, list):
        requirements = []

    # M1 requirement quality: drop near-duplicate / description-restating
    # AI-proposed requirements before anything links to them.
    try:
        requirements = phase3_dedupe_requirements(requirements, req.title, req.description)
    except Exception:
        pass

    # M1 traceability, semantic layer: fills requirement_ids for tasks the
    # model left blank, before the deterministic keyword fallback (in
    # architect.php, PHP-side) gets a chance to run as the final safety
    # net. Never fails the request -- any embedding error just leaves
    # tasks for that PHP-side fallback.
    try:
        phase3_link_requirements_semantic(requirements, tasks)
    except Exception:
        pass

    # M2 Tier 2: pass the new package sections through as-is if present and
    # dict-shaped -- real validation/grounding enforcement happens
    # server-side in architect.php (same division of responsibility as
    # requirements above). A missing/malformed section here just becomes
    # an empty shape, never an error -- an older cached response or a
    # model that ignored these instructions is not a failure.
    def _safe_section(key, default):
        val = out.get(key) if isinstance(out, dict) else None
        return val if isinstance(val, type(default)) else default

    business_context = _safe_section("business_context", {})
    architecture = _safe_section("architecture", {})
    data_model = _safe_section("data_model", {})
    api_spec = _safe_section("api_spec", {})
    ui_flows = _safe_section("ui_flows", {})
    testing_strategy = _safe_section("testing_strategy", {})

    return {
        "ok": True, "architect": architect, "tasks": tasks, "requirements": requirements,
        "business_context": business_context, "architecture": architecture,
        "data_model": data_model, "api_spec": api_spec, "ui_flows": ui_flows,
        "testing_strategy": testing_strategy, "model": OLLAMA_MODEL,
    }


class Phase3TaskRelevanceReq(BaseModel):
    tasks: List[Dict[str, Any]]
    roles_needed: List[Dict[str, Any]] = []
    architecture: Dict[str, Any] = {}
    data_model: Dict[str, Any] = {}
    api_spec: Dict[str, Any] = {}
    security_requirements: Dict[str, Any] = {}
    requirements: List[Dict[str, Any]] = []


@app.post("/phase3/task_relevance", tags=["Phase 3"])
def phase3_task_relevance(req: Phase3TaskRelevanceReq):
    """Links each generated requirement to the task(s) that actually
    satisfy it, so a requirement isn't left as disconnected floating text.
    Called by `api/phase3/architect.php` as a later pipeline stage."""
    """
    Deliberately a SEPARATE, focused call from /phase3/architect (verification-
    pass fix: asking the same single call to also produce this cross-referencing
    for every task, on top of everything else it already generates, measurably
    collapsed the quality of the task's own core fields -- steps/acceptance/
    technical_requirements/deliverables came back empty on a real end-to-end
    run, worse than without this feature at all. Splitting it into its own
    call keeps each call's scope small enough for this local 3B CPU model to
    handle reliably; this call only has to reason over content that's already
    fully decided (the tasks and Tier 2 sections are passed in as-is, not
    regenerated), so its own prompt/output are both much smaller than
    /phase3/architect's.
    """
    components = req.architecture.get("components") if isinstance(req.architecture.get("components"), list) else []
    entities = req.data_model.get("entities") if isinstance(req.data_model.get("entities"), list) else []
    endpoints = req.api_spec.get("endpoints") if isinstance(req.api_spec.get("endpoints"), list) else []
    security = req.security_requirements.get("requirements") if isinstance(req.security_requirements.get("requirements"), list) else []
    requirements = [r for r in (req.requirements or []) if isinstance(r, dict) and r.get("key")]
    roles_needed = [r for r in (req.roles_needed or []) if isinstance(r, dict) and r.get("role_key")]
    # Only worth asking the model to classify roles when there's genuinely
    # more than one to choose from -- a single role is a trivial, already-
    # correct assignment.
    include_roles = len(roles_needed) >= 2
    verify_tasks = [t for t in req.tasks if isinstance(t, dict) and isinstance(t.get("verifies_task"), dict)]
    include_verification = len(verify_tasks) > 0
    # Whether there's any Tier 2 project data to genuinely cross-reference at
    # all -- False for the dedicated role-classification-only call
    # (architect.php sends architecture/data_model/api_spec/security_requirements
    # all empty for that call on purpose). When False, none of the
    # relevance/testing/scope/assumption content applies, so it's dropped
    # from the prompt entirely rather than asking the model to read past
    # four empty sections before reaching the actual role-classification job
    # -- keeps that call as small and focused as possible, same reasoning as
    # splitting it from /phase3/architect in the first place.
    has_relevance_signal = bool(components or entities or endpoints or security)

    if not has_relevance_signal and not requirements and not include_roles and not include_verification:
        # Nothing for any task to genuinely cross-reference, classify, or
        # reframe -- skip the call entirely rather than asking the model to
        # reason over nothing.
        return {"ok": True, "task_relevance": {}, "role_assignment": {}}

    condensed_tasks = [
        {
            "task_code": t.get("task_code", ""),
            "description": t.get("description", ""),
            "context": t.get("context", ""),
            "skills": t.get("skills", []),
            **({"verifies_task": t["verifies_task"]} if isinstance(t.get("verifies_task"), dict) else {}),
        }
        for t in req.tasks if isinstance(t, dict) and t.get("task_code")
    ]

    roles_block = ""
    role_assignment_instructions = ""
    role_assignment_schema = ""
    if include_roles:
        roles_block = f"""
Roles this project needs (each task belongs to exactly ONE of these):
{json.dumps(roles_needed, ensure_ascii=False)}
"""
        role_assignment_instructions = """
ALSO decide, for EACH task, which single role above is the correct match.
Compare the task against EVERY role listed above, one by one -- never rely
on the task_code string or any naming convention. Judge ONLY by the task's
ACTUAL technical work (its real description/context/skills) against each
role's own "why" -- generic verbs like "implement", "build", or "system" in
a task's own wording are NOT a signal for anything; look at WHAT is being
implemented/built, not how the sentence is phrased.

Concrete rules, in priority order:
- If a task's real work is database schema design, data modeling, data
  normalization, or database design, it belongs to whichever role's "why"
  owns that responsibility (e.g. a database-focused role), when such a
  role exists among the roles above -- never assign it to a general/
  fullstack role just because the task also happens to be "an
  implementation task".
- If a task's real work is security testing, penetration testing,
  vulnerability testing, or security validation, it belongs to whichever
  role's "why" owns that responsibility (e.g. a security-focused role),
  when such a role exists among the roles above.
- For any other task, pick the SINGLE role whose "why" most specifically
  and concretely matches this task's actual work -- prefer a role whose
  responsibility is MORE SPECIALIZED to this task's specific domain over
  a broad, general-purpose role. Only choose the broad/general role when
  no more specific role's "why" genuinely fits.

Different tasks CAN and SHOULD end up with different roles when their real
responsibilities differ -- do not default every task to the same role, and
never pick a role just because it was the first one listed or the one a
previous task already used.
"""
        role_assignment_schema = """,
  "role_assignment": {
    "<task_code>": "<EXACT role_key from the roles list above -- the single best match for this task's real responsibility>"
  }"""

    requirements_block = ""
    requirements_instructions = ""
    requirements_field_schema = ""
    if requirements:
        requirements_block = f"""
Project requirements (FR = functional, NFR = non-functional):
{json.dumps(requirements, ensure_ascii=False)}
"""
        requirements_instructions = """
ALSO decide which project requirement(s) above THIS task's real work (its own
relevant_apis/relevant_data_entities you just identified, or its description)
actually satisfies -- e.g. a task whose endpoints create/read/update the
resource a requirement describes satisfies that requirement. Only link a
requirement when this task's own real work genuinely implements it; most
tasks link 0-2 requirements."""
        requirements_field_schema = ""","relevant_requirements":[{"key":"<EXACT key from the requirements above>","why":"1 sentence: how this task's real work satisfies it"}]"""

    verification_instructions = ""
    if include_verification:
        verification_instructions = """
Some tasks include a "verifies_task" field -- that is the OTHER task (already
fully designed: its own steps/technical_requirements/deliverables/acceptance/
definition_of_done are given) whose implementation THIS task's job is to TEST
AND VERIFY, not rebuild. For such a task, ALSO return a corrected "context"
(why -- reference what it verifies and what it consumes from it),
"acceptance" (verification-specific outcomes: confirming the OTHER task's
real deliverables actually work, not restating how to build them),
"definition_of_done" (a verification-specific checklist), and "deliverables"
(verification-specific artifacts -- e.g. a test report/verification log/bug
list -- NEVER the same deliverables as the task it verifies). Ground all of
this in the real "verifies_task" content given, never invent new scope."""

    relevance_intro = ""
    relevance_sections = ""
    task_relevance_fields_schema = ""
    if has_relevance_signal:
        relevance_intro = """
For EACH task below, decide which of the architecture components / data
entities / API endpoints / security requirements it ACTUALLY applies to, plus
a few lines of task-specific testing instructions and any real scope/
assumption caveats a student would need. This is real judgement about this
specific task, not a mechanical keyword match. EVERY list is OPTIONAL per
task -- most tasks only touch 1-2 components, omit a whole category if
nothing genuinely applies, never pad to have something to show. If a task
BUILDS an API (its own description/skills say so), list EVERY endpoint from
the list above that it builds, not just one -- a student must never be left
wondering whether an endpoint you left out is also their job.
"""
        relevance_sections = f"""
Architecture components:
{json.dumps(components, ensure_ascii=False)}

Data entities:
{json.dumps(entities, ensure_ascii=False)}

API endpoints:
{json.dumps(endpoints, ensure_ascii=False)}

Security requirements:
{json.dumps(security, ensure_ascii=False)}
"""
        task_relevance_fields_schema = f"""
      "relevant_architecture":[{{"component":"<EXACT name from the components above>","why":"1 sentence: what this task specifically does with/to it"}}],
      "relevant_data_entities":[{{"entity":"<EXACT name from the entities above>","why":"1 sentence: how this task reads or writes it"}}],
      "relevant_apis":[{{"method":"<EXACT method>","path":"<EXACT path, from the endpoints above>","why":"1 sentence: does this task BUILD this endpoint or CONSUME it as a client"}}],
      "relevant_security":[{{"key":"<EXACT key from the security requirements above>","why":"1 sentence: what this task must specifically do to satisfy it"}}],
      "testing_instructions":["2-5 CONCRETE steps a student can literally follow to verify their own work on THIS task -- reference this task's own actual endpoint/field/behavior, never a generic 'write unit tests'"],
      "scope_boundaries":["explicit statements of what a student might mistakenly assume is part of THIS task but isn't"],
      "assumptions":["constraints/preconditions a student needs to know that aren't already stated elsewhere"]{requirements_field_schema}"""

    # Whether the "task_relevance" object belongs in the schema at all --
    # true whenever there's Tier 2 content to cross-reference OR a PART2
    # task to reframe (verification writes into this same per-task object).
    # False for a pure role-classification call, whose entire output is
    # just "role_assignment" below.
    include_task_relevance_block = has_relevance_signal or include_verification

    task_relevance_schema = ""
    task_relevance_notes = ""
    if include_task_relevance_block:
        task_relevance_schema = f""""task_relevance": {{
    "<task_code, must exactly match one of the tasks above>": {{{task_relevance_fields_schema}
    }}
  }}{role_assignment_schema}"""
        task_relevance_notes = """
For a task that has "verifies_task" in its input above, its entry in
"task_relevance" should ALSO include "context" (string), "acceptance"
(list), "definition_of_done" (list), and "deliverables" (list), regenerated
as described above.
Include an entry in "task_relevance" only for a task_code that has at least
one non-empty field to report; omit a task entirely if none of those
categories genuinely apply to it. Never invent a component/entity/endpoint/
key that isn't one of the exact ones given above."""
    else:
        task_relevance_schema = f""""role_assignment": {{
    "<task_code>": "<EXACT role_key from the roles list above -- the single best match for this task's real responsibility>"
  }}"""

    intro = (
        "You already decided this project's architecture, data model, API spec, and\n"
        "security requirements (given below, exactly as designed). The company is NOT\n"
        "required to have given complete technical detail -- you are the one who\n"
        "understands the full project, so use that understanding now."
    ) if has_relevance_signal else (
        "You already decided this project's tasks and the roles it needs (given\n"
        "below, exactly as designed)."
    )

    prompt = f"""
{intro}
{relevance_intro}{role_assignment_instructions}{requirements_instructions}{verification_instructions}
{relevance_sections}{roles_block}{requirements_block}
Tasks:
{json.dumps(condensed_tasks, ensure_ascii=False)}

Return STRICT JSON ONLY with schema:
{{
  {task_relevance_schema}
}}
{task_relevance_notes}
Never invent a component/entity/endpoint/key/role_key that isn't one of the
exact ones given above.
"""
    out = call_ollama_json(prompt, timeout=500)
    relevance = out.get("task_relevance") if isinstance(out, dict) else None
    if not isinstance(relevance, dict):
        relevance = {}
    role_assignment = out.get("role_assignment") if isinstance(out, dict) else None
    if not isinstance(role_assignment, dict):
        role_assignment = {}
    return {"ok": True, "task_relevance": relevance, "role_assignment": role_assignment}


class Phase3EnrichProjectReq(BaseModel):
    title: str
    description: str
    fixed_roles_needed: List[Dict[str, Any]] = Field(default_factory=list)
    # Every task this project already has, FIXED -- task_code/role_key/
    # dependencies are given as immutable facts, never something this call
    # is allowed to invent, rename, add to, or reorder. See phase3_enrich_project().
    fixed_tasks: List[Dict[str, Any]] = Field(default_factory=list)


@app.post("/phase3/enrich_project", tags=["Phase 3"])
def phase3_enrich_project(req: Phase3EnrichProjectReq):
    """Enriches a project's title/description against a fixed set of
    roles via Ollama (used when roles are already decided and only the
    project detail needs generating/expanding)."""
    """
    One-time deep-content backfill for a project that was persisted before
    the System-level (business_context/architecture/data_model/api_spec/
    ui_flows/testing_strategy) and per-task depth (context/steps/inputs/
    outputs/files_components/technical_requirements/deliverables/
    definition_of_done) schema existed. Deliberately narrower than
    /phase3/architect: task decomposition, role assignment, and
    dependencies are NEVER decided here -- req.fixed_tasks is given as
    already-final, immutable fact, exactly the same "fixed input, never
    re-decided" discipline /phase3/architect already uses for
    fixed_roles_needed. This call only adds descriptive/instructional
    content for what already exists.
    """
    tasks_block = json.dumps([
        {
            "task_code": t.get("task_code", ""),
            "role_key": t.get("role_key", ""),
            "role_name": t.get("role_name", ""),
            "description": t.get("description", ""),
            "skills": t.get("skills", []),
            "dependencies": t.get("dependencies", []),
        }
        for t in req.fixed_tasks if isinstance(t, dict) and t.get("task_code")
    ], ensure_ascii=False)

    roles_block = json.dumps(req.fixed_roles_needed, ensure_ascii=False)

    prompt = f"""
You are an AI Software Project Architect enriching an EXISTING, ALREADY-
DECIDED project with the deeper project understanding a student needs to
actually build it. You are NOT deciding the team roles, NOT deciding the
task list, and NOT deciding which task depends on which -- all of that is
FIXED, given to you below exactly as it already is. Your only job is to
add the missing descriptive/instructional content around it.

FIXED roles (do not add, remove, rename, or re-describe differently than given):
{roles_block}

FIXED tasks (do not add, remove, rename, re-assign role, or change
dependencies -- these task_codes are final):
{tasks_block}

Project Title:
{req.title}

Project Description:
{req.description}

Identify the project's REQUIREMENTS the same way you would for a new
project:
- "requirements" is a list of concrete Functional (type="FR") and
  Non-Functional (type="NFR") requirements this project genuinely implies.
  3-8 FRs and 2-5 NFRs is typical; never pad, never invent a company-
  specific fact (payment provider, compliance regime, specific
  integration) the title/description does not actually imply.
- Each needs a short "key" (e.g. "FR-1", "NFR-1") used only so task_details
  below can reference it via "requirement_ids" -- the platform assigns the
  real final IDs afterward.
- "source": "AI_DERIVED" if it logically follows from the description, or
  "AI_RECOMMENDATION" if it's a reasonable suggestion the description
  doesn't directly state. Never "COMPANY_CONFIRMED".

ALSO produce the STUDENT PROJECT PACKAGE sections -- only what is genuinely
supported by the title/description/requirements above. For anything you
cannot ground in what was actually provided, use an empty array/string --
NEVER invent a specific company fact, filename, table, or technology that
isn't actually implied:
- "business_context": {{"problem":"1-2 sentences","target_users":["..."],"business_goal":"1 sentence","key_value":"1 sentence"}}
- "architecture": {{"overview":"2-3 sentences","architecture_style":"...","components":[{{"name":"...","responsibility":"1 sentence","technologies":["..."],"connects_to":["OtherComponentName"]}}],"data_flow":["Step A -> Step B"]}}
- "data_model": {{"entities":[{{"name":"...","purpose":"1 sentence","attributes":["..."],"relationships":["..."]}}]}}
- "api_spec": {{"endpoints":[{{"method":"GET|POST|PUT|DELETE","path":"/...","purpose":"1 sentence","inputs":["..."],"outputs":["..."],"authentication":"..."}}]}}
- "ui_flows": {{"flows":[{{"name":"...","actor":"...","steps":["..."],"screens":["..."]}}]}}
- "testing_strategy": {{"overview":"1-2 sentences","levels":[{{"type":"unit|integration|e2e","purpose":"1 sentence","scope":"1 sentence"}}],"key_test_cases":["..."]}}
- "analysis": {{"summary":"2-4 sentences: what this project functionally needs","rationale":"1-3 sentences: why the existing task split makes sense for this project"}}

Then, for EVERY task_code in the FIXED tasks list above (all of them, none
skipped), produce its own implementation depth in "task_details":
- "context" (1-3 sentences): WHY this task exists and how it fits. If it
  has dependencies (given above), name the dependency's task_code and what
  output from it this task consumes.
- "steps": ORDERED list of 4-10 concrete implementation steps naming an
  actual endpoint/component/table/field/rule when inferable -- never a
  bare vague step like "implement API".
- "files_components": concrete files/components/modules, ONLY when
  genuinely inferable -- otherwise describe the layer generally.
- "inputs": what this task consumes. "outputs": what it produces (what a
  dependent task would consume).
- "technical_requirements": concrete constraints this task must satisfy,
  only ones actually inferable, never invented technology.
- "deliverables": 2-5 concrete NAMED artifacts (not "working code").
- "acceptance": 4-7 concrete, individually verifiable outcomes a reviewer
  can check off one by one.
- "definition_of_done": 4-7 completion conditions (a checklist distinct
  from "acceptance" -- the contributor's own completion checklist).
- "requirement_ids": which of the "requirements" keys above this task's
  real work implements (omit if none genuinely trace).
Never invent a specific filename, table, or technology not actually implied.

Return STRICT JSON ONLY with schema:
{{
  "requirements":[{{"key":"FR-1","type":"FR","title":"...","description":"...","source":"AI_DERIVED"}}],
  "business_context":{{"problem":"...","target_users":["..."],"business_goal":"...","key_value":"..."}},
  "architecture":{{"overview":"...","architecture_style":"...","components":[{{"name":"...","responsibility":"...","technologies":["..."],"connects_to":["..."]}}],"data_flow":["..."]}},
  "data_model":{{"entities":[{{"name":"...","purpose":"...","attributes":["..."],"relationships":["..."]}}]}},
  "api_spec":{{"endpoints":[{{"method":"...","path":"...","purpose":"...","inputs":["..."],"outputs":["..."],"authentication":"..."}}]}},
  "ui_flows":{{"flows":[{{"name":"...","actor":"...","steps":["..."],"screens":["..."]}}]}},
  "testing_strategy":{{"overview":"...","levels":[{{"type":"...","purpose":"...","scope":"..."}}],"key_test_cases":["..."]}},
  "analysis":{{"summary":"...","rationale":"..."}},
  "task_details":{{
    "<EXACT task_code from the FIXED tasks above>":{{
      "context":"...","steps":["..."],"files_components":["..."],"inputs":["..."],"outputs":["..."],
      "technical_requirements":["..."],"deliverables":["..."],"acceptance":["..."],"definition_of_done":["..."],
      "requirement_ids":["FR-1"]
    }}
  }}
}}
"""
    out = call_ollama_json(prompt, timeout=500)
    if not isinstance(out, dict):
        out = {}

    def _dict(v):
        return v if isinstance(v, dict) else {}

    def _list(v):
        return v if isinstance(v, list) else []

    return {
        "ok": True,
        "requirements": _list(out.get("requirements")),
        "business_context": _dict(out.get("business_context")),
        "architecture": _dict(out.get("architecture")),
        "data_model": _dict(out.get("data_model")),
        "api_spec": _dict(out.get("api_spec")),
        "ui_flows": _dict(out.get("ui_flows")),
        "testing_strategy": _dict(out.get("testing_strategy")),
        "analysis": _dict(out.get("analysis")),
        "task_details": _dict(out.get("task_details")),
        "model": OLLAMA_MODEL,
    }


class Phase3MatchReq(BaseModel):

    students: List[Dict[str, Any]]
    tasks: List[Dict[str, Any]]


@app.post("/phase3/match", tags=["Phase 3"])
def phase3_match(req: Phase3MatchReq, background_tasks: BackgroundTasks):
    """Assigns students to Phase 3 tasks using the deterministic weighted
    formula in `services/matching_engine.py` (role match 40%, skill
    overlap 30%, performance 20%, coins 5%, success history 5%) -- **not**
    an LLM call. Called by `api/phase3/match.php`. The response is always
    the greedy's; QOE shadow mode (services/qoe, off by default) only logs
    a comparison after the response is sent."""
    result = assign_students_to_tasks(req.students, req.tasks)
    if _qoe_shadow is not None:
        _qoe_shadow.schedule(background_tasks, req.students, req.tasks, result)
    return result


class SkillGapAnalyzeReq(BaseModel):
    user_id: Optional[int] = None
    target_role_key: Optional[str] = None
    student_skills: List[str] = Field(default_factory=list)


@app.post("/skill-gap/analyze", tags=["Recommendations"])
def skill_gap_analyze(req: SkillGapAnalyzeReq):
    """Compares a student's declared skills against a target role's
    required skills (`services/skill_gap_engine.py`) to surface missing
    skills. Called by `student_skill_gap_analyze.php`."""
    return analyze_skill_gap(
        user_id=req.user_id,
        target_role_key=req.target_role_key,
        student_skills=req.student_skills,
    )


class RecommendPlaylistsReq(BaseModel):
    user_id: Optional[int] = None
    role_key: str = ""
    path_id: Optional[int] = None
    skills: List[str] = Field(default_factory=list)
    missing_skills: List[str] = Field(default_factory=list)


@app.post("/recommend/playlists", tags=["Recommendations"])
def recommend_playlists_endpoint(req: RecommendPlaylistsReq):
    """Recommends learning playlists for a role/path given a student's
    current and missing skills (`services/recommender_engine.py`)."""
    return recommend_playlists(
        user_id=req.user_id,
        role_key=req.role_key,
        path_id=req.path_id,
        skills=req.skills,
        missing_skills=req.missing_skills,
    )


class MentorChatReq(BaseModel):
    user_id: int
    project_id: Optional[int] = None
    team_id: Optional[int] = None
    question: str
    chat_context: List[Dict[str, Any]] = Field(default_factory=list)


@app.post("/mentor/chat", tags=["Mentor"])
def mentor_chat_endpoint(req: MentorChatReq):
    """Answers a free-text mentor question, optionally grounded in a
    project/team context and prior chat turns, via Ollama
    (`services/mentor_engine.py`'s `call_ollama_text`)."""
    return mentor_chat(
        user_id=req.user_id,
        project_id=req.project_id,
        team_id=req.team_id,
        question=req.question,
        chat_context=req.chat_context,
    )


class Phase3GradeTaskReq(BaseModel):
    project: Dict[str, Any]
    task: Dict[str, Any]
    submission: Dict[str, Any]



def phase3_gates(task: Dict[str, Any], evidence: Dict[str, Any]) -> Dict[str, Any] | None:
    """
    إذا رجعت dict => يعني FAIL/NEEDS_FIX فوري بدون LLM.
    إذا رجعت None => كمل تقييم عادي.
    """
    if not evidence.get("ok"):
        return {
            "score": 10,
            "decision": "FAIL",
            "feedback": f"Evidence build failed: {evidence.get('error')}",
            # Security hardening (QOYN Security Audit - Finding C2): this
            # used to be str(evidence) -- a full repr of the evidence dict,
            # including its absolute artifact_dir_abs/app_root paths, baked
            # directly into a free-text "details" string.
            "issues": [{"severity": "error", "file": "submission.json", "line": 0, "title": "Evidence failed", "details": str(evidence.get("error") or "unknown")}],
            "fixes": ["Re-submit with a valid ZIP that unzips correctly and contains the required files."],
        }

    role_key = (task.get("role_key") or "").lower()
    role_name = (task.get("role_name") or "").lower()
    task_code = (task.get("task_code") or "").lower()

    root = Path(evidence.get("artifact_dir_abs", ""))
    app_root = Path(evidence.get("app_root", ""))
    stack = (evidence.get("stack") or "").lower()


    is_front = ("front" in role_key) or ("front" in role_name) or task_code.startswith("fe_")
    if is_front:

        if stack == "php":
            return {
                "score": 20,
                "decision": "FAIL",
                "feedback": "Wrong submission type: this is a PHP backend, but the task is Frontend.",
                "issues": [{"severity": "error", "file": str(app_root), "line": 0, "title": "Wrong stack", "details": "Frontend task requires frontend app (package.json / frontend files)."}],
                "fixes": ["Submit the frontend project (React/Vue/plain JS) with package.json or index.html."],
            }
        if not ((app_root / "package.json").exists() or (app_root / "index.html").exists() or list(root.rglob("package.json"))):
            return {
                "score": 30,
                "decision": "FAIL",
                "feedback": "Missing frontend artifacts (package.json/index.html).",
                "issues": [{"severity": "error", "file": str(root), "line": 0, "title": "Missing frontend files", "details": "No package.json or index.html found."}],
                "fixes": ["Include frontend source with runnable entry (package.json or index.html)."],
            }


    is_back = ("back" in role_key) or ("back" in role_name) or task_code.startswith("be_")
    if is_back:
        if stack != "php":
            return {
                "score": 30,
                "decision": "FAIL",
                "feedback": "Wrong submission type: backend task expects PHP project.",
                "issues": [{"severity": "error", "file": str(app_root), "line": 0, "title": "Wrong stack", "details": "Expected PHP backend (index.php)."}],
                "fixes": ["Submit the PHP backend project with index.php and required endpoints."],
            }

    return None


class Phase3SubmissionGateReq(BaseModel):
    task: Dict[str, Any]
    submission: Dict[str, Any]


@app.post("/phase3/submission_gate", tags=["Phase 3"])
def phase3_submission_gate(req: Phase3SubmissionGateReq):
    """Pre-grade sanity check on a Phase 3 task submission before the full
    grading pipeline runs, via Ollama. Part of `api/phase3/task_submit.php`'s
    submission path."""
    """
    Phase 3.4 — the submission-time gate ONLY (blueprint §2.8), kept
    deliberately separate from /phase3/grade_task: this calls phase3_gates()
    with a MINIMAL evidence dict built from find_app_root()/detect_stack()
    only (pure filesystem checks) -- it never runs php_lint/semgrep_scan/
    start_php_server/take_screenshots_and_ocr (which build_evidence() does
    unconditionally for the full grade_task flow) and never calls the LLM.
    phase3_gates() itself only reads ok/artifact_dir_abs/app_root/stack from
    its evidence argument, so this is everything it needs and nothing more
    -- a fast, dependency-free check suitable for a synchronous submission
    gate, not the heavier evaluation pipeline.
    """
    artifact_dir_abs = (req.submission or {}).get("artifact_dir_abs") or ""
    root = Path(artifact_dir_abs).resolve()
    if not artifact_dir_abs or not root.exists():
        return {"ok": True, "gate_failed": False, "gate": None, "skipped": "MISSING_ARTIFACT_DIR"}

    app_root = find_app_root(root)
    stack = detect_stack(app_root)
    evidence = {"ok": True, "stack": stack, "artifact_dir_abs": str(root), "app_root": str(app_root)}

    gate = phase3_gates(req.task, evidence)
    return {"ok": True, "gate_failed": gate is not None, "gate": gate, "evidence": evidence}


@app.post("/phase3/grade_task", tags=["Phase 3"])
def phase3_grade_task(req: Phase3GradeTaskReq):
    """Grades a Phase 3 team task submission: builds evidence via
    `grader_v2.py`'s sandboxed execution + static analysis, then has
    Ollama review it against the task/project context. Evidence can only
    cap the score down. Called by `lib/phase3_grade_pipeline.php`."""
    evidence = build_evidence(req.project, req.submission)


    gate = phase3_gates(req.task, evidence)
    if gate is not None:
        return {"ok": True, "grade": gate, "evidence": evidence, "model": OLLAMA_MODEL}


    def fallback_grade() -> Dict[str, Any]:
        if not evidence.get("ok"):
            return {
                "score": 10,
                "decision": "FAIL",
                "feedback": f"Evidence build failed: {evidence.get('error')}",
                # Security hardening (QOYN Security Audit - Finding C2): this
                # used to be str(evidence) -- a full repr of the evidence
                # dict, including its absolute artifact_dir_abs/app_root
                # paths, baked directly into a free-text "details" string.
                "issues": [{"severity": "error", "file": "submission.json", "line": 0, "title": "Evidence failed", "details": str(evidence.get("error") or "unknown")}],
                "fixes": ["Re-submit with a valid ZIP that unzips correctly and contains the required files."],
            }

        static_issues = evidence.get("static_issues") or []
        has_error = any((i.get("severity") == "error") for i in static_issues if isinstance(i, dict))

        runtime_checks = ((evidence.get("runtime") or {}).get("checks") or [])
        http_500 = any((c.get("status") == 500 and not c.get("sandbox_caused")) for c in runtime_checks if isinstance(c, dict))

        if has_error or http_500:
            return {
                "score": 45,
                "decision": "NEEDS_FIX",
                "feedback": "Evidence shows runtime/static issues. Fix errors and re-submit.",
                "issues": static_issues[:20],
                "fixes": ["Fix PHP lint/runtime errors.", "Ensure required page/API works without warnings."],
            }


        return {
            "score": 55,
            "decision": "NEEDS_FIX",
            "feedback": "Runtime seems OK, but this does NOT prove the submission matches the required task. Missing acceptance verification.",
            "issues": [{
                "severity": "warn",
                "file": "submission.json",
                "line": 0,
                "title": "No acceptance proof",
                "details": "Submission can run, but may not match task requirements.",
            }],
            "fixes": ["Submit the correct project for this task and include required artifacts per acceptance criteria."],
        }


    try:
        prompt = f"""
You are a strict task reviewer.
Grade ONLY this specific task submission using evidence. Compare against acceptance criteria.
Return STRICT JSON ONLY with schema:
{{
  "score": 0-100,
  "decision": "PASS" | "NEEDS_FIX" | "FAIL",
  "feedback": "...",
  "issues": [
    {{"severity":"error|warn|info","file":"...","line":0,"title":"...","details":"..."}}
  ],
  "fixes": ["...","..."]
}}

Project:
{json.dumps(req.project, ensure_ascii=False)}

Task:
{json.dumps(req.task, ensure_ascii=False)}

Acceptance criteria:
{json.dumps(req.task.get("acceptance", []), ensure_ascii=False)}

Submission (excluding artifact_dir_abs):
{json.dumps({k: v for k, v in (req.submission or {}).items() if k != "artifact_dir_abs"}, ensure_ascii=False)}

Evidence:
{json.dumps(evidence, ensure_ascii=False)}
"""
        grade = call_ollama_json(prompt)


        if not isinstance(grade, dict) or "score" not in grade or "decision" not in grade:
            grade = fallback_grade()

        return {"ok": True, "grade": grade, "evidence": evidence, "model": OLLAMA_MODEL}

    except Exception as e:
        return {"ok": True, "grade": fallback_grade(), "evidence": evidence, "model": OLLAMA_MODEL, "note": str(e)[:300]}


class Phase3FinalReportReq(BaseModel):
    project: Dict[str, Any]
    tasks: List[Dict[str, Any]]
    submissions: List[Dict[str, Any]]


@app.post("/phase3/final_report", tags=["Phase 3"])
def phase3_final_report(req: Phase3FinalReportReq):
    """Generates the final Phase 3 project report from the project, its
    tasks, and all submissions, via Ollama. Called by
    `lib/phase3_report_pipeline.php` (`finalize.php` / `generate_report.php`)."""
    prompt = f"""
You are a company-facing AI program manager and technical lead.
Produce a FINAL REPORT for the capstone project based on tasks, assignments, and submission grades.

The "Submissions" list below only contains tasks that a student has actually
submitted (matched by task_id). Any task in "Tasks" whose id does NOT appear
in "Submissions" has NOT been submitted -- for that task you MUST set
status="NO_SUBMISSION" and score=null. NEVER invent, estimate, or guess a
score or a PASS/NEEDS_FIX/FAIL status for a task with no matching submission
-- doing so is a critical error. Only use a real score/status for a task
that has a matching entry in "Submissions".

Return STRICT JSON ONLY with schema:
{{
  "executive_summary":"...",
  "overall_readiness":"READY|NEEDS_FIX|NOT_READY",
  "highlights":["..."],
  "risks":["..."],
  "missing_parts":["..."],
  "task_breakdown":[
    {{
      "task_code":"...",
      "role_name":"...",
      "status":"PASS|NEEDS_FIX|FAIL|NO_SUBMISSION",
      "score": 0-100 or null (null is REQUIRED when status is "NO_SUBMISSION"),
      "key_issues":["..."],
      "recommended_actions":["..."]
    }}
  ],
  "next_steps":["..."]
}}

Project:
{json.dumps(req.project, ensure_ascii=False)}

Tasks:
{json.dumps(req.tasks, ensure_ascii=False)}

Submissions:
{json.dumps(req.submissions, ensure_ascii=False)}
"""
    out = call_ollama_json(prompt)

    # Reproduced live: on an otherwise fully correct response (right fields,
    # right NO_SUBMISSION/null handling for unsubmitted tasks), the model
    # represented list fields as plain strings instead of JSON arrays -- ""
    # for "nothing to report" and, separately, real prose (e.g.
    # "missing_parts": "All tasks were assigned but no submissions were
    # received.") for a single point it wanted to make. Both are a harmless,
    # common small-model JSON-shape quirk, not fabricated/wrong content --
    # normalize a string to [] when empty, or wrap it as a single-item list
    # when non-empty (preserves the model's real words, invents nothing) so
    # a genuinely good report isn't thrown away over this. Does not touch or
    # loosen what counts as a real violation -- a wrong type entirely (a
    # number, an object, None) still fails validation below untouched.
    def _coerce_list(v):
        if isinstance(v, str):
            return [] if v.strip() == "" else [v]
        return v

    if isinstance(out, dict):
        for key in ("highlights", "risks", "missing_parts", "next_steps"):
            out[key] = _coerce_list(out.get(key))
        if isinstance(out.get("task_breakdown"), list):
            for tb in out["task_breakdown"]:
                if isinstance(tb, dict):
                    for key in ("key_issues", "recommended_actions"):
                        tb[key] = _coerce_list(tb.get(key))

    # Reproduced live: a valid-JSON response that satisfies json.loads() can
    # still be the wrong shape entirely (observed the model echo back an
    # unrelated "role_teams"/"unfilled_roles" object instead of a report) --
    # checking only one key's presence let that kind of mismatch slip
    # through undetected in principle, even though it happened to be caught
    # here since that particular echo lacked "executive_summary" too. Now
    # validates every required top-level field's presence AND type before
    # accepting the AI's output; same fallback shape as before on failure.
    valid = (
        isinstance(out, dict)
        and isinstance(out.get("executive_summary"), str) and out.get("executive_summary") != ""
        and isinstance(out.get("overall_readiness"), str)
        and isinstance(out.get("highlights"), list)
        and isinstance(out.get("risks"), list)
        and isinstance(out.get("missing_parts"), list)
        and isinstance(out.get("task_breakdown"), list)
        and isinstance(out.get("next_steps"), list)
    )
    if not valid:
        out = {
            "executive_summary": "Final report generation failed or returned invalid JSON.",
            "overall_readiness": "NOT_READY",
            "highlights": [],
            "risks": ["AI report invalid output"],
            "missing_parts": [],
            "task_breakdown": [],
            "next_steps": ["Re-run finalize after ensuring AI model is reachable."],
        }
    return {"ok": True, "report": out, "model": OLLAMA_MODEL}


class Level2GenerateReq(BaseModel):
    project_id: int
    student_id: int
    task_id: int = 0
    role_key: str = "general"
    project_title: str = ""
    project_description: str = ""


@app.post("/phase3/level2/generate", tags=["Phase 3 - Level 2"])
def phase3_level2_generate(req: Level2GenerateReq):
    """Generates an individual verification challenge for one student,
    grounded (via `agents.py`'s RAG agents + `vector_store.py`/ChromaDB)
    in their own team's real project title/description -- not a generic
    exercise. Called by `api/phase3_level2/generate.php`."""
    ctx = context_agent(req.project_title, req.project_description, req.role_key)

    retrieved_text = retrieval_agent(
        f"{req.project_title}\n{req.project_description}\n{req.role_key}\npost delivery issue",
        n_results=3
    )

    gen_ctx = challenge_generator_agent(ctx, retrieved_text)

    prompt = f"""
You are generating a realistic post-delivery simulation challenge for a student.

Project title:
{gen_ctx["base_context"]["project_title"]}

Project description:
{gen_ctx["base_context"]["project_description"]}

Student role:
{gen_ctx["base_context"]["role_key"]}

Retrieved context:
{gen_ctx["retrieved_text"]}

Return STRICT JSON ONLY with this schema:
{{
  "challenge_type": "bug|performance_issue|deployment_problem|security_alert|client_change_request",
  "title": "string",
  "scenario_text": "string",
  "required_actions": ["string", "string", "string"],
  "deliverables": ["string", "string", "string"],
  "rubric": {{
    "analysis": 30,
    "technical_fix": 40,
    "validation": 20,
    "communication": 10
  }},
  "difficulty": "easy|medium|hard"
}}

Rules:
- The challenge must feel like a real post-delivery issue.
- Keep it grounded in the project description and retrieved context.
- Do not invent unrelated systems.
- Output JSON only.
""".strip()

    out = call_ollama_json(prompt)

    if not isinstance(out, dict):
        out = {
            "challenge_type": "bug",
            "title": "Post-Delivery Bug Fix Challenge",
            "scenario_text": "A new issue appeared after delivery and needs investigation.",
            "required_actions": [
                "Analyze the root cause",
                "Propose a fix",
                "Explain validation steps",
            ],
            "deliverables": [
                "Technical explanation",
                "Fix plan",
                "Validation steps",
            ],
            "rubric": {
                "analysis": 30,
                "technical_fix": 40,
                "validation": 20,
                "communication": 10,
            },
            "difficulty": "medium",
        }

    return {"ok": True, "challenge": out, "model": OLLAMA_MODEL}


class Level2EvaluateReq(BaseModel):
    challenge: Dict[str, Any]
    submission: Dict[str, Any]
    project: Dict[str, Any]


@app.post("/phase3/level2/evaluate", tags=["Phase 3 - Level 2"])
def phase3_level2_evaluate(req: Level2EvaluateReq):
    """Evaluates a student's Level 2 challenge submission independently of
    the team's main task grade, via Ollama (`agents.py`'s
    `evaluation_agent`). Called by `api/phase3_level2/submit.php`."""
    retrieved_text = retrieval_agent(
        f"{req.project.get('title','')} {req.project.get('description','')} {req.submission.get('submission_text','')}",
        n_results=3
    )

    eval_ctx = evaluation_agent(req.project, req.challenge, req.submission, retrieved_text)

    prompt = f"""
You are a strict evaluator for a post-delivery simulation challenge.

Project:
{json.dumps(eval_ctx["project"], ensure_ascii=False)}

Challenge:
{json.dumps(eval_ctx["challenge"], ensure_ascii=False)}

Student submission:
{json.dumps(eval_ctx["submission"], ensure_ascii=False)}

Retrieved context:
{eval_ctx["retrieved_text"]}

Return STRICT JSON ONLY with this schema:
{{
  "score": 0-100,
  "decision": "PASS|NEEDS_FIX|FAIL",
  "feedback_text": "string",
  "rubric_scores": {{
    "analysis": 0,
    "technical_fix": 0,
    "validation": 0,
    "communication": 0
  }},
  "readiness": {{
    "incident_response": "weak|medium|good",
    "technical_ownership": "weak|medium|good"
  }}
}}

Rules:
- Be fair and practical.
- Use the retrieved context in your judgment.
- If the student provides a reasonable technical explanation, do not return zero.
- Use zero only when the submission is actually empty or completely unrelated.
- Output JSON only.
""".strip()

    out = call_ollama_json(prompt)

    if not isinstance(out, dict) or "score" not in out:
        out = {
            "score": 55,
            "decision": "NEEDS_FIX",
            "feedback_text": "The submission exists, but the evaluation output was incomplete. Please improve the solution and re-submit.",
            "rubric_scores": {
                "analysis": 15,
                "technical_fix": 20,
                "validation": 10,
                "communication": 10,
            },
            "readiness": {
                "incident_response": "medium",
                "technical_ownership": "medium",
            },
        }

    try:
        sub_text = (req.submission.get("submission_text") or "").strip()
        if sub_text and isinstance(out, dict):
            if float(out.get("score", 0)) == 0:
                out["score"] = 45
                out["decision"] = "NEEDS_FIX"
                out["feedback_text"] = "The submission contains an attempt, but it needs more technical detail, clearer fix steps, and stronger validation evidence."
                out["rubric_scores"] = {
                    "analysis": 15,
                    "technical_fix": 15,
                    "validation": 5,
                    "communication": 10,
                }
                out["readiness"] = {
                    "incident_response": "medium",
                    "technical_ownership": "medium",
                }
    except Exception:
        pass

    return {"ok": True, "evaluation": out, "model": OLLAMA_MODEL}


class Level2IndexReq(BaseModel):
    project_id: int
    student_id: int
    task_id: int = 0
    role_key: str = "general"
    project_title: str = ""
    project_description: str = ""
    submission_text: str = ""


@app.post("/phase3/level2/index", tags=["Phase 3 - Level 2"])
def phase3_level2_index(req: Level2IndexReq):
    """Upserts a document into the ChromaDB vector store
    (`vector_store.upsert_document`) so later Level 2 generation/RAG
    lookups can retrieve it as grounding context."""
    docs = []

    if req.project_title or req.project_description:
        docs.append({
            "id": f"project-{req.project_id}",
            "text": f"Project Title: {req.project_title}\nProject Description: {req.project_description}",
            "meta": {
                "type": "project",
                "project_id": req.project_id,
                "student_id": req.student_id,
                "task_id": req.task_id,
                "role_key": req.role_key,
            },
        })

    if req.submission_text.strip():
        docs.append({
            "id": f"submission-{req.project_id}-{req.student_id}",
            "text": req.submission_text,
            "meta": {
                "type": "submission",
                "project_id": req.project_id,
                "student_id": req.student_id,
                "task_id": req.task_id,
                "role_key": req.role_key,
            },
        })

    for d in docs:
        upsert_document(d["id"], d["text"], d["meta"])

    return {"ok": True, "indexed": len(docs)}

# =========================
# Job Simulator
# =========================

class JobSimReq(BaseModel):
    cv_path: str
    role_key: str
    project_url: str = ""
    progress_score: float = 50.0


@app.post("/job_simulator/analyze", tags=["Job Simulator"])
def job_simulator_analyze(req: JobSimReq):
    """Parses a CV file (`services/cv_engine.py`: spaCy + PyMuPDF +
    python-docx) and scores it plus an optional project URL against a
    target role, returning matched/missing skills, strengths/weaknesses,
    a readiness verdict, and a suggested roadmap. Called by the
    `job_simulator.php` flow."""
    text = extract_text_from_file(req.cv_path)
    cv_data = score_cv(text, req.role_key)
    project_data = score_project(req.project_url, req.role_key)

    match_data = semantic_skill_match(req.role_key, cv_data["skills"])
    skill_match_score = match_data["score"]
    progress_score = req.progress_score

    found = cv_data["skills"]
    missing_skills = match_data["missing"]
    missing_skills_count = len(missing_skills)

    certificates_count = 0
    courses_completed = 0

    readiness = compute_readiness(
        cv_data["cv_score"],
        project_data["project_score"],
        skill_match_score,
        progress_score,
        missing_skills_count=missing_skills_count,
        certificates_count=certificates_count,
        courses_completed=courses_completed
    )

    roadmap = generate_roadmap(req.role_key, missing_skills)

    return {
        "ok": True,
        "cv_score": cv_data["cv_score"],
        "project_score": project_data["project_score"],
        "matched_skills": match_data["matched"],
        "skill_match_score": skill_match_score,
        "progress_score": progress_score,
        "final_score": readiness["final_score"],
        "verdict": readiness["verdict"],
        "cv_strengths": cv_data["strengths"],
        "cv_weaknesses": cv_data["weaknesses"],
        "project_strengths": project_data["strengths"],
        "project_weaknesses": project_data["weaknesses"],
        "skills": found,
        "missing_skills": missing_skills,
        "roadmap": roadmap,
        # additive: full taxonomy skills + the text they came from, so the
        # backend can store CV skills on the profile and keep the CV text
        "all_skills": extract_all_skill_names(text),
        "extracted_text": (text or "")[:60000],
    }


# =========================
# Company Profile PDF Import
# =========================

class CompanyProfilePdfTextReq(BaseModel):
    pdf_path: str


@app.post("/company_profile/extract_pdf_text", tags=["Company Profile Import"])
def company_profile_extract_pdf_text(req: CompanyProfilePdfTextReq):
    """Extracts raw text from an admin-uploaded company profile PDF, reusing
    the same PyMuPDF text extraction `extract_text_from_file()` (services/
    cv_engine.py) already uses for CV parsing -- no new PDF-parsing code
    path introduced. The caller (api/admin_company_profile_pdf_upload.php)
    passes a server-local path exactly like /job_simulator/analyze already
    does with cv_path; this endpoint never accepts raw file bytes."""
    text = extract_text_from_file(req.pdf_path)
    if not text or not text.strip():
        return {"ok": False, "error": "PDF_UNREADABLE"}
    return {"ok": True, "text": text}


if __name__ == "__main__":

    uvicorn.run(app, host="127.0.0.1", port=5006)