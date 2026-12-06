<?php
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents("php://input"), true);

$role_key = trim($input["role_key"] ?? "");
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

if ($role_key === "") {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "ROLE_REQUIRED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt = $conn->prepare("
  INSERT INTO job_simulations (user_id, role_key, status)
  VALUES (?, ?, 'draft')
");

if (!$stmt) {
  error_log("[job_simulator_start.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "PREPARE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("is", $user_id, $role_key);

if (!$stmt->execute()) {
  error_log("[job_simulator_start.php] INSERT_FAILED: " . $stmt->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "INSERT_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode([
  "ok" => true,
  "simulation_id" => $stmt->insert_id
], JSON_UNESCAPED_UNICODE);
exit;