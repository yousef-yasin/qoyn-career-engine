<?php
// utbn-backend/api/admin_content.php
// Admin CMS: list/save/delete generic site_content blocks (page titles/
// headings/text, footer copy, platform settings). Image blocks are
// written by admin_content_upload_image.php instead (multipart upload).
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
require_once __DIR__ . "/../lib/site_content.php";
header("Content-Type: application/json; charset=utf-8");

qoyn_site_content_ensure_table($conn);

if ($_SERVER["REQUEST_METHOD"] === "GET") {
  $res = $conn->query("SELECT id, content_key, content_type, content_value, label, page_scope, updated_at FROM site_content ORDER BY page_scope ASC, content_key ASC");
  $items = [];
  while ($row = $res->fetch_assoc()) {
    $items[] = [
      "id"            => (int)$row["id"],
      "content_key"   => (string)$row["content_key"],
      "content_type"  => (string)$row["content_type"],
      "content_value" => (string)$row["content_value"],
      "label"         => (string)$row["label"],
      "page_scope"    => (string)$row["page_scope"],
      "updated_at"    => (string)$row["updated_at"],
    ];
  }
  json_out(["ok" => true, "items" => $items]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$action = (string)($_POST["action"] ?? "");

if ($action === "save") {
  $content_key = trim((string)($_POST["content_key"] ?? ""));
  $content_type = (string)($_POST["content_type"] ?? "text");
  $content_value = (string)($_POST["content_value"] ?? "");
  $label = trim((string)($_POST["label"] ?? ""));
  $page_scope = trim((string)($_POST["page_scope"] ?? "global")) ?: "global";

  if ($content_key === "") {
    json_out(["ok" => false, "error" => "MISSING_CONTENT_KEY"], 400);
  }
  if (!in_array($content_type, ["text", "richtext", "image"], true)) {
    $content_type = "text";
  }

  $admin_id = (int)($_SESSION["user_id"] ?? 0);
  $stmt = $conn->prepare("
    INSERT INTO site_content (content_key, content_type, content_value, label, page_scope, updated_by)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
      content_type = VALUES(content_type),
      content_value = VALUES(content_value),
      label = VALUES(label),
      page_scope = VALUES(page_scope),
      updated_by = VALUES(updated_by)
  ");
  if (!$stmt) {
    error_log("[admin_content.php] PREPARE_FAILED: " . $conn->error);
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
  }
  $stmt->bind_param("sssssi", $content_key, $content_type, $content_value, $label, $page_scope, $admin_id);
  if (!$stmt->execute()) {
    error_log("[admin_content.php] SAVE_FAILED: " . $stmt->error);
    json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
  }
  $stmt->close();
  json_out(["ok" => true]);
}

if ($action === "delete") {
  $id = (int)($_POST["id"] ?? 0);
  if ($id <= 0) {
    json_out(["ok" => false, "error" => "MISSING_ID"], 400);
  }
  $stmt = $conn->prepare("DELETE FROM site_content WHERE id = ?");
  $stmt->bind_param("i", $id);
  if (!$stmt->execute()) {
    error_log("[admin_content.php] DELETE_FAILED: " . $stmt->error);
    json_out(["ok" => false, "error" => "DELETE_FAILED"], 500);
  }
  $stmt->close();
  json_out(["ok" => true]);
}

json_out(["ok" => false, "error" => "UNKNOWN_ACTION"], 400);
