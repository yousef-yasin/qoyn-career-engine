<?php
// utbn-backend/api/company_opportunity_repo_scaffold.php
//
// Phase 3.4 — GitHub repo-per-project scaffolding ONLY (D3, APPROVED
// scope: "App/OAuth registration, repo-per-project creation" — explicitly
// NOT PR/webhook/roster-attribution, which stays a separate, later phase).
// Given a project this partner owns, creates one private GitHub repo
// (with its default branch, via auto_init) and records it in
// phase3_project_repos. If the GitHub App isn't configured yet (no App
// registered on github.com, no .env credentials), returns a clear,
// expected "not configured" response rather than a confusing API error —
// registration itself is an external, one-time action on github.com this
// endpoint cannot perform.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/github_app_client.php";

$company_id = require_partner_company_id();

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. No live frontend caller
// currently exists for this endpoint, so this is a backend-only,
// zero-risk addition -- same existing X-CSRF-Token pattern used
// throughout this codebase (e.g. account_change_password.php).
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$raw = file_get_contents("php://input");
if ($raw) {
  $j = json_decode($raw, true);
  if (is_array($j)) {
    foreach ($j as $k => $v) {
      if (!isset($_POST[$k])) $_POST[$k] = $v;
    }
  }
}

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok" => false, "error" => "PROJECT_ID_REQUIRED"], 400);
}

$projStmt = $conn->prepare("SELECT id, capstone_title FROM partner_phase3_projects WHERE id=? AND company_id=? LIMIT 1");
$projStmt->bind_param("ii", $project_id, $company_id);
$projStmt->execute();
$proj = $projStmt->get_result()->fetch_assoc();
if (!$proj) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

// Phase 3.9: body factored into qoyne_ensure_project_repo() (lib/github_app_client.php)
// so this endpoint and the new student-facing github_workspace_setup.php share
// one idempotent implementation. Response shape below is unchanged.
$result = qoyne_ensure_project_repo($conn, $project_id, (string)($proj["capstone_title"] ?? ""));

if (!($result["ok"] ?? false)) {
  if (($result["error"] ?? "") === "GITHUB_APP_NOT_CONFIGURED") {
    json_out([
      "ok" => false,
      "error" => "GITHUB_APP_NOT_CONFIGURED",
      "message" => "No GitHub App is registered yet. Create one at github.com/settings/apps, install it on the target org, then set GITHUB_APP_ID, GITHUB_APP_PRIVATE_KEY_PATH, GITHUB_APP_INSTALLATION_ID, and GITHUB_APP_ORG in .env."
    ], 409);
  }
  // Security hardening (QOYN Security Audit - Finding M6): $result can
  // carry GitHub's own raw API error body (or a curl/OpenSSL diagnostic)
  // up from qoyne_github_installation_token()/qoyne_github_app_jwt() -
  // log it server-side, return only the safe error code to the client.
  error_log("[company_opportunity_repo_scaffold.php] REPO_CREATE_FAILED: " . json_encode($result));
  json_out(["ok" => false, "error" => $result["error"] ?? "REPO_CREATE_FAILED"], 502);
}

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "repo_full_name" => $result["repo_full_name"],
  "repo_html_url" => $result["repo_html_url"],
  "default_branch" => $result["default_branch"],
  "already_existed" => $result["already_existed"] ?? false,
  "created" => $result["created"] ?? false
]);
