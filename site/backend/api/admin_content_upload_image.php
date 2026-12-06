<?php
// utbn-backend/api/admin_content_upload_image.php
// Admin CMS: upload an image and attach it to a site_content key in one
// step. Validation mirrors the existing company_logo_upload.php pattern
// (extension whitelist, size cap, getimagesize check) -- no new upload
// convention introduced.
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
require_once __DIR__ . "/../lib/site_content.php";
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

qoyn_site_content_ensure_table($conn);

$content_key = trim((string)($_POST["content_key"] ?? ""));
$label = trim((string)($_POST["label"] ?? ""));
$page_scope = trim((string)($_POST["page_scope"] ?? "global")) ?: "global";

if ($content_key === "") {
  json_out(["ok" => false, "error" => "MISSING_CONTENT_KEY"], 400);
}

if (!isset($_FILES["image"])) {
  json_out(["ok" => false, "error" => "IMAGE_FILE_REQUIRED"], 400);
}

$allowedExt = ["jpg", "jpeg", "png", "webp", "gif"];
$originalName = $_FILES["image"]["name"] ?? "";
$tmpName = $_FILES["image"]["tmp_name"] ?? "";
$error = $_FILES["image"]["error"] ?? 1;
$size = $_FILES["image"]["size"] ?? 0;

if ($error !== 0) {
  json_out(["ok" => false, "error" => "UPLOAD_ERROR"], 400);
}

$maxBytes = 5 * 1024 * 1024; // 5MB
if ($size > $maxBytes) {
  json_out(["ok" => false, "error" => "FILE_TOO_LARGE"], 400);
}

$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExt, true)) {
  json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}

if (@getimagesize($tmpName) === false) {
  json_out(["ok" => false, "error" => "INVALID_IMAGE"], 400);
}

$uploadDir = dirname(__DIR__) . "/uploads/site_content";
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0777, true);
}

$safeKey = preg_replace("/[^a-z0-9_\-]/i", "_", $content_key);
$newName = $safeKey . "_" . time() . "." . $ext;
$targetPath = $uploadDir . "/" . $newName;

if (!move_uploaded_file($tmpName, $targetPath)) {
  json_out(["ok" => false, "error" => "MOVE_UPLOAD_FAILED"], 500);
}

$dbPath = "uploads/site_content/" . $newName;
$admin_id = (int)($_SESSION["user_id"] ?? 0);

$stmt = $conn->prepare("
  INSERT INTO site_content (content_key, content_type, content_value, label, page_scope, updated_by)
  VALUES (?, 'image', ?, ?, ?, ?)
  ON DUPLICATE KEY UPDATE
    content_type = 'image',
    content_value = VALUES(content_value),
    label = VALUES(label),
    page_scope = VALUES(page_scope),
    updated_by = VALUES(updated_by)
");
if (!$stmt) {
  error_log("[admin_content_upload_image.php] PREPARE_FAILED: " . $conn->error);
  json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$stmt->bind_param("ssssi", $content_key, $dbPath, $label, $page_scope, $admin_id);
if (!$stmt->execute()) {
  error_log("[admin_content_upload_image.php] SAVE_FAILED: " . $stmt->error);
  json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
}
$stmt->close();

json_out([
  "ok" => true,
  "url" => "/utbn-backend/" . $dbPath,
]);
