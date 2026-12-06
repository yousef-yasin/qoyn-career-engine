<?php
// utbn-backend/api/student_opportunity_select.php
//
// Phase 3.2 — Student selects/confirms one Opportunity (§6.0 step 4:
// "Student expresses interest"). Re-validates everything server-side
// rather than trusting the listing the client already saw: the
// Opportunity must still be open, must still belong to the student's
// currently selected path, and the company's offer for that path must
// still be active. Snapshots the deterministic match score at the moment
// of selection into student_opportunity_selections (never recomputed here
// — reuses lib/opportunity_matching.php's already-computed numbers, or
// runs it once if no match row exists yet).
//
// D11 (APPROVED): selecting an Opportunity does not change
// company_opportunities.status and does not create a partner_phase3_projects
// row — that stays the company-side commit step (api/company_opportunity_
// commit.php, Phase 3.1), unaffected by this endpoint. Team formation/task
// decomposition (Phase 3.3+) is explicitly out of scope here.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/opportunity_matching.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend caller is
// student_opportunities.php's postJSON() -- updated alongside this to
// send X-CSRF-Token, same existing pattern used throughout this codebase
// (e.g. account_change_password.php).
require_once __DIR__ . "/csrf.php";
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

$opportunity_id = (int)($_POST["opportunity_id"] ?? 0);
if ($opportunity_id <= 0) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_ID_REQUIRED"], 400);
}

$pathStmt = $conn->prepare("SELECT path_id FROM user_selected_path WHERE user_id = ? LIMIT 1");
$pathStmt->bind_param("i", $student_id);
$pathStmt->execute();
$pathRow = $pathStmt->get_result()->fetch_assoc();
if (!$pathRow) {
  json_out(["ok" => false, "error" => "NO_SELECTED_PATH", "message" => "Select a QOYN career path before selecting an opportunity."], 409);
}
$studentPathId = (int)$pathRow["path_id"];

$oppStmt = $conn->prepare("
  SELECT co.id, co.path_id, co.company_id, co.status
  FROM company_opportunities co
  WHERE co.id = ?
  LIMIT 1
");
$oppStmt->bind_param("i", $opportunity_id);
$oppStmt->execute();
$opp = $oppStmt->get_result()->fetch_assoc();
if (!$opp) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_NOT_FOUND"], 404);
}
if (!in_array($opp["status"], ["OPEN", "MATCHING"], true)) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_UNAVAILABLE", "message" => "This opportunity is closed and can no longer be selected."], 409);
}
if ((int)$opp["path_id"] !== $studentPathId) {
  json_out(["ok" => false, "error" => "WRONG_PATH", "message" => "This opportunity is not under your currently selected career path."], 403);
}

$offerStmt = $conn->prepare("SELECT id FROM company_path_offers WHERE company_id = ? AND path_id = ? AND is_active = 1 LIMIT 1");
$offerStmt->bind_param("ii", $opp["company_id"], $studentPathId);
$offerStmt->execute();
if (!$offerStmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_UNAVAILABLE", "message" => "This company's offer for this path is no longer active."], 409);
}

// Snapshot the deterministic score — reuse the already-computed row if one
// exists, otherwise compute it once (same function the listing endpoint
// uses; never a second scoring method).
$matchStmt = $conn->prepare("
  SELECT coverage_score, rrf_score, fit_label, algorithm_version
  FROM student_opportunity_matches
  WHERE student_id = ? AND opportunity_id = ?
  LIMIT 1
");
$matchStmt->bind_param("ii", $student_id, $opportunity_id);
$matchStmt->execute();
$match = $matchStmt->get_result()->fetch_assoc();

if (!$match) {
  [$mStatus, $mPayload] = qoyne_run_student_opportunity_matches($conn, $student_id);
  if (!($mPayload["ok"] ?? false)) {
    json_out(["ok" => false, "error" => "MATCH_UNAVAILABLE", "details" => $mPayload], 409);
  }
  $matchStmt->execute();
  $match = $matchStmt->get_result()->fetch_assoc();
}

$coverageScore = $match["coverage_score"] ?? null;
$rrfScore = $match["rrf_score"] ?? null;
$fitLabel = $match["fit_label"] ?? null;
$algorithmVersion = $match["algorithm_version"] ?? null;

$upsertStmt = $conn->prepare("
  INSERT INTO student_opportunity_selections
    (student_id, opportunity_id, coverage_score, rrf_score, fit_label, algorithm_version)
  VALUES (?, ?, ?, ?, ?, ?)
  ON DUPLICATE KEY UPDATE
    opportunity_id = VALUES(opportunity_id), coverage_score = VALUES(coverage_score),
    rrf_score = VALUES(rrf_score), fit_label = VALUES(fit_label),
    algorithm_version = VALUES(algorithm_version)
");
$upsertStmt->bind_param("iiddss", $student_id, $opportunity_id, $coverageScore, $rrfScore, $fitLabel, $algorithmVersion);
$upsertStmt->execute();

json_out([
  "ok" => true,
  "student_id" => $student_id,
  "opportunity_id" => $opportunity_id,
  "coverage_score" => $coverageScore,
  "fit_label" => $fitLabel,
  "selected" => true
]);
