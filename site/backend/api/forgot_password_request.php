<?php
// utbn-backend/api/forgot_password_request.php
//
// Step 1 of the Forgot Password flow: given an email, issue a fresh
// single-use reset token (if an account exists for it) and "send" the
// reset link via lib/mailer.php. Always responds with the same generic
// message regardless of whether the email exists, so this endpoint can't be
// used to enumerate registered accounts.
require __DIR__ . "/db.php";
require_once __DIR__ . "/../lib/mailer.php";
require_once __DIR__ . "/../lib/rate_limit.php";

// JSON-only body (no $_POST fallback) — see api/login.php for why this
// alone blocks classic cross-site form CSRF against this endpoint.
$data = json_decode(file_get_contents("php://input"), true) ?: [];
$email = trim(strtolower((string)($data["email"] ?? "")));

if ($email === "" || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  json_out(["ok" => false, "error" => "INVALID_EMAIL"], 400);
}

// Same wording sent back whether or not the account exists.
$generic = ["ok" => true, "message" => "If an account exists for that email, a reset link has been sent."];

// Throttle: caps how many reset emails one account (or one IP, across many
// made-up addresses) can trigger, without revealing whether either limit
// was the one that tripped — same generic response either way.
$ip = qoyne_client_ip();
if (
  qoyne_rate_limit_exceeded($conn, "forgot_password_email", $email, 3, 900) ||
  qoyne_rate_limit_exceeded($conn, "forgot_password_ip", $ip, 10, 3600)
) {
  json_out($generic);
}
qoyne_rate_limit_hit($conn, "forgot_password_email", $email);
qoyne_rate_limit_hit($conn, "forgot_password_ip", $ip);

$stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
if (!$stmt) {
  error_log("[forgot_password_request.php] prepare failed: " . $conn->error);
  json_out(["ok" => false, "error" => "SQL_ERROR"], 500);
}
$stmt->bind_param("s", $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
  json_out($generic);
}

$user_id = (int)$user["id"];

// Only the most recently requested link should ever work — drop any
// outstanding tokens for this user before issuing a new one.
$del = $conn->prepare("DELETE FROM password_resets WHERE user_id = ?");
$del->bind_param("i", $user_id);
$del->execute();

$raw_token = bin2hex(random_bytes(32));       // lives only in the emailed link
$token_hash = hash("sha256", $raw_token);     // only the hash is stored

// Expiry is computed by MySQL (NOW() + INTERVAL), not PHP's date(): this
// host's PHP and MySQL clocks run in different timezones (confirmed one
// hour apart), so an expires_at computed in PHP and later compared against
// MySQL's NOW() in forgot_password_verify.php / forgot_password_reset.php
// would drift by that same hour. Keeping both the write and the read on
// MySQL's own clock avoids that entirely.
$ins = $conn->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)");
$ins->bind_param("is", $user_id, $token_hash);
if (!$ins->execute()) {
  json_out(["ok" => false, "error" => "RESET_CREATE_FAILED"], 500);
}

// Built from the configured APP_BASE_URL (.env), NOT the request's Host
// header — that header is caller-controlled (e.g. `curl -H "Host: evil.com"`),
// so trusting it here would let an attacker get a legitimate password-reset
// email sent to a real user with the link pointing at a domain the attacker
// controls, leaking the raw token the moment the victim clicks it.
$env = qoyne_mailer_parsed_env();
$base_url = rtrim((string)($env["APP_BASE_URL"] ?? ""), "/");
if ($base_url === "") {
  $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
  $base_url = ($secure ? "https" : "http") . "://localhost";
}
$reset_link = $base_url . "/utbn-web/reset_password.php?token=" . $raw_token;

qoyne_send_mail(
  $email,
  "Reset your QOYN password",
  "We received a request to reset your QOYN password. This link expires in 1 hour and can only be used once:\n\n"
    . $reset_link
    . "\n\nIf you didn't request this, you can safely ignore this email."
);

json_out($generic);
