<?php
// utbn-backend/api/forgot_password_reset.php
//
// Step 3 of the Forgot Password flow: consumes a single-use token and sets
// a new password. Reuses the exact same hashing call as api/signup.php /
// api/signup_partner.php (password_hash(..., PASSWORD_DEFAULT)) — no new
// hashing scheme introduced.
require __DIR__ . "/db.php";
require_once __DIR__ . "/../lib/rate_limit.php";

// JSON-only body (no $_POST fallback) — see api/login.php for why this
// alone blocks classic cross-site form CSRF against this endpoint.
$data = json_decode(file_get_contents("php://input"), true) ?: [];
$token = trim((string)($data["token"] ?? ""));
$password = (string)($data["password"] ?? "");

if ($token === "") {
  json_out(["ok" => false, "error" => "INVALID_TOKEN"], 400);
}
// Upper bound too: bcrypt silently ignores bytes past 72, and hashing an
// arbitrarily large string is needless CPU cost for an unauthenticated call.
if (strlen($password) < 8 || strlen($password) > 200) {
  json_out(["ok" => false, "error" => "WEAK_PASSWORD"], 400);
}

// Throttle token-guessing attempts on this endpoint by IP.
$ip = qoyne_client_ip();
if (qoyne_rate_limit_exceeded($conn, "reset_submit_ip", $ip, 10, 900)) {
  json_out(["ok" => false, "error" => "TOO_MANY_ATTEMPTS"], 429);
}
qoyne_rate_limit_hit($conn, "reset_submit_ip", $ip);

$token_hash = hash("sha256", $token);

$conn->begin_transaction();

try {
  // Lock the matching row for the duration of this transaction so two
  // concurrent submits of the same link can't both succeed.
  $stmt = $conn->prepare("
    SELECT id, user_id FROM password_resets
    WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
    LIMIT 1
    FOR UPDATE
  ");
  if (!$stmt) throw new Exception("SQL_ERROR");
  $stmt->bind_param("s", $token_hash);
  $stmt->execute();
  $reset = $stmt->get_result()->fetch_assoc();

  if (!$reset) {
    $conn->rollback();
    json_out(["ok" => false, "error" => "INVALID_OR_EXPIRED_TOKEN"], 400);
  }

  $user_id = (int)$reset["user_id"];
  $hash = password_hash($password, PASSWORD_DEFAULT);

  $upd = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
  $upd->bind_param("si", $hash, $user_id);
  if (!$upd->execute()) throw new Exception("PASSWORD_UPDATE_FAILED");

  $mark = $conn->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?");
  $mark->bind_param("i", $reset["id"]);
  if (!$mark->execute()) throw new Exception("TOKEN_CONSUME_FAILED");

  // Any other outstanding link for this user is now stale too.
  $cleanup = $conn->prepare("DELETE FROM password_resets WHERE user_id = ? AND id != ?");
  $cleanup->bind_param("ii", $user_id, $reset["id"]);
  $cleanup->execute();

  $conn->commit();
  json_out(["ok" => true]);
} catch (Exception $e) {
  $conn->rollback();
  json_out(["ok" => false, "error" => "RESET_FAILED"], 500);
}
