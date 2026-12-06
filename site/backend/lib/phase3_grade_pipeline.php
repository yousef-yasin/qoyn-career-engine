<?php
/**
 * utbn-backend/lib/phase3_grade_pipeline.php
 *
 * Phase 3.7 (D5) — wires ai-service's existing, previously-zero-caller
 * `/phase3/grade_task` in as a background "AI first-pass read", exactly
 * as approved: it never writes to phase3_task_submissions.score/decision
 * (those stay 100% human, set only by api/phase3/partner_review_save.php,
 * completely unchanged by this file) — its output lands only in the new
 * ai_grade_json/ai_grade_status/ai_graded_at/ai_grade_error columns
 * (2026_phase3_7_evaluation_integration.sql), kept fully separate from the
 * pre-existing grade_json column (which partner_review_save.php already
 * uses for its own, different purpose — a human-review echo).
 *
 * Async, queue-free: each phase3_task_submissions row IS its own job (the
 * ai_grade_status column), claimed atomically by api/phase3_grade_worker.php
 * via UPDATE ... WHERE ai_grade_status='PENDING', mirroring the exact
 * atomic-claim pattern api/student_refresh_worker.php already uses against
 * student_refresh_queue. grade_task's own evidence build (php_lint,
 * semgrep, a throwaway `php -S` server, optional screenshots/OCR) can take
 * up to several minutes, same order of magnitude as architect/match/
 * final_report — never run synchronously inside a request a student is
 * waiting on.
 */

require_once __DIR__ . "/service_urls.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());

// qoyne_get_opportunity_skills() -- required directly here (not assumed
// already loaded by the caller) since this file is also required standalone
// by api/phase3_grade_worker.php, mirroring the self-contained
// ai_post_json() guard below.
require_once __DIR__ . "/company_opportunity_intake.php";

// Same helper api/_phase3_bootstrap.php defines for every phase3/* endpoint
// -- guarded here because this file is also required directly by
// api/phase3_grade_worker.php, which is a standalone loopback script and
// does NOT go through that bootstrap (mirrors student_refresh_worker.php's
// own style of requiring only config/db.php + the specific lib it needs).
if (!function_exists("ai_post_json")) {
  function ai_post_json($url, $payload, $timeout = 300) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) { error_log("[phase3_grade_pipeline.php] CURL_ERROR: " . $err); return ["ok" => false, "status" => $code, "error" => "CURL_ERROR"]; }
    $j = json_decode($raw, true);
    if (!is_array($j)) $j = ["_raw" => $raw];
    return ["ok" => ($code >= 200 && $code < 300), "status" => $code, "json" => $j];
  }
}

/**
 * Ensures an unzipped artifact directory exists for a stored zip_path,
 * reusing the exact same "<zip>_unzipped" convention
 * api/phase3/task_submit.php's submission gate already established, so a
 * ZIP that was already extracted at submission time is not re-extracted.
 */
function phase3_grade_ensure_unzipped(string $absZipPath): ?string {
  $extractDir = $absZipPath . "_unzipped";
  if (is_dir($extractDir)) return $extractDir;
  if (!is_file($absZipPath)) return null;

  // Security hardening (QOYN Security Audit - Finding C1): extractTo() used
  // to run with zero entry validation directly into the Apache-served
  // uploads/ tree. Any failure here -- corrupt archive OR an unsafe entry
  // (path traversal, planted .htaccess) -- already correctly resolves to
  // null in this function's existing contract, which the caller already
  // treats as a terminal "FAILED" grade with no further processing, so no
  // caller change is needed: an unsafe archive now simply never gets
  // extracted, exactly like an unreadable one already didn't.
  require_once __DIR__ . "/zip_safety.php";
  $zipResult = qoyne_safe_zip_extract($absZipPath, $extractDir);
  return $zipResult["ok"] ? $extractDir : null;
}

/**
 * Runs the AI first-pass grade for one submission and persists the result.
 * Always returns a summary array for the caller (worker) to log; never
 * throws. Idempotent to call twice (a second run just overwrites the same
 * row with a fresh read).
 */
function qoyne_run_phase3_task_grade(mysqli $conn, int $submission_id): array {
  // Defined before the row lookup so that EVERY exit path (including a
  // submission whose task/project no longer exists -- orphaned test debris
  // from an earlier phase deleting a project without deleting its
  // submissions) leaves the row in a terminal status. Leaving a claimed
  // row stuck at 'PROCESSING' would remove it from the worker's own
  // 'PENDING' pickup query forever, silently wedging that job -- caught in
  // this session's own real-HTTP testing against genuinely orphaned rows.
  $finish = function (string $status, ?array $grade, ?string $error) use ($conn, $submission_id) {
    $gradeJson = $grade !== null ? json_encode($grade, JSON_UNESCAPED_UNICODE) : null;
    $err = $error !== null ? substr($error, 0, 255) : null;
    $up = $conn->prepare("
      UPDATE phase3_task_submissions
      SET ai_grade_status=?, ai_grade_json=?, ai_graded_at=NOW(), ai_grade_error=?
      WHERE id=?
    ");
    if (!$up) return;
    $up->bind_param("sssi", $status, $gradeJson, $err, $submission_id);
    $up->execute();
  };

  $q = $conn->prepare("
    SELECT
      s.id, s.project_id, s.task_id, s.student_id, s.repo_url, s.zip_path, s.notes, s.submitted_at,
      t.task_code, t.role_key, t.role_name, t.description AS task_description, t.acceptance_json,
      p.capstone_title, p.capstone_description, p.opportunity_id
    FROM phase3_task_submissions s
    JOIN phase3_tasks t ON t.id = s.task_id
    JOIN partner_phase3_projects p ON p.id = s.project_id
    WHERE s.id = ?
    LIMIT 1
  ");
  if (!$q) {
    $finish("FAILED", null, "PREPARE_FAILED: " . $conn->error);
    return ["submission_id" => $submission_id, "ok" => false, "error" => "PREPARE_FAILED"];
  }
  $q->bind_param("i", $submission_id);
  $q->execute();
  $row = $q->get_result()->fetch_assoc();
  $q->close();

  if (!$row) {
    // Submission exists (it was claimed via ai_grade_status='PENDING') but
    // its task_id/project_id no longer resolves -- orphaned, not gradeable.
    $finish("FAILED", null, "ORPHANED_TASK_OR_PROJECT");
    return ["submission_id" => $submission_id, "ok" => false, "error" => "SUBMISSION_NOT_FOUND"];
  }

  $zipPathRel = trim((string)($row["zip_path"] ?? ""));
  if ($zipPathRel === "") {
    // repo_url-only submission: build_evidence() is filesystem-based only
    // (no repo cloning), so there is nothing this grader can evaluate --
    // a legitimate, expected no-op, not a failure.
    $finish("SKIPPED", null, "NO_ZIP_ARTIFACT");
    return ["submission_id" => $submission_id, "ok" => true, "status" => "SKIPPED"];
  }

  $absZipPath = realpath(__DIR__ . "/..") . "/" . $zipPathRel;
  $artifactDir = phase3_grade_ensure_unzipped($absZipPath);
  if ($artifactDir === null) {
    $finish("FAILED", null, "UNZIP_FAILED_OR_MISSING: " . $absZipPath);
    return ["submission_id" => $submission_id, "ok" => false, "status" => "FAILED"];
  }

  $acceptance = json_decode($row["acceptance_json"] ?? "[]", true);
  if (!is_array($acceptance)) $acceptance = [];

  $taskPayload = [
    "task_code" => $row["task_code"],
    "role_key" => $row["role_key"],
    "role_name" => $row["role_name"],
    "description" => $row["task_description"],
    "acceptance" => $acceptance,
  ];

  // Next product-flow link: for an Opportunity-linked project, pass the
  // Opportunity's structured required skills (company_opportunity_skills)
  // as evaluation CONTEXT only -- canonical skill names, nothing numeric
  // (weight is never read here). The AI may use this to judge whether the
  // submission demonstrates the required skills; it never assigns a
  // weight/score from it, never touches the Career Path, and never alters
  // the acceptance list above. A legacy/direct project (opportunity_id
  // NULL) gets no "required_skills" key at all -- exact prior payload
  // shape, unchanged.
  $opportunityId = (int)($row["opportunity_id"] ?? 0);
  if ($opportunityId > 0) {
    $requiredSkillNames = array_map(
      fn($s) => $s["name"],
      qoyne_get_opportunity_skills($conn, $opportunityId)
    );
    if ($requiredSkillNames) {
      $taskPayload["required_skills"] = $requiredSkillNames;
    }
  }

  $payload = [
    "project" => [
      "id" => (int)$row["project_id"],
      "title" => $row["capstone_title"],
      "description" => $row["capstone_description"],
    ],
    "task" => $taskPayload,
    "submission" => [
      "artifact_dir_abs" => $artifactDir,
      "repo_url" => $row["repo_url"],
      "notes" => $row["notes"],
      "submitted_at" => $row["submitted_at"],
    ],
  ];

  $ai = ai_post_json(AI_BASE . "/phase3/grade_task", $payload, 300);
  if (empty($ai["ok"])) {
    $finish("FAILED", null, "AI_GRADE_TASK_FAILED: " . json_encode($ai["error"] ?? $ai));
    return ["submission_id" => $submission_id, "ok" => false, "status" => "FAILED"];
  }

  $grade = ($ai["json"]["grade"] ?? null);
  if (!is_array($grade)) {
    $finish("FAILED", null, "INVALID_AI_GRADE_RESPONSE");
    return ["submission_id" => $submission_id, "ok" => false, "status" => "FAILED"];
  }

  $finish("DONE", $grade, null);
  return ["submission_id" => $submission_id, "ok" => true, "status" => "DONE", "decision" => $grade["decision"] ?? null];
}

/**
 * Best-effort, non-blocking "please process the grade queue now" nudge --
 * same short-timeout loopback pattern as qoyne_trigger_student_async_worker().
 * If lost, the job stays PENDING and is picked up next time anything
 * invokes the worker.
 */
function qoyne_trigger_phase3_grade_worker(): void {
  // Same backend instance that queued the job, with the internal token
  // the worker requires (lib/service_urls.php).
  require_once __DIR__ . "/service_urls.php";
  qoyne_nudge_internal_worker("api/phase3_grade_worker.php");
}
