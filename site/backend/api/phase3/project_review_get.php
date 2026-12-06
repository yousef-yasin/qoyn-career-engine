<?php
// utbn-backend/api/phase3/project_review_get.php
//
// M0 — Company Approval Gate (QOYN_Phase3_Master_Specification.md §28).
// Read-only: returns the already-generated specification (architect
// roles_needed/analysis/modules + the real phase3_tasks rows) so the
// company can review it before approving. No new AI call, no new data
// model -- purely exposes data architect.php already generates/persists.

require_once __DIR__ . "/../_phase3_bootstrap.php";

require_partner();
$company_id = require_partner_company_id();

$project_id = (int)($_GET["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok" => false, "error" => "project_id required"], 400);
}

$pq = $conn->prepare("
  SELECT id, capstone_title, capstone_description, status, architect_json,
         approved_at, approved_by
  FROM partner_phase3_projects
  WHERE id=? AND company_id=?
  LIMIT 1
");
if (!$pq) {
  json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$pq->bind_param("ii", $project_id, $company_id);
$pq->execute();
$proj = $pq->get_result()->fetch_assoc();
$pq->close();

if (!$proj) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$architect = json_decode($proj["architect_json"] ?? "{}", true);
if (!is_array($architect)) $architect = [];
$archInner = is_array($architect["architect"] ?? null) ? $architect["architect"] : [];

// architect_json is persisted in one of two shapes and this endpoint must
// read both (the stored blob is never rewritten here):
//   - LEGACY  api/phase3/architect.php -> architect_json.architect.{roles_needed,analysis,modules}
//   - QOYN    lib/luma_convert.php      -> top-level architect_json.{roles_needed,overview}
// Prefer the legacy nested value when it is present; otherwise fall back to
// the QOYN top-level value. The response shape emitted below is unchanged.
$reviewRolesNeeded = $archInner["roles_needed"] ?? $architect["roles_needed"] ?? [];
if (!is_array($reviewRolesNeeded)) $reviewRolesNeeded = [];

$reviewAnalysis = $archInner["analysis"] ?? null;
if (!is_array($reviewAnalysis)) {
  // QOYN keeps the architecture write-up at top-level "overview"; surface it
  // through the same {summary,rationale} contract the frontend already reads.
  $reviewAnalysis = [
    "summary"   => is_string($architect["overview"] ?? null) ? $architect["overview"] : "",
    "rationale" => "",
  ];
}

$reviewModules = $archInner["modules"] ?? $architect["modules"] ?? [];
if (!is_array($reviewModules)) $reviewModules = [];

$tq = $conn->prepare("
  SELECT task_code, task_order, role_key, role_name, description,
         skills_json, acceptance_json, dependencies_json, requirement_ids_json
  FROM phase3_tasks
  WHERE project_id=?
  ORDER BY task_order ASC, id ASC
");
if (!$tq) {
  json_out(["ok" => false, "error" => "PREPARE_TASKS_FAILED"], 500);
}
$tq->bind_param("i", $project_id);
$tq->execute();
$rows = $tq->get_result()->fetch_all(MYSQLI_ASSOC);
$tq->close();

$tasks = array_map(function ($t) {
  return [
    "task_code"       => $t["task_code"],
    "role_key"        => $t["role_key"],
    "role_name"       => $t["role_name"],
    "description"     => $t["description"],
    "skills"          => json_decode($t["skills_json"] ?? "[]", true) ?: [],
    "acceptance"      => json_decode($t["acceptance_json"] ?? "[]", true) ?: [],
    "dependencies"    => json_decode($t["dependencies_json"] ?? "[]", true) ?: [],
    "requirement_ids" => json_decode($t["requirement_ids_json"] ?? "[]", true) ?: [],
  ];
}, $rows);

// M1: read the real, persisted requirements table -- authoritative,
// independent of whatever the architect_json blob happens to also embed.
$rq = $conn->prepare("
  SELECT requirement_key, req_type, title, description, source
  FROM phase3_project_requirements
  WHERE project_id=?
  ORDER BY display_order ASC, id ASC
");
if (!$rq) {
  json_out(["ok" => false, "error" => "PREPARE_REQ_FAILED"], 500);
}
$rq->bind_param("i", $project_id);
$rq->execute();
$reqRows = $rq->get_result()->fetch_all(MYSQLI_ASSOC);
$rq->close();

// Verification-pass addition: both directions of traceability (spec §7/
// §22/§59). Task -> Requirement already exists as $t["requirement_ids"]
// above. Requirement -> Tasks is derived here from that SAME existing
// column (no new table, no new join, no new persistence) -- just an
// in-memory reverse index over the tasks already fetched.
$taskCodesByRequirement = [];
foreach ($tasks as $t) {
  foreach ($t["requirement_ids"] as $reqKey) {
    $taskCodesByRequirement[$reqKey][] = $t["task_code"];
  }
}

$requirements = array_map(function ($r) use ($taskCodesByRequirement) {
  return [
    "key"         => $r["requirement_key"],
    "type"        => $r["req_type"],
    "title"       => $r["title"],
    "description" => $r["description"],
    "source"      => $r["source"],
    "task_codes"  => $taskCodesByRequirement[$r["requirement_key"]] ?? [],
  ];
}, $reqRows);

json_out([
  "ok" => true,
  "project" => [
    "id"          => (int)$proj["id"],
    "title"       => $proj["capstone_title"],
    "description" => $proj["capstone_description"],
    "status"      => $proj["status"],
    "approved"    => $proj["approved_at"] !== null,
    "approved_at" => $proj["approved_at"],
    "approved_by" => $proj["approved_by"] !== null ? (int)$proj["approved_by"] : null,
  ],
  "roles_needed" => $reviewRolesNeeded,
  "analysis"     => $reviewAnalysis,
  "modules"      => $reviewModules,
  "requirements" => $requirements,
  "tasks"        => $tasks,
]);
