<?php
// Security hardening (QOYN Security Audit - Finding M1/M2): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$user_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;

if ($user_id <= 0) {
  http_response_code(401);
  echo json_encode([
    "ok" => false,
    "error" => "NOT_LOGGED_IN"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$simulation_id = (int)($_POST["simulation_id"] ?? 0);

if ($simulation_id <= 0) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_SIMULATION_ID"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

if (!isset($_FILES["cv_file"])) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "CV_FILE_REQUIRED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$allowedExt = ["pdf", "doc", "docx"];
$originalName = $_FILES["cv_file"]["name"] ?? "";
$tmpName = $_FILES["cv_file"]["tmp_name"] ?? "";
$error = $_FILES["cv_file"]["error"] ?? 1;
$size = (int)($_FILES["cv_file"]["size"] ?? 0);

if ($error !== 0) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "UPLOAD_ERROR"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

// Security hardening (QOYN Security Audit - Finding L7): no size cap
// existed here at all (the live upload_max_filesize/post_max_size are
// 500M), so a "CV" upload could consume up to 500MB per file, repeated
// with no overwrite (filenames include time()). Same 10MB cap + check
// pattern already used in api/attachments/upload.php.
$maxBytes = 10 * 1024 * 1024; // 10MB
if ($size > $maxBytes) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "FILE_TOO_LARGE"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!in_array($ext, $allowedExt, true)) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_FILE_TYPE"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$uploadDir = dirname(__DIR__) . "/uploads/job_simulator_cv";
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0777, true);
}

$newName = "cv_" . $simulation_id . "_" . time() . "." . $ext;
$targetPath = $uploadDir . "/" . $newName;

if (!move_uploaded_file($tmpName, $targetPath)) {
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "MOVE_UPLOAD_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$dbPath = "uploads/job_simulator_cv/" . $newName;

$stmt = $conn->prepare("
  UPDATE job_simulations
  SET cv_file_path = ?, updated_at = NOW()
  WHERE id = ? AND user_id = ?
");

if (!$stmt) {
  error_log("[job_simulator_upload_cv.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "PREPARE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("sii", $dbPath, $simulation_id, $user_id);

if (!$stmt->execute()) {
  error_log("[job_simulator_upload_cv.php] UPDATE_FAILED: " . $stmt->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "UPDATE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

// Integration Phase 3 — "CV updated" trigger. Unconditionally queued (a
// new CV file always represents a real change). Queue-driven and
// non-blocking.
require_once __DIR__ . '/../lib/student_ai_pipeline.php';
qoyne_enqueue_student_refresh($conn, $user_id, "cv_updated");
qoyne_trigger_student_async_worker();

echo json_encode([
  "ok" => true,
  "cv_file_path" => $dbPath
], JSON_UNESCAPED_UNICODE);
exit;