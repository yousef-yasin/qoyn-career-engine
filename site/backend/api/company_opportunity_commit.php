<?php
// utbn-backend/api/company_opportunity_commit.php
//
// Phase 3.1 Foundation — commit an Opportunity into a new Phase 3 project
// cohort (§2.1). Creates exactly one new partner_phase3_projects row
// (status DRAFT), seeded from the Opportunity's title/description, and
// stamps company_id + opportunity_id. Does NOT run the architect or
// matching pipeline — that stays a separate, existing, unchanged manual
// step (api/phase3/architect.php / match.php), out of this phase's scope.
//
// D11 (APPROVED): an Opportunity is reusable. This endpoint does not
// change company_opportunities.status and can be called again for the
// same opportunity_id — each call creates an independent cohort row.
// partner_user_id is still set (legacy column, unchanged meaning, read by
// the existing Phase 3 pipeline) alongside the new company_id/opportunity_id
// columns — see 2026_phase3_1_foundation.sql's notes on why that column is
// not repointed in this phase.

require_once __DIR__ . "/_phase3_bootstrap.php";

$company_id = require_partner_company_id();
$partner_user_id = (int)($_SESSION["user_id"] ?? 0);

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. No live frontend caller
// currently exists for this endpoint, so this is a backend-only,
// zero-risk addition -- same existing X-CSRF-Token pattern used
// throughout this codebase (e.g. account_change_password.php).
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

$oppStmt = $conn->prepare("
  SELECT id, title, description, status
  FROM company_opportunities
  WHERE id=? AND company_id=?
  LIMIT 1
");
$oppStmt->bind_param("ii", $opportunity_id, $company_id);
$oppStmt->execute();
$opp = $oppStmt->get_result()->fetch_assoc();
if (!$opp) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_NOT_FOUND"], 404);
}
if ($opp["status"] === "ARCHIVED") {
  json_out(["ok" => false, "error" => "OPPORTUNITY_ARCHIVED", "message" => "An archived Opportunity cannot be committed."], 409);
}

$title = (string)$opp["title"];
$desc = (string)$opp["description"];
if ($desc === "") $desc = $title; // capstone_description is NOT NULL; fall back to the title rather than invent copy

$stmt = $conn->prepare("
  INSERT INTO partner_phase3_projects
    (partner_user_id, company_id, opportunity_id, capstone_title, capstone_description, status)
  VALUES (?, ?, ?, ?, ?, 'DRAFT')
");
$stmt->bind_param("iiiss", $partner_user_id, $company_id, $opportunity_id, $title, $desc);
$stmt->execute();

json_out([
  "ok" => true,
  "project_id" => (int)$conn->insert_id,
  "opportunity_id" => $opportunity_id,
  "company_id" => $company_id,
  "status" => "DRAFT",
  "created" => true
]);
