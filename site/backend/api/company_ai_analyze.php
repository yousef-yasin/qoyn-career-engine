<?php
// utbn-backend/api/company_ai_analyze.php
//
// Sprint 5 Phase 3 — Company Analysis Pipeline.
// Flow: load company profile -> build structured prompt -> call Gemini ->
// validate JSON -> save into company_ai_analysis.
//
// Sprint 5.5: the actual pipeline work now lives in
// lib/company_ai_pipeline.php (qoyne_run_company_analysis), reused by both
// this HTTP endpoint and the automation worker (company_refresh_worker.php).
// This file's own job is only session/auth and resolving the session's
// email to a company_id — unchanged from Sprint 5.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/company_ai_pipeline.php';

header('Content-Type: application/json; charset=utf-8');

function fail($code, $error, $extra = []) {
  http_response_code($code);
  echo json_encode(array_merge(["ok" => false, "error" => $error], $extra), JSON_UNESCAPED_UNICODE);
  exit;
}

if (!isset($_SESSION["user_id"])) {
  fail(401, "NOT_LOGGED_IN");
}
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") {
  fail(403, "FORBIDDEN");
}

$email = (string)($_SESSION["email"] ?? "");

// Same email-match lookup already used by company_dashboard_get.php /
// company_profile_update.php / company_logo_upload.php (partners has no FK
// to users; email, enforced unique by auth_emails, is the only reliable
// link) — kept identical rather than introducing a second way to find "the
// current company."
$stmt = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) { error_log("[company_ai_analyze.php] PREPARE_FAILED: " . $conn->error); fail(500, "PREPARE_FAILED"); }
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();

if (!$partner) {
  fail(404, "COMPANY_NOT_FOUND");
}

$company_id = (int)$partner["id"]; // partners.id — see Sprint 5 Phase 2 migration notes

[$httpStatus, $body] = qoyne_run_company_analysis($conn, $company_id);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
exit;
