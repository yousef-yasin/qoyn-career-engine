<?php
// utbn-backend/api/student_profile_save.php
//
// Phase 1 — "Build Your Profile" wizard save endpoint (spec §13's
// POST /api/profile, adapted to this repo's naming). Thin wrapper: validate
// -> persist via lib/student_profile_intake.php. Same session/auth
// convention as the other Sprint 6 student_*.php endpoints
// (session_start() + config/db.php + inline user_id check).
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_profile_intake.php';

header('Content-Type: application/json; charset=utf-8');

$student_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;
if ($student_id <= 0) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$input = json_decode(file_get_contents("php://input"), true);
if (!is_array($input)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_BODY"], JSON_UNESCAPED_UNICODE);
  exit;
}

$errors = qoyne_validate_student_profile_intake($conn, $input);
if ($errors) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "VALIDATION_FAILED", "fields" => $errors], JSON_UNESCAPED_UNICODE);
  exit;
}

$saved = qoyne_save_student_profile_intake($conn, $student_id, $input);
if (!$saved) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "SAVE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode(["ok" => true, "student_id" => $student_id], JSON_UNESCAPED_UNICODE);
exit;
