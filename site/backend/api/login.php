<?php
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . "/csrf.php";
require_once __DIR__ . "/../lib/rate_limit.php";
header("Content-Type: application/json; charset=utf-8");
require __DIR__ . "/db.php";

// JSON-only body (no $_POST fallback): a classic cross-site HTML form POST
// can't set Content-Type: application/json without triggering a CORS
// preflight, and this API sends no Access-Control-Allow-Origin, so the
// browser blocks that request before it ever reaches this script. That
// closes login CSRF (an attacker's page silently logging a victim into the
// attacker's own account) without needing a separate anti-CSRF token for
// this not-yet-authenticated request.
$raw = file_get_contents("php://input");
$data = json_decode($raw, true) ?: [];

$email    = trim(strtolower((string)($data["email"] ?? "")));
$password = (string)($data["password"] ?? "");

// لازم الواجهة تبعث type: student | partner
$type = strtolower(trim((string)($data["type"] ?? "student")));
if ($type !== "student" && $type !== "partner") {
  json_out(["ok" => false, "error" => "INVALID_TYPE"], 400);
}

if ($email === "" || $password === "") {
  json_out(["ok" => false, "error" => "MISSING_FIELDS"], 400);
}

// Same generic error as a wrong password below — malformed input just
// can't match an account, so it shouldn't look any different to a caller.
if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  json_out(["ok" => false, "error" => "INVALID_LOGIN"], 401);
}

$ip = qoyne_client_ip();

// Brute-force throttling: block once an IP or a single account has racked
// up too many recent failed attempts, before ever touching password_verify.
if (
  qoyne_rate_limit_exceeded($conn, "login_ip", $ip, 20, 900) ||
  qoyne_rate_limit_exceeded($conn, "login_email", $email, 8, 900)
) {
  json_out(["ok" => false, "error" => "TOO_MANY_ATTEMPTS"], 429);
}

// Admin account email comes from .env (ADMIN_EMAIL) -- not hardcoded in source.
require_once __DIR__ . "/../lib/service_urls.php";
$ADMIN_EMAIL = strtolower(trim((string)(qoyne_service_urls_parsed_env()["ADMIN_EMAIL"] ?? "")));

if ($email === $ADMIN_EMAIL) {
  $stmt = $conn->prepare("SELECT id, full_name, password_hash, role FROM users WHERE email=? LIMIT 1");

  if (!$stmt) {
    error_log("[login.php] prepare failed: " . $conn->error);
    json_out(["ok" => false, "error" => "SQL_ERROR"], 500);
  }

  $stmt->bind_param("s", $email);
} else {
  $stmt = $conn->prepare("SELECT id, full_name, password_hash, role FROM users WHERE email=? AND role=? LIMIT 1");

  if (!$stmt) {
    error_log("[login.php] prepare failed: " . $conn->error);
    json_out(["ok" => false, "error" => "SQL_ERROR"], 500);
  }

  $stmt->bind_param("ss", $email, $type);
}
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();

// Constant-shape timing: password_verify() always runs, even with no
// matching row, against a fixed dummy bcrypt hash. Skipping it whenever
// $row is missing would make "no such account" / "wrong role" respond
// measurably faster than "real account, wrong password" — an
// account-enumeration side channel via response timing.
$DUMMY_HASH = '$2y$10$5rYSdYgbkFor7/1Twaf2muccMs2OXp9A2u7VGYFeUZ.s7H4/hkRFm';
$hash = $row ? (string)$row["password_hash"] : $DUMMY_HASH;

// ✅ لا تفحص prefix $2y$ .. خلي password_verify يقرر
$passwordOk = password_verify($password, $hash);

if (!$row || !$passwordOk) {
  qoyne_rate_limit_hit($conn, "login_ip", $ip);
  qoyne_rate_limit_hit($conn, "login_email", $email);
  json_out(["ok" => false, "error" => "INVALID_LOGIN"], 401);
}

// Past failures against this account no longer count once it's proven it's
// really the account owner logging in.
qoyne_rate_limit_clear($conn, "login_email", $email);

session_regenerate_id(true);

$_SESSION["user_id"] = (int)$row["id"];
$_SESSION["role"]    = (string)$row["role"];
$_SESSION["email"]   = $email;
$_SESSION["name"]    = (string)$row["full_name"];

$csrf_token = csrf_get_token();

// redirect
$redirect = "student-dashboard.php";
if (($_SESSION["role"] ?? "") === "admin") {
  $redirect = "dashboard.php";
} elseif (($_SESSION["role"] ?? "") === "partner") {
  $redirect = "company.php";
} else {
  $redirect = "student-dashboard.php";
}

json_out([
  "ok" => true,
  "role" => (string)$_SESSION["role"],
  "redirect" => $redirect,
  "csrf_token" => $csrf_token
]);
