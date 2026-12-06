<?php
// utbn-backend/api/company_logo_upload.php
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
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "FORBIDDEN"], JSON_UNESCAPED_UNICODE);
  exit;
}

$email = (string)($_SESSION["email"] ?? "");

if (!isset($_FILES["logo"])) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "LOGO_FILE_REQUIRED"], JSON_UNESCAPED_UNICODE);
  exit;
}

$allowedExt = ["jpg", "jpeg", "png", "webp"];
$originalName = $_FILES["logo"]["name"] ?? "";
$tmpName = $_FILES["logo"]["tmp_name"] ?? "";
$error = $_FILES["logo"]["error"] ?? 1;
$size = $_FILES["logo"]["size"] ?? 0;

if ($error !== 0) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "UPLOAD_ERROR"], JSON_UNESCAPED_UNICODE);
  exit;
}

$maxBytes = 3 * 1024 * 1024; // 3MB
if ($size > $maxBytes) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "FILE_TOO_LARGE"], JSON_UNESCAPED_UNICODE);
  exit;
}

$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExt, true)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_FILE_TYPE"], JSON_UNESCAPED_UNICODE);
  exit;
}

if (@getimagesize($tmpName) === false) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_IMAGE"], JSON_UNESCAPED_UNICODE);
  exit;
}

// Look up partner_id first so the stored filename ties back to a real,
// existing company row instead of just the session's users.id.
$check = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
if (!$check) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "PREPARE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}
$check->bind_param("s", $email);
$check->execute();
$partnerRow = $check->get_result()->fetch_assoc();
if (!$partnerRow) {
  http_response_code(404);
  echo json_encode(["ok" => false, "error" => "COMPANY_NOT_FOUND"], JSON_UNESCAPED_UNICODE);
  exit;
}
$partner_id = (int)$partnerRow["id"];

$uploadDir = dirname(__DIR__) . "/uploads/company_logos";
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0777, true);
}

$newName = "logo_" . $partner_id . "_" . time() . "." . $ext;
$targetPath = $uploadDir . "/" . $newName;

if (!move_uploaded_file($tmpName, $targetPath)) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "MOVE_UPLOAD_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

$dbPath = "uploads/company_logos/" . $newName;

$stmt = $conn->prepare("UPDATE partners SET logo_path = ? WHERE id = ?");
if (!$stmt) {
  error_log("[company_logo_upload.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "PREPARE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}
$stmt->bind_param("si", $dbPath, $partner_id);
if (!$stmt->execute()) {
  error_log("[company_logo_upload.php] UPDATE_FAILED: " . $stmt->error);
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "UPDATE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode([
  "ok" => true,
  "logo_url" => "/utbn-backend/" . $dbPath
], JSON_UNESCAPED_UNICODE);
exit;
