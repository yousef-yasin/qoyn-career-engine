<?php
/**
 * utbn-backend/lib/student_ai_pipeline.php
 *
 * Sprint 6 Phase 3 — Student AI Analysis pipeline. Mirrors
 * lib/company_ai_pipeline.php's qoyne_run_company_analysis() exactly:
 * load profile -> build prompt -> call the shared Gemini client ->
 * validate JSON -> append into student_ai_analysis.
 *
 * Reuses, does not duplicate:
 *  - lib/gemini_client.php (qoyne_gemini_ask) — the same shared client
 *    every Sprint 5 pipeline already uses, unmodified.
 *  - lib/ai_pipeline_helpers.php (qoyne_pipeline_prompt_field,
 *    qoyne_pipeline_strip_json_fences) — the exact same honesty/validation
 *    helpers company_ai_analyze.php's pipeline uses, extracted in this same
 *    phase so neither side keeps a private copy.
 *  - lib/student_progress.php (qoyne_student_progress_and_skills) — the
 *    exact same real skills/progress lookup Sprint 5 Phase 5/6 already
 *    built and already uses for company-side student matching.
 *
 * Only Sections 5 (Skill Gap Analysis) and 6 (Career Recommendation) from
 * Sprint6_Phase1_Design.md are deliberately NOT implemented here — this
 * phase is Student AI Analysis only.
 */

require_once __DIR__ . '/gemini_client.php';
require_once __DIR__ . '/ai_pipeline_helpers.php';
require_once __DIR__ . '/student_progress.php';
require_once __DIR__ . '/rank_aggregation.php';

/**
 * Student AI Profile (Sprint6_Phase1_Design.md Section 2) — a read-only
 * aggregation across the real tables that section names, composing
 * qoyne_student_progress_and_skills() for the skills/progress portion
 * (reused, not re-derived) and adding the remaining real signals that
 * function doesn't cover: bio/links, real project history, certificates,
 * QPE potential signal, job-simulator signal, and selected path. Writes
 * to nothing.
 */
function qoyne_build_student_ai_profile(mysqli $conn, int $student_id): ?array {
  $userStmt = $conn->prepare("
    SELECT u.id, u.full_name, sp.bio, sp.country, sp.graduation_year,
           sp.linkedin_url, sp.github_username
    FROM users u
    LEFT JOIN student_profiles sp ON sp.user_id = u.id
    WHERE u.id = ?
    LIMIT 1
  ");
  if (!$userStmt) return null;
  $userStmt->bind_param("i", $student_id);
  $userStmt->execute();
  $user = $userStmt->get_result()->fetch_assoc();
  if (!$user) return null;

  // Skills + progress — exact same source Sprint 5 Phase 5/6 already uses.
  $progress = qoyne_student_progress_and_skills($conn, [$student_id])[$student_id]
    ?? ["skills" => [], "level_label" => null, "phase2_ready" => null, "phase3_ready" => null,
        "phase2_passed" => 0, "phase2_total" => 0, "phase3_passed" => 0, "phase3_total" => 0];
  $progressSummary = qoyne_student_progress_summary($progress);

  // Real project history — same underlying tables portfolio_get.php reads
  // (phase2_submissions PASS/decision, phase3_task_submissions), compacted
  // to titles + outcome for a prompt rather than full display cards (a
  // different concern with a different output shape, not a second copy of
  // portfolio_get.php's card-building logic).
  $projectLines = [];
  $p2Stmt = $conn->prepare("
    SELECT p.title, COALESCE(s.final_decision, s.decision) AS decision, COALESCE(s.final_score, s.score) AS score
    FROM phase2_submissions s
    JOIN phase2_projects p ON p.id = s.project_id
    WHERE s.user_id = ?
    ORDER BY s.created_at DESC
    LIMIT 10
  ");
  if ($p2Stmt) {
    $p2Stmt->bind_param("i", $student_id);
    $p2Stmt->execute();
    $res = $p2Stmt->get_result();
    while ($r = $res->fetch_assoc()) {
      $projectLines[] = trim($r["title"] . " (" . ($r["decision"] ?: "in review") . ($r["score"] !== null ? ", score " . $r["score"] : "") . ")");
    }
  }
  $p3Stmt = $conn->prepare("
    SELECT COALESCE(pp.capstone_title, t.task_code) AS title, ts.decision, ts.score
    FROM phase3_task_submissions ts
    LEFT JOIN phase3_tasks t ON t.id = ts.task_id
    LEFT JOIN partner_phase3_projects pp ON pp.id = ts.project_id
    WHERE ts.student_id = ?
    ORDER BY ts.submitted_at DESC
    LIMIT 10
  ");
  if ($p3Stmt) {
    $p3Stmt->bind_param("i", $student_id);
    $p3Stmt->execute();
    $res = $p3Stmt->get_result();
    while ($r = $res->fetch_assoc()) {
      if (!$r["title"]) continue;
      $projectLines[] = trim($r["title"] . " (" . ($r["decision"] ?: "in review") . ($r["score"] !== null ? ", score " . $r["score"] : "") . ")");
    }
  }

  // Certificates — same table portfolio_get.php reads.
  $certLines = [];
  $certStmt = $conn->prepare("SELECT title, issued_at FROM certificates WHERE user_id = ? ORDER BY issued_at DESC LIMIT 10");
  if ($certStmt) {
    $certStmt->bind_param("i", $student_id);
    $certStmt->execute();
    $res = $certStmt->get_result();
    while ($r = $res->fetch_assoc()) $certLines[] = $r["title"];
  }

  // QPE potential signal — latest snapshot only, real ML-service output.
  $qpe = null;
  $qpeStmt = $conn->prepare("SELECT qpe_score, confidence_score, potential_label FROM qpe_snapshots WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
  if ($qpeStmt) {
    $qpeStmt->bind_param("i", $student_id);
    $qpeStmt->execute();
    $qpe = $qpeStmt->get_result()->fetch_assoc();
  }

  // Job-simulator signal — latest simulation's real score + CV strengths/weaknesses.
  $jobSim = null;
  $jsStmt = $conn->prepare("
    SELECT js.role_key, sc.final_score, sc.cv_score, sc.project_score,
           cv.strengths_json, cv.weaknesses_json
    FROM job_simulations js
    LEFT JOIN job_simulation_scores sc ON sc.simulation_id = js.id
    LEFT JOIN job_simulation_cv_analysis cv ON cv.simulation_id = js.id
    WHERE js.user_id = ?
    ORDER BY js.created_at DESC
    LIMIT 1
  ");
  if ($jsStmt) {
    $jsStmt->bind_param("i", $student_id);
    $jsStmt->execute();
    $jobSim = $jsStmt->get_result()->fetch_assoc();
  }

  // Selected learning path — real, joined to its real title.
  $selectedPath = null;
  $pathStmt = $conn->prepare("
    SELECT lp.title, lp.role_key
    FROM user_selected_path usp
    JOIN learning_paths lp ON lp.id = usp.path_id
    WHERE usp.user_id = ?
    ORDER BY usp.selected_at DESC
    LIMIT 1
  ");
  if ($pathStmt) {
    $pathStmt->bind_param("i", $student_id);
    $pathStmt->execute();
    $selectedPath = $pathStmt->get_result()->fetch_assoc();
  }

  return [
    "name" => $user["full_name"],
    "bio" => $user["bio"],
    "country" => $user["country"],
    "graduation_year" => $user["graduation_year"],
    "linkedin_url" => $user["linkedin_url"],
    "github_username" => $user["github_username"],
    "skills" => $progress["skills"],
    "progress_summary" => $progressSummary,
    "project_lines" => $projectLines,
    "certificate_titles" => $certLines,
    "qpe" => $qpe,
    "job_sim" => $jobSim,
    "selected_path" => $selectedPath,
  ];
}

/**
 * Stage 1's Gemini call with a short, bounded retry for TEMPORARY failures
 * only (classified by the shared qoyne_gemini_classify_failure(): 5xx,
 * UNAVAILABLE, timeout/transport, empty response). The student is waiting
 * on this synchronous request, so it's at most 2 retries ~2s then ~5s
 * apart. A server Retry-After is honored only if <= 10s; a longer one means
 * stop and fail now rather than retry against the server's instruction.
 * 429 (rate limit / quota) and other 4xx are never retried here.
 *
 * Deliberately NOT inside qoyne_gemini_ask(): Luma schedules its own
 * retries across requests and must keep making one call per attempt.
 *
 * Test seams (production never sets them): $GLOBALS["QOYNE_STUDENT_ANALYSIS_TEST_GEMINI_ASK"]
 * replaces the Gemini call, $GLOBALS["QOYNE_STUDENT_ANALYSIS_TEST_SLEEP"] replaces sleep().
 */
const QOYNE_STUDENT_ANALYSIS_RETRY_DELAYS_SECONDS = [2, 5];
const QOYNE_STUDENT_ANALYSIS_MAX_RETRY_AFTER_SECONDS = 10;

function qoyne_student_analysis_gemini_ask(string $prompt): array {
  $fake = $GLOBALS["QOYNE_STUDENT_ANALYSIS_TEST_GEMINI_ASK"] ?? null;
  $ask = is_callable($fake) ? $fake : fn(string $p) => qoyne_gemini_ask($p);
  $sleep = $GLOBALS["QOYNE_STUDENT_ANALYSIS_TEST_SLEEP"] ?? null;
  if (!is_callable($sleep)) $sleep = 'sleep';

  $result = $ask($prompt);
  foreach (QOYNE_STUDENT_ANALYSIS_RETRY_DELAYS_SECONDS as $i => $delay) {
    if ($result["ok"]) break;
    $failure = qoyne_gemini_classify_failure($result);
    if ($failure["kind"] !== "transient") break;
    if ($failure["retry_after"] !== null) {
      if ($failure["retry_after"] > QOYNE_STUDENT_ANALYSIS_MAX_RETRY_AFTER_SECONDS) break;
      $delay = max($delay, $failure["retry_after"]);
    }
    error_log("[student_ai_pipeline.php] qoyne_run_student_analysis transient Gemini failure, retry " . ($i + 1)
      . " in {$delay}s: " . $result["error"]);
    $sleep($delay);
    $result = $ask($prompt);
  }
  return $result;
}

/**
 * Sprint 6 Phase 3 — Student AI Analysis Pipeline.
 * Load Student AI Profile -> build structured prompt -> call Gemini ->
 * validate JSON -> save into student_ai_analysis (append-only).
 */
function qoyne_run_student_analysis(mysqli $conn, int $student_id): array {
  $profile = qoyne_build_student_ai_profile($conn, $student_id);
  if (!$profile) {
    return [404, ["ok" => false, "error" => "STUDENT_NOT_FOUND"]];
  }

  $skillsText = $profile["skills"] ? implode(", ", $profile["skills"]) : "";
  $projectsText = $profile["project_lines"] ? implode("; ", $profile["project_lines"]) : "";
  $certsText = $profile["certificate_titles"] ? implode(", ", $profile["certificate_titles"]) : "";

  $qpeText = "";
  if ($profile["qpe"]) {
    $qpeText = "score " . $profile["qpe"]["qpe_score"] . "/100, confidence " . $profile["qpe"]["confidence_score"]
      . ($profile["qpe"]["potential_label"] ? ", labeled \"" . $profile["qpe"]["potential_label"] . "\"" : "");
  }

  $jobSimText = "";
  if ($profile["job_sim"]) {
    $js = $profile["job_sim"];
    $parts = [];
    if ($js["role_key"]) $parts[] = "target role " . $js["role_key"];
    if ($js["final_score"] !== null) $parts[] = "final score " . $js["final_score"];
    $strengths = $js["strengths_json"] ? json_decode($js["strengths_json"], true) : null;
    $weaknesses = $js["weaknesses_json"] ? json_decode($js["weaknesses_json"], true) : null;
    if (is_array($strengths) && $strengths) $parts[] = "CV strengths: " . implode(", ", $strengths);
    if (is_array($weaknesses) && $weaknesses) $parts[] = "CV weaknesses: " . implode(", ", $weaknesses);
    $jobSimText = implode("; ", $parts);
  }

  $selectedPathText = $profile["selected_path"] ? ($profile["selected_path"]["title"] . " (" . $profile["selected_path"]["role_key"] . ")") : "";

  $profileLines = [
    "Name: "               . qoyne_pipeline_prompt_field($profile["name"]),
    "Bio: "                 . qoyne_pipeline_prompt_field($profile["bio"]),
    "Country: "             . qoyne_pipeline_prompt_field($profile["country"]),
    "Graduation year: "     . qoyne_pipeline_prompt_field($profile["graduation_year"]),
    "Skills: "              . qoyne_pipeline_prompt_field($skillsText),
    "Progress: "            . qoyne_pipeline_prompt_field($profile["progress_summary"]),
    "Real projects: "       . qoyne_pipeline_prompt_field($projectsText),
    "Certificates: "        . qoyne_pipeline_prompt_field($certsText),
    "Potential score (QPE): " . qoyne_pipeline_prompt_field($qpeText),
    "Job simulation: "      . qoyne_pipeline_prompt_field($jobSimText),
    "Selected learning path: " . qoyne_pipeline_prompt_field($selectedPathText),
  ];

  $prompt =
    "You are an analyst helping the QOYN learning platform understand a student's real profile and " .
    "activity on the platform.\n\n" .
    "Analyze ONLY the student information given below. Do not invent skills, achievements, grades, or " .
    "details that are not present in this data. If a field says \"not provided\", treat it as genuinely " .
    "missing and say so where relevant instead of guessing.\n\n" .
    "Student profile:\n- " . implode("\n- ", $profileLines) . "\n\n" .
    "Return ONLY a single valid JSON object — no markdown, no code fences, no commentary before or " .
    "after it — with exactly this shape:\n" .
    "{\n" .
    "  \"summary\": \"one plain-English paragraph describing this student, based only on the data above\",\n" .
    "  \"strengths\": [\"short phrase\", \"...\"],\n" .
    "  \"gaps\": [\"short phrase naming missing or unclear profile information\", \"...\"],\n" .
    "  \"focus_areas\": [\"inferred technical or career focus area\", \"...\"],\n" .
    "  \"company_fit\": \"one paragraph describing what kind of company or team this student would likely be a good fit for, based only on the data above\",\n" .
    "  \"profile_completeness_notes\": \"one paragraph noting which profile fields are missing and would improve this analysis if filled in\"\n" .
    "}\n";

  $result = qoyne_student_analysis_gemini_ask($prompt);
  if (!$result["ok"]) {
    error_log("[student_ai_pipeline.php] qoyne_run_student_analysis GEMINI_CALL_FAILED: " . $result["error"]);
    return [502, ["ok" => false, "error" => "GEMINI_CALL_FAILED"]];
  }

  $text = qoyne_pipeline_strip_json_fences((string)$result["text"]);
  $analysis = json_decode($text, true);

  $requiredKeys = ["summary", "strengths", "gaps", "focus_areas", "company_fit", "profile_completeness_notes"];
  $missingKeys = [];
  if (is_array($analysis)) {
    foreach ($requiredKeys as $k) {
      if (!array_key_exists($k, $analysis)) $missingKeys[] = $k;
    }
  }

  if (!is_array($analysis) || $missingKeys) {
    error_log("[student_ai_pipeline.php] qoyne_run_student_analysis ANALYSIS_INVALID_JSON raw=" . substr($text, 0, 500));
    return [502, [
      "ok" => false, "error" => "ANALYSIS_INVALID_JSON",
      "missing_keys" => $missingKeys
    ]];
  }

  $analysis["generated_at"] = date("c");

  $analysisJson = json_encode($analysis, JSON_UNESCAPED_UNICODE);
  $model = (string)($result["model"] ?? "");

  $saveStmt = $conn->prepare("
    INSERT INTO student_ai_analysis (student_id, analysis_json, ai_model)
    VALUES (?, ?, ?)
  ");
  if (!$saveStmt) { error_log("[student_ai_pipeline.php] qoyne_run_student_analysis PREPARE_FAILED_SAVE: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED_SAVE"]]; }
  $saveStmt->bind_param("iss", $student_id, $analysisJson, $model);
  if (!$saveStmt->execute()) {
    error_log("[student_ai_pipeline.php] qoyne_run_student_analysis SAVE_FAILED: " . $saveStmt->error);
    return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
  }

  return [200, [
    "ok"          => true,
    "analysis_id" => $saveStmt->insert_id,
    "student_id"  => $student_id,
    "ai_model"    => $model,
    "analysis"    => $analysis
  ]];
}

/**
 * Sprint 6 Phase 4 — Student Skill Gap Analysis.
 * Deliberately NOT AI-first (Sprint6_Phase1_Design.md Section 5): coverage
 * and the missing-skill list are computed directly from role_skills vs
 * user_skills — real, deterministic, reproducible. The one Gemini call
 * only narrates the 4 already-computed gaps into plain English; it never
 * produces the score or the skill list itself. Because of that, this
 * function's AI step is optional to its own success in a way no Sprint 5
 * pipeline stage is: if the Gemini call fails or a role's narration is
 * dropped by validation, the real, deterministic coverage_score and
 * missing_skills_json for every role are still saved — ai_summary is
 * simply left NULL for whichever roles didn't get a valid narration. A
 * real, already-computed fact is never withheld because an external AI
 * call happened to fail.
 */
function qoyne_run_skill_gap_analysis(mysqli $conn, int $student_id): array {
  $checkStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
  if (!$checkStmt) { error_log("[student_ai_pipeline.php] qoyne_run_skill_gap_analysis PREPARE_FAILED: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED"]]; }
  $checkStmt->bind_param("i", $student_id);
  $checkStmt->execute();
  if (!$checkStmt->get_result()->fetch_assoc()) {
    return [404, ["ok" => false, "error" => "STUDENT_NOT_FOUND"]];
  }

  $rolesRes = $conn->query("SELECT id, role_key FROM career_roles ORDER BY id");
  $roles = $rolesRes ? $rolesRes->fetch_all(MYSQLI_ASSOC) : [];
  if (!$roles) {
    return [200, ["ok" => true, "student_id" => $student_id, "gaps" => [], "message" => "No career roles defined to evaluate against."]];
  }

  // ---- Deterministic part: coverage_score + full missing-skill list per role, from real data only ----
  $gapsByRole = [];
  $roleLines = [];
  $knownRoleIds = [];
  foreach ($roles as $role) {
    $roleId = (int)$role["id"];
    $knownRoleIds[$roleId] = true;

    $totalStmt = $conn->prepare("SELECT COALESCE(SUM(weight), 0) AS total FROM role_skills WHERE role_id = ?");
    $totalStmt->bind_param("i", $roleId);
    $totalStmt->execute();
    $totalWeight = (float)($totalStmt->get_result()->fetch_assoc()["total"] ?? 0);

    $coveredStmt = $conn->prepare("
      SELECT COALESCE(SUM(rs.weight), 0) AS covered
      FROM role_skills rs
      WHERE rs.role_id = ? AND rs.skill_id IN (SELECT skill_id FROM user_skills WHERE user_id = ?)
    ");
    $coveredStmt->bind_param("ii", $roleId, $student_id);
    $coveredStmt->execute();
    $coveredWeight = (float)($coveredStmt->get_result()->fetch_assoc()["covered"] ?? 0);

    $coverageScore = $totalWeight > 0 ? round(($coveredWeight / $totalWeight) * 100, 2) : 0.0;

    // Full deterministic list — stored complete, not truncated (a real,
    // complete computed fact belongs in the database as-is).
    $missingStmt = $conn->prepare("
      SELECT rs.skill_id, s.skill_name, rs.weight
      FROM role_skills rs
      JOIN skills s ON s.id = rs.skill_id
      WHERE rs.role_id = ?
        AND rs.skill_id NOT IN (SELECT skill_id FROM user_skills WHERE user_id = ?)
      ORDER BY rs.weight DESC
    ");
    $missingStmt->bind_param("ii", $roleId, $student_id);
    $missingStmt->execute();
    $missing = $missingStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $gapsByRole[$roleId] = [
      "role_key" => $role["role_key"],
      "coverage_score" => $coverageScore,
      "missing_skills" => $missing,
      "ai_summary" => null,
    ];

    // Prompt gets only the top 15 by weight — a prompt-efficiency cap, not
    // a data-completeness one; missing_skills_json above keeps the full list.
    $topMissingNames = implode(", ", array_column(array_slice($missing, 0, 15), "skill_name"));

    $roleLines[] =
      "Role ID: {$roleId}\n" .
      "  Role: " . qoyne_pipeline_prompt_field($role["role_key"]) . "\n" .
      "  Coverage: {$coverageScore}% of this role's weighted skill requirements\n" .
      "  Top missing skills: " . qoyne_pipeline_prompt_field($topMissingNames);
  }

  // ---- AI part: narrate the 4 already-computed gaps, one batched call ----
  $prompt =
    "You are helping the QOYN learning platform explain a student's skill gaps for different career " .
    "roles.\n\n" .
    "For each role below, the coverage percentage and missing-skill list were already computed " .
    "directly from real data — do not recompute, contradict, or add to these numbers, only explain " .
    "them in plain English.\n\n" .
    "Roles:\n\n" . implode("\n\n", $roleLines) . "\n\n" .
    "For EACH role listed above, write a one-paragraph, plain-English summary of the skill gap, using " .
    "only the coverage percentage and missing skills given. Do not invent skills or role details not " .
    "present above.\n\n" .
    "Return ONLY a single valid JSON array — no markdown, no code fences, no commentary — with exactly " .
    "one object per role, in this shape:\n" .
    "[\n" .
    "  {\n" .
    "    \"role_id\": 1,\n" .
    "    \"ai_summary\": \"one paragraph explaining this role's gap\"\n" .
    "  }\n" .
    "]\n\n" .
    "Include exactly one entry for every Role ID listed above.";

  $model = null; // stays null if Gemini never succeeds — "" would wrongly imply a model ran and returned nothing
  $result = qoyne_gemini_ask($prompt);
  if ($result["ok"]) {
    $text = qoyne_pipeline_strip_json_fences((string)$result["text"]);
    $rawSummaries = json_decode($text, true);
    $model = (string)($result["model"] ?? "");
    if (is_array($rawSummaries)) {
      foreach ($rawSummaries as $entry) {
        if (!is_array($entry)) continue;
        if (!isset($entry["role_id"], $entry["ai_summary"])) continue;
        $roleId = (int)$entry["role_id"];
        if (!isset($knownRoleIds[$roleId])) continue; // hallucinated / unknown role_id — dropped
        $summary = trim((string)$entry["ai_summary"]);
        if ($summary === "") continue;
        $gapsByRole[$roleId]["ai_summary"] = $summary;
      }
    }
  }
  // If the Gemini call itself failed, or returned invalid JSON, or omitted
  // a role — that role simply keeps ai_summary = null. Not a fatal error
  // for this function; see docblock above.

  // ---- Save: always upsert all 4 roles' real, deterministic data ----
  $upsertStmt = $conn->prepare("
    INSERT INTO student_skill_gaps (student_id, role_id, coverage_score, missing_skills_json, ai_summary, ai_model)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
      coverage_score = VALUES(coverage_score),
      missing_skills_json = VALUES(missing_skills_json),
      ai_summary = VALUES(ai_summary),
      ai_model = VALUES(ai_model)
  ");
  if (!$upsertStmt) { error_log("[student_ai_pipeline.php] qoyne_run_skill_gap_analysis PREPARE_FAILED_UPSERT: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED_UPSERT"]]; }

  $savedGaps = [];
  $conn->begin_transaction();
  try {
    foreach ($gapsByRole as $roleId => $gap) {
      $missingJson = json_encode($gap["missing_skills"], JSON_UNESCAPED_UNICODE);
      $upsertStmt->bind_param(
        "iidsss",
        $student_id, $roleId, $gap["coverage_score"], $missingJson, $gap["ai_summary"], $model
      );
      if (!$upsertStmt->execute()) throw new Exception("UPSERT_FAILED: " . $upsertStmt->error);
      $savedGaps[] = [
        "role_id" => $roleId,
        "role_key" => $gap["role_key"],
        "coverage_score" => $gap["coverage_score"],
        "missing_skill_count" => count($gap["missing_skills"]),
        "ai_summary" => $gap["ai_summary"],
      ];
    }
    $conn->commit();
  } catch (Exception $e) {
    $conn->rollback();
    error_log("[student_ai_pipeline.php] qoyne_run_skill_gap_analysis SAVE_FAILED: " . $e->getMessage());
    return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
  }

  return [200, [
    "ok" => true,
    "student_id" => $student_id,
    "ai_model" => $model,
    "gaps" => $savedGaps
  ]];
}

/**
 * Phase 1 — Student Career Recommendation.
 *
 * Ranking is NOT produced by the LLM (spec non-negotiable: "the LLM must
 * never invent a score/confidence value"). Every role is ranked by 4
 * independent, real evidence channels, combined with Reciprocal Rank
 * Fusion (lib/rank_aggregation.php, qoyne_reciprocal_rank_fusion(),
 * rrf_v1, fixed k=60):
 *
 *   1. interest_rank — the student's own top-3 interest selection
 *      (student_interest_roles); unselected roles rank after selected ones.
 *   2. skill_rank     — student_skill_gaps.coverage_score, a real,
 *      deterministic percentage from role_skills vs user_skills, reused
 *      here rather than recomputed.
 *   3. evidence_rank  — count of this role's required skills (role_skills)
 *      that literally appear in the student's declared project
 *      technologies/descriptions or work-experience descriptions —
 *      deterministic keyword matching, not an AI judgment.
 *   4. learning_rank  — count of this role's required skills that appear
 *      in the student's declared top-5 strengths/learning goals.
 *
 * Education/context fit (spec §7: "Compatibility flag", not a Rank) is
 * computed separately from real progress signals and shown alongside the
 * ranking, never blended into the RRF score.
 *
 * Gemini's only role is writing the `reason` text for each already-ranked
 * role, given the real rank/fit_label/coverage numbers and explicitly
 * forbidden from producing or altering any score — the same
 * "explain, never compute" discipline already used in
 * qoyne_run_skill_gap_analysis(). If Gemini fails, the real deterministic
 * ranking is still saved with reason = null.
 */
function qoyne_run_career_recommendation(mysqli $conn, int $student_id): array {
  $analysisStmt = $conn->prepare("
    SELECT analysis_json FROM student_ai_analysis
    WHERE student_id = ?
    ORDER BY created_at DESC
    LIMIT 1
  ");
  if (!$analysisStmt) { error_log("[student_ai_pipeline.php] qoyne_run_career_recommendation PREPARE_FAILED (analysisStmt): " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED"]]; }
  $analysisStmt->bind_param("i", $student_id);
  $analysisStmt->execute();
  $analysisRow = $analysisStmt->get_result()->fetch_assoc();
  if (!$analysisRow) {
    return [409, [
      "ok" => false, "error" => "NO_STUDENT_ANALYSIS",
      "message" => "Run student_ai_analyze.php (Phase 3) for this student before requesting a career recommendation."
    ]];
  }
  $analysis = json_decode((string)$analysisRow["analysis_json"], true);
  if (!is_array($analysis)) {
    return [500, ["ok" => false, "error" => "STORED_ANALYSIS_INVALID"]];
  }

  $gapStmt = $conn->prepare("
    SELECT sg.role_id, cr.role_key, cr.role_name, sg.coverage_score, sg.ai_summary
    FROM student_skill_gaps sg
    JOIN career_roles cr ON cr.id = sg.role_id
    WHERE sg.student_id = ?
  ");
  if (!$gapStmt) { error_log("[student_ai_pipeline.php] qoyne_run_career_recommendation PREPARE_FAILED (gapStmt): " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED"]]; }
  $gapStmt->bind_param("i", $student_id);
  $gapStmt->execute();
  $gaps = $gapStmt->get_result()->fetch_all(MYSQLI_ASSOC);
  if (!$gaps) {
    return [409, [
      "ok" => false, "error" => "NO_SKILL_GAP_ANALYSIS",
      "message" => "Run the Skill Gap Analysis pipeline for this student before requesting a career recommendation."
    ]];
  }

  $knownRoleIds = [];
  $roleMeta = [];
  $coverageByRole = [];
  foreach ($gaps as $g) {
    $roleId = (int)$g["role_id"];
    $knownRoleIds[$roleId] = true;
    $roleMeta[$roleId] = ["role_key" => $g["role_key"], "role_name" => $g["role_name"], "gap_summary" => $g["ai_summary"]];
    $coverageByRole[$roleId] = (float)$g["coverage_score"];
  }
  $roleIdList = array_keys($knownRoleIds);

  // ---- Channel 1: interest_rank — real, from the wizard's top-3 selection ----
  $interestStmt = $conn->prepare("SELECT role_id, rank_position FROM student_interest_roles WHERE student_id = ?");
  $interestStmt->bind_param("i", $student_id);
  $interestStmt->execute();
  $interestPositionByRole = [];
  foreach ($interestStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $interestPositionByRole[(int)$r["role_id"]] = (int)$r["rank_position"];
  }
  $interestValues = [];
  foreach ($roleIdList as $roleId) {
    // Lower stored rank_position (1 = most preferred) must sort first, so
    // invert into a "higher is better" value for qoyne_rank_from_values.
    $interestValues[$roleId] = isset($interestPositionByRole[$roleId]) ? (10 - $interestPositionByRole[$roleId]) : null;
  }
  $interestList = qoyne_rank_from_values($interestValues);

  // ---- Channel 2: skill_rank — reused directly from student_skill_gaps.coverage_score ----
  $skillList = qoyne_rank_from_values($coverageByRole);

  // ---- Channel 3: evidence_rank — declared projects + work experience text vs role_skills ----
  $evidenceText = '';
  $projStmt = $conn->prepare("SELECT description, technologies_text FROM student_profile_projects WHERE student_id = ?");
  $projStmt->bind_param("i", $student_id);
  $projStmt->execute();
  foreach ($projStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
    $evidenceText .= ' ' . ($p["description"] ?? '') . ' ' . ($p["technologies_text"] ?? '');
  }
  $expStmt = $conn->prepare("SELECT description, role_title FROM experiences WHERE user_id = ?");
  $expStmt->bind_param("i", $student_id);
  $expStmt->execute();
  foreach ($expStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $e) {
    $evidenceText .= ' ' . ($e["description"] ?? '') . ' ' . ($e["role_title"] ?? '');
  }
  $evidenceCountByRole = qoyne_count_role_skill_mentions($conn, $roleIdList, strtolower($evidenceText));
  $evidenceList = qoyne_rank_from_values($evidenceCountByRole);

  // ---- Channel 4: learning_rank — declared strengths/want-to-learn skills vs role_skills ----
  $strengthStmt = $conn->prepare("SELECT skill_id FROM student_strength_skills WHERE student_id = ?");
  $strengthStmt->bind_param("i", $student_id);
  $strengthStmt->execute();
  $strengthSkillIds = array_map('intval', array_column($strengthStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'skill_id'));
  $learningCountByRole = qoyne_count_role_skill_overlap($conn, $roleIdList, $strengthSkillIds);
  $learningList = qoyne_rank_from_values($learningCountByRole);

  // ---- Reproducible aggregation (rrf_v1, fixed k=60) ----
  $rrfScores = qoyne_reciprocal_rank_fusion([
    'interest' => $interestList,
    'skill' => $skillList,
    'evidence' => $evidenceList,
    'learning' => $learningList,
  ]);
  $interestRankByRole = array_flip($interestList);
  $skillRankByRole = array_flip($skillList);
  $evidenceRankByRole = array_flip($evidenceList);
  $learningRankByRole = array_flip($learningList);

  // ---- Education/context fit — real progress signals, shown as a flag, never blended into ranking ----
  $progress = qoyne_student_progress_and_skills($conn, [$student_id])[$student_id] ?? null;
  $intakeStmt = $conn->prepare("SELECT status, study_year FROM student_profile_intake WHERE student_id = ? LIMIT 1");
  $intakeStmt->bind_param("i", $student_id);
  $intakeStmt->execute();
  $intake = $intakeStmt->get_result()->fetch_assoc();
  $educationFitLabel = qoyne_education_fit_label($intake, $progress);

  // ---- Assemble final ranked list + fit labels ----
  $position = 0;
  $finalRanking = [];
  foreach (array_keys($rrfScores) as $roleId) {
    $position++;
    $finalRanking[$roleId] = [
      "role_id" => $roleId,
      "role_key" => $roleMeta[$roleId]["role_key"],
      "role_name" => $roleMeta[$roleId]["role_name"],
      "interest_rank" => $interestRankByRole[$roleId] + 1,
      "skill_rank" => $skillRankByRole[$roleId] + 1,
      "evidence_rank" => $evidenceRankByRole[$roleId] + 1,
      "learning_rank" => $learningRankByRole[$roleId] + 1,
      "rrf_score" => round($rrfScores[$roleId], 6),
      "fit_label" => qoyne_fit_label_from_position($position),
      "match_score" => round($coverageByRole[$roleId] ?? 0.0, 2), // real skill-coverage %, reused, never invented
      "education_fit_label" => $educationFitLabel,
      "reason" => null,
    ];
  }

  // ---- AI part: reason text only, one batched call, given the already-computed real ranking ----
  $analysisLines = [
    "Summary: " . qoyne_pipeline_prompt_field($analysis["summary"] ?? null),
    "Strengths: " . qoyne_pipeline_prompt_field(is_array($analysis["strengths"] ?? null) ? implode(", ", $analysis["strengths"]) : null),
    "Focus areas: " . qoyne_pipeline_prompt_field(is_array($analysis["focus_areas"] ?? null) ? implode(", ", $analysis["focus_areas"]) : null),
  ];
  $roleLines = [];
  foreach ($finalRanking as $roleId => $r) {
    $roleLines[] =
      "Role ID: {$roleId}\n" .
      "  Role: " . qoyne_pipeline_prompt_field($r["role_key"]) . "\n" .
      "  Fit label (already decided, do not change): {$r['fit_label']}\n" .
      "  Skill coverage (already computed): {$r['match_score']}%\n" .
      "  Interest rank among the student's own top interests (1=best): {$r['interest_rank']}\n" .
      "  Applied-evidence rank (1=best): {$r['evidence_rank']}\n" .
      "  Gap summary: " . qoyne_pipeline_prompt_field($roleMeta[$roleId]["gap_summary"]);
  }

  $prompt =
    "You are helping the QOYN learning platform explain, in plain English, a career-fit ranking that " .
    "has ALREADY been computed by a deterministic algorithm — not by you.\n\n" .
    "Student analysis (already generated from the student's real profile — treat as ground truth):\n- " .
    implode("\n- ", $analysisLines) . "\n\n" .
    "Roles, each with real, already-computed values (do not recompute, contradict, or invent a " .
    "different score, rank, or fit label — only explain the ones given):\n\n" .
    implode("\n\n", $roleLines) . "\n\n" .
    "For EACH role listed above, write one or two sentences explaining WHY it received that fit label, " .
    "referencing only the data given. Do not invent skills, achievements, or role details not present " .
    "above, and do not output a numeric score of your own.\n\n" .
    "Return ONLY a single valid JSON array — no markdown, no code fences, no commentary — with exactly " .
    "one object per role, in this shape:\n" .
    "[\n" .
    "  {\n" .
    "    \"role_id\": 1,\n" .
    "    \"reason\": \"one or two sentences explaining the already-given fit label, referencing only the data given\"\n" .
    "  }\n" .
    "]\n\n" .
    "Include exactly one entry for every Role ID listed above.";

  $model = null; // stays null if Gemini never succeeds — matches qoyne_run_skill_gap_analysis()'s own convention
  $result = qoyne_gemini_ask($prompt);
  if ($result["ok"]) {
    $text = qoyne_pipeline_strip_json_fences((string)$result["text"]);
    $rawReasons = json_decode($text, true);
    $model = (string)($result["model"] ?? "");
    if (is_array($rawReasons)) {
      foreach ($rawReasons as $entry) {
        if (!is_array($entry)) continue;
        if (!isset($entry["role_id"], $entry["reason"])) continue;
        $roleId = (int)$entry["role_id"];
        if (!isset($knownRoleIds[$roleId])) continue; // hallucinated/unknown role_id — dropped
        $reason = trim((string)$entry["reason"]);
        if ($reason === "") continue;
        $finalRanking[$roleId]["reason"] = $reason;
      }
    }
  }
  // If Gemini failed or omitted a role, that role's real, deterministic
  // ranking is still saved below with reason = null — never withheld
  // because an external AI call happened to fail (same resilience pattern
  // as qoyne_run_skill_gap_analysis()).

  // ---- Save: always upsert the real, deterministic ranking for all 4 roles ----
  $upsertStmt = $conn->prepare("
    INSERT INTO student_career_recommendations
      (student_id, role_id, interest_rank, skill_rank, evidence_rank, learning_rank,
       education_fit_label, rrf_score, fit_label, algorithm_version, match_score, reason, ai_model)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
      interest_rank = VALUES(interest_rank), skill_rank = VALUES(skill_rank),
      evidence_rank = VALUES(evidence_rank), learning_rank = VALUES(learning_rank),
      education_fit_label = VALUES(education_fit_label), rrf_score = VALUES(rrf_score),
      fit_label = VALUES(fit_label), algorithm_version = VALUES(algorithm_version),
      match_score = VALUES(match_score), reason = VALUES(reason), ai_model = VALUES(ai_model)
  ");
  if (!$upsertStmt) { error_log("[student_ai_pipeline.php] qoyne_run_career_recommendation PREPARE_FAILED_UPSERT: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED_UPSERT"]]; }

  $algoVersion = QOYNE_RRF_ALGORITHM_VERSION;
  $conn->begin_transaction();
  try {
    foreach ($finalRanking as $roleId => $r) {
      $upsertStmt->bind_param(
        "iiiiiisdsssss",
        $student_id, $roleId, $r["interest_rank"], $r["skill_rank"], $r["evidence_rank"], $r["learning_rank"],
        $r["education_fit_label"], $r["rrf_score"], $r["fit_label"], $algoVersion, $r["match_score"], $r["reason"], $model
      );
      if (!$upsertStmt->execute()) throw new Exception("UPSERT_FAILED: " . $upsertStmt->error);
    }
    $conn->commit();
  } catch (Exception $e) {
    $conn->rollback();
    error_log("[student_ai_pipeline.php] qoyne_run_career_recommendation SAVE_FAILED: " . $e->getMessage());
    return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
  }

  return [200, [
    "ok" => true,
    "student_id" => $student_id,
    "ai_model" => $model,
    "algorithm_version" => $algoVersion,
    "recommendations" => array_values($finalRanking),
  ]];
}

/**
 * Counts, per role, how many of that role's required skills (role_skills)
 * are literally mentioned (case-insensitive substring) in a block of
 * free-text evidence. Deterministic keyword matching — not semantic/AI —
 * matching this project's own stated preference (Sprint6_Phase1_Design.md
 * §5) for a real computation over an AI judgment wherever one is available.
 *
 * @return array<int, int> role_id => match count
 */
function qoyne_count_role_skill_mentions(mysqli $conn, array $roleIds, string $textLower): array {
  $out = [];
  foreach ($roleIds as $roleId) $out[$roleId] = 0;
  if (trim($textLower) === '' || !$roleIds) return $out;

  $placeholders = implode(",", array_fill(0, count($roleIds), "?"));
  $types = str_repeat("i", count($roleIds));
  $stmt = $conn->prepare("
    SELECT rs.role_id, s.skill_name
    FROM role_skills rs
    JOIN skills s ON s.id = rs.skill_id
    WHERE rs.role_id IN ($placeholders)
  ");
  $stmt->bind_param($types, ...array_values($roleIds));
  $stmt->execute();
  foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $name = strtolower(trim((string)$row["skill_name"]));
    if ($name !== '' && strpos($textLower, $name) !== false) {
      $out[(int)$row["role_id"]]++;
    }
  }
  return $out;
}

/**
 * Counts, per role, how many of that role's required skills (role_skills)
 * intersect with a given list of skill IDs (e.g. the student's declared
 * strengths). A plain, real set intersection — no AI, no invented weight.
 *
 * @return array<int, int> role_id => overlap count
 */
function qoyne_count_role_skill_overlap(mysqli $conn, array $roleIds, array $skillIds): array {
  $out = [];
  foreach ($roleIds as $roleId) $out[$roleId] = 0;
  if (!$skillIds || !$roleIds) return $out;

  $rolePlaceholders = implode(",", array_fill(0, count($roleIds), "?"));
  $skillPlaceholders = implode(",", array_fill(0, count($skillIds), "?"));
  $stmt = $conn->prepare("
    SELECT role_id, COUNT(*) AS overlap
    FROM role_skills
    WHERE role_id IN ($rolePlaceholders) AND skill_id IN ($skillPlaceholders)
    GROUP BY role_id
  ");
  $types = str_repeat("i", count($roleIds)) . str_repeat("i", count($skillIds));
  $params = array_merge(array_values($roleIds), array_values($skillIds));
  $stmt->bind_param($types, ...$params);
  $stmt->execute();
  foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $out[(int)$row["role_id"]] = (int)$row["overlap"];
  }
  return $out;
}

/**
 * A real, non-invented education/context compatibility flag: derived only
 * from the student's own declared academic status/year and the platform's
 * own existing phase2/phase3 readiness signals
 * (qoyne_student_progress_and_skills) — never a fabricated
 * major-to-occupation domain mapping, which this project has no
 * authoritative source for.
 */
function qoyne_education_fit_label(?array $intake, ?array $progress): string {
  $status = $intake["status"] ?? null;
  $studyYear = $intake["study_year"] ?? null;
  $phase2Ready = $progress["phase2_ready"] ?? null;
  $phase3Ready = $progress["phase3_ready"] ?? null;

  if ($phase2Ready || $phase3Ready) return "Platform-ready (Phase 2/3 readiness signal)";
  if ($status === "graduate") return "Graduate — ready to pursue this directly";
  if ($status === "student" && $studyYear !== null && (int)$studyYear >= 3) return "Advanced student — approaching readiness";
  if ($status === "student") return "Early-stage student — foundational focus recommended";
  return "Not available";
}

// =============================================================================
// Integration Phase 3 — change detection + automation queue.
// Mirrors lib/company_ai_pipeline.php's Sprint 5.5 automation section exactly
// (same function shapes, same idempotent-enqueue/fire-and-forget-trigger
// design) — the only genuinely new piece is the student side of the same
// pattern; the queue table itself (student_refresh_queue) was already
// created, unused, back in Sprint 6 Phase 2.
// =============================================================================

/**
 * Every field qoyne_build_student_ai_profile() actually reads off
 * users/student_profiles directly (not via a joined table — those changes
 * are unconditionally meaningful at their own source, handled by the
 * endpoints that write them). This is the literal, non-arbitrary definition
 * of "meaningful" for a profile-fields-only save, exactly like
 * QOYNE_MEANINGFUL_PROFILE_FIELDS on the company side.
 */
const QOYNE_MEANINGFUL_STUDENT_PROFILE_FIELDS = [
  "bio", "country", "graduation_year", "linkedin_url", "github_username"
];

/**
 * Same NULL/"" normalization as qoyne_profile_changed_meaningfully() — a
 * value round-tripping through portfolio_update_profile.php's own
 * empty-string-to-NULL handling never registers as a false change.
 */
function qoyne_student_profile_changed_meaningfully(array $before, array $after): bool {
  foreach (QOYNE_MEANINGFUL_STUDENT_PROFILE_FIELDS as $field) {
    $b = $before[$field] ?? null;
    $a = $after[$field] ?? null;
    $bNorm = ($b === null || $b === "") ? null : (string)$b;
    $aNorm = ($a === null || $a === "") ? null : (string)$a;
    if ($bNorm !== $aNorm) return true;
  }
  return false;
}

/**
 * Idempotent enqueue: a no-op if a pending job already exists for this
 * student — identical shape to qoyne_enqueue_company_refresh(). Returns
 * true if a new row was inserted, false if it was a no-op.
 */
function qoyne_enqueue_student_refresh(mysqli $conn, int $student_id, string $reason = "student_data_changed"): bool {
  $check = $conn->prepare("SELECT id FROM student_refresh_queue WHERE student_id = ? AND status = 'pending' LIMIT 1");
  if (!$check) return false;
  $check->bind_param("i", $student_id);
  $check->execute();
  if ($check->get_result()->fetch_assoc()) {
    return false; // already queued — idempotent no-op
  }

  $ins = $conn->prepare("INSERT INTO student_refresh_queue (student_id, status, trigger_reason) VALUES (?, 'pending', ?)");
  if (!$ins) return false;
  $ins->bind_param("is", $student_id, $reason);
  return $ins->execute();
}

/**
 * Best-effort, non-blocking "please process the queue now" nudge — same
 * short-timeout loopback pattern as qoyne_trigger_async_worker(), pointed
 * at the student worker instead. If this nudge is lost for any reason, the
 * job is still safely sitting in student_refresh_queue and will be picked
 * up the next time anything invokes the worker.
 */
function qoyne_trigger_student_async_worker(): void {
  // Same backend instance that queued the job, with the internal token
  // the worker requires (lib/service_urls.php).
  require_once __DIR__ . "/service_urls.php";
  qoyne_nudge_internal_worker("api/student_refresh_worker.php");
}
