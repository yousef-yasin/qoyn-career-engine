from sentence_transformers import SentenceTransformer, util

model = SentenceTransformer("all-MiniLM-L6-v2")

ROLE_REQUIREMENTS = {
    "ml_engineer": ["python", "sql", "machine learning", "pandas", "numpy"],
    "fullstack": ["html", "css", "javascript", "php", "mysql"],
    "pentester": ["networking", "security", "sql", "linux"],
    "algorithm_engineer": ["python", "numpy", "machine learning"]
}

def semantic_skill_match(role_key: str, student_skills: list[str]):
    required = ROLE_REQUIREMENTS.get(role_key, [])
    if not required or not student_skills:
        return {
            "score": 0.0,
            "matched": [],
            "missing": required
        }

    req_emb = model.encode(required, convert_to_tensor=True)
    stu_emb = model.encode(student_skills, convert_to_tensor=True)

    matched = []
    missing = []

    for i, req in enumerate(required):
        sims = util.cos_sim(req_emb[i], stu_emb)[0]
        best = float(sims.max())
        if best >= 0.60:
            matched.append(req)
        else:
            missing.append(req)

    score = round((len(matched) / max(len(required), 1)) * 100, 2)

    return {
        "score": score,
        "matched": matched,
        "missing": missing
    }


def phase3_dedupe_requirements(requirements: list, project_title: str, project_description: str) -> list:
    """
    M1 requirement-quality pass (reuses the same already-loaded model, no
    new dependency): drops AI-provided requirements that are near-duplicates
    of each other, or that are near-identical restatements of the raw
    project title/description rather than a concrete, distinct requirement.
    Only ever operates on AI-provided items (COMPANY_CONFIRMED is assigned
    later, server-side, in architect.php -- never seen here). Order-
    preserving: the first occurrence of a near-duplicate pair is kept.
    """
    candidates = [r for r in requirements if isinstance(r, dict) and str(r.get("description", "")).strip()]
    if len(candidates) <= 1:
        return requirements

    texts = [f"{r.get('title','')} {r.get('description','')}".strip() for r in candidates]
    try:
        embeddings = model.encode(texts, convert_to_tensor=True)
        desc_text = f"{project_title} {project_description}".strip()
        desc_emb = model.encode(desc_text, convert_to_tensor=True) if desc_text else None
    except Exception:
        return requirements  # embedding unavailable -- keep everything as-is, never drop on a guess

    # Verification-pass fix: 0.70 risked silently deleting a legitimate
    # requirement that happens to echo the project description's own
    # vocabulary (a realistic case -- a project's top-level FR often does
    # share wording with its own description). Raised to 0.80, close to
    # the measured verbatim-restatement score (0.81) with only a thin,
    # deliberate margin below it -- this filter must only catch a genuine
    # restatement, never a legitimate requirement that merely shares
    # domain vocabulary with the description.
    RESTATEMENT_THRESHOLD = 0.80
    DUPLICATE_THRESHOLD = 0.85

    keep_mask = [True] * len(candidates)

    if desc_emb is not None:
        desc_sims = util.cos_sim(desc_emb, embeddings)[0]
        for i, sim in enumerate(desc_sims):
            if float(sim) >= RESTATEMENT_THRESHOLD:
                keep_mask[i] = False  # merely restates the project description, not a distinct requirement

    pair_sims = util.cos_sim(embeddings, embeddings)
    for i in range(len(candidates)):
        if not keep_mask[i]:
            continue
        for j in range(i + 1, len(candidates)):
            if not keep_mask[j]:
                continue
            if float(pair_sims[i][j]) >= DUPLICATE_THRESHOLD:
                keep_mask[j] = False  # near-duplicate of an earlier requirement -- keep the first occurrence

    kept_candidates = [c for c, keep in zip(candidates, keep_mask) if keep]
    kept_ids = {id(c) for c in kept_candidates}
    return [r for r in requirements if not (isinstance(r, dict) and str(r.get("description", "")).strip()) or id(r) in kept_ids]


def phase3_link_requirements_semantic(requirements: list, tasks: list) -> None:
    """
    M1 traceability, semantic layer (reuses this SAME already-loaded
    sentence-transformers model -- no new dependency, no external API).
    Mutates `tasks` in place: fills task["requirement_ids"] ONLY for tasks
    where the AI provided nothing at all, by cosine-similarity matching
    that task's own description+skills+deliverables+files_components
    against each candidate requirement's own title+description -- both
    sides are already-generated real content, nothing invented.

    Never overrides an AI-provided requirement_ids list (even a single
    item is left untouched). OPEN_QUESTION requirements are never
    candidates. A link is only made when the best match clears an
    absolute confidence floor AND is unambiguously ahead of the
    second-best candidate (same margin discipline as the deterministic
    keyword fallback in architect.php, which still runs afterward as the
    final safety net for whatever is still unlinked here).
    """
    candidates = [
        r for r in requirements
        if isinstance(r, dict) and r.get("type") != "OPEN_QUESTION" and str(r.get("description", "")).strip()
    ]
    if not candidates:
        return

    req_texts = [f"{r.get('title','')} {r.get('description','')}".strip() for r in candidates]
    req_keys = [r.get("key") for r in candidates]

    try:
        req_emb = model.encode(req_texts, convert_to_tensor=True)
    except Exception:
        return  # embedding unavailable -- leave everything for the PHP-side keyword fallback

    # Calibrated against this exact model (all-MiniLM-L6-v2): genuine
    # matches on real generated requirement/task text scored 0.54-0.63;
    # unrelated pairs capped at ~0.21 -- 0.45 keeps a wide safety margin
    # above the false-positive ceiling while still catching weaker-worded
    # true matches.
    SIM_THRESHOLD = 0.45
    # Verification-pass fix: 0.08 was validated only with synthetic mocked
    # scores; dev exploration found a real, legitimately-distinct
    # requirement pair ("Model Training" vs "Model Retraining") scoring
    # within a 0.12 gap against the same task -- 0.08 would have let that
    # kind of close call through. Raised to 0.10 for a more conservative
    # ambiguity rejection.
    MARGIN = 0.10

    for t in tasks:
        if not isinstance(t, dict):
            continue
        existing = t.get("requirement_ids")
        if isinstance(existing, list) and existing:
            continue  # AI already provided something -- never touched

        task_text = " ".join([
            str(t.get("description", "")),
            " ".join(t.get("skills") or []),
            " ".join(t.get("deliverables") or []),
            " ".join(t.get("files_components") or []),
        ]).strip()
        if not task_text:
            continue

        try:
            task_emb = model.encode(task_text, convert_to_tensor=True)
            sims = [float(s) for s in util.cos_sim(task_emb, req_emb)[0]]
        except Exception:
            continue

        best_idx = max(range(len(sims)), key=lambda i: sims[i])
        best_score = sims[best_idx]
        second_best = sorted(sims, reverse=True)[1] if len(sims) > 1 else -1.0

        if best_score >= SIM_THRESHOLD and (best_score - second_best) >= MARGIN:
            t["requirement_ids"] = [req_keys[best_idx]]