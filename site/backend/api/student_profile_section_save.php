<?php
// utbn-backend/api/student_profile_section_save.php
//
// Single-section save for the index.php Quick Action modals (Add Project /
// Experience / Course / Certificate). Body: {"section": "<name>", ...that
// section's fields}. Validates and persists ONLY that section via the
// shared helpers in lib/student_profile_intake.php — the same validator
// slice and write code the full wizard save uses — so a student can save
// one section without the rest of the profile (study year, interests, ...)
// being complete. The full-profile save (student_profile_save.php, used by
// Analyze/Re-analyze) is unchanged. Same auth/CSRF as that endpoint.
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

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$input = json_decode(file_get_contents("php://input"), true);
if (!is_array($input)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_BODY"], JSON_UNESCAPED_UNICODE);
  exit;
}

$section = (string)($input['section'] ?? '');
if (!in_array($section, QOYNE_PROFILE_SECTIONS, true)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_SECTION"], JSON_UNESCAPED_UNICODE);
  exit;
}

$errors = qoyne_validate_student_profile_section($section, $input);
if ($errors) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "VALIDATION_FAILED", "fields" => $errors], JSON_UNESCAPED_UNICODE);
  exit;
}

$saved = qoyne_save_student_profile_section($conn, $student_id, $section, $input);
if (!$saved) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "SAVE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode(["ok" => true, "student_id" => $student_id], JSON_UNESCAPED_UNICODE);
exit;
