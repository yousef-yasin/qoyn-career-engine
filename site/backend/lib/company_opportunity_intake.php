<?php
/**
 * utbn-backend/lib/company_opportunity_intake.php
 *
 * Opportunity-level structured requirements/skills + company-authored
 * evaluation/acceptance criteria. Next link after the company-wide
 * structured intelligence layer (lib/company_profile_intake.php) -- same
 * replace-all/idempotent convention, same canonical skill catalog
 * (qoyne_resolve_or_create_skill(), lib/student_profile_intake.php), but
 * scoped to one Opportunity instead of the whole company.
 *
 * Deliberately separate from company_technical_skills (company-wide):
 * an Opportunity's real requirements are project-specific, not the same
 * as "everything this company knows how to do."
 *
 * Every ownership check here verifies the Opportunity belongs to the
 * calling company_id (partners.id, D1) before any read or write -- a
 * company must never see or modify another company's Opportunity data.
 *
 * Design boundary (same as the company-wide layer): weight is always the
 * fixed default (3, same as role_skills' own default) -- never supplied
 * by a caller or by AI. Criteria are plain company-authored text, never
 * AI-generated here.
 */

require_once __DIR__ . '/student_profile_intake.php'; // qoyne_resolve_or_create_skill()

/** @return int 0 if the opportunity doesn't exist or isn't owned by this company */
function qoyne_verify_opportunity_ownership(mysqli $conn, int $opportunityId, int $companyId): int {
    if ($opportunityId <= 0 || $companyId <= 0) return 0;
    $stmt = $conn->prepare("SELECT id FROM company_opportunities WHERE id=? AND company_id=? LIMIT 1");
    $stmt->bind_param("ii", $opportunityId, $companyId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int)$row["id"] : 0;
}

/**
 * Replace-all the Opportunity's structured required skills.
 * $skillsInput: [{id?, name?}]
 * @return array{ok:bool, error?:string}
 */
function qoyne_save_opportunity_skills(mysqli $conn, int $opportunityId, int $companyId, array $skillsInput): array {
    if (!qoyne_verify_opportunity_ownership($conn, $opportunityId, $companyId)) {
        return ["ok" => false, "error" => "OPPORTUNITY_NOT_FOUND"];
    }

    $conn->begin_transaction();
    try {
        $del = $conn->prepare("DELETE FROM company_opportunity_skills WHERE opportunity_id=?");
        $del->bind_param("i", $opportunityId);
        $del->execute();

        $ins = $conn->prepare("
            INSERT INTO company_opportunity_skills (opportunity_id, skill_id, weight, source)
            VALUES (?, ?, 3, 'company_provided')
            ON DUPLICATE KEY UPDATE source = VALUES(source)
        ");
        foreach ($skillsInput as $s) {
            $skillId = is_array($s) ? ($s['id'] ?? null) : $s;
            if (!$skillId && is_array($s) && !empty($s['name'])) {
                $skillId = qoyne_resolve_or_create_skill($conn, (string)$s['name']);
            }
            if (!$skillId) continue;
            $skillIdInt = (int)$skillId;
            $ins->bind_param("ii", $opportunityId, $skillIdInt);
            if (!$ins->execute()) throw new Exception("OPPORTUNITY_SKILL_SAVE_FAILED: " . $ins->error);
        }

        $conn->commit();
        return ["ok" => true];
    } catch (Exception $e) {
        $conn->rollback();
        // Security hardening (QOYN Security Audit - Finding M6): the raw
        // exception message (can include query text) used to be returned to
        // the client via "detail" -- log it server-side instead.
        error_log("[company_opportunity_intake.php] qoyne_save_opportunity_skills SAVE_FAILED: " . $e->getMessage());
        return ["ok" => false, "error" => "SAVE_FAILED"];
    }
}

function qoyne_get_opportunity_skills(mysqli $conn, int $opportunityId): array {
    $stmt = $conn->prepare("
        SELECT cos.id, cos.skill_id, s.skill_name AS name, cos.weight, cos.source
        FROM company_opportunity_skills cos JOIN skills s ON s.id = cos.skill_id
        WHERE cos.opportunity_id = ?
        ORDER BY cos.id
    ");
    $stmt->bind_param("i", $opportunityId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Replace-all the Opportunity's company-authored acceptance/evaluation
 * criteria. $criteriaInput: [string, ...] or [{text}, ...] -- order
 * preserved via display_order.
 * @return array{ok:bool, error?:string}
 */
function qoyne_save_opportunity_criteria(mysqli $conn, int $opportunityId, int $companyId, array $criteriaInput): array {
    if (!qoyne_verify_opportunity_ownership($conn, $opportunityId, $companyId)) {
        return ["ok" => false, "error" => "OPPORTUNITY_NOT_FOUND"];
    }

    $conn->begin_transaction();
    try {
        $del = $conn->prepare("DELETE FROM company_opportunity_criteria WHERE opportunity_id=?");
        $del->bind_param("i", $opportunityId);
        $del->execute();

        $ins = $conn->prepare("INSERT INTO company_opportunity_criteria (opportunity_id, criterion_text, display_order) VALUES (?,?,?)");
        $order = 0;
        foreach ($criteriaInput as $c) {
            $text = trim((string)(is_array($c) ? ($c['text'] ?? '') : $c));
            if ($text === '') continue;
            $ins->bind_param("isi", $opportunityId, $text, $order);
            if (!$ins->execute()) throw new Exception("OPPORTUNITY_CRITERION_SAVE_FAILED: " . $ins->error);
            $order++;
        }

        $conn->commit();
        return ["ok" => true];
    } catch (Exception $e) {
        $conn->rollback();
        // Security hardening (QOYN Security Audit - Finding M6): the raw
        // exception message (can include query text) used to be returned to
        // the client via "detail" -- log it server-side instead.
        error_log("[company_opportunity_intake.php] qoyne_save_opportunity_criteria SAVE_FAILED: " . $e->getMessage());
        return ["ok" => false, "error" => "SAVE_FAILED"];
    }
}

function qoyne_get_opportunity_criteria(mysqli $conn, int $opportunityId): array {
    $stmt = $conn->prepare("SELECT id, criterion_text AS text, display_order FROM company_opportunity_criteria WHERE opportunity_id=? ORDER BY display_order, id");
    $stmt->bind_param("i", $opportunityId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
