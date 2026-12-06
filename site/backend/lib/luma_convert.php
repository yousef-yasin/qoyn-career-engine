<?php
/**
 * utbn-backend/lib/luma_convert.php
 *
 * "Convert to QOYN" (Luma spec section 16). Idempotent by
 * conversion_hash = sha256(project_id:blueprint_id:blueprint_version) --
 * clicking Convert twice on the SAME blueprint version is a pure no-op
 * (returns the cached prior result, writes nothing), so an already-formed
 * team's in-progress phase3_tasks (assigned_user_id/status) is never wiped
 * by an accidental double-click. Converting a genuinely NEW blueprint
 * version (a fresh Luma run) replaces the project's tasks/requirements/
 * milestones/skills exactly the way re-running api/phase3/architect.php
 * already does today -- not a new risk, the same one that already exists.
 *
 * Writes into the EXISTING phase3_tasks / phase3_project_requirements /
 * partner_phase3_projects tables, in the exact shape
 * api/phase3/architect.php already writes them in (status='ANALYZED',
 * architect_json, tasks_json) -- so the unchanged downstream pipeline
 * (api/phase3/match.php -> matching_engine.py team formation,
 * task_submit.php, partner_review_save.php, GitHub Phase 3, my_capstone.php,
 * company_analytics.php) treats a Luma-converted project exactly like one
 * the legacy AI Architect produced, with zero code changes required there.
 */

require_once __DIR__ . "/phase3_role_keys.php";
require_once __DIR__ . "/student_profile_intake.php"; // qoyne_resolve_or_create_skill()
require_once __DIR__ . "/../api/phase3/team_lib.php"; // Stage 1: phase3_find_protected_work() (function definitions only, no side effects)

function qoyneP3_luma_conversion_hash(int $projectId, int $blueprintId, int $version): string {
  return hash("sha256", "{$projectId}:{$blueprintId}:{$version}");
}

/** @return array{0:int,1:array} [http_status, body] */
// Stage 1 (R1/R4 fix): the whole conversion -- the same-version no-op check,
// the protected-work guard and the delete/re-insert transaction -- runs under
// the per-project lock shared with Auto Assign, Task Architect, submissions,
// reviews and selections (api/phase3/team_lib.php). Released in finally (and by
// the server if the connection dies). Same locked/_locked split as
// lib/luma_orchestrator.php's step().
function qoyneP3_luma_convert_to_qoyn(mysqli $conn, int $projectId, int $userId): array {
  $lock = phase3_project_lock($conn, $projectId);
  if ($lock === false) return phase3_project_busy_refusal("Convert to QOYN");
  try {
    return qoyneP3_luma_convert_to_qoyn_locked($conn, $projectId, $userId);
  } finally {
    if ($lock === "acquired") phase3_project_unlock($conn, $projectId);
  }
}

function qoyneP3_luma_convert_to_qoyn_locked(mysqli $conn, int $projectId, int $userId): array {
  $bpStmt = $conn->prepare("SELECT id, version, blueprint_json FROM phase3_luma_blueprints WHERE project_id = ? ORDER BY version DESC LIMIT 1");
  $bpStmt->bind_param("i", $projectId);
  $bpStmt->execute();
  $bp = $bpStmt->get_result()->fetch_assoc();
  if (!$bp) return [409, ["ok" => false, "error" => "NO_BLUEPRINT_YET"]];

  $blueprintId = (int)$bp["id"];
  $version = (int)$bp["version"];
  $hash = qoyneP3_luma_conversion_hash($projectId, $blueprintId, $version);

  $existingStmt = $conn->prepare("SELECT id, milestones_created, tasks_created, skills_created, created_at FROM phase3_luma_conversions WHERE project_id = ? AND conversion_hash = ? LIMIT 1");
  $existingStmt->bind_param("is", $projectId, $hash);
  $existingStmt->execute();
  $existing = $existingStmt->get_result()->fetch_assoc();
  if ($existing) {
    return [200, [
      "ok" => true,
      "already_converted" => true,
      "blueprint_version" => $version,
      "milestones_created" => (int)$existing["milestones_created"],
      "tasks_created" => (int)$existing["tasks_created"],
      "skills_created" => (int)$existing["skills_created"],
      "converted_at" => $existing["created_at"],
    ]];
  }

  $blueprint = json_decode((string)$bp["blueprint_json"], true);
  if (!is_array($blueprint)) return [500, ["ok" => false, "error" => "BLUEPRINT_CORRUPT"]];

  $tasks = is_array($blueprint["tasks"] ?? null) ? $blueprint["tasks"] : [];
  $milestones = is_array($blueprint["milestones"] ?? null) ? $blueprint["milestones"] : [];
  $requirements = is_array($blueprint["requirements"] ?? null) ? $blueprint["requirements"] : [];
  $skills = is_array($blueprint["skills"] ?? null) ? $blueprint["skills"] : [];

  if (!$tasks) return [422, ["ok" => false, "error" => "BLUEPRINT_HAS_NO_TASKS"]];

  // Stage 1 (D1/D5, APPROVED): converting a NEW blueprint version DELETEs and
  // re-creates this project's tasks (below), exactly like re-running
  // architect.php -- refuse when students have already submitted work or the
  // company has reviewed/selected it. The same-version no-op above is
  // unaffected (it writes nothing). Nothing has been written at this point.
  $protectedWork = phase3_find_protected_work($conn, $projectId);
  if ($protectedWork["protected"]) return phase3_protected_work_refusal($protectedWork, "Convert to QOYN");

  $conn->begin_transaction();

  // Replace this project's derived rows -- same convention/risk profile as
  // api/phase3/architect.php's own re-run (DELETE-then-INSERT), guarded
  // above by the hash check so a same-version double-click never reaches
  // here at all.
  foreach (["phase3_tasks", "phase3_project_requirements", "phase3_milestones", "phase3_project_skills"] as $table) {
    $del = $conn->prepare("DELETE FROM {$table} WHERE project_id = ?");
    $del->bind_param("i", $projectId);
    $del->execute();
  }

  $milestoneIdByKey = [];
  $insM = $conn->prepare("INSERT INTO phase3_milestones (project_id, milestone_key, title, sequence, estimate_label) VALUES (?, ?, ?, ?, ?)");
  foreach ($milestones as $m) {
    $key = (string)($m["key"] ?? "");
    $title = (string)($m["title"] ?? "");
    $seq = (int)($m["sequence"] ?? 0);
    $estimate = (string)($m["estimate_label"] ?? "");
    if ($key === "" || $title === "") continue;
    $insM->bind_param("issis", $projectId, $key, $title, $seq, $estimate);
    $insM->execute();
    $milestoneIdByKey[$key] = (int)$conn->insert_id;
  }

  $insReq = $conn->prepare("
    INSERT INTO phase3_project_requirements
    (project_id, requirement_key, req_type, title, description, source, display_order)
    VALUES (?,?,?,?,?,?,?)
  ");
  foreach ($requirements as $i => $r) {
    $key = (string)($r["key"] ?? "");
    $desc = (string)($r["description"] ?? "");
    if ($key === "" || $desc === "") continue;
    $type = (string)($r["type"] ?? "FR");
    $title = (string)($r["title"] ?? mb_substr($desc, 0, 80));
    // phase3_project_requirements.source is a legacy free-text column from
    // the existing architect.php pipeline (values like AI_DERIVED/
    // COMPANY_CONFIRMED/UNKNOWN) -- Luma's own source_fact/
    // derived_recommendation vocabulary is mapped onto it here so the
    // column's real, already-used values stay consistent for any existing
    // reader of this table.
    $sourceMap = ["source_fact" => "COMPANY_CONFIRMED", "derived_recommendation" => "AI_DERIVED"];
    $source = $sourceMap[$r["source"] ?? ""] ?? "AI_DERIVED";
    $order = $i;
    $insReq->bind_param("isssssi", $projectId, $key, $type, $title, $desc, $source, $order);
    $insReq->execute();
  }

  $insT = $conn->prepare("
    INSERT INTO phase3_tasks
    (project_id, task_code, task_order, role_key, role_name, description,
     skills_json, acceptance_json, dependencies_json, requirement_ids_json,
     deliverables_json, milestone_id, assigned_user_id, status, created_at)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?, NULL, 'OPEN', NOW())
  ");
  $tasksCreated = 0;
  foreach ($tasks as $i => $t) {
    $code = (string)($t["task_code"] ?? "");
    $desc = (string)($t["description"] ?? "");
    if ($code === "" || $desc === "") continue;

    $roleKey = qoyneP3_normalize_role_key((string)($t["role_key"] ?? "fullstack"));
    if (!in_array($roleKey, qoyneP3_valid_role_keys(), true)) $roleKey = "fullstack";
    $roleName = qoyneP3_normalize_role_name($roleKey);
    $order = $i + 1;
    $skillsJson = json_encode($t["required_skills"] ?? [], JSON_UNESCAPED_UNICODE);
    $acceptanceJson = json_encode($t["acceptance_criteria"] ?? [], JSON_UNESCAPED_UNICODE);
    $dependenciesJson = json_encode($t["dependencies"] ?? [], JSON_UNESCAPED_UNICODE);
    $reqIdsJson = json_encode($t["requirement_ids"] ?? [], JSON_UNESCAPED_UNICODE);
    $deliverablesJson = json_encode($t["deliverables"] ?? [], JSON_UNESCAPED_UNICODE);
    $milestoneKey = (string)($t["milestone_key"] ?? "");
    $milestoneId = $milestoneIdByKey[$milestoneKey] ?? null;

    $insT->bind_param(
      "isissssssssi",
      $projectId, $code, $order, $roleKey, $roleName, $desc,
      $skillsJson, $acceptanceJson, $dependenciesJson, $reqIdsJson,
      $deliverablesJson, $milestoneId
    );
    if ($insT->execute()) $tasksCreated++;
  }

  $insSkill = $conn->prepare("INSERT INTO phase3_project_skills (project_id, skill_id, skill_name, weight, source) VALUES (?,?,?,?,?)");
  $skillsCreated = 0;
  foreach ($skills as $s) {
    $name = trim((string)($s["name"] ?? ""));
    if ($name === "") continue;
    $skillId = qoyne_resolve_or_create_skill($conn, $name);
    $weight = (int)($s["weight"] ?? 1);
    $source = (string)($s["source"] ?? "AI_DERIVED");
    $insSkill->bind_param("iisis", $projectId, $skillId, $name, $weight, $source);
    if ($insSkill->execute()) $skillsCreated++;
  }

  // Keep the existing architect_json/tasks_json columns populated in the
  // same shape api/phase3/architect.php already leaves them in, and the
  // same status='ANALYZED' transition -- so match.php and every other
  // existing reader of this project's status/tasks needs zero changes to
  // treat a Luma-converted project exactly like a legacy-architect one.
  $architectureOverview = "";
  foreach (($blueprint["sections"] ?? []) as $sec) {
    if (($sec["key"] ?? "") === "J") { $architectureOverview = (string)($sec["content"] ?? ""); break; }
  }
  $architectJson = json_encode([
    "source" => "luma", "blueprint_version" => $version,
    "overview" => $architectureOverview,
    "roles_needed" => $blueprint["roles"] ?? [],
  ], JSON_UNESCAPED_UNICODE);
  $tasksJson = json_encode($tasks, JSON_UNESCAPED_UNICODE);

  $updProj = $conn->prepare("
    UPDATE partner_phase3_projects
    SET architect_json = ?, tasks_json = ?, status = 'ANALYZED', luma_status = 'converted',
        approved_at = NULL, approved_by = NULL
    WHERE id = ?
  ");
  $updProj->bind_param("ssi", $architectJson, $tasksJson, $projectId);
  $updProj->execute();

  $insConv = $conn->prepare("
    INSERT INTO phase3_luma_conversions
    (project_id, blueprint_id, blueprint_version, conversion_hash, status, milestones_created, tasks_created, skills_created, created_by_user_id)
    VALUES (?,?,?,?,'completed',?,?,?,?)
  ");
  $milestonesCreated = count($milestoneIdByKey);
  $insConv->bind_param("iiisiiii", $projectId, $blueprintId, $version, $hash, $milestonesCreated, $tasksCreated, $skillsCreated, $userId);
  $insConv->execute();

  $conn->commit();

  return [200, [
    "ok" => true,
    "already_converted" => false,
    "blueprint_version" => $version,
    "milestones_created" => $milestonesCreated,
    "tasks_created" => $tasksCreated,
    "skills_created" => $skillsCreated,
  ]];
}
