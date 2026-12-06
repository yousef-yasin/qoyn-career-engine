<?php
require __DIR__ . "/db.php";
require_once __DIR__ . "/../lib/rate_limit.php";

// JSON-only body (no $_POST fallback) -- see api/login.php / api/signup.php
// for why this alone closes signup CSRF for this pre-auth endpoint.
$data = json_decode(file_get_contents("php://input"), true) ?: [];

$company_name = trim((string)($data["company_name"] ?? $data["full_name"] ?? ""));
$email        = trim(strtolower((string)($data["email"] ?? "")));
$partner_type = trim((string)($data["partner_type"] ?? ""));
$phone        = trim((string)($data["phone"] ?? ""));
$password     = (string)($data["password"] ?? "");

if ($company_name === "" || $email === "" || $partner_type === "" || $password === "") {
  json_out(["ok" => false, "error" => "MISSING_FIELDS"], 400);
}

// Never trust the client-side checks in signup.js -- re-enforce the same
// rules server-side so a direct API call can't bypass them.
if (strlen($company_name) > 150) {
  json_out(["ok" => false, "error" => "INVALID_COMPANY_NAME"], 400);
}
if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  json_out(["ok" => false, "error" => "INVALID_EMAIL"], 400);
}
if (strlen($partner_type) > 60) {
  json_out(["ok" => false, "error" => "INVALID_PARTNER_TYPE"], 400);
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

// Signup-abuse throttling, same pattern as login.php / api/signup.php.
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
  // 1) احجز الإيميل (يمنع يكون طالب/شريك بنفس الوقت)
  $stmt0 = $conn->prepare("INSERT INTO auth_emails (email, account_type) VALUES (?, 'partner')");
  if (!$stmt0) throw new Exception("PREPARE_AUTH_EMAILS_FAILED: " . $conn->error);
  $stmt0->bind_param("s", $email);

  if (!$stmt0->execute()) {
    if ($conn->errno === 1062) {
      $conn->rollback();
      json_out(["ok" => false, "error" => "EMAIL_EXISTS_ANY"], 409);
    }
    throw new Exception("AUTH_EMAILS_INSERT_FAILED: " . $conn->error);
  }

  // 2) أضف الشريك بجدول partners
  $stmt = $conn->prepare("
    INSERT INTO partners (company_name, email, partner_type, phone, password_hash)
    VALUES (?,?,?,?,?)
  ");
  if (!$stmt) throw new Exception("PREPARE_PARTNERS_FAILED: " . $conn->error);

  $stmt->bind_param("sssss", $company_name, $email, $partner_type, $phone, $hash);

  if (!$stmt->execute()) {
    if ($conn->errno === 1062) {
      $conn->rollback();
      json_out(["ok" => false, "error" => "EMAIL_EXISTS_ANY"], 409);
    }
    throw new Exception("PARTNERS_INSERT_FAILED: " . $conn->error);
  }

  // 3) الأهم: أضف كمان بجدول users عشان login.php يلاقيه
  $stmtU = $conn->prepare("
    INSERT INTO users (full_name, email, phone, password_hash, role)
    VALUES (?,?,?,?, 'partner')
  ");
  if (!$stmtU) throw new Exception("PREPARE_USERS_FAILED: " . $conn->error);

  $stmtU->bind_param("ssss", $company_name, $email, $phone, $hash);

  if (!$stmtU->execute()) {
    if ($conn->errno === 1062) {
      $conn->rollback();
      json_out(["ok" => false, "error" => "EMAIL_EXISTS_ANY"], 409);
    }
    throw new Exception("USERS_INSERT_FAILED: " . $conn->error);
  }

  $conn->commit();
  json_out(["ok" => true]);

} catch (Exception $e) {
  $conn->rollback();

  // Full detail (including raw $conn->error) stays server-side only -- it
  // used to be echoed back to the client as "details", which could leak
  // internal schema/query information. The client only ever sees the
  // generic code below now.
  error_log("[signup_partner.php] " . $e->getMessage());
  json_out(["ok" => false, "error" => "SIGNUP_FAILED"], 500);
}
