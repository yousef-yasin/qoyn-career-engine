<?php
// utbn-backend/api/student_ai_analyze.php
//
// Sprint 6 Phase 3 — Student AI Analysis Pipeline.
// Flow: load student profile -> build structured prompt -> call Gemini ->
// validate JSON -> save into student_ai_analysis (append-only).
//
// Thin wrapper mirroring company_ai_analyze.php exactly — the actual
// pipeline work lives in lib/student_ai_pipeline.php
// (qoyne_run_student_analysis), reused by any future automation worker the
// same way company_refresh_worker.php reuses lib/company_ai_pipeline.php.
// This file's own job is only session/auth and resolving the session to a
// student_id — same auth convention already used by portfolio_get.php
// (checks $_SESSION["user_id"] only; no role check exists on any real
// student-facing endpoint in this codebase, confirmed by inspection before
// writing this file).
//
// No UI, no recommendations, no dashboard, no queue worker — Phase 3 scope
// is Student AI Analysis only.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_ai_pipeline.php';

header('Content-Type: application/json; charset=utf-8');

function fail($code, $error, $extra = []) {
  http_response_code($code);
  echo json_encode(array_merge(["ok" => false, "error" => $error], $extra), JSON_UNESCAPED_UNICODE);
  exit;
}

$student_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;
if ($student_id <= 0) {
  fail(401, "NOT_LOGGED_IN");
}

[$httpStatus, $body] = qoyne_run_student_analysis($conn, $student_id);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
exit;
