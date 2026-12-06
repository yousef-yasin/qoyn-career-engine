<?php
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

require_once __DIR__ . '/csrf.php';
csrf_verify_request();

if (!isset($_FILES["avatar"])) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "AVATAR_FILE_REQUIRED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$allowedExt = ["jpg", "jpeg", "png", "webp"];
$originalName = $_FILES["avatar"]["name"] ?? "";
$tmpName = $_FILES["avatar"]["tmp_name"] ?? "";
$error = $_FILES["avatar"]["error"] ?? 1;
$size = $_FILES["avatar"]["size"] ?? 0;

if ($error !== 0) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "UPLOAD_ERROR"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$maxBytes = 3 * 1024 * 1024; // 3MB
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

// Defensive check beyond the extension — confirm it's actually a decodable image.
if (@getimagesize($tmpName) === false) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_IMAGE"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$uploadDir = dirname(__DIR__) . "/uploads/portfolio_avatars";
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0755, true);
}

$newName = "avatar_" . $user_id . "_" . time() . "." . $ext;
$targetPath = $uploadDir . "/" . $newName;

if (!move_uploaded_file($tmpName, $targetPath)) {
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "MOVE_UPLOAD_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$dbPath = "uploads/portfolio_avatars/" . $newName;

// student_profiles row may not exist yet for this user — upsert, not update.
$stmt = $conn->prepare("
  INSERT INTO student_profiles (user_id, avatar_path)
  VALUES (?, ?)
  ON DUPLICATE KEY UPDATE avatar_path = VALUES(avatar_path)
");

if (!$stmt) {
  error_log("[portfolio_upload_avatar.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "PREPARE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("is", $user_id, $dbPath);

if (!$stmt->execute()) {
  error_log("[portfolio_upload_avatar.php] UPDATE_FAILED: " . $stmt->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "UPDATE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode([
  "ok" => true,
  "avatar_path" => $dbPath
], JSON_UNESCAPED_UNICODE);
exit;
