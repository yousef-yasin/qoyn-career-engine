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

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_BODY"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

function fail($code, $error) {
  http_response_code($code);
  echo json_encode(["ok" => false, "error" => $error], JSON_UNESCAPED_UNICODE);
  exit;
}

// This endpoint owns portfolio_display_prefs only. Portfolio visibility
// (is_portfolio_public) is owned exclusively by portfolio_update_profile.php
// — deliberately not accepted here, so there is only ever one place that
// writes that column.
$allowedThemes = ["navy", "yellow", "mono"];
$theme = isset($input["theme"]) ? (string)$input["theme"] : "navy";
if (!in_array($theme, $allowedThemes, true)) {
  fail(400, "INVALID_THEME");
}

$allowedSectionKeys = ["projects", "skills", "certificates", "experience", "achievements"];
$sectionsInput = isset($input["sections"]) && is_array($input["sections"]) ? $input["sections"] : [];
$sections = [];
foreach ($allowedSectionKeys as $key) {
  $sections[$key] = isset($sectionsInput[$key]) ? (bool)$sectionsInput[$key] : true;
}

$prefsJson = json_encode([
  "theme" => $theme,
  "sections" => $sections
], JSON_UNESCAPED_UNICODE);

// user_settings row may not exist yet for this user — upsert, not update.
$stmt = $conn->prepare("
  INSERT INTO user_settings (user_id, portfolio_display_prefs)
  VALUES (?, ?)
  ON DUPLICATE KEY UPDATE portfolio_display_prefs = VALUES(portfolio_display_prefs)
");

if (!$stmt) {
  fail(500, "PREPARE_FAILED");
}

$stmt->bind_param("is", $user_id, $prefsJson);

if (!$stmt->execute()) {
  fail(500, "UPDATE_FAILED");
}

echo json_encode([
  "ok" => true,
  "settings" => [
    "theme" => $theme,
    "sections" => $sections
  ]
], JSON_UNESCAPED_UNICODE);
exit;
