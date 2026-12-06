<?php
/**
 * utbn-backend/lib/company_student_fit.php
 *
 * Company <-> Student career fit -- the exact reverse direction of
 * lib/student_company_fit.php, sharing the SAME canonical match function
 * (lib/skill_fit.php::qoyne_compute_student_company_match()), so a given
 * (student, company) pair always produces byte-identical results
 * regardless of which direction asked.
 *
 * Candidates = every student (users WHERE role='student'), NOT gated by
 * company_path_offers / user_selected_path. A student does not need to
 * have selected a path this company happens to be offered on to be
 * considered -- the canonical match function already folds in a
 * role-alignment bonus when the student HAS a selected path whose role
 * matches one of this company's posted job roles, and degrades cleanly
 * (skill-only score) when they don't. Requiring company_path_offers meant
 * a company with a complete, real, AI-extracted skill profile (e.g.
 * Estarta) would show zero matched students until an admin separately
 * linked it to a path -- an unrelated, admin-curated relationship that
 * was never meant to gate automatic matching.
 *
 * A company with no real company_technical_skills data at all returns an
 * empty, honest result immediately (never a wall of fabricated 0% rows).
 *
 * Explicitly NOT used:
 *  - company_path_matches / qoyne_run_company_path_match() (410,
 *    deprecated, blueprint D9).
 *  - company_student_matches as a generation source -- that table's own
 *    generator (qoyne_run_company_student_match()) is the same kind of
 *    dead, 410-returning pipeline. This file replaces it with a live,
 *    deterministic computation; it does not read or write
 *    company_student_matches at all.
 */

require_once __DIR__ . '/skill_fit.php';

function qoyne_run_company_student_fit(mysqli $conn, int $company_id): array {
  $companyStmt = $conn->prepare("SELECT id, company_name FROM partners WHERE id = ? LIMIT 1");
  $companyStmt->bind_param("i", $company_id);
  $companyStmt->execute();
  $companyRow = $companyStmt->get_result()->fetch_assoc();
  if (!$companyRow) {
    return [404, ["ok" => false, "error" => "COMPANY_NOT_FOUND"]];
  }

  // Same "no real skill data -> honest empty state, never a fabricated
  // wall of 0% cards" rule already used for this company's Matched
  // Learning Paths panel (api/company_results_get.php).
  $skillCountStmt = $conn->prepare("SELECT COUNT(*) AS c FROM company_technical_skills WHERE company_id = ?");
  $skillCountStmt->bind_param("i", $company_id);
  $skillCountStmt->execute();
  $hasCompanySkillData = (int)($skillCountStmt->get_result()->fetch_assoc()["c"] ?? 0) > 0;

  if (!$hasCompanySkillData) {
    return [200, [
      "ok" => true, "company_id" => $company_id,
      "students" => [],
      "has_company_skill_data" => false,
      // Kept for frontend backward-compatibility (previously meant "has an
      // approved company_path_offers row"); now means the same thing this
      // response's own has_company_skill_data means -- one real signal,
      // not two.
      "has_active_path" => false,
      "active_paths" => [],
      "message" => "This company has no technical skills on record yet."
    ]];
  }

  // Every student is a candidate; their selected path (if any) is fetched
  // for display only -- never a filter. qoyne_compute_student_company_match()
  // folds the role-alignment bonus in when applicable and degrades cleanly
  // to a pure skill-based score otherwise.
  $studentStmt = $conn->query("
    SELECT u.id AS student_id, u.full_name,
           u.location_governorate AS student_location_governorate,
           u.location_area AS student_location_area,
           usp.path_id, lp.title AS path_title
    FROM users u
    LEFT JOIN user_selected_path usp ON usp.user_id = u.id
    LEFT JOIN learning_paths lp ON lp.id = usp.path_id
    WHERE u.role = 'student'
    ORDER BY u.full_name ASC
  ");
  $studentRows = $studentStmt ? $studentStmt->fetch_all(MYSQLI_ASSOC) : [];

  if (!$studentRows) {
    return [200, [
      "ok" => true, "company_id" => $company_id,
      "students" => [],
      "has_company_skill_data" => true,
      "has_active_path" => true,
      "active_paths" => [],
      "message" => "No students exist yet."
    ]];
  }

  $students = [];
  foreach ($studentRows as $s) {
    $studentId = (int)$s["student_id"];
    $fit = qoyne_compute_student_company_match($conn, $studentId, $company_id);

    if ($fit["fit_percent"] <= 0) continue;

    $students[] = array_merge([
      "student_id" => $studentId,
      "name" => $s["full_name"],
      "path_id" => $s["path_id"] !== null ? (int)$s["path_id"] : null,
      "path_title" => $s["path_title"],
      // Informational only -- never used to decide whether this student appears.
      "student_location_governorate" => $s["student_location_governorate"],
      "student_location_area" => $s["student_location_area"],
    ], $fit);
  }

  // Highest real fit first; ties broken by name for a stable order. Never
  // sorted or filtered by location.
  usort($students, function ($a, $b) {
    if ($a["fit_percent"] !== $b["fit_percent"]) return $b["fit_percent"] <=> $a["fit_percent"];
    return strcmp((string)$a["name"], (string)$b["name"]);
  });

  return [200, [
    "ok" => true,
    "company_id" => $company_id,
    "students" => $students,
    "has_company_skill_data" => true,
    "has_active_path" => true,
    "active_paths" => [],
  ]];
}
