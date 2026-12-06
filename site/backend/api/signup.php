<?php
require __DIR__ . "/db.php";
require_once __DIR__ . "/../lib/rate_limit.php";

// JSON-only body (no $_POST fallback): same reasoning as api/login.php --
// a cross-site form can't send application/json without a CORS preflight,
// and this API sends no Access-Control-Allow-Origin, so that closes signup
// CSRF without needing a separate anti-CSRF token on this pre-auth request.
$data = json_decode(file_get_contents("php://input"), true) ?: [];

$full_name = trim((string)($data["full_name"] ?? ""));
$email     = trim(strtolower((string)($data["email"] ?? "")));
$phone     = trim((string)($data["phone"] ?? ""));
$password  = (string)($data["password"] ?? "");

// اختياري: major_id لو بدك تختاره من الواجهة
$major_id  = (int)($data["major_id"] ?? 1);
if ($major_id <= 0) $major_id = 1;

if ($full_name === "" || $email === "" || $password === "") {
  json_out(["ok" => false, "error" => "MISSING_FIELDS"], 400);
}

// Never trust the client-side checks in signup.js -- re-enforce the same
// rules server-side so a direct API call can't bypass them.
if (strlen($full_name) > 100) {
  json_out(["ok" => false, "error" => "INVALID_FULL_NAME"], 400);
}
if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  json_out(["ok" => false, "error" => "INVALID_EMAIL"], 400);
}
if ($phone !== "" && (strlen($phone) > 30 || !preg_match('/^[0-9+\-\s()]+$/', $phone))) {
  json_out(["ok" => false, "error" => "INVALID_PHONE"], 400);
}
// Matches the >=6 char rule signup.js already enforces client-side; the
// upper bound is just a sane cap before hashing (bcrypt itself ignores
// anything past 72 bytes, so this stops absurdly large inputs, not real
// passwords).
if (strlen($password) < 6 || strlen($password) > 200) {
  json_out(["ok" => false, "error" => "WEAK_PASSWORD"], 400);
}

// Signup-abuse throttling, same pattern as login.php / forgot_password_request.php:
// cap attempts per IP (mass account creation) and per email (hammering one
// address) before ever touching the database.
$ip = qoyne_client_ip();
if (
  qoyne_rate_limit_exceeded($conn, "signup_ip", $ip, 10, 900) ||
  qoyne_rate_limit_exceeded($conn, "signup_email", $email, 5, 900)
) {
  json_out(["ok" => false, "error" => "TOO_MANY_ATTEMPTS"], 429);
}
qoyne_rate_limit_hit($conn, "signup_ip", $ip);
qoyne_rate_limit_hit($conn, "signup_email", $email);

$hash = password_hash($password, PASSWORD_DEFAULT);

$conn->begin_transaction();

try {
  // يمنع نفس الإيميل ينحجز لنوع ثاني
  $stmt0 = $conn->prepare("INSERT INTO auth_emails (email, account_type) VALUES (?, 'student')");
  $stmt0->bind_param("s", $email);
  if (!$stmt0->execute()) throw new Exception("AUTH_EMAILS_INSERT_FAILED");

  // users (بدون role)
  $stmt = $conn->prepare("
    INSERT INTO users (full_name, email, phone, password_hash)
    VALUES (?,?,?,?)
  ");
$stmt->bind_param("ssss", $full_name, $email, $phone, $hash);

if (!$stmt->execute()) {
  throw new Exception("USERS_INSERT_FAILED");
}

$new_user_id = (int)$conn->insert_id;


  // ✅ أنشئ student profile عشان coins تشتغل
  $sp = $conn->prepare("INSERT INTO student_profiles (user_id, major_id, level, coins_total) VALUES (?,?,1,0)");
  $sp->bind_param("ii", $new_user_id, $major_id);
  if (!$sp->execute()) throw new Exception("PROFILE_INSERT_FAILED");

  $conn->commit();
  json_out(["ok" => true]);

} catch (Exception $e) {
  // Read errno/error BEFORE rollback() -- ROLLBACK is itself a statement on
  // $conn, so it overwrites $conn->errno/$conn->error with its own (empty)
  // result. Checking after rollback() meant this duplicate-email branch
  // could never actually trigger; every duplicate signup fell through to
  // the generic 500 below instead of the intended 409.
  $duplicate = ($conn->errno === 1062);
  $dbError = $conn->error;
  $conn->rollback();

  if ($duplicate) {
    json_out(["ok" => false, "error" => "EMAIL_EXISTS_ANY"], 409);
  }

  // Full detail stays server-side only -- the client only ever sees the
  // generic code below, never $e->getMessage()/$conn->error.
  error_log("[signup.php] " . $e->getMessage() . " / " . $dbError);
  json_out(["ok" => false, "error" => "SIGNUP_FAILED"], 500);
}
