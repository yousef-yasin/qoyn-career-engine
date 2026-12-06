<?php
// utbn-backend/api/phase3/company_github_access_grant.php
//
// Phase 3.10 — "Grant Read-Only Access" button. Idempotent (delegates to
// qoyne_ensure_company_repo_access(), same check-existing-row-first shape
// as every other qoyne_ensure_*() helper). Ownership re-checked before
// anything else. Permission is never read from the request — only ever
// hardcoded "pull" inside qoyne_ensure_company_repo_access() itself.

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

$acctStmt = $conn->prepare("SELECT github_login FROM partner_github_accounts WHERE company_id=? LIMIT 1");
$acctStmt->bind_param("i", $company_id);
$acctStmt->execute();
$acctRow = $acctStmt->get_result()->fetch_assoc();
if (!$acctRow) {
  json_out(["ok" => false, "error" => "GITHUB_NOT_CONNECTED"], 409);
}

if (!qoyne_github_app_configured()) {
  json_out(["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"], 409);
}

$result = qoyne_ensure_company_repo_access($conn, $project_id, $company_id, $acctRow["github_login"]);
if (!($result["ok"] ?? false)) {
  error_log("[company_github_access_grant.php] GRANT_FAILED: " . json_encode($result));
  json_out(["ok" => false, "error" => $result["error"] ?? "GRANT_FAILED"], 502);
}

json_out([
  "ok" => true,
  "repo_full_name" => $result["repo_full_name"] ?? null,
  "repo_html_url" => $result["repo_html_url"] ?? null,
  "already_existed" => $result["already_existed"] ?? false,
]);
