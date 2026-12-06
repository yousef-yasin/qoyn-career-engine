<?php
// utbn-backend/api/phase3/github_workspace_setup.php
//
// Phase 3.9 — the one action button behind "Set Up My GitHub Workspace" in
// my_capstone.php. Idempotent by construction: every step below is an
// existing-row check before any GitHub API call or INSERT, so calling this
// twice (a retry, a page refresh, a second team member) never duplicates a
// repo, branch, PR, collaborator invite, or chat message — see each
// qoyne_ensure_*()/upsert below. Never trusts project/team/task ids from the
// client: everything is re-derived from the student's own session via
// phase3_get_current_assignment(), the same discipline task_submit.php and
// task_pr_create.php already use.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/team_lib.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$assignment = phase3_get_current_assignment($conn, $student_id);
if (!$assignment) {
  json_out(["ok" => false, "error" => "NO_ASSIGNMENT"], 404);
}

$project_id = (int)$assignment["project_id"];
$task_id = (int)$assignment["task_id"];
$company_user_id = (int)$assignment["company_user_id"];

$team_id = phase3_get_team_id_for_student_task($conn, $project_id, $student_id, $task_id);
if ($team_id <= 0) {
  json_out(["ok" => false, "error" => "TEAM_NOT_FOUND_FOR_STUDENT"], 400);
}

$acctStmt = $conn->prepare("SELECT github_login FROM student_github_accounts WHERE user_id=? LIMIT 1");
$acctStmt->bind_param("i", $student_id);
$acctStmt->execute();
$acctRow = $acctStmt->get_result()->fetch_assoc();
if (!$acctRow) {
  json_out(["ok" => false, "error" => "GITHUB_NOT_CONNECTED"], 409);
}
$githubLogin = $acctRow["github_login"];

if (!qoyne_github_app_configured()) {
  json_out([
    "ok" => false,
    "error" => "GITHUB_APP_NOT_CONFIGURED",
    "message" => "No GitHub App is registered yet. See lib/github_app_client.php for required .env keys."
  ], 409);
}

// 1) Ensure the project's shared repo exists.
$repoResult = qoyne_ensure_project_repo($conn, $project_id, (string)($assignment["capstone_title"] ?? ""));
if (!($repoResult["ok"] ?? false)) {
  error_log("[github_workspace_setup.php] REPO_ENSURE_FAILED: " . json_encode($repoResult));
  json_out(["ok" => false, "error" => $repoResult["error"] ?? "REPO_CREATE_FAILED"], 502);
}

// 2) Ensure this student's task has a branch to push to. PR creation is
// deliberately NOT attempted here (found during live testing, Phase 3.9):
// GitHub refuses to open a PR between two identical branches, and this
// branch has zero commits vs the default branch the instant it's created --
// there is nothing yet for a PR to show a diff of. github_submit.php opens
// the PR lazily instead, at the point the student says they've actually
// pushed real work, when a diff can genuinely exist. qoyne_github_create_branch()
// already treats "branch already exists" as success (GitHub's own 422 for
// that case), so this call is safe to repeat on every setup call/retry/team
// member, same idempotency guarantee as every other step here.
$taskStmt = $conn->prepare("SELECT task_code FROM phase3_tasks WHERE id=? LIMIT 1");
$taskStmt->bind_param("i", $task_id);
$taskStmt->execute();
$taskRow = $taskStmt->get_result()->fetch_assoc();
if (!$taskRow) {
  json_out(["ok" => false, "error" => "TASK_NOT_FOUND"], 404);
}
$branchName = qoyne_task_branch_name((string)$taskRow["task_code"], $task_id);
$branchResult = qoyne_github_create_branch($repoResult["repo_full_name"], $repoResult["default_branch"], $branchName);
if (!($branchResult["ok"] ?? false)) {
  error_log("[github_workspace_setup.php] BRANCH_ENSURE_FAILED: " . json_encode($branchResult));
  json_out(["ok" => false, "error" => $branchResult["error"] ?? "BRANCH_CREATE_FAILED"], 502);
}

// 3) Ensure this student is a real collaborator on the shared repo (push
// access — without this, step 2's branch/PR exist but the student has
// nothing they can push to). GitHub's own 201/204 semantics make this safe
// to call again for every team member who sets up after the first.
$collabResult = qoyne_github_add_collaborator($repoResult["repo_full_name"], $githubLogin, "push");
if (!($collabResult["ok"] ?? false)) {
  error_log("[github_workspace_setup.php] COLLABORATOR_ADD_FAILED: " . json_encode($collabResult));
  json_out(["ok" => false, "error" => $collabResult["error"] ?? "COLLABORATOR_ADD_FAILED"], 502);
}

$existingCollabStmt = $conn->prepare("SELECT id, notified_at FROM phase3_repo_collaborators WHERE project_id=? AND student_id=? LIMIT 1");
$existingCollabStmt->bind_param("ii", $project_id, $student_id);
$existingCollabStmt->execute();
$existingCollab = $existingCollabStmt->get_result()->fetch_assoc();

if ($existingCollab) {
  $upd = $conn->prepare("UPDATE phase3_repo_collaborators SET github_login=?, status=? WHERE id=?");
  $upd->bind_param("ssi", $githubLogin, $collabResult["status"], $existingCollab["id"]);
  $upd->execute();
  $alreadyNotified = $existingCollab["notified_at"] !== null;
} else {
  $ins = $conn->prepare("INSERT INTO phase3_repo_collaborators (project_id, student_id, github_login, status) VALUES (?, ?, ?, ?)");
  $ins->bind_param("iiss", $project_id, $student_id, $githubLogin, $collabResult["status"]);
  $ins->execute();
  $alreadyNotified = false;
}

// 4) One-time chat notification (idempotency guarded by notified_at, never
// reset once set), sent as the project's own owning company into the same
// team chat thread the student already sees — see phase3_send_system_message()'s
// own doc comment in team_lib.php for why it bypasses the session-based
// chat/send.php here.
if (!$alreadyNotified) {
  $chat = phase3_ensure_team_chat($conn, $company_user_id, $project_id, $team_id);
  if (($chat["thread_id"] ?? 0) > 0) {
    $message = "Your GitHub workspace is ready.\n"
      . "Project: {$assignment["capstone_title"]}\n"
      . "Role: {$assignment["role_name"]}\n"
      . "Task: {$assignment["task_code"]}\n"
      . "Repository: {$repoResult["repo_html_url"]}\n"
      . "Your branch: {$branchName}\n"
      . "Push your work to that branch, then use \"Submit via GitHub\" in Phase 3 when ready.";
    phase3_send_system_message($conn, $company_user_id, (int)$chat["thread_id"], $message);
  }
  $stampStmt = $conn->prepare("UPDATE phase3_repo_collaborators SET notified_at=NOW() WHERE project_id=? AND student_id=?");
  $stampStmt->bind_param("ii", $project_id, $student_id);
  $stampStmt->execute();
}

json_out([
  "ok" => true,
  "repo" => [
    "full_name" => $repoResult["repo_full_name"],
    "html_url" => $repoResult["repo_html_url"],
    "default_branch" => $repoResult["default_branch"],
  ],
  "branch_name" => $branchName,
  "collaborator" => ["status" => $collabResult["status"]],
  "notified" => !$alreadyNotified,
]);
