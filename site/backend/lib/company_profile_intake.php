<?php
/**
 * utbn-backend/lib/company_profile_intake.php
 *
 * First missing link in the product flow (per the read-only audit):
 * gives a company (partners.id, D1) a structured way to define what it
 * actually does -- services, departments, roles, technologies, technical
 * skills, soft skills, hiring requirements -- as real rows a deterministic
 * matcher can read, instead of only the free-text `partners` columns
 * Sprint 5's narrative-only AI analysis already reads.
 *
 * Mirrors lib/student_profile_intake.php's exact convention: replace-all
 * per category within one transaction, source-tagged deletes so this
 * intake never clobbers rows written by a different source (e.g. AI
 * extraction, lib/company_profile_ai_extraction.php). Technical skills
 * reuse qoyne_resolve_or_create_skill() (same file) -- the same free-typed
 * skill-name resolver the student profile wizard and skill search already
 * use -- so no second skill-resolution path exists.
 *
 * Design boundary: this file never computes or stores anything resembling
 * a match score. It only persists structured facts. Scoring lives
 * entirely in lib/company_path_matching.php.
 */

require_once __DIR__ . '/student_profile_intake.php'; // qoyne_resolve_or_create_skill()

const QOYNE_COMPANY_PROFILE_SOURCE_PROVIDED = 'company_provided';

/**
 * Persists a company's structured profile, replacing this source's
 * existing rows per category. $input keys (all optional, default []):
 *   services:       [{name, category, description}]
 *   departments:     [{name, description}]
 *   roles:           [{title, department_id, level, employment_type, description}]
 *   technologies:    [{name, category}]
 *   technical_skills:[{id?, name?}]  -- resolved via the canonical skills catalog
 *   soft_skills:     [{name, description}]
 *   hiring_requirements: [{role_id?, type, text, is_mandatory}]
 *
 * @return array{ok:bool, error?:string}
 */
function qoyne_save_company_profile(mysqli $conn, int $companyId, array $input): array {
    if ($companyId <= 0) return ["ok" => false, "error" => "INVALID_COMPANY_ID"];
    $source = QOYNE_COMPANY_PROFILE_SOURCE_PROVIDED;

    $conn->begin_transaction();
    try {
        // ---- services (replace-all, this source only) ----
        $del = $conn->prepare("DELETE FROM company_services WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $ins = $conn->prepare("INSERT INTO company_services (company_id, service_name, service_category, description, source) VALUES (?,?,?,?,?)");
        foreach ((array)($input['services'] ?? []) as $s) {
            $name = trim((string)($s['name'] ?? ''));
            if ($name === '') continue;
            $category = trim((string)($s['category'] ?? '')) ?: null;
            $desc = trim((string)($s['description'] ?? '')) ?: null;
            $ins->bind_param("issss", $companyId, $name, $category, $desc, $source);
            if (!$ins->execute()) throw new Exception("SERVICE_SAVE_FAILED: " . $ins->error);
        }

        // ---- departments (replace-all, this source only) ----
        $del = $conn->prepare("DELETE FROM company_departments WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $ins = $conn->prepare("INSERT INTO company_departments (company_id, department_name, description, source) VALUES (?,?,?,?)");
        $deptNameToId = [];
        foreach ((array)($input['departments'] ?? []) as $d) {
            $name = trim((string)($d['name'] ?? ''));
            if ($name === '') continue;
            $desc = trim((string)($d['description'] ?? '')) ?: null;
            $ins->bind_param("isss", $companyId, $name, $desc, $source);
            if (!$ins->execute()) throw new Exception("DEPARTMENT_SAVE_FAILED: " . $ins->error);
            $deptNameToId[$name] = (int)$ins->insert_id;
        }

        // ---- roles (replace-all, this source only) ----
        $del = $conn->prepare("DELETE FROM company_roles WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $ins = $conn->prepare("INSERT INTO company_roles (company_id, department_id, role_title, role_level, employment_type, description, source) VALUES (?,?,?,?,?,?,?)");
        foreach ((array)($input['roles'] ?? []) as $r) {
            $title = trim((string)($r['title'] ?? ''));
            if ($title === '') continue;
            $deptId = null;
            if (!empty($r['department_id'])) {
                $deptId = (int)$r['department_id'];
            } elseif (!empty($r['department_name']) && isset($deptNameToId[$r['department_name']])) {
                $deptId = $deptNameToId[$r['department_name']];
            }
            $level = trim((string)($r['level'] ?? '')) ?: null;
            $empType = trim((string)($r['employment_type'] ?? '')) ?: null;
            $desc = trim((string)($r['description'] ?? '')) ?: null;
            $ins->bind_param("iisssss", $companyId, $deptId, $title, $level, $empType, $desc, $source);
            if (!$ins->execute()) throw new Exception("ROLE_SAVE_FAILED: " . $ins->error);
        }

        // ---- technologies (replace-all, this source only) ----
        $del = $conn->prepare("DELETE FROM company_technologies WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $ins = $conn->prepare("INSERT INTO company_technologies (company_id, technology_name, technology_category, source) VALUES (?,?,?,?)");
        foreach ((array)($input['technologies'] ?? []) as $t) {
            $name = trim((string)($t['name'] ?? ''));
            if ($name === '') continue;
            $category = trim((string)($t['category'] ?? '')) ?: null;
            $ins->bind_param("isss", $companyId, $name, $category, $source);
            if (!$ins->execute()) throw new Exception("TECHNOLOGY_SAVE_FAILED: " . $ins->error);
        }

        // ---- technical skills (replace-all, this source only) -- the
        // canonical-skill-linked bridge the deterministic matcher reads ----
        $del = $conn->prepare("DELETE FROM company_technical_skills WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $ins = $conn->prepare("
            INSERT INTO company_technical_skills (company_id, skill_id, weight, source)
            VALUES (?, ?, 3, ?)
            ON DUPLICATE KEY UPDATE source = VALUES(source)
        ");
        foreach ((array)($input['technical_skills'] ?? []) as $s) {
            $skillId = is_array($s) ? ($s['id'] ?? null) : $s;
            if (!$skillId && is_array($s) && !empty($s['name'])) {
                $skillId = qoyne_resolve_or_create_skill($conn, (string)$s['name']);
            }
            if (!$skillId) continue;
            $skillIdInt = (int)$skillId;
            $ins->bind_param("iis", $companyId, $skillIdInt, $source);
            if (!$ins->execute()) throw new Exception("TECHNICAL_SKILL_SAVE_FAILED: " . $ins->error);
        }

        // ---- soft skills (replace-all, this source only) -- deliberately
        // raw/free-text, same reasoning docs/company-intelligence/
        // DATABASE_SCHEMA.md gives: distinct from the curated technical
        // skill catalog, not yet worth normalizing ----
        $del = $conn->prepare("DELETE FROM company_soft_skills WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $ins = $conn->prepare("INSERT INTO company_soft_skills (company_id, skill_name, description, source) VALUES (?,?,?,?)");
        foreach ((array)($input['soft_skills'] ?? []) as $s) {
            $name = trim((string)($s['name'] ?? ''));
            if ($name === '') continue;
            $desc = trim((string)($s['description'] ?? '')) ?: null;
            $ins->bind_param("isss", $companyId, $name, $desc, $source);
            if (!$ins->execute()) throw new Exception("SOFT_SKILL_SAVE_FAILED: " . $ins->error);
        }

        // ---- hiring requirements (replace-all, this source only) ----
        $del = $conn->prepare("DELETE FROM company_hiring_requirements WHERE company_id=? AND source=?");
        $del->bind_param("is", $companyId, $source);
        $del->execute();
        $allowedTypes = ['education', 'experience', 'certification', 'technical', 'language', 'other'];
        $ins = $conn->prepare("INSERT INTO company_hiring_requirements (company_id, role_id, requirement_type, requirement_text, is_mandatory, source) VALUES (?,?,?,?,?,?)");
        foreach ((array)($input['hiring_requirements'] ?? []) as $h) {
            $text = trim((string)($h['text'] ?? ''));
            if ($text === '') continue;
            $roleId = !empty($h['role_id']) ? (int)$h['role_id'] : null;
            $type = in_array($h['type'] ?? '', $allowedTypes, true) ? $h['type'] : 'other';
            $mandatory = isset($h['is_mandatory']) ? (int)(bool)$h['is_mandatory'] : 1;
            $ins->bind_param("iissis", $companyId, $roleId, $type, $text, $mandatory, $source);
            if (!$ins->execute()) throw new Exception("HIRING_REQUIREMENT_SAVE_FAILED: " . $ins->error);
        }

        $conn->commit();
        return ["ok" => true];
    } catch (Exception $e) {
        $conn->rollback();
        // Security hardening (QOYN Security Audit - Finding M6): the raw
        // exception message (can include query text) used to be returned to
        // the client via "detail" -- log it server-side instead.
        error_log("[company_profile_intake.php] qoyne_save_company_profile SAVE_FAILED: " . $e->getMessage());
        return ["ok" => false, "error" => "SAVE_FAILED"];
    }
}

/** Full structured profile read-back, all sources, for verification/UI. */
function qoyne_get_company_profile(mysqli $conn, int $companyId): array {
    $out = [];

    $stmt = $conn->prepare("SELECT id, service_name AS name, service_category AS category, description, source FROM company_services WHERE company_id=? ORDER BY id");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['services'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, department_name AS name, description, source FROM company_departments WHERE company_id=? ORDER BY id");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['departments'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, department_id, role_title AS title, role_level AS level, employment_type, description, source FROM company_roles WHERE company_id=? ORDER BY id");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['roles'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, technology_name AS name, technology_category AS category, mention_count, source FROM company_technologies WHERE company_id=? ORDER BY id");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['technologies'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("
        SELECT cts.id, cts.skill_id, s.skill_name AS name, cts.weight, cts.source
        FROM company_technical_skills cts JOIN skills s ON s.id = cts.skill_id
        WHERE cts.company_id=? ORDER BY cts.id
    ");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['technical_skills'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, skill_name AS name, description, source FROM company_soft_skills WHERE company_id=? ORDER BY id");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['soft_skills'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, role_id, requirement_type AS type, requirement_text AS text, is_mandatory, source FROM company_hiring_requirements WHERE company_id=? ORDER BY id");
    $stmt->bind_param("i", $companyId); $stmt->execute();
    $out['hiring_requirements'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    return $out;
}
