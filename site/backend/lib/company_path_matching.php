<?php
/**
 * utbn-backend/lib/company_path_matching.php
 *
 * Deterministic Company <-> QOYN Career Path matching. Replaces the
 * deprecated, Gemini-invented company_path_matches /
 * qoyne_run_company_path_match() (D9, lib/company_ai_pipeline.php) with a
 * scoring method that is arithmetic over real stored data only -- no AI
 * call anywhere in this file, mirroring lib/opportunity_matching.php's
 * exact discipline for student<->opportunity matching (same file reused
 * below, not re-derived).
 *
 * Reuses, does not duplicate:
 *  - lib/rank_aggregation.php's qoyne_reciprocal_rank_fusion() /
 *    qoyne_rank_from_values() / qoyne_fit_label_from_position() -- the
 *    same deterministic RRF machinery Phase 1 and Phase 3.1 both already
 *    use, applied per-career-role here.
 *  - lib/student_ai_pipeline.php's qoyne_count_role_skill_mentions() --
 *    same role_skills-name-in-text evidence signal, applied against the
 *    company's own structured free-text fields instead of a student's.
 *  - student_skill_gaps' own coverage formula (weighted covered / weighted
 *    total over role_skills), reused verbatim against
 *    company_technical_skills instead of user_skills -- same math, same
 *    source table (role_skills), different subject.
 *
 * Input: company_technical_skills (lib/company_profile_intake.php /
 * lib/company_profile_ai_extraction.php) -- provenance-blind: this
 * function does not care whether a row's source is 'company_provided' or
 * 'ai_extracted', only that the skill_id exists. This is what makes it
 * impossible for the AI extraction step to directly set a score: the
 * extraction step can only add or remove which skills are *present*, at a
 * fixed weight (3) it never controls -- the score itself is always
 * recomputed by this file's own fixed arithmetic.
 *
 * Output: company_career_path_matches (new table -- company_path_matches
 * itself and qoyne_run_company_path_match() are left exactly as they are,
 * still deprecated, never written to by this file).
 */

require_once __DIR__ . '/rank_aggregation.php';
require_once __DIR__ . '/student_ai_pipeline.php'; // qoyne_count_role_skill_mentions()
require_once __DIR__ . '/skill_fit.php'; // qoyne_roles_similar() -- same role-title fuzzy match already used for the student<->company role-alignment bonus, reused here for company<->path role alignment

const QOYNE_COMPANY_PATH_RRF_ALGORITHM_VERSION = 'company_path_rrf_v1';

/**
 * @return array{0:int,1:array} [http_status, body]
 */
function qoyne_run_company_career_path_matches(mysqli $conn, int $companyId): array {
    $partnerStmt = $conn->prepare("SELECT id, company_name FROM partners WHERE id = ? LIMIT 1");
    if (!$partnerStmt) { error_log("[company_path_matching.php] PREPARE_FAILED: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED"]]; }
    $partnerStmt->bind_param("i", $companyId);
    $partnerStmt->execute();
    $partner = $partnerStmt->get_result()->fetch_assoc();
    if (!$partner) return [404, ["ok" => false, "error" => "COMPANY_NOT_FOUND"]];

    $roles = $conn->query("SELECT id, role_key, role_name FROM career_roles ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    if (!$roles) {
        return [200, ["ok" => true, "company_id" => $companyId, "matches" => [], "message" => "No career roles defined to evaluate against."]];
    }
    $roleIds = array_map(fn($r) => (int)$r["id"], $roles);

    // ---- Channel 1: skill coverage -- company_technical_skills vs
    // role_skills, same weighted-coverage formula student_skill_gaps uses
    // (lib/student_ai_pipeline.php qoyne_run_skill_gap_analysis()), but
    // membership is a fuzzy NAME match (qoyne_skill_names_similar(),
    // lib/skill_fit.php) rather than exact skill_id equality. role_skills
    // is built entirely from the ESCO catalog ("identify ICT system
    // weaknesses", "penetration testing tool"); an AI-extracted company
    // skill ("Penetration Testing") almost never exact-string-matches that
    // vocabulary even when it's clearly the same real-world skill, so a
    // strict ID-membership test silently scored every AI-extracted profile
    // near zero regardless of real overlap. This does not change how
    // skills are resolved/stored anywhere (qoyne_resolve_or_create_skill()
    // is untouched) -- only how this one coverage calculation decides
    // "does the company have this role_skill", so nothing else in the app
    // is affected.
    $companySkillNames = array_column(
        $conn->query("
            SELECT s.skill_name FROM company_technical_skills cts JOIN skills s ON s.id = cts.skill_id
            WHERE cts.company_id = " . (int)$companyId . "
        ")->fetch_all(MYSQLI_ASSOC),
        "skill_name"
    );

    $coverageByRole = [];
    $matchedSkillsByRole = [];
    $missingSkillsByRole = [];
    foreach ($roles as $role) {
        $roleId = (int)$role["id"];

        $roleSkillsStmt = $conn->prepare("
            SELECT s.skill_name, rs.weight FROM role_skills rs JOIN skills s ON s.id = rs.skill_id
            WHERE rs.role_id = ?
            ORDER BY rs.weight DESC, s.skill_name ASC
        ");
        $roleSkillsStmt->bind_param("i", $roleId);
        $roleSkillsStmt->execute();
        $roleSkillRows = $roleSkillsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $totalWeight = 0.0;
        $coveredWeight = 0.0;
        $matched = [];
        $missing = [];
        foreach ($roleSkillRows as $rs) {
            $weight = (float)$rs["weight"];
            $totalWeight += $weight;
            $isCovered = false;
            foreach ($companySkillNames as $companySkillName) {
                if (qoyne_skill_names_similar($rs["skill_name"], $companySkillName)) { $isCovered = true; break; }
            }
            if ($isCovered) { $coveredWeight += $weight; $matched[] = $rs["skill_name"]; }
            else { $missing[] = $rs["skill_name"]; }
        }

        $coverageByRole[$roleId] = $totalWeight > 0 ? round(($coveredWeight / $totalWeight) * 100, 2) : 0.0;
        $matchedSkillsByRole[$roleId] = $matched;
        $missingSkillsByRole[$roleId] = $missing;
    }
    $skillList = qoyne_rank_from_values($coverageByRole);

    // ---- Role alignment: does this company have a posted job role
    // (company_roles.role_title) that fuzzy-matches the career role's
    // name? Same deterministic text-similarity helper the student<->company
    // role-alignment bonus already uses (lib/skill_fit.php) -- computed
    // once here, not per path, since it only depends on company_roles. ----
    $companyRoleTitles = array_column(
        $conn->query("SELECT role_title FROM company_roles WHERE company_id = " . (int)$companyId)->fetch_all(MYSQLI_ASSOC),
        "role_title"
    );
    $roleAlignmentByRole = [];
    foreach ($roles as $role) {
        $roleId = (int)$role["id"];
        $aligned = false;
        foreach ($companyRoleTitles as $title) {
            if (qoyne_roles_similar($role["role_name"], (string)$title)) { $aligned = true; break; }
        }
        $roleAlignmentByRole[$roleId] = $aligned;
    }

    // ---- Channel 2: evidence -- role_skills' own skill names mentioned in
    // the company's structured free-text fields (services/departments/roles/
    // technologies/soft skills descriptions), same detection function the
    // student<->opportunity matcher already uses ----
    $evidenceText = '';
    foreach (['company_services' => 'description', 'company_departments' => 'description',
              'company_roles' => 'description', 'company_soft_skills' => 'description'] as $table => $col) {
        $stmt = $conn->prepare("SELECT {$col} AS txt FROM {$table} WHERE company_id = ?");
        $stmt->bind_param("i", $companyId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $evidenceText .= ' ' . ($row["txt"] ?? '');
        }
    }
    $techStmt = $conn->prepare("SELECT technology_name FROM company_technologies WHERE company_id = ?");
    $techStmt->bind_param("i", $companyId);
    $techStmt->execute();
    foreach ($techStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $evidenceText .= ' ' . ($row["technology_name"] ?? '');
    }
    $evidenceByRole = qoyne_count_role_skill_mentions($conn, $roleIds, strtolower($evidenceText));
    $evidenceList = qoyne_rank_from_values($evidenceByRole);

    // ---- Reproducible aggregation (company_path_rrf_v1, fixed k=60) ----
    $rrfScores = qoyne_reciprocal_rank_fusion([
        'skill' => $skillList,
        'evidence' => $evidenceList,
    ]);

    // ---- Every PUBLISHED learning_path gets its owning role's score --
    // paths sharing a role_key tie on both channels and share a rank
    // position, same documented, intentional characteristic
    // lib/opportunity_matching.php already has for opportunities sharing
    // a path (deterministic tie-break: ascending path id) ----
    $pathsStmt = $conn->query("SELECT id AS path_id, role_key, title FROM learning_paths WHERE is_published=1 AND is_deleted=0 ORDER BY id");
    $paths = $pathsStmt ? $pathsStmt->fetch_all(MYSQLI_ASSOC) : [];

    $roleByKey = [];
    foreach ($roles as $r) $roleByKey[$r["role_key"]] = $r;

    $n = count($roles);
    $rankPositionByRoleId = [];
    $position = 0;
    foreach (array_keys($rrfScores) as $rid) {
        $position++;
        $rankPositionByRoleId[$rid] = $position;
    }

    $matches = [];
    foreach ($paths as $p) {
        $roleKey = $p["role_key"];
        if (!isset($roleByKey[$roleKey])) continue; // path's role_key has no matching career_roles row -- skip, not a fabricated score
        $roleId = (int)$roleByKey[$roleKey]["id"];
        $roleName = $roleByKey[$roleKey]["role_name"];
        $pos = $rankPositionByRoleId[$roleId] ?? $n;

        $roleAligned = $roleAlignmentByRole[$roleId] ?? false;
        $reason = sprintf(
            "%.2f%% skill coverage for %s (role %s) against the company's structured technical skills, ranked #%d of %d career roles.%s",
            $coverageByRole[$roleId] ?? 0.0, $roleName, $roleKey, $pos, $n,
            $roleAligned ? " The company also has a posted job role matching this career path." : ""
        );

        $matches[(int)$p["path_id"]] = [
            "path_id" => (int)$p["path_id"],
            "path_title" => $p["title"],
            "role_id" => $roleId,
            "role_key" => $roleKey,
            "role_name" => $roleName,
            "coverage_score" => round($coverageByRole[$roleId] ?? 0.0, 2),
            "rrf_score" => round($rrfScores[$roleId] ?? 0.0, 6),
            "evidence_skill_mentions" => $evidenceByRole[$roleId] ?? 0,
            "matched_skills" => $matchedSkillsByRole[$roleId] ?? [],
            "missing_skills" => $missingSkillsByRole[$roleId] ?? [],
            "role_alignment" => $roleAligned,
            "rank_position" => $pos,
            "total_candidates" => $n,
            "fit_label" => qoyne_fit_label_from_position($pos),
            "reason" => $reason,
        ];
    }

    $algoVersion = QOYNE_COMPANY_PATH_RRF_ALGORITHM_VERSION;
    $upsertStmt = $conn->prepare("
        INSERT INTO company_career_path_matches
          (company_id, path_id, coverage_score, rrf_score, fit_label, algorithm_version, reason)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          coverage_score = VALUES(coverage_score), rrf_score = VALUES(rrf_score),
          fit_label = VALUES(fit_label), algorithm_version = VALUES(algorithm_version),
          reason = VALUES(reason)
    ");
    if (!$upsertStmt) { error_log("[company_path_matching.php] PREPARE_FAILED_UPSERT: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED_UPSERT"]]; }

    $conn->begin_transaction();
    try {
        foreach ($matches as $pathId => $m) {
            $upsertStmt->bind_param(
                "iiddsss",
                $companyId, $pathId, $m["coverage_score"], $m["rrf_score"], $m["fit_label"], $algoVersion, $m["reason"]
            );
            if (!$upsertStmt->execute()) throw new Exception("UPSERT_FAILED: " . $upsertStmt->error);
        }
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        // Security hardening (QOYN Security Audit - Finding M6): raw mysqli
        // error / exception text used to be echoed straight to the client
        // via this "details" key. Log it server-side instead.
        error_log("[company_path_matching.php] qoyne_run_company_career_path_matches SAVE_FAILED: " . $e->getMessage());
        return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
    }

    return [200, [
        "ok" => true,
        "company_id" => $companyId,
        "company_name" => $partner["company_name"],
        "algorithm_version" => $algoVersion,
        "matches" => array_values($matches),
    ]];
}
