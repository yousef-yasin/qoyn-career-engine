<?php
// utbn-backend/api/account_change_password.php
//
// Settings > Change Password: the logged-in student changes their own
// password by proving the current one. Reuses the same hashing call as
// api/signup.php / api/forgot_password_reset.php (password_hash(...,
// PASSWORD_DEFAULT)) -- no new hashing scheme introduced.
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/rate_limit.php';

header('Content-Type: application/json; charset=utf-8');

$user_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;

if ($user_id <= 0) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "student") {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "FORBIDDEN"], JSON_UNESCAPED_UNICODE);
  exit;
}

require_once __DIR__ . '/csrf.php';
csrf_verify_request();

$input = json_decode(file_get_contents("php://input"), true);
if (!is_array($input)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_BODY"], JSON_UNESCAPED_UNICODE);
  exit;
}

function fail($code, $error, $field = null) {
  http_response_code($code);
  $out = ["ok" => false, "error" => $error];
  if ($field !== null) $out["field"] = $field;
  echo json_encode($out, JSON_UNESCAPED_UNICODE);
  exit;
}

$current_password = (string)($input["current_password"] ?? "");
$new_password     = (string)($input["new_password"] ?? "");
$confirm_password = (string)($input["confirm_password"] ?? "");

if ($current_password === "" || $new_password === "" || $confirm_password === "") {
  fail(400, "MISSING_FIELDS");
}
if ($new_password !== $confirm_password) {
  fail(400, "PASSWORD_MISMATCH", "confirm_password");
}
// Same bounds as api/forgot_password_reset.php: bcrypt silently ignores
// bytes past 72, and hashing an arbitrarily large string is needless cost.
if (strlen($new_password) < 8 || strlen($new_password) > 200) {
  fail(400, "WEAK_PASSWORD", "new_password");
}

// Throttle repeated wrong-current-password guesses on this account, same
// bucket shape as api/login.php's brute-force guard.
$bucket_id = (string)$user_id;
if (qoyne_rate_limit_exceeded($conn, "change_password_user", $bucket_id, 8, 900)) {
  fail(429, "TOO_MANY_ATTEMPTS");
}

$stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
if (!$stmt) fail(500, "SQL_ERROR");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
if (!$row) fail(404, "USER_NOT_FOUND");

if (!password_verify($current_password, (string)$row["password_hash"])) {
  qoyne_rate_limit_hit($conn, "change_password_user", $bucket_id);
  fail(400, "INVALID_CURRENT_PASSWORD", "current_password");
}

$hash = password_hash($new_password, PASSWORD_DEFAULT);
$upd = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
if (!$upd) fail(500, "SQL_ERROR");
$upd->bind_param("si", $hash, $user_id);
if (!$upd->execute()) {
  fail(500, "UPDATE_FAILED");
}

qoyne_rate_limit_clear($conn, "change_password_user", $bucket_id);

// Any outstanding "forgot password" link is now stale -- same cleanup
// api/forgot_password_reset.php does for a successful reset.
$del = $conn->prepare("DELETE FROM password_resets WHERE user_id = ?");
if ($del) {
  $del->bind_param("i", $user_id);
  $del->execute();
}

// Rotate the session id now that the credential changed, same as
// api/login.php does right after authenticating.
session_regenerate_id(true);

echo json_encode(["ok" => true], JSON_UNESCAPED_UNICODE);
exit;
