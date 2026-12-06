<?php
// utbn-backend/api/company_student_match.php
//
// Sprint 5 Phase 5 — Company <-> Student Matching Pipeline.
// Flow: load company_path_matches (Phase 4) -> load students enrolled in
// those matched paths -> load each student's progress and skills ->
// evaluate company<->student compatibility with the existing Gemini
// service -> generate match_score + reason -> upsert into
// company_student_matches.
//
// Sprint 5.5: the actual pipeline work now lives in
// lib/company_ai_pipeline.php (qoyne_run_company_student_match), reused by
// both this HTTP endpoint and the automation worker
// (company_refresh_worker.php). This file's own job is only session/auth
// and resolving the session's email to a company_id — unchanged from
// Sprint 5. (lib/student_progress.php, Sprint 5 Phase 6's own extraction,
// is now required transitively via company_ai_pipeline.php.)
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

// Same email-match lookup as every other company_*.php endpoint.
$stmt = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) { error_log("[company_student_match.php] PREPARE_FAILED: " . $conn->error); fail(500, "PREPARE_FAILED"); }
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();
if (!$partner) {
  fail(404, "COMPANY_NOT_FOUND");
}
$company_id = (int)$partner["id"]; // partners.id

[$httpStatus, $body] = qoyne_run_company_student_match($conn, $company_id);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
exit;
