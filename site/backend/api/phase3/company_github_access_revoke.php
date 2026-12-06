<?php
// utbn-backend/api/phase3/company_github_access_revoke.php
//
// Phase 3.10 — "Revoke Access" button, per project. Ownership re-checked
// before anything else. Only removes THIS company's own collaborator grant
// on THIS project's repo — never touches a student's own push access, and
// (via the project_id+company_id ownership check) can never touch another
// company's grant.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

$company_id = require_partner_company_id();

require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok" => false, "error" => "PROJECT_ID_REQUIRED"], 400);
}

$projStmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id=? AND company_id=? LIMIT 1");
$projStmt->bind_param("ii", $project_id, $company_id);
$projStmt->execute();
if (!$projStmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$result = qoyne_revoke_company_repo_access($conn, $project_id, $company_id);
if (!($result["ok"] ?? false)) {
  error_log("[company_github_access_revoke.php] REVOKE_FAILED: " . json_encode($result));
  json_out(["ok" => false, "error" => $result["error"] ?? "REVOKE_FAILED"], 502);
}

json_out(["ok" => true]);
