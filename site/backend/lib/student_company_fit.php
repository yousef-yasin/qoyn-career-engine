<?php
/**
 * utbn-backend/lib/student_company_fit.php
 *
 * Student <-> Company career fit, for the student's own already-selected
 * QOYN career path.
 *
 * Candidate companies = every active company (partners.status='active'),
 * NOT gated by company_path_offers. company_path_offers is a separate,
 * admin-curated "which paths is this company approved to recruit
 * team-project students from" relationship (still used elsewhere, e.g.
 * Phase 3 team assignment eligibility) -- it was never meant to gate
 * whether a company can appear here at all, and requiring it meant a
 * company with a complete, real, AI-extracted skill profile (e.g. Estarta)
 * would never appear for any student simply because no admin had also
 * linked it to a path. Every active company is scored via the canonical
 * match function below and shown if it has real overlap; a company with
 * no real skill data, or a genuinely low/no-overlap score, is excluded --
 * never company_path_offers membership.
 *
 * An opportunity, if this company has an OPEN/MATCHING one, is attached as
 * optional, informational data only (opportunity_id/title/status) -- never
 * the gate for visibility.
 *
 * Explicitly NOT used as the company source:
 *  - company_career_path_matches / company_path_matches -- a separate,
 *    AI-adjacent company-level path-classification concept.
 *    company_path_matches is formally deprecated (blueprint D9,
 *    lib/company_ai_pipeline.php qoyne_run_company_path_match() returns
 *    410); company_career_path_matches is a side table off that same
 *    non-canonical path. Neither is read anywhere in this file.
 *  - No location filter of any kind, ever. A company's location
 *    (partners.location / location_governorate / location_area) is
 *    informational only.
 *
 * The match result (skill fit % + role-alignment bonus + matching/missing
 * skills) comes from lib/skill_fit.php::qoyne_compute_student_company_match()
 * -- the ONE canonical function also used by the reverse direction
 * (lib/company_student_fit.php). Implemented exactly once; a given
 * (student, company) pair always produces the identical result regardless
 * of which direction asked.
 */

require_once __DIR__ . '/skill_fit.php';

// A company/student pair with literally zero overlap is excluded rather
// than shown as a fabricated 0% row -- "has relevant overlap" per the
// spec. Kept as a named constant so the bar is easy to find/adjust later,
// not a magic number buried in the sort/filter call.
const QOYNE_STUDENT_COMPANY_MIN_DISPLAY_PERCENT = 0.0;

function qoyne_run_student_company_fit(mysqli $conn, int $student_id): array {
  $userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
  $userStmt->bind_param("i", $student_id);
  $userStmt->execute();
  if (!$userStmt->get_result()->fetch_assoc()) {
    return [404, ["ok" => false, "error" => "STUDENT_NOT_FOUND"]];
  }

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
      "message" => "Select a QOYN career path before viewing company fit."
    ]];
  }
  $pathId = (int)$pathRow["path_id"];
  $pathTitle = (string)$pathRow["path_title"];

  // Every active company is a candidate -- pt.status='active' excludes a
  // suspended account (an account-legitimacy check, not a location or
  // path filter). The most recent OPEN/MATCHING opportunity this company
  // has posted (if any, regardless of path) is attached as optional info.
  $companyStmt = $conn->prepare("
    SELECT pt.id AS company_id, pt.company_name, pt.location AS company_location,
           pt.location_governorate AS company_location_governorate,
           pt.location_area AS company_location_area,
           pt.logo_path AS company_logo_path,
           co.id AS opportunity_id, co.title AS opportunity_title, co.status AS opportunity_status
    FROM partners pt
    LEFT JOIN company_opportunities co ON co.id = (
      SELECT co2.id FROM company_opportunities co2
      WHERE co2.company_id = pt.id AND co2.status IN ('OPEN','MATCHING')
      ORDER BY co2.id DESC LIMIT 1
    )
    WHERE pt.status = 'active'
    ORDER BY pt.company_name ASC, pt.id ASC
  ");
  $companyStmt->execute();
  $companyRows = $companyStmt->get_result()->fetch_all(MYSQLI_ASSOC);

  if (!$companyRows) {
    return [200, [
      "ok" => true, "student_id" => $student_id, "path_id" => $pathId, "path_title" => $pathTitle,
      "companies" => [],
      "message" => "No active companies exist yet."
    ]];
  }

  $companies = [];
  foreach ($companyRows as $o) {
    $companyId = (int)$o["company_id"];
    $fit = qoyne_compute_student_company_match($conn, $student_id, $companyId);

    if ($fit["fit_percent"] <= QOYNE_STUDENT_COMPANY_MIN_DISPLAY_PERCENT) continue;

    $companies[] = array_merge([
      "company_id" => $companyId,
      "company_name" => $o["company_name"],
      // Informational only -- never used to decide whether this company appears.
      "company_location" => $o["company_location"],
      "company_location_governorate" => $o["company_location_governorate"],
      "company_location_area" => $o["company_location_area"],
      // Real uploaded logo only (same partners.logo_path + URL convention
      // api/company_dashboard_get.php already uses) -- null when the
      // company hasn't uploaded one; the frontend falls back to a plain
      // letter avatar, never a fabricated/generic logo.
      "company_logo_url" => $o["company_logo_path"] ? "/utbn-backend/" . ltrim($o["company_logo_path"], "/") : null,
      // Optional -- null when this company has no open opportunity right now.
      "opportunity_id" => $o["opportunity_id"] !== null ? (int)$o["opportunity_id"] : null,
      "opportunity_title" => $o["opportunity_title"],
      "opportunity_status" => $o["opportunity_status"],
    ], $fit);
  }

  // Highest real fit first; ties broken by company name for a stable,
  // reproducible order. Never sorted or filtered by location.
  usort($companies, function ($a, $b) {
    if ($a["fit_percent"] !== $b["fit_percent"]) return $b["fit_percent"] <=> $a["fit_percent"];
    return strcmp($a["company_name"], $b["company_name"]);
  });

  return [200, [
    "ok" => true,
    "student_id" => $student_id,
    "path_id" => $pathId,
    "path_title" => $pathTitle,
    "companies" => $companies,
  ]];
}
