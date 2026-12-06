<?php

require_once __DIR__ . "/../_phase3_bootstrap.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

$sql = "
SELECT
  a.id AS assignment_id,
  a.project_id,
  a.task_id,
  a.student_id,
  a.status AS assignment_status,
  a.match_score,
  a.reason,
  a.submitted_at,
  a.reviewed_at,
  a.selected_at,

  t.task_code,
  t.task_order,
  t.role_key,
  t.role_name,
  t.description,
  t.skills_json,
  t.acceptance_json,
  t.dependencies_json,
  t.requirement_ids_json,
  t.status AS task_status,

  (SELECT COUNT(DISTINCT ta.student_id) FROM phase3_task_assignments ta
    WHERE ta.project_id = a.project_id) AS team_size,

  p.capstone_title,
  p.capstone_description,
  p.status AS project_status,
  p.architect_json,

  u.full_name AS company_name,

  s.id AS submission_id,
  s.repo_url,
  s.zip_path,
  s.notes,
  s.score,
  s.decision,
  s.partner_rating,
  s.partner_comment,
  s.partner_reviewed_at,
  s.selection_status,
  s.submitted_at AS latest_submitted_at,

  -- Phase 3.9: purely additive -- neither column existed in this SELECT
  -- before, and every existing column above is untouched.
  pr.pr_number AS github_pr_number,
  pr.pr_html_url AS github_pr_html_url,
  pr.branch_name AS github_branch_name,
  pr.status AS github_pr_status,
  ga.github_login AS github_account_login

FROM phase3_task_assignments a
JOIN phase3_tasks t
  ON t.id = a.task_id
JOIN partner_phase3_projects p
  ON p.id = a.project_id
JOIN users u
  ON u.id = p.partner_user_id
LEFT JOIN phase3_task_submissions s
  ON s.id = (
    SELECT ss.id
    FROM phase3_task_submissions ss
    WHERE ss.task_id = a.task_id
      AND ss.student_id = a.student_id
    ORDER BY ss.submitted_at DESC, ss.id DESC
    LIMIT 1
  )
LEFT JOIN phase3_task_prs pr
  ON pr.task_id = a.task_id AND pr.student_id = a.student_id
LEFT JOIN student_github_accounts ga
  ON ga.user_id = a.student_id
WHERE a.student_id = ?
  AND p.status IN ('MATCHED','PUBLISHED','REVIEWING','FINAL')
ORDER BY p.id DESC, t.task_order ASC, t.id ASC
";

$q = $conn->prepare($sql);
if (!$q) json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);

$q->bind_param("i", $student_id);
$q->execute();

$rows = [];
$res = $q->get_result();
while ($r = $res->fetch_assoc()) {
  $rows[] = $r;
}

/*
|--------------------------------------------------------------------------
| M2 Tier 1 -- requirements, traceability, live dependency status, tech
| stack rollup. All derived from data M1 already persists (phase3_tasks.
| requirement_ids_json, phase3_project_requirements) plus this project's
| own sibling tasks/submissions -- no new AI calls, no schema changes.
| Backward-compatible by construction: an old project with zero
| phase3_project_requirements rows or all-NULL requirement_ids_json simply
| yields empty arrays below, never an error.
|--------------------------------------------------------------------------
*/
$projectIds = array_values(array_unique(array_map(fn($r) => (int)$r["project_id"], $rows)));

$requirementsByProject = [];
$techStackByProject = [];
$taskCodesByRequirement = []; // [project_id][requirement_key] => [task_code, ...]

if ($projectIds) {
  $placeholders = implode(",", array_fill(0, count($projectIds), "?"));
  $types = str_repeat("i", count($projectIds));

  // All sibling tasks per project (not just this student's own) --
  // needed for dependency resolution, the tech-stack rollup, and the
  // reverse (requirement -> tasks) index.
  $tq = $conn->prepare("
    SELECT id, project_id, task_code, dependencies_json, skills_json, requirement_ids_json
    FROM phase3_tasks
    WHERE project_id IN ($placeholders)
  ");
  $tq->bind_param($types, ...$projectIds);
  $tq->execute();
  $allTasks = $tq->get_result()->fetch_all(MYSQLI_ASSOC);
  $tq->close();

  $dependenciesByTaskCode = []; // [project_id][task_code] => [dep_task_code, ...]
  $taskIdToCode = [];           // [project_id][task_id] => task_code
  $skillSetByProject = [];

  foreach ($allTasks as $t) {
    $pid = (int)$t["project_id"];
    $code = $t["task_code"];
    $taskIdToCode[$pid][(int)$t["id"]] = $code;
    $dependenciesByTaskCode[$pid][$code] = json_decode($t["dependencies_json"] ?? "[]", true) ?: [];

    foreach ((json_decode($t["skills_json"] ?? "[]", true) ?: []) as $skill) {
      // legacy tasks persist skills_json as bare strings; QOYN-converted
      // tasks (lib/luma_convert.php) persist {name,level,weight} objects --
      // normalise to the skill name so the tech-stack rollup and this
      // array-key use work identically for both shapes.
      if (is_array($skill)) $skill = $skill["name"] ?? null;
      if (!is_string($skill) || $skill === "") continue;
      $skillSetByProject[$pid][$skill] = true;
    }
    foreach ((json_decode($t["requirement_ids_json"] ?? "[]", true) ?: []) as $reqKey) {
      $taskCodesByRequirement[$pid][$reqKey][] = $code;
    }
  }
  foreach ($skillSetByProject as $pid => $skillSet) {
    $techStackByProject[$pid] = array_values(array_keys($skillSet));
  }

  // Spec §44 "Depends On You" -- reverse of $dependenciesByTaskCode, built
  // in-memory from data already loaded above (no new query). For each
  // task, which OTHER sibling tasks in the same project declare it as one
  // of their own dependencies.
  $dependentsByTaskCode = []; // [project_id][task_code] => [dependent_task_code, ...]
  foreach ($dependenciesByTaskCode as $pid => $depsByCode) {
    foreach ($depsByCode as $code => $deps) {
      foreach ($deps as $depCode) {
        $dependentsByTaskCode[$pid][$depCode][] = $code;
      }
    }
  }

  // Latest real decision per (project_id, task_code) -- any student's
  // submission on that task_code counts, since dependency readiness is a
  // project/task-level fact, not a per-student one. Ordered DESC so the
  // first occurrence encountered per key is the latest (same convention
  // already used in lib/phase3_report_pipeline.php).
  $sq = $conn->prepare("
    SELECT project_id, task_id, decision, submitted_at
    FROM phase3_task_submissions
    WHERE project_id IN ($placeholders)
    ORDER BY submitted_at DESC, id DESC
  ");
  $sq->bind_param($types, ...$projectIds);
  $sq->execute();
  $allSubs = $sq->get_result()->fetch_all(MYSQLI_ASSOC);
  $sq->close();

  $latestDecisionByTaskCode = []; // [project_id][task_code] => decision
  foreach ($allSubs as $s) {
    $pid = (int)$s["project_id"];
    $code = $taskIdToCode[$pid][(int)$s["task_id"]] ?? null;
    if ($code === null || isset($latestDecisionByTaskCode[$pid][$code])) continue;
    $latestDecisionByTaskCode[$pid][$code] = (string)($s["decision"] ?? "");
  }

  // Requirements per project (real, persisted M1 data).
  $rq = $conn->prepare("
    SELECT project_id, requirement_key, req_type, title, description, source, display_order
    FROM phase3_project_requirements
    WHERE project_id IN ($placeholders)
    ORDER BY display_order ASC, id ASC
  ");
  $rq->bind_param($types, ...$projectIds);
  $rq->execute();
  $allReqs = $rq->get_result()->fetch_all(MYSQLI_ASSOC);
  $rq->close();

  foreach ($allReqs as $r) {
    $pid = (int)$r["project_id"];
    $key = $r["requirement_key"];
    $requirementsByProject[$pid][] = [
      "key"         => $key,
      "type"        => $r["req_type"],
      "title"       => $r["title"],
      "description" => $r["description"],
      "source"      => $r["source"],
      "task_codes"  => $taskCodesByRequirement[$pid][$key] ?? [],
    ];
  }

  // Live dependency status per returned task: READY if every declared
  // dependency's latest decision is PASS (or it has no dependencies at
  // all); otherwise BLOCKED, naming exactly which sibling task(s) and
  // their current state.
  foreach ($rows as &$row) {
    $pid = (int)$row["project_id"];
    $deps = json_decode($row["dependencies_json"] ?? "[]", true) ?: [];
    $blocking = [];
    foreach ($deps as $depCode) {
      $status = $latestDecisionByTaskCode[$pid][$depCode] ?? "NOT_STARTED";
      if ($status === "" ) $status = "NOT_STARTED";
      if ($status !== "PASS") {
        $blocking[] = ["task_code" => $depCode, "status" => $status];
      }
    }
    $row["dependency_status"] = [
      "ready"    => empty($blocking),
      "blocking" => $blocking,
    ];
    $row["dependents"] = $dependentsByTaskCode[$pid][$row["task_code"]] ?? [];
    $row["requirement_ids"] = json_decode($row["requirement_ids_json"] ?? "[]", true) ?: [];

    // Phase 3.9: purely additive shaped objects from the new LEFT JOINs
    // above -- null when not connected/not set up yet, same "omit rather
    // than fabricate" discipline as every other field in this file.
    $row["github_pr"] = $row["github_pr_number"] !== null ? [
      "pr_number" => (int)$row["github_pr_number"],
      "pr_html_url" => $row["github_pr_html_url"],
      "branch_name" => $row["github_branch_name"],
      "status" => $row["github_pr_status"],
    ] : null;
    $row["github_account"] = $row["github_account_login"] !== null ? [
      "login" => $row["github_account_login"],
    ] : null;
    unset($row["github_pr_number"], $row["github_pr_html_url"], $row["github_branch_name"], $row["github_pr_status"], $row["github_account_login"]);
  }
  unset($row);
}

json_out([
  "ok" => true,
  "tasks" => $rows,
  // json_encode() would otherwise serialize an empty PHP array as JSON []
  // instead of {} -- force object shape so the frontend can always safely
  // do requirements_by_project[projectId] regardless of whether ANY
  // project in this response has requirements yet.
  "requirements_by_project" => $requirementsByProject ?: new stdClass(),
  "tech_stack_by_project" => $techStackByProject ?: new stdClass(),
]);