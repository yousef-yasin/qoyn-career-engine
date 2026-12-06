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

$input = json_decode(file_get_contents("php://input"), true);

$simulation_id = (int)($input["simulation_id"] ?? 0);
$project_url = trim($input["project_url"] ?? "");

if ($simulation_id <= 0) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_SIMULATION_ID"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt = $conn->prepare("
  INSERT INTO job_simulation_project_analysis (simulation_id, project_url)
  VALUES (?, ?)
");

if (!$stmt) {
  error_log("[job_simulator_add_project.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "PREPARE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("is", $simulation_id, $project_url);

if (!$stmt->execute()) {
  error_log("[job_simulator_add_project.php] INSERT_FAILED: " . $stmt->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "INSERT_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt2 = $conn->prepare("
  UPDATE job_simulations
  SET github_url = ?, updated_at = NOW()
  WHERE id = ? AND user_id = ?
");

if (!$stmt2) {
  error_log("[job_simulator_add_project.php] PREPARE_FAILED_2: " . $conn->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "PREPARE_FAILED_2"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt2->bind_param("sii", $project_url, $simulation_id, $user_id);

if (!$stmt2->execute()) {
  error_log("[job_simulator_add_project.php] UPDATE_FAILED: " . $stmt2->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "UPDATE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode([
  "ok" => true
], JSON_UNESCAPED_UNICODE);
exit;