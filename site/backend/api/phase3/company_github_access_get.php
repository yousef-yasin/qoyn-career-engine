<?php
// utbn-backend/api/phase3/company_github_access_get.php
//
// Phase 3.10 — read-only status for the "GitHub Repository Access" section
// of company_reviews.php. project_id is required and re-validated against
// this company's own ownership on every call (never trusted alone) —
// identical discipline to every other company_id-scoped Phase 3 endpoint
// (company_opportunity_repo_scaffold.php, task_pr_create.php,
// partner_project_submissions.php). Never creates anything.

require_once __DIR__ . "/../_phase3_bootstrap.php";

$company_id = require_partner_company_id();

$project_id = (int)($_GET["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok" => false, "error" => "PROJECT_ID_REQUIRED"], 400);
}

$projStmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id=? AND company_id=? LIMIT 1");
$projStmt->bind_param("ii", $project_id, $company_id);
$projStmt->execute();
if (!$projStmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$githubAccount = null;
$acctStmt = $conn->prepare("SELECT github_login, connected_at FROM partner_github_accounts WHERE company_id=? LIMIT 1");
$acctStmt->bind_param("i", $company_id);
$acctStmt->execute();
$acctRow = $acctStmt->get_result()->fetch_assoc();
if ($acctRow) {
  $githubAccount = ["login" => $acctRow["github_login"], "connected_at" => $acctRow["connected_at"]];
}

$repo = null;
$repoStmt = $conn->prepare("SELECT repo_full_name, repo_html_url, default_branch FROM phase3_project_repos WHERE project_id=? LIMIT 1");
$repoStmt->bind_param("i", $project_id);
$repoStmt->execute();
$repoRow = $repoStmt->get_result()->fetch_assoc();
if ($repoRow) {
  $repo = [
    "full_name" => $repoRow["repo_full_name"],
    "html_url" => $repoRow["repo_html_url"],
    "default_branch" => $repoRow["default_branch"],
  ];
}

$access = null;
$accessStmt = $conn->prepare("SELECT github_login, permission, status, granted_at FROM phase3_company_repo_access WHERE project_id=? AND company_id=? LIMIT 1");
$accessStmt->bind_param("ii", $project_id, $company_id);
$accessStmt->execute();
$accessRow = $accessStmt->get_result()->fetch_assoc();
if ($accessRow) {
  $access = [
    "github_login" => $accessRow["github_login"],
    "permission" => $accessRow["permission"],
    "status" => $accessRow["status"],
    "granted_at" => $accessRow["granted_at"],
  ];
}

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "github_account" => $githubAccount,
  "repo" => $repo,
  "access" => $access,
]);
