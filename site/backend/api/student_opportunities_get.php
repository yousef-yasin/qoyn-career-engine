<?php
// utbn-backend/api/student_opportunities_get.php
//
// Phase 3.1/3.2 — Student -> Opportunity discovery (§2.0.6, §6.0). Lists
// every OPEN/MATCHING company_opportunities row under the student's own
// selected path (user_selected_path), ranked by the deterministic score
// computed in lib/opportunity_matching.php, decorated with the card fields
// Phase 3.2 needs (required skills from role_skills — D10 — and the
// student's current selection state). No AI call, no invented number
// (D5/D9) — see lib/opportunity_matching.php's docblock for the full
// scoring notes.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/opportunity_matching.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

[$status, $payload] = qoyne_run_student_opportunity_matches($conn, $student_id);

if ($payload["ok"] ?? false) {
  $roleId = (int)($payload["role_id"] ?? 0);

  // Required skills for the card — role_skills only (D10), top 12 by
  // weight, same convention as student_ai_results.php's missing-skills list.
  $requiredSkills = [];
  if ($roleId > 0) {
    $skillsStmt = $conn->prepare("
      SELECT s.skill_name, rs.weight
      FROM role_skills rs
      JOIN skills s ON s.id = rs.skill_id
      WHERE rs.role_id = ?
      ORDER BY rs.weight DESC, s.skill_name ASC
      LIMIT 12
    ");
    $skillsStmt->bind_param("i", $roleId);
    $skillsStmt->execute();
    $requiredSkills = $skillsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
  }
  $payload["required_skills"] = $requiredSkills;

  // Current selection state (student_opportunity_selections, Phase 3.2).
  $selStmt = $conn->prepare("SELECT opportunity_id FROM student_opportunity_selections WHERE student_id = ? LIMIT 1");
  $selStmt->bind_param("i", $student_id);
  $selStmt->execute();
  $selRow = $selStmt->get_result()->fetch_assoc();
  $selectedOpportunityId = $selRow ? (int)$selRow["opportunity_id"] : null;
  $payload["selected_opportunity_id"] = $selectedOpportunityId;

  if (!empty($payload["opportunities"])) {
    foreach ($payload["opportunities"] as &$opp) {
      $opp["is_selected"] = ($selectedOpportunityId !== null && $opp["opportunity_id"] === $selectedOpportunityId);
    }
    unset($opp);
  }
}

json_out($payload, $status);
