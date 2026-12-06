<?php
/**
 * utbn-backend/lib/student_path_progress.php
 *
 * Student -> "My Path Progress" page. For the student's own selected QOYN
 * career path (user_selected_path, same table Phase 3.1/3.2 already reads
 * — see lib/opportunity_matching.php), lists every real company Opportunity
 * under that path (company_opportunities.path_id) and, for any Opportunity
 * that has been committed into a real Phase 3 project cohort
 * (partner_phase3_projects.opportunity_id — D11, 1:N), this student's real
 * completion percentage in that project.
 *
 * Completion is computed exactly the way the rest of Phase 3 already
 * defines "done": this student's own phase3_task_assignments rows in that
 * project, and — for each — whether that task's latest
 * phase3_task_submissions.decision is 'PASS'. Same "latest submission per
 * task" join api/phase3/my_tasks.php already uses, same PASS-decision
 * definition lib/student_progress.php already uses for the company
 * dashboard / portfolio "Projects Completed" stat. No AI call, no invented
 * number — a company/project the student hasn't been assigned any task in
 * yet is a real, honest 0%, not an error and not fabricated progress.
 */

function qoyne_run_student_path_progress(mysqli $conn, int $student_id): array {
  $pathStmt = $conn->prepare("
    SELECT lp.id AS path_id, lp.role_key, lp.title AS path_title
    FROM user_selected_path usp
    JOIN learning_paths lp ON lp.id = usp.path_id
    WHERE usp.user_id = ?
    LIMIT 1
  ");
  $pathStmt->bind_param("i", $student_id);
  $pathStmt->execute();
  $pathRow = $pathStmt->get_result()->fetch_assoc();
  if (!$pathRow) {
    return [409, [
      "ok" => false, "error" => "NO_SELECTED_PATH",
      "message" => "Select a QOYN career path before viewing path progress."
    ]];
  }
  $pathId = (int)$pathRow["path_id"];
  $pathTitle = (string)$pathRow["path_title"];

  $oppStmt = $conn->prepare("
    SELECT co.id AS opportunity_id, co.title AS opportunity_title, co.status AS opportunity_status,
           pt.id AS company_id, pt.company_name
    FROM company_opportunities co
    JOIN partners pt ON pt.id = co.company_id
    WHERE co.path_id = ?
    ORDER BY pt.company_name ASC, co.id ASC
  ");
  $oppStmt->bind_param("i", $pathId);
  $oppStmt->execute();
  $opportunities = $oppStmt->get_result()->fetch_all(MYSQLI_ASSOC);

  if (!$opportunities) {
    return [200, [
      "ok" => true, "student_id" => $student_id, "path_id" => $pathId, "path_title" => $pathTitle,
      "companies" => [],
      "message" => "No companies have posted an opportunity under this path yet."
    ]];
  }

  // Real project cohorts committed for these opportunities — only once a
  // project has left the company's internal DRAFT/ANALYZED/PROJECT_READY_
  // FOR_STUDENTS/EXCEPTION_PENDING stages, same visibility rule
  // api/phase3/my_tasks.php already uses for "a student's own tasks", so
  // this page never surfaces a company's not-yet-published project state.
  $opportunityIds = array_map(fn($o) => (int)$o["opportunity_id"], $opportunities);
  $oppPlaceholders = implode(",", array_fill(0, count($opportunityIds), "?"));
  $oppTypes = str_repeat("i", count($opportunityIds));

  $projStmt = $conn->prepare("
    SELECT id AS project_id, opportunity_id, capstone_title, status AS project_status
    FROM partner_phase3_projects
    WHERE opportunity_id IN ($oppPlaceholders)
      AND status IN ('MATCHED','PUBLISHED','REVIEWING','FINAL')
    ORDER BY id ASC
  ");
  $projStmt->bind_param($oppTypes, ...$opportunityIds);
  $projStmt->execute();
  $projectsByOpportunity = [];
  foreach ($projStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
    $projectsByOpportunity[(int)$p["opportunity_id"]][] = $p;
  }

  // One row per (opportunity, visible project); an opportunity with no
  // visible project yet still gets exactly one row, with project fields
  // null — a real "not started" state, not an omission.
  $rows = [];
  foreach ($opportunities as $o) {
    $oid = (int)$o["opportunity_id"];
    $projects = $projectsByOpportunity[$oid] ?? [[ "project_id" => null, "capstone_title" => null, "project_status" => null ]];
    foreach ($projects as $p) {
      $rows[] = array_merge($o, $p);
    }
  }

  $projectIds = array_values(array_unique(array_filter(array_map(
    fn($r) => $r["project_id"] !== null ? (int)$r["project_id"] : null,
    $rows
  ))));

  // This student's own real task assignments + latest submission decision,
  // scoped to just these projects — same per-task "latest submission"
  // subquery convention as api/phase3/my_tasks.php.
  $progressByProject = [];
  if ($projectIds) {
    $placeholders = implode(",", array_fill(0, count($projectIds), "?"));
    $types = "i" . str_repeat("i", count($projectIds));
    $params = array_merge([$student_id], $projectIds);

    $taskStmt = $conn->prepare("
      SELECT a.project_id, a.task_id, s.decision
      FROM phase3_task_assignments a
      LEFT JOIN phase3_task_submissions s
        ON s.id = (
          SELECT ss.id FROM phase3_task_submissions ss
          WHERE ss.task_id = a.task_id AND ss.student_id = a.student_id
          ORDER BY ss.submitted_at DESC, ss.id DESC
          LIMIT 1
        )
      WHERE a.student_id = ? AND a.project_id IN ($placeholders)
    ");
    $taskStmt->bind_param($types, ...$params);
    $taskStmt->execute();
    $taskRows = $taskStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($taskRows as $t) {
      $pid = (int)$t["project_id"];
      if (!isset($progressByProject[$pid])) $progressByProject[$pid] = ["total" => 0, "passed" => 0];
      $progressByProject[$pid]["total"]++;
      if (($t["decision"] ?? null) === "PASS") $progressByProject[$pid]["passed"]++;
    }
  }

  $companies = [];
  foreach ($rows as $r) {
    $projectId = $r["project_id"] !== null ? (int)$r["project_id"] : null;
    $totals = $projectId !== null ? ($progressByProject[$projectId] ?? ["total" => 0, "passed" => 0]) : ["total" => 0, "passed" => 0];
    $tasksTotal = (int)$totals["total"];
    $tasksPassed = (int)$totals["passed"];
    $progressPercent = $tasksTotal > 0 ? (int)round(100 * $tasksPassed / $tasksTotal) : 0;

    $companies[] = [
      "opportunity_id" => (int)$r["opportunity_id"],
      "opportunity_title" => $r["opportunity_title"],
      "opportunity_status" => $r["opportunity_status"],
      "company_id" => (int)$r["company_id"],
      "company_name" => $r["company_name"],
      "project_id" => $projectId,
      "capstone_title" => $r["capstone_title"],
      "project_status" => $r["project_status"],
      "is_assigned" => $tasksTotal > 0,
      "tasks_total" => $tasksTotal,
      "tasks_passed" => $tasksPassed,
      "progress_percent" => $progressPercent,
    ];
  }

  return [200, [
    "ok" => true,
    "student_id" => $student_id,
    "path_id" => $pathId,
    "path_title" => $pathTitle,
    "companies" => $companies,
  ]];
}
