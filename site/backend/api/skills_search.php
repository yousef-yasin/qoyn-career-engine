<?php
// utbn-backend/api/skills_search.php
//
// Phase 1 — searchable normalized skill vocabulary (spec §13:
// GET /api/skills/search?q=...). Thin wrapper around the real 14059-row
// `skills` catalog already used by user_skills/role_skills elsewhere in
// this codebase — no new catalog, no invented entries.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_profile_intake.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

$q = trim((string)($_GET["q"] ?? ""));
$results = qoyne_search_skills($conn, $q, 20);

echo json_encode(["ok" => true, "skills" => $results], JSON_UNESCAPED_UNICODE);
exit;
