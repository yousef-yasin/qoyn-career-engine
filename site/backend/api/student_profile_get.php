<?php
// utbn-backend/api/student_profile_get.php
//
// Phase 1 — wizard prefill + shared reference lists (career roles, for the
// interest picker). Read-only, real stored data only.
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

$profile = qoyne_get_student_profile_intake($conn, $student_id);
$roles = qoyne_list_career_roles($conn);

echo json_encode([
  "ok" => true,
  "profile" => $profile,
  "career_roles" => $roles,
], JSON_UNESCAPED_UNICODE);
exit;
