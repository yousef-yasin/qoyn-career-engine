<?php
/**
 * utbn-backend/lib/company_profile_display.php
 *
 * Shared "structured data -> human-readable text" bridge for a company's
 * Services / Departments / Technologies / Skills / Hiring Requirements.
 *
 * Root cause this file fixes: AI extraction (lib/company_profile_ai_extraction.php)
 * writes these five categories into structured satellite tables
 * (company_services, company_departments, company_technologies,
 * company_technical_skills + company_soft_skills, company_hiring_requirements)
 * -- it deliberately never writes the old flat `partners.services` /
 * `partners.departments` / `partners.technologies` / `partners.skills` /
 * `partners.hiring_requirements` text columns (those five categories have
 * no scalar equivalent; only company_name/description/industry/etc. do).
 * Two different call sites each independently needed a joined, readable
 * version of the same structured data (api/company_dashboard_get.php's
 * display fallback, and lib/company_ai_pipeline.php's qoyne_run_company_analysis()
 * prompt, which was reading the never-populated flat columns and reporting
 * false gaps like "No skills listed" for a company with 30+ real
 * structured skills). This is the single, shared implementation both use --
 * fixing the underlying data-source mismatch once, not duplicating the
 * join logic a second time or patching either call site in isolation.
 *
 * The flat `partners` column always wins when it has a real value (a
 * legacy/manually-entered company keeps showing exactly what it typed);
 * this is purely a fallback for when it's empty.
 */

function qoyne_company_joined_column(mysqli $conn, int $companyId, string $table, string $col): ?string {
  $stmt = $conn->prepare("SELECT {$col} AS v FROM {$table} WHERE company_id = ? ORDER BY id ASC");
  if (!$stmt) return null;
  $stmt->bind_param("i", $companyId);
  if (!$stmt->execute()) return null;
  $vals = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), "v");
  $vals = array_values(array_filter(array_map("trim", $vals), fn($v) => $v !== ""));
  return $vals ? implode("\n", $vals) : null;
}

/**
 * Skills specifically: technical (company_technical_skills, joined to the
 * canonical skills catalog for a display name) + soft (company_soft_skills,
 * already raw text) combined -- the same two sources lib/skill_fit.php and
 * company_dashboard.php's Job Roles card already read for matching/display.
 */
function qoyne_company_joined_skills(mysqli $conn, int $companyId): ?string {
  $techNames = [];
  $stmtTech = $conn->prepare("SELECT s.skill_name FROM company_technical_skills cts JOIN skills s ON s.id = cts.skill_id WHERE cts.company_id = ? ORDER BY cts.weight DESC, s.skill_name ASC");
  if ($stmtTech) {
    $stmtTech->bind_param("i", $companyId);
    if ($stmtTech->execute()) $techNames = array_column($stmtTech->get_result()->fetch_all(MYSQLI_ASSOC), "skill_name");
  }
  $softNames = [];
  $stmtSoft = $conn->prepare("SELECT skill_name FROM company_soft_skills WHERE company_id = ? ORDER BY id ASC");
  if ($stmtSoft) {
    $stmtSoft->bind_param("i", $companyId);
    if ($stmtSoft->execute()) $softNames = array_column($stmtSoft->get_result()->fetch_all(MYSQLI_ASSOC), "skill_name");
  }
  $allNames = array_values(array_unique(array_merge($techNames, $softNames)));
  return $allNames ? implode("\n", $allNames) : null;
}

/**
 * Returns the five categories as flat-column-first, structured-table-
 * fallback text, ready to display or drop into a prompt. $partner must be
 * the full `partners` row (associative array) for this company.
 */
function qoyne_company_structured_profile_text(mysqli $conn, int $companyId, array $partner): array {
  return [
    "services"            => $partner["services"] ?: qoyne_company_joined_column($conn, $companyId, "company_services", "service_name"),
    "departments"         => $partner["departments"] ?: qoyne_company_joined_column($conn, $companyId, "company_departments", "department_name"),
    "technologies"        => $partner["technologies"] ?: qoyne_company_joined_column($conn, $companyId, "company_technologies", "technology_name"),
    "skills"              => $partner["skills"] ?: qoyne_company_joined_skills($conn, $companyId),
    "hiring_requirements" => $partner["hiring_requirements"] ?: qoyne_company_joined_column($conn, $companyId, "company_hiring_requirements", "requirement_text"),
  ];
}
