<?php
// utbn-backend/api/forgot_password_verify.php
//
// Step 2 (read-only check) of the Forgot Password flow: lets
// reset_password.php confirm a token is still valid *before* the user
// types a new password, so an expired/used/bogus link shows a clear error
// state instead of a form that fails on submit. Does not consume the token.
require __DIR__ . "/db.php";
require_once __DIR__ . "/../lib/rate_limit.php";

$token = trim((string)($_GET["token"] ?? ""));

if ($token === "") {
  json_out(["ok" => true, "valid" => false]);
}

$token_hash = hash("sha256", $token);

// Light throttle: this is a read-only check against a 256-bit random
// token (not practically brute-forceable), but capping it still limits how
// fast a stolen/guessed-at token list can be probed from one IP.
//
// Security hardening (QOYN Security Audit - Finding L3): the IP bucket
// alone doesn't isolate abuse aimed at one specific token - a distributed
// IP pool could probe the same token past the generic per-IP counter.
// Add a per-token bucket too, mirroring the combined IP+identifier pattern
// login.php already uses for login attempts.
$ip = qoyne_client_ip();
if (
  qoyne_rate_limit_exceeded($conn, "reset_verify_ip", $ip, 30, 300) ||
  qoyne_rate_limit_exceeded($conn, "reset_verify_token", $token_hash, 10, 300)
) {
  json_out(["ok" => false, "error" => "TOO_MANY_ATTEMPTS"], 429);
}
qoyne_rate_limit_hit($conn, "reset_verify_ip", $ip);
qoyne_rate_limit_hit($conn, "reset_verify_token", $token_hash);

$stmt = $conn->prepare("
  SELECT id FROM password_resets
  WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
  LIMIT 1
");
if (!$stmt) {
  error_log("[forgot_password_verify.php] prepare failed: " . $conn->error);
  json_out(["ok" => false, "error" => "SQL_ERROR"], 500);
}
$stmt->bind_param("s", $token_hash);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

json_out(["ok" => true, "valid" => (bool)$row]);
