<?php
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_ai_pipeline.php'; // Integration Phase 3: change detection + refresh queue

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

require_once __DIR__ . '/csrf.php';
csrf_verify_request();

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_BODY"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

function fail($code, $error, $field = null) {
  http_response_code($code);
  $out = ["ok" => false, "error" => $error];
  if ($field !== null) $out["field"] = $field;
  echo json_encode($out, JSON_UNESCAPED_UNICODE);
  exit;
}

// ---- bio ----
$bio = isset($input["bio"]) ? trim((string)$input["bio"]) : "";
if (mb_strlen($bio) > 1000) {
  fail(400, "BIO_TOO_LONG", "bio");
}
$bioValue = $bio === "" ? null : $bio;

// ---- country ----
$country = isset($input["country"]) ? trim((string)$input["country"]) : "";
if (mb_strlen($country) > 100) {
  fail(400, "COUNTRY_TOO_LONG", "country");
}
$countryValue = $country === "" ? null : $country;

// ---- graduation_year ----
$gradYearRaw = $input["graduation_year"] ?? null;
$gradYearValue = null;
if ($gradYearRaw !== null && $gradYearRaw !== "") {
  if (!is_numeric($gradYearRaw) || (int)$gradYearRaw != $gradYearRaw) {
    fail(400, "INVALID_GRADUATION_YEAR", "graduation_year");
  }
  $gradYearValue = (int)$gradYearRaw;
  if ($gradYearValue < 1950 || $gradYearValue > 2100) {
    fail(400, "GRADUATION_YEAR_OUT_OF_RANGE", "graduation_year");
  }
}

// ---- github_username ----
$github = isset($input["github_username"]) ? trim((string)$input["github_username"]) : "";
if ($github !== "" && !preg_match('/^[a-zA-Z\d](?:[a-zA-Z\d]|-(?=[a-zA-Z\d])){0,38}$/', $github)) {
  fail(400, "INVALID_GITHUB_USERNAME", "github_username");
}
$githubValue = $github === "" ? null : $github;

// ---- linkedin_url ----
$linkedin = isset($input["linkedin_url"]) ? trim((string)$input["linkedin_url"]) : "";
if ($linkedin !== "") {
  if (mb_strlen($linkedin) > 255
    || !preg_match('/^https?:\/\//i', $linkedin)
    || filter_var($linkedin, FILTER_VALIDATE_URL) === false) {
    fail(400, "INVALID_LINKEDIN_URL", "linkedin_url");
  }
}
$linkedinValue = $linkedin === "" ? null : $linkedin;

// ---- is_portfolio_public ----
$isPublic = !empty($input["is_portfolio_public"]) ? 1 : 0;

// Integration Phase 3: "before" snapshot, read before the upsert below, used
// for change detection once the save succeeds — same before/after diff
// shape as company_profile_update.php's Sprint 5.5 hook.
$beforeStmt = $conn->prepare("SELECT bio, country, graduation_year, linkedin_url, github_username FROM student_profiles WHERE user_id = ? LIMIT 1");
$beforeValues = ["bio" => null, "country" => null, "graduation_year" => null, "linkedin_url" => null, "github_username" => null];
if ($beforeStmt) {
  $beforeStmt->bind_param("i", $user_id);
  $beforeStmt->execute();
  $beforeRow = $beforeStmt->get_result()->fetch_assoc();
  if ($beforeRow) $beforeValues = $beforeRow;
}

// ---- Upsert student_profiles ----
$stmt1 = $conn->prepare("
  INSERT INTO student_profiles (user_id, bio, country, graduation_year, linkedin_url, github_username)
  VALUES (?, ?, ?, ?, ?, ?)
  ON DUPLICATE KEY UPDATE
    bio = VALUES(bio),
    country = VALUES(country),
    graduation_year = VALUES(graduation_year),
    linkedin_url = VALUES(linkedin_url),
    github_username = VALUES(github_username)
");

if (!$stmt1) {
  fail(500, "PREPARE_FAILED_PROFILE");
}

$stmt1->bind_param(
  "ississ",
  $user_id,
  $bioValue,
  $countryValue,
  $gradYearValue,
  $linkedinValue,
  $githubValue
);

if (!$stmt1->execute()) {
  fail(500, "UPDATE_FAILED_PROFILE");
}

// ---- Upsert user_settings ----
$stmt2 = $conn->prepare("
  INSERT INTO user_settings (user_id, is_portfolio_public)
  VALUES (?, ?)
  ON DUPLICATE KEY UPDATE is_portfolio_public = VALUES(is_portfolio_public)
");

if (!$stmt2) {
  fail(500, "PREPARE_FAILED_SETTINGS");
}

$stmt2->bind_param("ii", $user_id, $isPublic);

if (!$stmt2->execute()) {
  fail(500, "UPDATE_FAILED_SETTINGS");
}

// ---------------------------------------------------------------------------
// Integration Phase 3 — automatic AI refresh. Covers the "Portfolio updated"
// and "GitHub updated" trigger events. Only queued when a field the Student
// AI Analysis prompt actually reads changed (QOYNE_MEANINGFUL_STUDENT_PROFILE_FIELDS
// in lib/student_ai_pipeline.php) — saving with no real change, or toggling
// only is_portfolio_public (not read by the AI prompt), never queues
// anything. Enqueueing is idempotent; the worker nudge is fire-and-forget.
// ---------------------------------------------------------------------------
$afterValues = [
  "bio"              => $bioValue,
  "country"          => $countryValue,
  "graduation_year"  => $gradYearValue,
  "linkedin_url"     => $linkedinValue,
  "github_username"  => $githubValue
];
if (qoyne_student_profile_changed_meaningfully($beforeValues, $afterValues)) {
  qoyne_enqueue_student_refresh($conn, $user_id, "portfolio_updated");
  qoyne_trigger_student_async_worker();
}

echo json_encode([
  "ok" => true,
  "profile" => [
    "bio"                 => $bioValue,
    "country"             => $countryValue,
    "graduation_year"     => $gradYearValue,
    "linkedin_url"        => $linkedinValue,
    "github_username"     => $githubValue,
    "is_portfolio_public" => (bool)$isPublic
  ]
], JSON_UNESCAPED_UNICODE);
exit;
