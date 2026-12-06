<?php
// config/db.php
//
// Security hardening (QOYN Security Audit - Finding C4/M4): credentials
// now come exclusively from lib/db_credentials.php (which itself reads
// only utbn-backend/.env) -- no hardcoded root/blank fallback remains in
// this file. If .env is missing or has no DB_USER, the connection is
// refused rather than silently retrying as root with no password.
require_once __DIR__ . "/../lib/db_credentials.php";

$qoyneCreds = qoyne_load_db_credentials();

mysqli_report(MYSQLI_REPORT_OFF);

if ($qoyneCreds === null) {
  error_log("[config/db.php] DB credentials missing/unreadable from .env -- refusing to connect");
  http_response_code(500);
  header("Content-Type: application/json; charset=utf-8");
  echo json_encode(["error" => "DB_CONNECTION_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

$conn = new mysqli($qoyneCreds["host"], $qoyneCreds["user"], $qoyneCreds["pass"], $qoyneCreds["dbname"], $qoyneCreds["port"]);
if ($conn->connect_error) {
  // This file is require'd by 90+ live JSON API endpoints under api/*.php,
  // and is itself directly web-reachable (api/.htaccess keeps PHP execution
  // enabled across the whole utbn-backend tree, Finding C3), so the raw
  // mysqli connect_error string previously in die() here reached the client
  // directly. Log server-side instead, matching api/db.php's own connection
  // failure handling.
  error_log("[config/db.php] DB connection failed: " . $conn->connect_error);
  http_response_code(500);
  header("Content-Type: application/json; charset=utf-8");
  echo json_encode(["error" => "DB_CONNECTION_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}
$conn->set_charset("utf8mb4"); qoyne_align_php_timezone_to_db($conn);  // PHP clock = MySQL clock (lib/db_credentials.php)
