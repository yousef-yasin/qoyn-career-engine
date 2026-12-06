<?php
/**
 * utbn-backend/lib/opportunity_matching.php
 *
 * Phase 3.1 Foundation — Student <-> Opportunity deterministic matching
 * (PHASE3_MASTER_BLUEPRINT.md §2.0.6, decisions D4/D5/D9/D10, all APPROVED
 * §12).
 *
 * Reuses, does not duplicate:
 *  - lib/rank_aggregation.php's qoyne_reciprocal_rank_fusion() /
 *    qoyne_rank_from_values() / qoyne_fit_label_from_position() — the exact
 *    same deterministic RRF machinery Phase 1's qoyne_run_career_recommendation()
 *    uses, applied per-opportunity instead of per-role, per the blueprint's
 *    own instruction.
 *  - lib/student_ai_pipeline.php's qoyne_count_role_skill_mentions() — same
 *    role_skills-based evidence-overlap signal Phase 1 already computes.
 *  - student_skill_gaps.coverage_score — Phase 1's real, already-computed
 *    skill-coverage percentage (role_skills vs user_skills), reused
 *    verbatim as the displayed match percentage, never recomputed or
 *    invented here (same discipline as qoyne_run_career_recommendation's
 *    own match_score field).
 *
 * D4: reads only Phase 1's evidence-based student tables (student_skill_gaps,
 * student_profile_projects, experiences) — never user_selected_role or
 * free-text user_skills directly.
 * D10: required skills come only from role_skills (567 ESCO rows), never
 * role_required_skills (the sparse 7-row table).
 * D5/D9: every number here is arithmetic over real stored data. No AI call
 * is made anywhere in this file — `reason` is deterministic generated text,
 * not an LLM explanation (that optional layer, matching
 * qoyne_run_career_recommendation's "explain, never compute" Gemini step,
 * is intentionally deferred past Phase 3.1 — see PHASE3_1 implementation
 * notes).
 *
 * Known, intentional Phase 3.1 characteristic: an Opportunity's required
 * skills are still sourced from its path's role_skills (no per-opportunity
 * task decomposition exists yet — that arrives once an Opportunity is
 * committed and the existing architect runs, out of this phase's scope).
 * Opportunities that share a path therefore currently tie on both the
 * skill and evidence channels and are ordered by ascending opportunity_id
 * as the deterministic tie-break — not a bug, a direct, documented
 * consequence of §2.0.6's own note ("...or from the path's role_skills
 * before decomposition exists yet"). Once per-opportunity skills exist,
 * this same function differentiates them automatically, with no code
 * change required here.
 */

require_once __DIR__ . '/rank_aggregation.php';
require_once __DIR__ . '/student_ai_pipeline.php';

const QOYNE_OPPORTUNITY_RRF_ALGORITHM_VERSION = 'opportunity_rrf_v1';

/**
 * @return array{0:int,1:array} [http_status, payload]
 */
function qoyne_run_student_opportunity_matches(mysqli $conn, int $student_id): array {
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
      "message" => "Student has not selected a QOYN career path yet."
    ]];
  }
  $pathId = (int)$pathRow["path_id"];
  $roleKey = (string)$pathRow["role_key"];
  $pathTitle = (string)$pathRow["path_title"];

  $roleStmt = $conn->prepare("SELECT id, role_name FROM career_roles WHERE role_key = ? LIMIT 1");
  $roleStmt->bind_param("s", $roleKey);
  $roleStmt->execute();
  $roleRow = $roleStmt->get_result()->fetch_assoc();
  if (!$roleRow) {
    return [500, ["ok" => false, "error" => "ROLE_NOT_FOUND", "message" => "Selected path's role_key does not match any career_roles row."]];
  }
  $roleId = (int)$roleRow["id"];
  $roleName = (string)$roleRow["role_name"];

  $gapStmt = $conn->prepare("SELECT coverage_score FROM student_skill_gaps WHERE student_id = ? AND role_id = ? LIMIT 1");
  $gapStmt->bind_param("ii", $student_id, $roleId);
  $gapStmt->execute();
  $gapRow = $gapStmt->get_result()->fetch_assoc();
  if (!$gapRow) {
    return [409, [
      "ok" => false, "error" => "NO_SKILL_GAP_ANALYSIS",
      "message" => "Run the Skill Gap Analysis pipeline for this student before requesting opportunity matches."
    ]];
  }
  $coverageScore = (float)$gapRow["coverage_score"];

  $oppStmt = $conn->prepare("
    SELECT co.id, co.company_id, co.title, co.description, co.deliverables,
           co.constraints_text, co.status, p.company_name
    FROM company_opportunities co
    JOIN partners p ON p.id = co.company_id
    WHERE co.path_id = ? AND co.status IN ('OPEN','MATCHING')
    ORDER BY co.id
  ");
  $oppStmt->bind_param("i", $pathId);
  $oppStmt->execute();
  $opportunities = $oppStmt->get_result()->fetch_all(MYSQLI_ASSOC);
  if (!$opportunities) {
    return [200, [
      "ok" => true, "student_id" => $student_id, "path_id" => $pathId, "path_title" => $pathTitle,
      "role_id" => $roleId, "role_key" => $roleKey, "role_name" => $roleName, "opportunities" => [],
      "message" => "No open opportunities for this path yet."
    ]];
  }

  $opportunityIds = array_map(fn($o) => (int)$o["id"], $opportunities);

  // ---- Channel 1: skill — reused verbatim from student_skill_gaps.coverage_score ----
  $skillValues = [];
  foreach ($opportunityIds as $oid) $skillValues[$oid] = $coverageScore;
  $skillList = qoyne_rank_from_values($skillValues);

  // ---- Channel 2: evidence — declared projects + work experience vs role_skills (D10) ----
  $evidenceText = '';
  $projStmt = $conn->prepare("SELECT description, technologies_text FROM student_profile_projects WHERE student_id = ?");
  $projStmt->bind_param("i", $student_id);
  $projStmt->execute();
  foreach ($projStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
    $evidenceText .= ' ' . ($p["description"] ?? '') . ' ' . ($p["technologies_text"] ?? '');
  }
  $expStmt = $conn->prepare("SELECT description, role_title FROM experiences WHERE user_id = ?");
  $expStmt->bind_param("i", $student_id);
  $expStmt->execute();
  foreach ($expStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $e) {
    $evidenceText .= ' ' . ($e["description"] ?? '') . ' ' . ($e["role_title"] ?? '');
  }
  $evidenceCountByRole = qoyne_count_role_skill_mentions($conn, [$roleId], strtolower($evidenceText));
  $evidenceCount = $evidenceCountByRole[$roleId] ?? 0;
  $evidenceValues = [];
  foreach ($opportunityIds as $oid) $evidenceValues[$oid] = $evidenceCount;
  $evidenceList = qoyne_rank_from_values($evidenceValues);

  // ---- Reproducible aggregation (opportunity_rrf_v1, fixed k=60) ----
  $rrfScores = qoyne_reciprocal_rank_fusion([
    'skill' => $skillList,
    'evidence' => $evidenceList,
  ]);

  $position = 0;
  $finalRanking = [];
  $n = count($opportunities);
  foreach ($opportunities as $o) {
    $oid = (int)$o["id"];
    $position++;
    $reason = sprintf(
      "%.2f%% skill coverage for %s (role %s), ranked #%d of %d open opportunities in your selected %s path.",
      $coverageScore, $roleName, $roleKey, $position, $n, $pathTitle
    );
    $finalRanking[$oid] = [
      "opportunity_id" => $oid,
      "company_id" => (int)$o["company_id"],
      "company_name" => $o["company_name"],
      "title" => $o["title"],
      "description" => $o["description"],
      "deliverables" => $o["deliverables"],
      "constraints_text" => $o["constraints_text"],
      "status" => $o["status"],
      "coverage_score" => round($coverageScore, 2),
      "rrf_score" => round($rrfScores[$oid] ?? 0.0, 6),
      "evidence_skill_mentions" => $evidenceCount,
      "rank_position" => $position,
      "total_candidates" => $n,
      "fit_label" => qoyne_fit_label_from_position($position),
      "reason" => $reason,
    ];
  }

  $upsertStmt = $conn->prepare("
    INSERT INTO student_opportunity_matches
      (student_id, opportunity_id, coverage_score, rrf_score, fit_label, algorithm_version, reason, ai_model)
    VALUES (?, ?, ?, ?, ?, ?, ?, NULL)
    ON DUPLICATE KEY UPDATE
      coverage_score = VALUES(coverage_score), rrf_score = VALUES(rrf_score),
      fit_label = VALUES(fit_label), algorithm_version = VALUES(algorithm_version),
      reason = VALUES(reason)
  ");
  if (!$upsertStmt) { error_log("[opportunity_matching.php] PREPARE_FAILED_UPSERT: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED_UPSERT"]]; }

  $algoVersion = QOYNE_OPPORTUNITY_RRF_ALGORITHM_VERSION;
  $conn->begin_transaction();
  try {
    foreach ($finalRanking as $oid => $r) {
      $upsertStmt->bind_param(
        "iiddsss",
        $student_id, $oid, $r["coverage_score"], $r["rrf_score"], $r["fit_label"], $algoVersion, $r["reason"]
      );
      if (!$upsertStmt->execute()) throw new Exception("UPSERT_FAILED: " . $upsertStmt->error);
    }
    $conn->commit();
  } catch (Exception $e) {
    $conn->rollback();
    error_log("[opportunity_matching.php] SAVE_FAILED: " . $e->getMessage());
    return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
  }

  return [200, [
    "ok" => true,
    "student_id" => $student_id,
    "path_id" => $pathId,
    "path_title" => $pathTitle,
    "role_id" => $roleId,
    "role_key" => $roleKey,
    "role_name" => $roleName,
    "algorithm_version" => $algoVersion,
    "opportunities" => array_values($finalRanking),
  ]];
}
