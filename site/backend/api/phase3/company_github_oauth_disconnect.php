<?php
// utbn-backend/api/phase3/company_github_oauth_disconnect.php
//
// Phase 3.10 — full disconnect. Revokes every ACTIVE grant this company has
// (across all its projects — each one scoped to this company_id only, same
// as company_github_access_revoke.php), then removes the verified identity
// itself. Deliberately loops the single-project revoke rather than a bulk
// GitHub-side operation, so a partial failure (one repo's API call errors)
// still revokes everything it can and reports which project failed, rather
// than an all-or-nothing operation.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

$company_id = require_partner_company_id();

require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$projStmt = $conn->prepare("SELECT project_id FROM phase3_company_repo_access WHERE company_id=? AND status='ACTIVE'");
$projStmt->bind_param("i", $company_id);
$projStmt->execute();
$projectIds = array_map(fn($r) => (int)$r["project_id"], $projStmt->get_result()->fetch_all(MYSQLI_ASSOC));

$failed = [];
foreach ($projectIds as $pid) {
  $result = qoyne_revoke_company_repo_access($conn, $pid, $company_id);
  if (!($result["ok"] ?? false)) {
    error_log("[company_github_oauth_disconnect.php] REVOKE_FAILED for project_id={$pid}: " . json_encode($result));
    $failed[] = $pid;
  }
}

$del = $conn->prepare("DELETE FROM partner_github_accounts WHERE company_id=?");
$del->bind_param("i", $company_id);
$del->execute();

json_out(["ok" => true, "revoked_projects" => count($projectIds) - count($failed), "failed_projects" => $failed]);
