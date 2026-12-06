<?php
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/team_lib.php"; // Stage 1: phase3_project_lock() (function definitions only)

require_partner();
$partner_id = (int)($_SESSION["user_id"] ?? 0);
// Phase 3.3 (D1, APPROVED): company_id gates project ownership below;
// $partner_id (raw users.id) is unchanged and still recorded as
// phase3_task_selection.selected_by_partner_id — untouched, out of scope.
$company_id = require_partner_company_id();


// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/../csrf.php";
csrf_verify_request();
$project_id    = (int)($_POST["project_id"] ?? 0);
$task_id       = (int)($_POST["task_id"] ?? 0);
$student_id    = (int)($_POST["student_id"] ?? 0);
$submission_id = (int)($_POST["submission_id"] ?? 0);

if ($project_id <= 0 || $task_id <= 0 || $student_id <= 0 || $submission_id <= 0) {
  json_out(["ok"=>false,"error"=>"MISSING_FIELDS"], 400);
}

$chk = $conn->prepare("
  SELECT id
  FROM partner_phase3_projects
  WHERE id=? AND company_id=?
  LIMIT 1
");
$chk->bind_param("ii", $project_id, $company_id);
$chk->execute();
if (!$chk->get_result()->fetch_assoc()) {
  json_out(["ok"=>false,"error"=>"NOT_YOUR_PROJECT"], 403);
}
$chk->close();

// Stage 1 (R1 fix): hold the per-project lock (same one Auto Assign / Task
// Architect / Convert to QOYN take) for the checks below and the writes that
// depend on them, so they cannot interleave with a project rebuild.
if (phase3_project_lock($conn, $project_id) === false) {
  [$busyCode, $busyBody] = phase3_project_busy_refusal("Selecting the student");
  json_out($busyBody, $busyCode);
}

// Security hardening (QOYN Security Audit - Finding H4): the check above
// only confirms project_id belongs to this company -- task_id,
// student_id, and submission_id were then used directly in the
// UPDATE/INSERT statements below with no re-verification that they
// belong to that same project, letting a company pass its OWN project_id
// while supplying another company's task_id/submission_id to corrupt
// their task assignment/selection state. Same child-ID-re-verified-
// against-parent pattern already used correctly in this directory's
// partner_review_save.php.
$taskChk = $conn->prepare("SELECT id FROM phase3_tasks WHERE id=? AND project_id=? LIMIT 1");
$taskChk->bind_param("ii", $task_id, $project_id);
$taskChk->execute();
if (!$taskChk->get_result()->fetch_assoc()) {
  json_out(["ok"=>false,"error"=>"TASK_NOT_IN_PROJECT"], 403);
}
$taskChk->close();

// submission_id must be the actual submission being selected: belonging
// to this task_id/project_id, AND for this exact student_id (folded into
// one query against phase3_task_submissions itself -- the authoritative
// record of who really submitted -- rather than requiring a separate
// phase3_task_assignments row, which real data shows is not reliably
// populated for every submission and would otherwise reject legitimate
// selections).
$subChk = $conn->prepare("SELECT id FROM phase3_task_submissions WHERE id=? AND task_id=? AND project_id=? AND student_id=? LIMIT 1");
$subChk->bind_param("iiii", $submission_id, $task_id, $project_id, $student_id);
$subChk->execute();
if (!$subChk->get_result()->fetch_assoc()) {
  json_out(["ok"=>false,"error"=>"SUBMISSION_NOT_IN_TASK"], 403);
}
$subChk->close();

$conn->begin_transaction();

try {
  $u1 = $conn->prepare("
    UPDATE phase3_task_submissions
    SET selection_status='NOT_SELECTED'
    WHERE task_id=?
  ");
  $u1->bind_param("i", $task_id);
  $u1->execute();

  $u2 = $conn->prepare("
    UPDATE phase3_task_assignments
    SET status='NOT_SELECTED'
    WHERE task_id=?
  ");
  $u2->bind_param("i", $task_id);
  $u2->execute();

  $u3 = $conn->prepare("
    UPDATE phase3_tasks
    SET status='NOT_SELECTED'
    WHERE id=?
  ");
  $u3->bind_param("i", $task_id);
  $u3->execute();

  $u4 = $conn->prepare("
    UPDATE phase3_task_submissions
    SET selection_status='SELECTED'
    WHERE id=?
  ");
  $u4->bind_param("i", $submission_id);
  $u4->execute();

  $u5 = $conn->prepare("
    UPDATE phase3_task_assignments
    SET status='SELECTED',
        selected_at=NOW()
    WHERE task_id=? AND student_id=?
  ");
  $u5->bind_param("ii", $task_id, $student_id);
  $u5->execute();

  $u6 = $conn->prepare("
    UPDATE phase3_tasks
    SET status='SELECTED',
        assigned_user_id=?
    WHERE id=?
  ");
  $u6->bind_param("ii", $student_id, $task_id);
  $u6->execute();

  $ins = $conn->prepare("
    INSERT INTO phase3_task_selection
    (project_id, task_id, student_id, submission_id, selected_by_partner_id)
    VALUES (?,?,?,?,?)
    ON DUPLICATE KEY UPDATE
      student_id=VALUES(student_id),
      submission_id=VALUES(submission_id),
      selected_by_partner_id=VALUES(selected_by_partner_id)
  ");
  $ins->bind_param("iiiii", $project_id, $task_id, $student_id, $submission_id, $partner_id);
  $ins->execute();

  $conn->commit();
  json_out(["ok"=>true, "selected_student_id"=>$student_id, "task_id"=>$task_id]);
} catch (Throwable $e) {
  $conn->rollback();
  // Security hardening (QOYN Security Audit - Finding M6): the raw
  // exception message (potentially including SQL error text -- column/
  // table names, query structure) was returned straight to the client.
  // Log the real detail server-side; return only a generic error code.
  error_log("[select_student.php] SELECT_FAILED: " . $e->getMessage());
  json_out(["ok"=>false, "error"=>"SELECT_FAILED"], 500);
}