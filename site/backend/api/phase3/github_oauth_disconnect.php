<?php
// utbn-backend/api/phase3/github_oauth_disconnect.php
//
// Phase 3.9 — lets a student remove their own verified GitHub connection.
// Deletes only the caller's own student_github_accounts row (PRIMARY KEY is
// user_id, taken from the session, never from the request body) — does not
// touch any repo, collaborator invite, or PR already created.

require_once __DIR__ . "/../_phase3_bootstrap.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$del = $conn->prepare("DELETE FROM student_github_accounts WHERE user_id=?");
$del->bind_param("i", $student_id);
$del->execute();
$del->close();

json_out(["ok" => true]);
