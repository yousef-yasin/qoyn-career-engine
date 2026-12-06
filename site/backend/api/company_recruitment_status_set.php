<?php
// utbn-backend/api/company_recruitment_status_set.php
//
// Integration Phase 2 — Company Recruitment Workflow.
// Thin wrapper mirroring company_ai_analyze.php's shape exactly — the
// actual work lives in lib/company_recruitment.php
// (qoyne_set_recruitment_status). This file's only job is session/auth,
// resolving the session to a company_id (same partners.email lookup every
// company_*.php endpoint uses), and reading student_id/status from the
// POST body.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/company_recruitment.php';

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

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend callers are
// company_results.php and assets/js/company-student-profile.js -- both
// updated alongside this to send X-CSRF-Token, same existing pattern
// used throughout this codebase (e.g. account_change_password.php).
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$student_id = isset($_POST["student_id"]) ? (int)$_POST["student_id"] : 0;
$status = isset($_POST["status"]) ? trim((string)$_POST["status"]) : "";
if ($student_id <= 0 || $status === "") {
  fail(400, "INVALID_INPUT");
}

$email = (string)($_SESSION["email"] ?? "");

$stmt = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) { error_log("[company_recruitment_status_set.php] PREPARE_FAILED: " . $conn->error); fail(500, "PREPARE_FAILED"); }
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();
if (!$partner) {
  fail(404, "COMPANY_NOT_FOUND");
}
$company_id = (int)$partner["id"];

[$httpStatus, $body] = qoyne_set_recruitment_status($conn, $company_id, $student_id, $status);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
exit;
