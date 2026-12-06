<?php
// utbn-backend/api/phase3/github_workspace_get.php
//
// Phase 3.9 — read-only status for the "GitHub Workspace" section of
// my_capstone.php. Resolves the student's current Phase 3 assignment the
// same way my_capstone.php's own _loadTasksImpl() already does (most
// recent assignment_id), then reports whatever real state already exists
// for it — never creates anything, safe to poll/refresh freely.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

require_once __DIR__ . "/team_lib.php";
// Same "current assignment" resolution as my_capstone.php's frontend
// (highest assignment_id among this student's rows) -- re-derived here
// server-side, never trusted from the client.
$assignment = phase3_get_current_assignment($conn, $student_id);

$githubAccount = null;
$acctStmt = $conn->prepare("SELECT github_login, connected_at FROM student_github_accounts WHERE user_id=? LIMIT 1");
$acctStmt->bind_param("i", $student_id);
$acctStmt->execute();
$acctRow = $acctStmt->get_result()->fetch_assoc();
if ($acctRow) {
  $githubAccount = ["login" => $acctRow["github_login"], "connected_at" => $acctRow["connected_at"]];
}

if (!$assignment) {
  json_out([
    "ok" => true,
    "has_assignment" => false,
    "github_account" => $githubAccount,
  ]);
}

$project_id = (int)$assignment["project_id"];
$task_id = (int)$assignment["task_id"];

$team_id = phase3_get_team_id_for_student_task($conn, $project_id, $student_id, $task_id);

$teamName = null;
if ($team_id > 0) {
  $teamStmt = $conn->prepare("SELECT team_name FROM phase3_teams WHERE id=? LIMIT 1");
  $teamStmt->bind_param("i", $team_id);
  $teamStmt->execute();
  $teamRow = $teamStmt->get_result()->fetch_assoc();
  $teamName = $teamRow["team_name"] ?? null;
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

// PR creation is deferred until the student actually has commits to submit
// (see github_workspace_setup.php/github_submit.php's own comments), so a
// phase3_task_prs row may genuinely not exist yet even once the repo/branch
// are ready -- branch_name is deterministic (qoyne_task_branch_name()), so
// it's always shown once a repo exists, independent of whether a PR row does.
$pr = null;
$prStmt = $conn->prepare("SELECT branch_name, pr_number, pr_html_url, status FROM phase3_task_prs WHERE task_id=? AND student_id=? LIMIT 1");
$prStmt->bind_param("ii", $task_id, $student_id);
$prStmt->execute();
$prRow = $prStmt->get_result()->fetch_assoc();
if ($prRow) {
  $pr = [
    "branch_name" => $prRow["branch_name"],
    "pr_number" => (int)$prRow["pr_number"],
    "pr_html_url" => $prRow["pr_html_url"],
    "status" => $prRow["status"],
  ];
}
$branchName = $pr["branch_name"] ?? qoyne_task_branch_name((string)$assignment["task_code"], $task_id);

$collaborator = null;
$collabStmt = $conn->prepare("SELECT status, invited_at FROM phase3_repo_collaborators WHERE project_id=? AND student_id=? LIMIT 1");
$collabStmt->bind_param("ii", $project_id, $student_id);
$collabStmt->execute();
$collabRow = $collabStmt->get_result()->fetch_assoc();
if ($collabRow) {
  $collaborator = ["status" => $collabRow["status"], "invited_at" => $collabRow["invited_at"]];
}

json_out([
  "ok" => true,
  "has_assignment" => true,
  "github_account" => $githubAccount,
  "project" => [
    "project_id" => $project_id,
    "capstone_title" => $assignment["capstone_title"],
  ],
  "team" => ["team_id" => $team_id, "team_name" => $teamName],
  "task" => [
    "task_id" => $task_id,
    "task_code" => $assignment["task_code"],
    "role_name" => $assignment["role_name"],
  ],
  "repo" => $repo,
  "branch_name" => $repo ? $branchName : null,
  "pr" => $pr,
  "collaborator" => $collaborator,
]);
