<?php
// utbn-backend/api/account_update.php
//
// Settings > Profile Information: updates the logged-in student's own
// full_name and email (users table -- identity/login fields). Kept separate
// from portfolio_update_profile.php, which only ever writes student_profiles
// (portfolio content), never users.
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/../config/db.php';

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

// ---- full_name ----
$full_name = isset($input["full_name"]) ? trim((string)$input["full_name"]) : "";
if ($full_name === "") {
  fail(400, "FULL_NAME_REQUIRED", "full_name");
}
if (mb_strlen($full_name) > 100) {
  fail(400, "FULL_NAME_TOO_LONG", "full_name");
}

// ---- email ----
$email = isset($input["email"]) ? trim(strtolower((string)$input["email"])) : "";
if ($email === "") {
  fail(400, "EMAIL_REQUIRED", "email");
}
if (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  fail(400, "INVALID_EMAIL", "email");
}

$conn->begin_transaction();

try {
  // Lock this user's row for the duration of the transaction -- ties the
  // update to the session's own user_id only, never a client-supplied id.
  $cur = $conn->prepare("SELECT email FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
  if (!$cur) throw new Exception("PREPARE_FAILED");
  $cur->bind_param("i", $user_id);
  $cur->execute();
  $curRow = $cur->get_result()->fetch_assoc();
  if (!$curRow) throw new Exception("USER_NOT_FOUND");
  $currentEmail = (string)$curRow["email"];
  $emailChanged = ($email !== $currentEmail);

  if ($emailChanged) {
    $upd = $conn->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
    if (!$upd) throw new Exception("PREPARE_FAILED");
    $upd->bind_param("ssi", $full_name, $email, $user_id);
    if (!$upd->execute()) throw new Exception("UPDATE_FAILED");

    // auth_emails reserves one email across both student + partner accounts
    // (see api/signup.php) -- keep it in sync so the old address frees up
    // and the new one is reserved under the same uniqueness guarantee.
    $delA = $conn->prepare("DELETE FROM auth_emails WHERE email = ?");
    $delA->bind_param("s", $currentEmail);
    $delA->execute();

    $insA = $conn->prepare("INSERT INTO auth_emails (email, account_type) VALUES (?, 'student')");
    if (!$insA) throw new Exception("PREPARE_FAILED");
    $insA->bind_param("s", $email);
    if (!$insA->execute()) throw new Exception("AUTH_EMAILS_INSERT_FAILED");
  } else {
    $upd = $conn->prepare("UPDATE users SET full_name = ? WHERE id = ?");
    if (!$upd) throw new Exception("PREPARE_FAILED");
    $upd->bind_param("si", $full_name, $user_id);
    if (!$upd->execute()) throw new Exception("UPDATE_FAILED");
  }

  $conn->commit();
} catch (Exception $e) {
  // Same errno-before-rollback ordering as api/signup.php -- ROLLBACK itself
  // overwrites $conn->errno, so it must be read first.
  $duplicate = ($conn->errno === 1062);
  $dbError = $conn->error;
  $conn->rollback();

  if ($duplicate) {
    fail(409, "EMAIL_EXISTS", "email");
  }
  error_log("[account_update.php] " . $e->getMessage() . " / " . $dbError);
  fail(500, "UPDATE_FAILED");
}

// Keep the session in sync with the row that was just changed -- several
// student-facing pages (student-dashboard.php, job_simulator.php, qpe.php,
// upload.php, includes/header.php) read the name/email straight out of
// $_SESSION rather than re-querying, and would otherwise keep showing the
// stale value until the next login.
$_SESSION["name"] = $full_name;
$_SESSION["full_name"] = $full_name;
$_SESSION["email"] = $email;

echo json_encode([
  "ok" => true,
  "full_name" => $full_name,
  "email" => $email
], JSON_UNESCAPED_UNICODE);
exit;
