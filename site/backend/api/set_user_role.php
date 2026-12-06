<?php
// Security hardening (QOYN Security Audit - Finding M1/M2): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
$user_id = (int)$_SESSION["user_id"];

$role_key  = trim($_POST["role_key"] ?? "");
$role_name = trim($_POST["role_name"] ?? "");
$score     = (float)($_POST["score"] ?? 0);

if ($role_key === "" || $role_name === "") {
  http_response_code(400);
  echo json_encode(["ok"=>false,"error"=>"MISSING_ROLE"], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt = $conn->prepare("
  INSERT INTO user_selected_role (user_id, role_key, role_name, score)
  VALUES (?, ?, ?, ?)
  ON DUPLICATE KEY UPDATE
    role_key=VALUES(role_key),
    role_name=VALUES(role_name),
    score=VALUES(score)
");
if(!$stmt){
  error_log("[set_user_role.php] DB_PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode(["ok"=>false,"error"=>"DB_PREPARE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("issd", $user_id, $role_key, $role_name, $score);
$stmt->execute();

echo json_encode(["ok"=>true], JSON_UNESCAPED_UNICODE);