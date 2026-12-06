<?php
// utbn-backend/api/student_refresh_worker.php
//
// Integration Phase 3 — automation worker. Processes student_refresh_queue:
// for each pending job, runs Student AI Analysis -> Skill Gap Analysis ->
// Career Recommendation -> Company<->Student Matching Refresh, via the
// exact same pipeline functions the real endpoints themselves call
// (lib/student_ai_pipeline.php, lib/company_ai_pipeline.php) — no
// duplicated logic. Mirrors api/company_refresh_worker.php exactly (same
// atomic-claim loop, same loopback-only guard, same MAX_JOBS_PER_RUN cap).
//
// Stage order follows the workflow: Student AI Analysis and Skill Gap
// Analysis are independent of each other (both run regardless of the
// other's outcome), but Career Recommendation requires both of their saved
// outputs (qoyne_run_career_recommendation returns 409 otherwise), so it is
// only attempted when both succeeded. The final stage —
// qoyne_run_company_student_match() — does not depend on any Sprint 6
// output at all (it reads company_ai_analysis + real student progress/
// skills, same as a manual company-triggered match), so it always runs for
// every company that already has a company_student_matches row with this
// student, refreshing their match with this student's latest data. This is
// what makes company_results.php reflect a student's changes automatically
// without company_refresh_worker.php needing to re-run Company Analysis or
// Path Matching (unrelated to what changed).
//
// Idempotent and atomic exactly like the company worker: each row is
// claimed via UPDATE ... WHERE status='pending' (checked via affected_rows)
// before being processed.
ignore_user_abort(true);
set_time_limit(300);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_ai_pipeline.php';
require_once __DIR__ . '/../lib/company_ai_pipeline.php'; // qoyne_run_company_student_match — reused, not duplicated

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
  $peek = $conn->query("SELECT id, student_id FROM student_refresh_queue WHERE status = 'pending' ORDER BY queued_at ASC LIMIT 1");
  $row = $peek ? $peek->fetch_assoc() : null;
  if (!$row) break; // queue empty — done

  $jobId = (int)$row["id"];
  $studentId = (int)$row["student_id"];

  $claim = $conn->prepare("UPDATE student_refresh_queue SET status = 'processing', started_at = NOW() WHERE id = ? AND status = 'pending'");
  $claim->bind_param("i", $jobId);
  $claim->execute();
  if ($claim->affected_rows < 1) {
    continue; // another worker claimed it first
  }

  $stages = [];
  $failed = false;
  $errorDetails = [];

  [, $analysisBody] = qoyne_run_student_analysis($conn, $studentId);
  $stages["student_analysis"] = (bool)($analysisBody["ok"] ?? false);
  if (!$stages["student_analysis"]) {
    $errorDetails[] = "student_analysis: " . ($analysisBody["error"] ?? "unknown");
  }

  [, $gapBody] = qoyne_run_skill_gap_analysis($conn, $studentId);
  $stages["skill_gap"] = (bool)($gapBody["ok"] ?? false);
  if (!$stages["skill_gap"]) {
    $errorDetails[] = "skill_gap: " . ($gapBody["error"] ?? "unknown");
  }

  if ($stages["student_analysis"] && $stages["skill_gap"]) {
    [, $careerBody] = qoyne_run_career_recommendation($conn, $studentId);
    $stages["career_recommendation"] = (bool)($careerBody["ok"] ?? false);
    if (!$stages["career_recommendation"]) {
      $errorDetails[] = "career_recommendation: " . ($careerBody["error"] ?? "unknown");
    }
  } else {
    $stages["career_recommendation"] = false;
    $errorDetails[] = "career_recommendation: skipped (prerequisite stage failed)";
  }

  // Company <-> Student Matching Refresh — every company that already has
  // a real relationship with this student gets its match recomputed
  // against this student's current data. Does not require any of the
  // three stages above to have succeeded.
  $companiesStmt = $conn->prepare("SELECT DISTINCT company_id FROM company_student_matches WHERE student_id = ?");
  $companiesStmt->bind_param("i", $studentId);
  $companiesStmt->execute();
  $companyIds = array_map(fn($r) => (int)$r["company_id"], $companiesStmt->get_result()->fetch_all(MYSQLI_ASSOC));

  $companyResults = [];
  foreach ($companyIds as $companyId) {
    [, $matchBody] = qoyne_run_company_student_match($conn, $companyId);
    $ok = (bool)($matchBody["ok"] ?? false);
    $companyResults[] = ["company_id" => $companyId, "ok" => $ok];
    if (!$ok) {
      $errCode = $matchBody["error"] ?? "unknown";
      // A company with no path matches (NO_PATH_MATCHES) or a company whose
      // matched paths currently have no enrolled students is a legitimate,
      // expected outcome, not a pipeline failure — same tolerance
      // company_refresh_worker.php already applies to this exact function.
      // DEPRECATED (D9, Phase 3.4) added — this pipeline always returns it
      // now, by design, not a real failure.
      if ($errCode !== "NO_PATH_MATCHES" && $errCode !== "NO_COMPANY_ANALYSIS" && $errCode !== "DEPRECATED") {
        $errorDetails[] = "company_match({$companyId}): {$errCode}";
      }
    }
  }
  $stages["company_matching_refresh"] = $companyResults;

  // The job is only marked "failed" if Student AI Analysis itself failed —
  // the true entry point of this pipeline. A downstream stage failing on
  // its own real dependency (e.g. Gemini quota) is recorded in last_error
  // for visibility but doesn't mark the whole job failed, mirroring how
  // company_refresh_worker.php treats NO_PATH_MATCHES as non-fatal rather
  // than blocking the queue on a partial, still-useful run.
  $failed = !$stages["student_analysis"];
  $finalStatus = $failed ? "failed" : "done";
  $errorDetail = $errorDetails ? implode("; ", $errorDetails) : null;
  if ($errorDetail !== null && strlen($errorDetail) > 255) {
    $errorDetail = substr($errorDetail, 0, 255);
  }

  $finish = $conn->prepare("UPDATE student_refresh_queue SET status = ?, finished_at = NOW(), last_error = ? WHERE id = ?");
  $finish->bind_param("ssi", $finalStatus, $errorDetail, $jobId);
  $finish->execute();

  $processed[] = [
    "job_id" => $jobId,
    "student_id" => $studentId,
    "status" => $finalStatus,
    "stages" => $stages,
    "error" => $errorDetail
  ];
}

echo json_encode(["ok" => true, "processed" => $processed], JSON_UNESCAPED_UNICODE);
exit;
