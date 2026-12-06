<?php
// utbn-backend/api/company_refresh_worker.php
//
// Sprint 5.5 — automation worker. Processes company_refresh_queue: for each
// pending job, runs Company Analysis -> Path Matching -> Student Matching
// in that order, via the exact same pipeline functions the three Sprint 5
// endpoints themselves call (lib/company_ai_pipeline.php) — no duplicated
// logic. Can be invoked by company_profile_update.php's fire-and-forget
// nudge, by a cron job hitting this URL directly, or manually — all three
// are equally valid, since the queue itself (not this script's own
// invocation) is the source of truth for what work is outstanding.
//
// Idempotent: each row is claimed atomically (UPDATE ... WHERE
// status='pending', checked via affected_rows) before being processed, so
// concurrent or duplicate invocations never double-process the same row.
// Safe to call against an empty queue — returns immediately with an empty
// "processed" list.
//
// No session-based auth (a background worker has no browser session to
// check) — restricted to loopback callers only, appropriate for a
// single-server deployment; see the Sprint 5.5 implementation notes for
// why a token-based scheme wasn't introduced instead.
ignore_user_abort(true); // keep running even if the triggering connection drops
set_time_limit(300);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/company_ai_pipeline.php';

header('Content-Type: application/json; charset=utf-8');

$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "FORBIDDEN_NON_LOCAL"], JSON_UNESCAPED_UNICODE);
  exit;
}

// Security hardening (docs/security/security-audit.md, Finding 2): the
// REMOTE_ADDR check above is trivially bypassed behind any reverse proxy
// that doesn't preserve the real client IP. Require a second, IP-independent
// factor too -- this triggers bulk AI-recompute jobs.
require_once __DIR__ . '/../lib/service_urls.php';
qoyne_require_internal_token();

$MAX_JOBS_PER_RUN = 5;
$processed = [];

for ($i = 0; $i < $MAX_JOBS_PER_RUN; $i++) {
  // Find the oldest pending job, then atomically claim it. The claim is a
  // conditional UPDATE (status='pending' -> 'processing'), not a plain
  // SELECT-then-UPDATE, so a second concurrent worker run that raced us to
  // the same row simply sees affected_rows === 0 and skips it rather than
  // double-processing it.
  $peek = $conn->query("SELECT id, company_id FROM company_refresh_queue WHERE status = 'pending' ORDER BY queued_at ASC LIMIT 1");
  $row = $peek ? $peek->fetch_assoc() : null;
  if (!$row) break; // queue empty — done

  $jobId = (int)$row["id"];
  $companyId = (int)$row["company_id"];

  $claim = $conn->prepare("UPDATE company_refresh_queue SET status = 'processing', started_at = NOW() WHERE id = ? AND status = 'pending'");
  $claim->bind_param("i", $jobId);
  $claim->execute();
  if ($claim->affected_rows < 1) {
    continue; // another worker claimed it first — try the next iteration
  }

  $stages = [];
  $failed = false;
  $errorDetail = null;

  [, $analysisBody] = qoyne_run_company_analysis($conn, $companyId);
  $stages["analysis"] = (bool)($analysisBody["ok"] ?? false);
  if (!$stages["analysis"]) {
    $failed = true;
    $errorDetail = "analysis: " . ($analysisBody["error"] ?? "unknown");
  }

  if (!$failed) {
    [, $pathBody] = qoyne_run_company_path_match($conn, $companyId);
    $stages["path_match"] = (bool)($pathBody["ok"] ?? false);
    if (!$stages["path_match"]) {
      // Phase 3.4 (D9, APPROVED): this pipeline is deprecated and always
      // returns DEPRECATED now — an expected, non-fatal outcome, not a
      // pipeline failure. Same tolerance pattern as student_match's
      // NO_PATH_MATCHES below.
      $errCode = $pathBody["error"] ?? "";
      if ($errCode !== "DEPRECATED") {
        $failed = true;
        $errorDetail = "path_match: " . ($errCode ?: "unknown");
      }
    }
  }

  if (!$failed) {
    [, $studentBody] = qoyne_run_company_student_match($conn, $companyId);
    $stages["student_match"] = (bool)($studentBody["ok"] ?? false);
    if (!$stages["student_match"]) {
      // NO_PATH_MATCHES / zero enrolled students are legitimate, expected
      // outcomes for a company with no student activity on its matched
      // paths yet — not a pipeline failure. Only an actual error (a
      // Gemini/validation/save failure) marks the whole job failed.
      // DEPRECATED (D9, Phase 3.4) added to the same tolerance list — this
      // pipeline always returns it now, by design.
      $errCode = $studentBody["error"] ?? "";
      if ($errCode !== "" && $errCode !== "NO_PATH_MATCHES" && $errCode !== "DEPRECATED") {
        $failed = true;
        $errorDetail = "student_match: " . $errCode;
      }
    }
  }

  $finalStatus = $failed ? "failed" : "done";
  $finish = $conn->prepare("UPDATE company_refresh_queue SET status = ?, finished_at = NOW(), last_error = ? WHERE id = ?");
  $finish->bind_param("ssi", $finalStatus, $errorDetail, $jobId);
  $finish->execute();

  $processed[] = [
    "job_id" => $jobId,
    "company_id" => $companyId,
    "status" => $finalStatus,
    "stages" => $stages,
    "error" => $errorDetail
  ];
}

echo json_encode(["ok" => true, "processed" => $processed], JSON_UNESCAPED_UNICODE);
exit;
