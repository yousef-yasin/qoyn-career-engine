<?php
// utbn-backend/api/courses_all.php
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . "/../config/db.php";
header("Content-Type: application/json; charset=utf-8");

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

$sql = "
  SELECT
    id,
    COALESCE(name, course_name) AS name,
    COALESCE(code, course_code) AS code
  FROM courses
  ORDER BY COALESCE(name, course_name) ASC
";

$res = $conn->query($sql);
if (!$res) {
  error_log("[courses_all.php] DB_ERROR: " . $conn->error);
  http_response_code(500);
  echo json_encode(["error" => "DB_ERROR"], JSON_UNESCAPED_UNICODE);
  exit;
}

$rows = [];
while ($row = $res->fetch_assoc()) $rows[] = $row;

echo json_encode(["items" => $rows], JSON_UNESCAPED_UNICODE);
