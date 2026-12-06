<?php
// utbn-backend/api/phase3/github_submit.php
//
// Phase 3.9 — "Submit via GitHub" button. GitHub's own webhook
// (api/phase3/github_webhook.php) already records a submission automatically
// the moment a tracked PR is merged, by calling phase3_record_task_submission()
// — but that webhook can't reach a local dev server with no public URL. This
// endpoint is the manual equivalent: the student confirms they've pushed
// their work / opened their PR, and this calls the EXACT SAME, unmodified
// phase3_record_task_submission() the webhook and task_submit.php both use,
// with repo_url set to their own tracked PR's real html_url — never a
// client-supplied URL. AI grading, company review, scoring: completely
// unchanged, since this is the identical recording path they already run on.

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

$task_id = (int)($_POST["task_id"] ?? 0);
if ($task_id <= 0) {
  json_out(["ok" => false, "error" => "TASK_ID_REQUIRED"], 400);
}

// Same ownership re-check as task_submit.php: task must actually be
// assigned to THIS student — never trust task_id alone.
$as = $conn->prepare("
  SELECT a.project_id, t.task_code, t.role_name, t.description, t.acceptance_json
  FROM phase3_task_assignments a
  JOIN phase3_tasks t ON t.id = a.task_id
  WHERE a.task_id=? AND a.student_id=?
  LIMIT 1
");
$as->bind_param("ii", $task_id, $student_id);
$as->execute();
$assigned = $as->get_result()->fetch_assoc();
if (!$assigned) {
  json_out(["ok" => false, "error" => "TASK_NOT_ASSIGNED"], 403);
}
$project_id = (int)$assigned["project_id"];

$team_id = phase3_get_team_id_for_student_task($conn, $project_id, $student_id, $task_id);
if ($team_id <= 0) {
  json_out(["ok" => false, "error" => "TEAM_NOT_FOUND_FOR_STUDENT"], 400);
}

// PR is opened lazily HERE rather than requiring one to already exist
// (found live testing, Phase 3.9): the student's branch was created empty
// by github_workspace_setup.php, and GitHub refuses to open a PR with no
// commit difference — so a PR can only be opened once the student has
// actually pushed, i.e. right about now. qoyne_ensure_task_pr() is the same
// idempotent helper company_opportunity_repo_scaffold.php's sibling
// task_pr_create.php uses; if a PR already exists (e.g. a company opened it
// first) it's returned as-is, never duplicated.
$repoStmt = $conn->prepare("SELECT repo_full_name, default_branch FROM phase3_project_repos WHERE project_id=? LIMIT 1");
$repoStmt->bind_param("i", $project_id);
$repoStmt->execute();
$repoRow = $repoStmt->get_result()->fetch_assoc();
if (!$repoRow) {
  json_out(["ok" => false, "error" => "NO_GITHUB_REPO_YET", "message" => "Set up your GitHub workspace first."], 409);
}

$prResult = qoyne_ensure_task_pr($conn, $project_id, $task_id, $student_id, $assigned, $repoRow);
if (!($prResult["ok"] ?? false)) {
  $err = $prResult["error"] ?? "PR_CREATE_FAILED";
  if ($err === "NO_COMMITS_PUSHED_YET") {
    json_out(["ok" => false, "error" => "NO_COMMITS_PUSHED_YET", "message" => "No commits found on your branch yet — push your work first, then try again."], 409);
  }
  error_log("[github_submit.php] PR_ENSURE_FAILED: " . json_encode($prResult));
  json_out(["ok" => false, "error" => $err], 502);
}

$rec = phase3_record_task_submission(
  $conn,
  $project_id,
  $team_id,
  $task_id,
  $student_id,
  (string)($assigned["task_code"] ?? ""),
  (string)($assigned["role_name"] ?? ""),
  (string)$prResult["pr_html_url"],
  "",
  "Submitted via GitHub pull request.",
  "GITHUB_PR_MANUAL",
  true // Stage 1: re-check this student's assignment under the project lock
);

if (!($rec["ok"] ?? false)) {
  $err = $rec["error"] ?? "SUBMISSION_RECORD_FAILED";
  $code = in_array($err, ["TASK_ALREADY_SUBMITTED", "PROJECT_BUSY", "SUBMISSION_STATE_CHANGED"], true) ? 409 : 500;
  json_out(["ok" => false, "error" => $err], $code);
}

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "team_id" => $team_id,
  "task_id" => $task_id,
  "decision" => "PENDING",
  "review_mode" => "COMPANY",
  "message" => "SUBMITTED_WAITING_COMPANY_REVIEW"
]);
