<?php
// utbn-backend/api/phase3/reset_students.php
//
// Company-side "Reset Student Phase 3" action. Wipes every student/team
// assignment+progress+result row tied to ONE partner_phase3_projects row
// (including students who never started or never submitted), so the
// company can re-run Auto Assign (or publish a fresh project) from a
// clean slate. Mirrors the exact per-project cleanup match.php already
// performs on every re-match (chat_threads/messages, phase3_task_assignments,
// phase3_team_members, phase3_teams — see match.php section "4) حذف
// البيانات القديمة لهذا المشروع"), extended to also cover submissions,
// reviews, GitHub PR/collaborator tracking and Level 2 challenges, which
// match.php itself does not touch because a re-match never needs to.
//
// Explicitly NOT touched (project/opportunity definition + account-level
// data, per the same boundary lib/company_deletion.php already draws):
//   - partner_phase3_projects row itself (kept; only its cached
//     match_json/final_report_json/status are reset)
//   - phase3_project_requirements / phase3_project_skills / phase3_milestones
//     (the blueprint's own structure)
//   - phase3_project_repos / phase3_company_repo_access (company-level
//     GitHub wiring, not per-student)
//   - company_opportunities, student_opportunity_selections,
//     student_opportunity_matches (a student's opportunity interest is not
//     scoped to one project attempt)
//   - student_github_accounts (the student's own account-level OAuth link)
//   - approved_at / approved_by (the durable M0 approval gate — left set so
//     Auto Assign can run again immediately without re-approval)

require_once __DIR__ . "/../_phase3_bootstrap.php";

require_partner();
$company_id_auth = require_partner_company_id();

// Support JSON body (same pattern as match.php).
$raw = file_get_contents("php://input");
if ($raw) {
  $j = json_decode($raw, true);
  if (is_array($j)) {
    foreach ($j as $k => $v) {
      if (!isset($_POST[$k])) $_POST[$k] = $v;
    }
  }
}

require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok" => false, "error" => "PROJECT_ID_REQUIRED"], 400);
}

// Ownership re-derived from session, never trusted from the client.
$p = $conn->prepare("
  SELECT id, capstone_title, approved_at
  FROM partner_phase3_projects
  WHERE id = ? AND company_id = ?
  LIMIT 1
");
if (!$p) json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
$p->bind_param("ii", $project_id, $company_id_auth);
$p->execute();
$project = $p->get_result()->fetch_assoc();
$p->close();

if (!$project) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$conn->begin_transaction();
try {
  $counts = [];

  // Small helper: prepare, bind one int (project_id), execute, record
  // affected_rows, throw on failure. Every statement below uses the exact
  // same single-param shape, so one helper keeps this readable.
  $runByProject = function (string $sql, string $label) use ($conn, $project_id, &$counts) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception("PREPARE_FAILED_{$label}: " . $conn->error);
    $stmt->bind_param("i", $project_id);
    if (!$stmt->execute()) throw new Exception("DELETE_FAILED_{$label}: " . $stmt->error);
    $counts[$label] = $stmt->affected_rows;
    $stmt->close();
  };

  // ---------------------------------------------------------------------
  // 1) Team chat for this project — identical join match.php already uses.
  // ---------------------------------------------------------------------
  $runByProject("
    DELETE cm FROM chat_messages cm
    INNER JOIN chat_threads ct ON ct.id = cm.thread_id
    WHERE ct.phase_source='phase3' AND ct.phase3_project_id=?
  ", "chat_messages");
  $runByProject("
    DELETE FROM chat_threads WHERE phase_source='phase3' AND phase3_project_id=?
  ", "chat_threads");

  // ---------------------------------------------------------------------
  // 2) Level 2 challenge evaluations — no project_id column of its own,
  //    scoped via its parent submissions row.
  // ---------------------------------------------------------------------
  $runByProject("
    DELETE e FROM phase3_level2_evaluations e
    INNER JOIN phase3_level2_submissions s ON s.id = e.submission_id
    WHERE s.project_id=?
  ", "phase3_level2_evaluations");
  $runByProject("DELETE FROM phase3_level2_submissions WHERE project_id=?", "phase3_level2_submissions");
  $runByProject("DELETE FROM phase3_level2_challenges WHERE project_id=?", "phase3_level2_challenges");

  // ---------------------------------------------------------------------
  // 3) Submissions, selections, reviews, GitHub PR/collaborator tracking,
  //    builds — every piece of per-student result/progress state.
  // ---------------------------------------------------------------------
  foreach ([
    "phase3_task_submissions"  => "phase3_task_submissions",
    "phase3_submissions"       => "phase3_submissions",
    "phase3_task_selection"    => "phase3_task_selection",
    "phase3_partner_reviews"   => "phase3_partner_reviews",
    "phase3_team_reviews"      => "phase3_team_reviews",
    "phase3_task_prs"          => "phase3_task_prs",
    "phase3_repo_collaborators"=> "phase3_repo_collaborators",
    "phase3_builds"            => "phase3_builds",
  ] as $table => $label) {
    $runByProject("DELETE FROM {$table} WHERE project_id=?", $label);
  }

  // ---------------------------------------------------------------------
  // 4) Assignments, teams — same order/tables as match.php's own re-match
  //    cleanup (assignments -> members -> teams).
  // ---------------------------------------------------------------------
  $runByProject("DELETE FROM phase3_task_assignments WHERE project_id=?", "phase3_task_assignments");
  $runByProject("DELETE FROM phase3_team_members WHERE project_id=?", "phase3_team_members");
  $runByProject("DELETE FROM phase3_teams WHERE project_id=?", "phase3_teams");

  // ---------------------------------------------------------------------
  // 5) Task slots: reset to OPEN, never deleted — task_code/description/
  //    skills/deliverables are the company's blueprint structure, not
  //    student state (same "definition stays" boundary as the project row).
  // ---------------------------------------------------------------------
  $runByProject("
    UPDATE phase3_tasks SET team_id=NULL, assigned_user_id=NULL, status='OPEN' WHERE project_id=?
  ", "phase3_tasks_reset");

  // ---------------------------------------------------------------------
  // 6) Clear the project's own cached match/publish result. status only
  //    reverts to PROJECT_READY_FOR_STUDENTS when the project was already
  //    approved (approved_at left untouched) -- an unapproved project's
  //    status is left exactly as it was.
  // ---------------------------------------------------------------------
  $upProj = $conn->prepare("
    UPDATE partner_phase3_projects
    SET match_json=NULL,
        final_report_json=NULL,
        status = CASE WHEN approved_at IS NOT NULL THEN 'PROJECT_READY_FOR_STUDENTS' ELSE status END
    WHERE id=? AND company_id=?
  ");
  if (!$upProj) throw new Exception("PREPARE_FAILED_project_reset: " . $conn->error);
  $upProj->bind_param("ii", $project_id, $company_id_auth);
  if (!$upProj->execute()) throw new Exception("UPDATE_FAILED_project_reset: " . $upProj->error);
  $upProj->close();

  $conn->commit();
} catch (Exception $e) {
  $conn->rollback();
  error_log("[reset_students.php] FAILED for project_id={$project_id} company_id={$company_id_auth}: " . $e->getMessage());
  json_out(["ok" => false, "error" => "RESET_FAILED"], 500);
}

error_log("[reset_students.php] Phase 3 students reset: project_id={$project_id} company_id={$company_id_auth} counts=" . json_encode($counts));

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "removed" => $counts,
]);
