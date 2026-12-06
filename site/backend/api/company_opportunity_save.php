<?php
// utbn-backend/api/company_opportunity_save.php
//
// Phase 3.1 Foundation — create/update a company_opportunities row
// (§2.0.3). A company may only post an Opportunity under a path it has an
// active Company Career Path offer for (company_path_offers, D8: stays
// admin-managed — this endpoint does not toggle offers, only reads them).
// Uses require_partner_company_id() (partners.id, D1), not the raw session
// users.id partner_phase3_save.php still uses.

require_once __DIR__ . "/_phase3_bootstrap.php";

$company_id = require_partner_company_id();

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
$path_id = (int)($_POST["path_id"] ?? 0);
$title = trim((string)($_POST["title"] ?? ""));
$description = trim((string)($_POST["description"] ?? ""));
$deliverables = trim((string)($_POST["deliverables"] ?? ""));
$constraints_text = trim((string)($_POST["constraints_text"] ?? ""));
$status = trim((string)($_POST["status"] ?? "OPEN"));

if (!in_array($status, ["OPEN", "MATCHING", "ARCHIVED"], true)) {
  json_out(["ok" => false, "error" => "INVALID_STATUS"], 400);
}

if ($opportunity_id > 0) {
  // Update — ownership check (company_id) baked into the WHERE clause.
  if ($title === "") json_out(["ok" => false, "error" => "TITLE_REQUIRED"], 400);
  $stmt = $conn->prepare("
    UPDATE company_opportunities
    SET title=?, description=?, deliverables=?, constraints_text=?, status=?
    WHERE id=? AND company_id=?
  ");
  $stmt->bind_param("sssssii", $title, $description, $deliverables, $constraints_text, $status, $opportunity_id, $company_id);
  $stmt->execute();
  if ($stmt->affected_rows === 0) {
    // Either it doesn't exist, or it's not this company's — same 404
    // either way, doesn't leak which.
    json_out(["ok" => false, "error" => "OPPORTUNITY_NOT_FOUND"], 404);
  }
  json_out(["ok" => true, "opportunity_id" => $opportunity_id, "updated" => true]);
}

// Create — path_id must be one of this company's active offers.
if ($path_id <= 0 || $title === "") {
  json_out(["ok" => false, "error" => "PATH_AND_TITLE_REQUIRED"], 400);
}
$offerStmt = $conn->prepare("SELECT id FROM company_path_offers WHERE company_id=? AND path_id=? AND is_active=1 LIMIT 1");
$offerStmt->bind_param("ii", $company_id, $path_id);
$offerStmt->execute();
if (!$offerStmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PATH_NOT_OFFERED", "message" => "This company has no active Company Career Path offer for that path."], 403);
}

$stmt = $conn->prepare("
  INSERT INTO company_opportunities (company_id, path_id, title, description, deliverables, constraints_text, status)
  VALUES (?, ?, ?, ?, ?, ?, ?)
");
$stmt->bind_param("iisssss", $company_id, $path_id, $title, $description, $deliverables, $constraints_text, $status);
$stmt->execute();

json_out([
  "ok" => true,
  "opportunity_id" => (int)$conn->insert_id,
  "status" => $status,
  "created" => true
]);
