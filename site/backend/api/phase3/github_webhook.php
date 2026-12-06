<?php
// utbn-backend/api/phase3/github_webhook.php
//
// Phase 3.8 — GitHub App webhook receiver (D3, second half, APPROVED).
// "webhook updates phase3_task_submissions on PR events" (§2.7); "a PR
// merge is the trigger for decision moving toward acceptance, matching
// GitHub's own documented merge semantics" -- read here as a PR merge
// being a submission ARRIVING (identical in effect to today's manual
// repo_url path via phase3_record_task_submission()), never as an
// automatic PASS: §2.10 keeps partner_review_save.php as "the sole source
// of company acceptance," unchanged by this phase.
//
// No session auth -- GitHub calls this directly from the internet. The
// ONLY access control is the HMAC-SHA256 request signature GitHub signs
// every delivery with (X-Hub-Signature-256), verified against
// GITHUB_WEBHOOK_SECRET. Fails closed: no secret configured, or a
// missing/invalid signature, is rejected outright (401) rather than
// silently accepting an unsigned request -- there is no "fail open" here,
// unlike the AI-service gate, because this endpoint can fabricate a real
// student submission if spoofed.
//
// Always responds 200 for anything it doesn't act on (wrong event type,
// non-merge PR action, a PR it isn't tracking) per GitHub's own guidance --
// repeated non-2xx responses cause GitHub to disable a webhook.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/team_lib.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

$rawBody = file_get_contents("php://input");
$signature = $_SERVER["HTTP_X_HUB_SIGNATURE_256"] ?? null;

if (!qoyne_github_verify_webhook_signature($rawBody, $signature)) {
  json_out(["ok" => false, "error" => "INVALID_SIGNATURE"], 401);
}

$event = $_SERVER["HTTP_X_GITHUB_EVENT"] ?? "";
if ($event !== "pull_request") {
  json_out(["ok" => true, "ignored" => "UNHANDLED_EVENT_TYPE"]);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
  json_out(["ok" => true, "ignored" => "BAD_JSON"]);
}

$action = (string)($payload["action"] ?? "");
$pr = $payload["pull_request"] ?? null;
$repoFullName = (string)($payload["repository"]["full_name"] ?? "");

if ($action !== "closed" || !is_array($pr) || empty($pr["merged"]) || $repoFullName === "") {
  json_out(["ok" => true, "ignored" => "NOT_A_MERGE_EVENT"]);
}

$prNumber = (int)($pr["number"] ?? 0);
if ($prNumber <= 0) {
  json_out(["ok" => true, "ignored" => "MISSING_PR_NUMBER"]);
}

$trackedStmt = $conn->prepare("
  SELECT project_id, task_id, student_id, status
  FROM phase3_task_prs
  WHERE repo_full_name=? AND pr_number=?
  LIMIT 1
");
$trackedStmt->bind_param("si", $repoFullName, $prNumber);
$trackedStmt->execute();
$tracked = $trackedStmt->get_result()->fetch_assoc();

if (!$tracked) {
  // Not a PR QOYN opened/tracks (e.g. someone else's PR in the same repo) -- no-op.
  json_out(["ok" => true, "ignored" => "PR_NOT_TRACKED"]);
}

$project_id = (int)$tracked["project_id"];
$task_id = (int)$tracked["task_id"];
$student_id = (int)$tracked["student_id"];

// Stage 1 (R1/R2 fix): take the per-project lock BEFORE any write (PR status, team lookup, submission), so
// a merge that arrives while Auto Assign / Task Architect / Convert is
// rebuilding this project waits for it instead of seeing a half-rebuilt
// project (previously: TEAM_NOT_FOUND -> event silently dropped). Short wait
// (GitHub times deliveries out at 10 s); if still busy, answer 503 so the
// delivery is marked failed and can be redelivered -- nothing was written.
if (phase3_project_lock($conn, $project_id, 8) === false) {
  json_out(["ok" => false, "error" => "PROJECT_BUSY"], 503);
}

if ($tracked["status"] !== "MERGED") {
  $up = $conn->prepare("UPDATE phase3_task_prs SET status='MERGED', merged_at=NOW() WHERE repo_full_name=? AND pr_number=?");
  $up->bind_param("si", $repoFullName, $prNumber);
  $up->execute();
}

$taskStmt = $conn->prepare("SELECT task_code, role_name FROM phase3_tasks WHERE id=? LIMIT 1");
$taskStmt->bind_param("i", $task_id);
$taskStmt->execute();
$task = $taskStmt->get_result()->fetch_assoc();

$team_id = phase3_get_team_id_for_student_task($conn, $project_id, $student_id, $task_id);
if ($team_id <= 0) {
  // Student/task no longer has an active team roster row (e.g. team since
  // completed/reassigned) -- nothing safe to attribute the submission to.
  json_out(["ok" => true, "ignored" => "TEAM_NOT_FOUND_FOR_STUDENT"]);
}

$prHtmlUrl = (string)($pr["html_url"] ?? "https://github.com/{$repoFullName}/pull/{$prNumber}");

$rec = phase3_record_task_submission(
  $conn,
  $project_id,
  $team_id,
  $task_id,
  $student_id,
  (string)($task["task_code"] ?? ""),
  (string)($task["role_name"] ?? ""),
  $prHtmlUrl,
  "",
  "Submitted automatically via merged GitHub PR #{$prNumber}.",
  "GITHUB_PR_MERGE",
  // Stage 1 (R2 fix): same ownership rule as task_submit / github_submit and
  // as task_pr_create (a PR is opened for the task's ASSIGNED student). If a
  // re-run of Auto Assign moved this task to another student, the merge is
  // not attributable: answered 200 below (redelivery would not change that).
  true
);
if (($rec["error"] ?? "") === "SUBMISSION_STATE_CHANGED") {
  error_log("[github_webhook] PR #{$prNumber} merged but task {$task_id} is no longer assigned to its PR author; not recorded");
}

// TASK_ALREADY_SUBMITTED is expected on webhook redelivery (GitHub retries
// deliveries) or if the student had already submitted manually -- either
// way, a 200 no-op, never an error GitHub would retry forever.
json_out(["ok" => true, "recorded" => (bool)($rec["ok"] ?? false), "detail" => $rec["error"] ?? "RECORDED"]);
