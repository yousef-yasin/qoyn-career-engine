<?php
// utbn-backend/api/phase3/project_approve.php
//
// M0 — Company Approval Gate (QOYN_Phase3_Master_Specification.md §28):
// "Only after approval should the specification become
// PROJECT_READY_FOR_STUDENTS." This is the one-time transition into that
// state -- match.php (Auto Assign) hard-rejects any project whose
// approved_at is still NULL, enforced server-side regardless of what the
// UI does or doesn't check.

require_once __DIR__ . "/../_phase3_bootstrap.php";

require_partner();
$company_id = require_partner_company_id();
$partner_id = (int)($_SESSION["user_id"] ?? 0);

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend caller is
// company_phase3.php's postJson() -- already sends X-CSRF-Token (fixed in
// an earlier pass), so this is a backend-only change.
require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

$raw = file_get_contents("php://input");
if ($raw) {
  $j = json_decode($raw, true);
  if (is_array($j)) {
    foreach ($j as $k => $v) {
      if (!isset($_POST[$k])) $_POST[$k] = $v;
    }
  }
}

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok" => false, "error" => "project_id required"], 400);
}

$pq = $conn->prepare("
  SELECT id, status, luma_status, approved_at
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

if ($proj["approved_at"] !== null) {
  json_out([
    "ok" => false,
    "error" => "ALREADY_APPROVED",
    "message" => "This project's specification was already approved. Re-run \"Analyze with AI\" to regenerate and re-approve if you need to change it.",
    "approved_at" => $proj["approved_at"]
  ], 409);
}

// Readiness gate. A reviewable specification can already exist via either
// pipeline, and approval must be allowed for both:
//   1. LEGACY  -- api/phase3/architect.php sets status='ANALYZED'. Unchanged.
//   2. QOYN    -- a completed "Convert to QOYN" (lib/luma_convert.php) has
//      materialised the SAME phase3_tasks / phase3_project_requirements rows
//      the legacy pipeline produces and stamped luma_status='converted'.
//      Previously this branch fell through to PROJECT_NOT_READY_FOR_APPROVAL
//      and wrongly told the partner to run legacy "Analyze with AI" first,
//      even though the QOYN blueprint had already generated the spec.
// This does not bypass or auto-approve anything: the atomic
// approved_at IS NULL guard, the state transition and every auth / CSRF /
// company-ownership check above are all still enforced.
$specReady = ((string)$proj["status"] === "ANALYZED");

if (!$specReady && (string)$proj["luma_status"] === "converted") {
  $cq = $conn->prepare("
    SELECT
      (SELECT COUNT(*) FROM phase3_luma_conversions
         WHERE project_id=? AND status='completed') AS conversions,
      (SELECT COUNT(*) FROM phase3_tasks WHERE project_id=?) AS tasks
  ");
  if ($cq) {
    $cq->bind_param("ii", $project_id, $project_id);
    $cq->execute();
    $cr = $cq->get_result()->fetch_assoc();
    $cq->close();
    $specReady = ((int)($cr["conversions"] ?? 0) > 0) && ((int)($cr["tasks"] ?? 0) > 0);
  }
}

if (!$specReady) {
  json_out([
    "ok" => false,
    "error" => "PROJECT_NOT_READY_FOR_APPROVAL",
    "message" => "Run \"Analyze with AI\" first so there is a generated specification to review and approve.",
    "current_status" => $proj["status"]
  ], 409);
}

// Atomic guard against a double-click race: the WHERE clause itself
// re-checks approved_at IS NULL, so only one concurrent request can ever
// win this UPDATE -- mirrors the existing atomic-claim pattern this
// codebase already uses for async workers (UPDATE ... WHERE status='PENDING').
$up = $conn->prepare("
  UPDATE partner_phase3_projects
  SET status='PROJECT_READY_FOR_STUDENTS', approved_at=NOW(), approved_by=?
  WHERE id=? AND company_id=? AND approved_at IS NULL
");
if (!$up) {
  json_out(["ok" => false, "error" => "PREPARE_UPDATE_FAILED"], 500);
}
$up->bind_param("iii", $partner_id, $project_id, $company_id);
$up->execute();

if ($up->affected_rows <= 0) {
  json_out([
    "ok" => false,
    "error" => "ALREADY_APPROVED",
    "message" => "This project was approved by a concurrent request."
  ], 409);
}

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "status" => "PROJECT_READY_FOR_STUDENTS",
  "approved_by" => $partner_id
]);
