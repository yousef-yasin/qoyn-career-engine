<?php
// utbn-backend/api/phase3/task_pr_create.php
//
// Phase 3.8 — GitHub PR-per-task creation (D3, second half, APPROVED).
// Given a task this partner's project owns, creates one branch (named for
// the task code, per §2.7/§9) off the project's repo default branch, opens
// a draft PR against it, and records both in phase3_task_prs -- roster
// attribution is the assigned student recorded against that row (and
// named in the PR body), not a live GitHub collaborator invite (a
// materially bigger feature the blueprint text doesn't call for).
//
// Requires api/company_opportunity_repo_scaffold.php to have already
// created the project's repo (Phase 3.4) -- this endpoint does not create
// repos itself. If the GitHub App isn't configured, returns the same
// clear "not configured" response as repo scaffolding.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

$company_id = require_partner_company_id();

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// (JSON is merged into $_POST below, but $_POST itself is also accepted
// directly) state-changing endpoint with no CSRF check. No live frontend
// caller currently exists for this endpoint, so this is a backend-only,
// zero-risk addition -- same existing X-CSRF-Token pattern used
// throughout this codebase (e.g. account_change_password.php).
require_once __DIR__ . "/../csrf.php";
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
$task_id = (int)($_POST["task_id"] ?? 0);
if ($project_id <= 0 || $task_id <= 0) {
  json_out(["ok" => false, "error" => "PROJECT_ID_AND_TASK_ID_REQUIRED"], 400);
}

$projStmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id=? AND company_id=? LIMIT 1");
$projStmt->bind_param("ii", $project_id, $company_id);
$projStmt->execute();
if (!$projStmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$repoStmt = $conn->prepare("SELECT repo_full_name, default_branch FROM phase3_project_repos WHERE project_id=? LIMIT 1");
$repoStmt->bind_param("i", $project_id);
$repoStmt->execute();
$repo = $repoStmt->get_result()->fetch_assoc();
if (!$repo) {
  json_out(["ok" => false, "error" => "REPO_NOT_SCAFFOLDED_YET", "message" => "Create the project repo first via company_opportunity_repo_scaffold.php."], 409);
}

$taskStmt = $conn->prepare("
  SELECT t.id, t.task_code, t.role_name, t.description, t.acceptance_json, a.student_id
  FROM phase3_tasks t
  LEFT JOIN phase3_task_assignments a ON a.task_id = t.id
  WHERE t.id=? AND t.project_id=?
  LIMIT 1
");
$taskStmt->bind_param("ii", $task_id, $project_id);
$taskStmt->execute();
$task = $taskStmt->get_result()->fetch_assoc();
if (!$task) {
  json_out(["ok" => false, "error" => "TASK_NOT_FOUND"], 404);
}

$student_id = (int)($task["student_id"] ?? 0);
if ($student_id <= 0) {
  json_out(["ok" => false, "error" => "TASK_NOT_ASSIGNED_YET", "message" => "This task has no assigned student yet."], 409);
}

// Phase 3.9: body factored into qoyne_ensure_task_pr() (lib/github_app_client.php)
// so this endpoint and the new student-facing github_workspace_setup.php share
// one idempotent implementation. Response shape below is unchanged.
$result = qoyne_ensure_task_pr($conn, $project_id, $task_id, $student_id, $task, $repo);

if (!($result["ok"] ?? false)) {
  if (($result["error"] ?? "") === "GITHUB_APP_NOT_CONFIGURED") {
    json_out([
      "ok" => false,
      "error" => "GITHUB_APP_NOT_CONFIGURED",
      "message" => "No GitHub App is registered yet. See lib/github_app_client.php for required .env keys."
    ], 409);
  }
  // Security hardening (QOYN Security Audit - Finding M6): this can carry
  // GitHub's own raw API error body up from the shared github_app_client
  // helpers - log server-side, return only the safe error code.
  error_log("[task_pr_create.php] PR_CREATE_FAILED: " . json_encode($result));
  json_out(["ok" => false, "error" => $result["error"] ?? "PR_CREATE_FAILED"], 502);
}

json_out([
  "ok" => true,
  "task_id" => $task_id,
  "student_id" => $student_id,
  "repo_full_name" => $result["repo_full_name"],
  "branch_name" => $result["branch_name"],
  "pr_number" => $result["pr_number"],
  "pr_html_url" => $result["pr_html_url"],
  "status" => $result["status"],
  "already_existed" => $result["already_existed"] ?? false,
  "created" => $result["created"] ?? false
]);
