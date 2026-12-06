<?php
// utbn-backend/api/phase3_grade_worker.php
//
// Phase 3.7 (D5) — background worker for the AI grader "first-pass read"
// integration. Mirrors api/student_refresh_worker.php's exact pattern:
// loopback-only guard, atomic per-row claim, capped batch per run. Unlike
// that worker, no separate queue table is needed here -- each
// phase3_task_submissions row already IS its own one-time job via the
// ai_grade_status column (2026_phase3_7_evaluation_integration.sql), since
// a submission is graded at most once per upload, not repeatedly like a
// student's evolving profile.
ignore_user_abort(true);
set_time_limit(900); // grade_task can take up to ~300s each; MAX_JOBS_PER_RUN=3

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/phase3_grade_pipeline.php';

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
// factor too -- this triggers bulk AI grading jobs.
require_once __DIR__ . '/../lib/service_urls.php';
qoyne_require_internal_token();

$MAX_JOBS_PER_RUN = 3;
$processed = [];

for ($i = 0; $i < $MAX_JOBS_PER_RUN; $i++) {
  $peek = $conn->query("SELECT id FROM phase3_task_submissions WHERE ai_grade_status = 'PENDING' ORDER BY submitted_at ASC LIMIT 1");
  $row = $peek ? $peek->fetch_assoc() : null;
  if (!$row) break; // queue empty -- done

  $submissionId = (int)$row["id"];

  $claim = $conn->prepare("UPDATE phase3_task_submissions SET ai_grade_status = 'PROCESSING' WHERE id = ? AND ai_grade_status = 'PENDING'");
  $claim->bind_param("i", $submissionId);
  $claim->execute();
  if ($claim->affected_rows < 1) {
    continue; // another worker run claimed it first
  }

  $processed[] = qoyne_run_phase3_task_grade($conn, $submissionId);
}

echo json_encode(["ok" => true, "processed" => $processed], JSON_UNESCAPED_UNICODE);
exit;
