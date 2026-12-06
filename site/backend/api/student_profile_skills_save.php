<?php
// utbn-backend/api/student_profile_skills_save.php
//
// Skills-only save for the index.php "Update Your Skills" Quick Action
// modal. Persists ONLY current skills (user_skills, source='profile_wizard')
// and strengths (student_strength_skills) — so a student can update skills
// without the rest of the wizard (study year, interests, etc.) being
// complete. Same auth/CSRF/validation/persistence as student_profile_save.php,
// scoped to the shared skills+strengths helpers in lib/student_profile_intake.php.
// The full-profile save (used by Analyze/Re-analyze) is unchanged.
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

$errors = qoyne_validate_student_skills_strengths($input);
if ($errors) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "VALIDATION_FAILED", "fields" => $errors], JSON_UNESCAPED_UNICODE);
  exit;
}

$saved = qoyne_save_student_skills_strengths($conn, $student_id, $input);
if (!$saved) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "SAVE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode(["ok" => true, "student_id" => $student_id], JSON_UNESCAPED_UNICODE);
exit;
