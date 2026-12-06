<?php
// utbn-backend/api/company_dashboard_get.php
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../lib/company_profile_display.php";
header("Content-Type: application/json; charset=utf-8");

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "FORBIDDEN"], JSON_UNESCAPED_UNICODE);
  exit;
}

$user_id = (int)$_SESSION["user_id"];
$email   = (string)($_SESSION["email"] ?? "");

// A partner is a row in `users` (role='partner', used for session/auth and for
// every partner_* project table) AND a separate row in `partners` (company
// profile fields) inserted at signup — there is no FK between them, so the
// only reliable link is email (see signup_partner.php, and auth_emails which
// enforces one email per account). Matched by email, not user_id.
$stmt = $conn->prepare("SELECT * FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) {
  error_log("[company_dashboard_get.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "PREPARE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();

if (!$partner) {
  http_response_code(404);
  echo json_encode(["ok" => false, "error" => "COMPANY_NOT_FOUND"], JSON_UNESCAPED_UNICODE);
  exit;
}

$partner_id = (int)$partner["id"]; // partners.id — see note below, this is NOT users.id

// ---------------------------------------------------------------------------
// Total Paths / Active Paths
//
// IMPORTANT: company_path_offers.company_id is populated by the admin panel
// (admin_partners.php explicitly selects "p.id AS partner_id ... partners.id")
// using partners.id, NOT users.id. Confirmed against real data: existing
// company_path_offers.company_id values (4,6,7,8) match real partners.id rows,
// not any partner-role users.id (which are all >=56 in this database).
//
// This is different from the runtime company-facing endpoints
// (company_available_paths.php, company_path_playlists.php,
// company_clone_template_playlist.php), which incorrectly query this same
// column using $_SESSION["user_id"] (users.id) — a pre-existing bug outside
// this task's scope, left untouched. Using partners.id here is what actually
// matches the real seeded data.
// ---------------------------------------------------------------------------
$stmtPaths = $conn->prepare("
  SELECT COUNT(*) AS total, COALESCE(SUM(is_active), 0) AS active
  FROM company_path_offers
  WHERE company_id = ?
");
$totalPaths = 0;
$activePaths = 0;
if ($stmtPaths) {
  $stmtPaths->bind_param("i", $partner_id);
  if ($stmtPaths->execute()) {
    $pr = $stmtPaths->get_result()->fetch_assoc();
    $totalPaths = (int)($pr["total"] ?? 0);
    $activePaths = (int)($pr["active"] ?? 0);
  }
}

// ---------------------------------------------------------------------------
// Matched Students — students actually placed on a team for one of this
// company's Phase 3 capstone projects. Unlike company_path_offers, this
// table genuinely uses users.id (confirmed: partner_phase3_projects.php
// queries it with $_SESSION["user_id"], and real rows match real
// partner-role users.id values).
// ---------------------------------------------------------------------------
$stmtMatched = $conn->prepare("
  SELECT COUNT(DISTINCT tm.student_id) AS c
  FROM phase3_team_members tm
  JOIN phase3_teams t ON t.id = tm.team_id
  JOIN partner_phase3_projects p ON p.id = t.project_id
  WHERE p.partner_user_id = ?
");
$matchedStudents = 0;
if ($stmtMatched) {
  $stmtMatched->bind_param("i", $user_id);
  if ($stmtMatched->execute()) {
    $matchedStudents = (int)($stmtMatched->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

// ---------------------------------------------------------------------------
// Applicants — no application/applicant concept exists anywhere in this
// schema (checked phase3_task_assignments, phase3_task_selection, and every
// company/partner table). Returned as a real, honest 0 rather than reusing
// Matched Students or fabricating a number.
// ---------------------------------------------------------------------------
$applicants = 0;

// ---------------------------------------------------------------------------
// AI-extracted job roles / open positions -- the one category of AI-
// extracted data with no existing flat-text home on `partners`, so it gets
// its own small read-only list on company_dashboard.php. Any source
// (company_provided or ai_extracted) is shown; there is currently no
// manual-entry UI for this table, so in practice these are ai_extracted.
// ---------------------------------------------------------------------------
$roles = [];
$stmtRoles = $conn->prepare("
  SELECT role_title, role_level, employment_type, salary_range, benefits, description
  FROM company_roles
  WHERE company_id = ?
  ORDER BY id DESC
");
if ($stmtRoles) {
  $stmtRoles->bind_param("i", $partner_id);
  if ($stmtRoles->execute()) {
    $roles = $stmtRoles->get_result()->fetch_all(MYSQLI_ASSOC);
  }
}

// company_dashboard.php's existing "Services / Technologies / Skills /
// Departments / Hiring Requirements" fields read straight from flat
// `partners` text columns, which AI extraction never populates (it writes
// the structured satellite tables instead) -- lib/company_profile_display.php
// is the shared fallback (also used by lib/company_ai_pipeline.php's
// company-analysis prompt, which had the exact same gap).
$structuredText = qoyne_company_structured_profile_text($conn, $partner_id, $partner);
$servicesDisplay = $structuredText["services"];
$departmentsDisplay = $structuredText["departments"];
$technologiesDisplay = $structuredText["technologies"];
$hiringReqDisplay = $structuredText["hiring_requirements"];
$skillsDisplay = $structuredText["skills"];

echo json_encode([
  "ok" => true,
  "company" => [
    "name"                => $partner["company_name"],
    "industry"            => $partner["industry"],
    "location"            => $partner["location"],
    "size"                => $partner["company_size"],
    "website_url"         => $partner["website_url"],
    "email"               => $partner["email"],
    "phone"               => $partner["phone"],
    "description"         => $partner["description"],
    "status"              => $partner["status"],
    "logo_url"            => $partner["logo_path"] ? "/utbn-backend/" . ltrim($partner["logo_path"], "/") : null,
    "founded_year"        => $partner["founded_year"] !== null ? (int)$partner["founded_year"] : null,
    "company_type"        => $partner["company_type"],
    "services"            => $servicesDisplay,
    "departments"         => $departmentsDisplay,
    "technologies"        => $technologiesDisplay,
    "skills"              => $skillsDisplay,
    "hiring_requirements" => $hiringReqDisplay,
    "languages"           => $partner["languages"],
    "certifications"      => $partner["certifications"],
    "profile_ai_status"      => $partner["profile_ai_status"],
    "profile_ai_error"       => $partner["profile_ai_error"],
    "profile_ai_updated_at"  => $partner["profile_ai_updated_at"],
    "profile_pdf_path"       => $partner["profile_pdf_path"] ? true : false
  ],
  "roles" => $roles,
  "stats" => [
    "total_paths"      => $totalPaths,
    "active_paths"     => $activePaths,
    "applicants"       => $applicants,
    "matched_students" => $matchedStudents
  ]
], JSON_UNESCAPED_UNICODE);
