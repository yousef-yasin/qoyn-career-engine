<?php
// utbn-backend/api/company_results_get.php
//
// Sprint 5 Phase 6 — read-only results for the Company Results Dashboard.
// Returns the latest company_ai_analysis (Phase 3), the company's active
// company_path_offers (never the deprecated company_path_matches table),
// and its live Company -> Student Career Fit matches with real
// progress/skills for the logged-in partner's own company. Never triggers
// a new Gemini call itself — purely reads what Phase 3 already saved plus
// live, always-fresh path/skill matching.
//
// Company profile summary is deliberately NOT duplicated here — the
// frontend calls the existing company_dashboard_get.php for that, reused
// as-is.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_progress.php'; // same helper Phase 5 uses
require_once __DIR__ . '/../lib/company_recruitment.php'; // Integration Phase 2
require_once __DIR__ . '/../lib/company_student_fit.php'; // live Company -> Student Career Fit (replaces deprecated company_student_matches generation)
require_once __DIR__ . '/../lib/company_path_matching.php'; // live, deterministic Company -> Career Path fit (real technical skills/roles/technologies -- not the admin-curated company_path_offers list)
require_once __DIR__ . '/avatar_helper.php'; // same student_profiles.avatar_path source every other page reads

header('Content-Type: application/json; charset=utf-8');

function fail($code, $error, $extra = []) {
  http_response_code($code);
  echo json_encode(array_merge(["ok" => false, "error" => $error], $extra), JSON_UNESCAPED_UNICODE);
  exit;
}

if (!isset($_SESSION["user_id"])) {
  fail(401, "NOT_LOGGED_IN");
}
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") {
  fail(403, "FORBIDDEN");
}

$email = (string)($_SESSION["email"] ?? "");

// Same email-match lookup as every other company_*.php endpoint.
$stmt = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) { error_log("[company_results_get.php] PREPARE_FAILED: " . $conn->error); fail(500, "PREPARE_FAILED"); }
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();
if (!$partner) {
  fail(404, "COMPANY_NOT_FOUND");
}
$company_id = (int)$partner["id"];

// ---------------------------------------------------------------------------
// Latest company_ai_analysis (Phase 3) — read-only.
// ---------------------------------------------------------------------------
$analysisStmt = $conn->prepare("
  SELECT id, analysis_json, ai_model, created_at
  FROM company_ai_analysis
  WHERE company_id = ?
  ORDER BY created_at DESC
  LIMIT 1
");
$analysisStmt->bind_param("i", $company_id);
$analysisStmt->execute();
$analysisRow = $analysisStmt->get_result()->fetch_assoc();

$latestAnalysis = null;
if ($analysisRow) {
  $decoded = json_decode((string)$analysisRow["analysis_json"], true);
  if (is_array($decoded)) {
    $latestAnalysis = [
      "id"                          => (int)$analysisRow["id"],
      "ai_model"                    => $analysisRow["ai_model"],
      "created_at"                  => $analysisRow["created_at"],
      "summary"                     => $decoded["summary"] ?? null,
      "strengths"                   => $decoded["strengths"] ?? [],
      "gaps"                        => $decoded["gaps"] ?? [],
      "focus_areas"                 => $decoded["focus_areas"] ?? [],
      "student_fit"                 => $decoded["student_fit"] ?? null,
      "profile_completeness_notes"  => $decoded["profile_completeness_notes"] ?? null
    ];
  }
}

// ---------------------------------------------------------------------------
// Company -> Student Career Fit (live, deterministic) — replaces the
// deprecated company_student_matches generation pipeline entirely.
// Students whose selected path matches one of this company's active
// company_path_offers, real company_technical_skills vs real user_skills
// weighted fit (lib/skill_fit.php, the same formula the student-side
// Career Fit uses) — recomputed on every request, never stored/cached.
// No opportunity or application required, no location filter.
// ---------------------------------------------------------------------------
[, $fitBody] = qoyne_run_company_student_fit($conn, $company_id);
$studentRows = $fitBody["students"] ?? [];
$hasActivePath = $fitBody["has_active_path"] ?? false;

// "Matched Learning Paths" -- real, deterministic Company <-> Career Path
// fit (lib/company_path_matching.php), computed live on every request
// (same "never stored/cached, always fresh" philosophy as the Company ->
// Student fit above) from the company's actual structured technical
// skills/technologies/roles -- NOT the admin-curated company_path_offers
// list (that stays the correct gate for Matched Students below; it answers
// a different question -- "which paths is this company approved to
// recruit from" -- not "how well does this company's real profile fit
// each published path", which is what this panel's own header promises).
// Never company_path_matches either (deprecated, blueprint D9).
// A company with zero real technical skills has nothing to score against
// any path -- an honest empty state, never a wall of fabricated 0% cards.
$skillCountStmt = $conn->prepare("SELECT COUNT(*) AS c FROM company_technical_skills WHERE company_id = ?");
$skillCountStmt->bind_param("i", $company_id);
$skillCountStmt->execute();
$hasCompanySkillData = (int)($skillCountStmt->get_result()->fetch_assoc()["c"] ?? 0) > 0;

$rawPathMatches = [];
if ($hasCompanySkillData) {
  [, $pathMatchBody] = qoyne_run_company_career_path_matches($conn, $company_id);
  $rawPathMatches = $pathMatchBody["matches"] ?? [];
  usort($rawPathMatches, fn($a, $b) => $b["coverage_score"] <=> $a["coverage_score"]);
}
$pathMatches = array_map(function ($m) {
  return [
    "path_id"         => $m["path_id"],
    "title"           => $m["path_title"],
    "role_key"        => $m["role_key"],
    "role_name"       => $m["role_name"],
    "match_score"      => $m["coverage_score"],
    "matched_skills"   => $m["matched_skills"],
    "missing_skills"   => $m["missing_skills"],
    "role_alignment"   => $m["role_alignment"],
    "fit_label"        => $m["fit_label"],
    "reason"           => $m["reason"],
    // Rendered as small pills on the existing path card -- top matched
    // skills only, capped for display; the full list is in matched_skills.
    "tags"             => array_slice($m["matched_skills"], 0, 6),
  ];
}, $rawPathMatches);

$studentIds = array_map(fn($r) => (int)$r["student_id"], $studentRows);
$progressByStudent = qoyne_student_progress_and_skills($conn, $studentIds);
$recruitmentByStudent = qoyne_get_recruitment_statuses($conn, $company_id, $studentIds); // Integration Phase 2

$studentMatches = [];
foreach ($studentRows as $r) {
  $sid = (int)$r["student_id"];
  $progress = $progressByStudent[$sid] ?? null;
  $recruitment = $recruitmentByStudent[$sid] ?? null;
  $studentMatches[] = [
    "student_id"                    => $sid,
    "name"                          => $r["name"] ?? ($progress["name"] ?? null),
    "avatar_url"                    => qoyn_avatar_url(qoyn_get_avatar_path($conn, $sid)),
    "path_id"                       => $r["path_id"],
    "path_title"                    => $r["path_title"],
    "fit_percent"                   => $r["fit_percent"],
    "skill_fit_percent"             => $r["skill_fit_percent"],
    "role_alignment_bonus_applied"  => $r["role_alignment_bonus_applied"],
    "has_company_skills_data"       => $r["has_company_skills_data"],
    "matching_skills"               => $r["matching_skills"],
    "missing_skills"                => $r["missing_skills"],
    "matching_skill_count"          => $r["matching_skill_count"],
    "missing_skill_count"           => $r["missing_skill_count"],
    "student_location_governorate"  => $r["student_location_governorate"],
    "student_location_area"         => $r["student_location_area"],
    "recruitment_status" => $recruitment ? $recruitment["status"] : null,
    "progress"     => $progress ? [
      "summary"       => qoyne_student_progress_summary($progress),
      "level_label"   => $progress["level_label"],
      "phase2_ready"  => $progress["phase2_ready"],
      "phase3_ready"  => $progress["phase3_ready"],
      "phase2_passed" => $progress["phase2_passed"],
      "phase2_total"  => $progress["phase2_total"],
      "phase3_passed" => $progress["phase3_passed"],
      "phase3_total"  => $progress["phase3_total"]
    ] : null
  ];
}

echo json_encode([
  "ok" => true,
  "company_id" => $company_id,
  "latest_analysis" => $latestAnalysis,
  "path_matches" => $pathMatches,
  "student_matches" => $studentMatches,
  "has_active_path" => $hasActivePath
], JSON_UNESCAPED_UNICODE);
exit;
