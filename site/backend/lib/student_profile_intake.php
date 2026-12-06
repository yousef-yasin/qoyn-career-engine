<?php
/**
 * utbn-backend/lib/student_profile_intake.php
 *
 * Phase 1 — "Build Your Profile" wizard: validation, persistence, and
 * read-back for the new intake fields (Sprint 6 predates this; nothing
 * here duplicates student_profiles, which stays Portfolio-owned and
 * untouched).
 *
 * Reuses, does not duplicate:
 *  - `skills` catalog (14059 rows) for current skills / strengths.
 *  - `career_roles` (4 curated roles) for the top-3 interests.
 *  - `experiences` table (existing, unmodified schema) for work history.
 *  - `user_skills` for current-skill claims (gains only a nullable
 *    self_reported_level value written here, per the 2026_phase1_profile
 *    _intake.sql migration).
 *
 * All new persistence here is additive: student_profile_intake,
 * student_interest_roles, student_strength_skills,
 * student_profile_projects, student_profile_courses,
 * student_declared_certificates.
 */

/** Simple, dependency-free slugifier for auto-created skill_key values. */
function qoyne_slugify(string $s): string {
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '_', $s);
    return trim($s, '_');
}

/**
 * Searchable skill lookup (spec §3.1/§13 GET /api/skills/search). Matches
 * on skill_name, aliases, or norm_name — real catalog data only, never
 * invents a result.
 */
function qoyne_search_skills(mysqli $conn, string $query, int $limit = 20): array {
    $query = trim($query);
    if ($query === '') {
        $stmt = $conn->prepare("SELECT id, skill_name, category FROM skills ORDER BY skill_name ASC LIMIT ?");
        $stmt->bind_param("i", $limit);
    } else {
        $like = '%' . $query . '%';
        $stmt = $conn->prepare("
            SELECT id, skill_name, category,
                   (LOWER(skill_name) = LOWER(?)) AS exact_match,
                   (LOWER(skill_name) LIKE LOWER(CONCAT(?, '%'))) AS prefix_match
            FROM skills
            WHERE skill_name LIKE ? OR aliases LIKE ? OR norm_name LIKE ?
            ORDER BY exact_match DESC, prefix_match DESC, skill_name ASC
            LIMIT ?
        ");
        $stmt->bind_param("sssssi", $query, $query, $like, $like, $like, $limit);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Resolves a free-typed skill name to a real skills.id — reusing an
 * existing catalog row (case-insensitive exact match) if one exists,
 * otherwise creating one. This is the wizard's "+ Add skill" escape hatch
 * (spec §2 row 7 / §3.1) for a skill genuinely missing from the 14059-row
 * catalog; it never fabricates a match to an unrelated existing skill.
 */
/**
 * Existing catalog id for a skill name, without creating anything. Besides
 * the exact (case-insensitive) name it accepts the same skill under another
 * spelling: "ReactJS"/"React.js" -> React, "Node" -> Node.js, "HTML5" -> HTML
 * (via qoyne_skill_core_name(), the rule student matching uses). Before this,
 * every spelling variant created a new skills row, so the same skill existed
 * several times and profile/CV/task skills stopped lining up. Lowest id wins
 * when legacy duplicates exist, so the answer is stable.
 */
function qoyne_find_catalog_skill(mysqli $conn, string $rawName): ?int {
    require_once __DIR__ . '/skill_fit.php';
    $name = trim($rawName);
    if ($name === '') return null;

    $stmt = $conn->prepare("SELECT id FROM skills WHERE LOWER(skill_name) = LOWER(?) OR norm_name = LOWER(?) ORDER BY id LIMIT 1");
    $stmt->bind_param("ss", $name, $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) return (int)$row['id'];

    static $aliases = ['html5' => 'html', 'css3' => 'css', 'golang' => 'go', 'postgres' => 'postgresql'];
    $core = qoyne_skill_core_name($name);
    $core = $aliases[$core] ?? $core;
    if ($core === '') return null;
    $coreKey = qoyne_slugify($core);
    if ($coreKey === '') return null;
    $keys = [$coreKey, $coreKey . '_js'];
    $stmt = $conn->prepare("SELECT id FROM skills WHERE skill_key IN (?, ?) OR LOWER(skill_name) = ? ORDER BY id LIMIT 1");
    $stmt->bind_param("sss", $keys[0], $keys[1], $core);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int)$row['id'] : null;
}

function qoyne_resolve_or_create_skill(mysqli $conn, string $rawName): ?int {
    $name = trim($rawName);
    if ($name === '') return null;

    $found = qoyne_find_catalog_skill($conn, $name);
    if ($found !== null) return $found;

    $key = qoyne_slugify($name);
    if ($key === '') return null;
    // Collision-safe: if the slug already exists under a different display
    // name, suffix with the numeric id range rather than overwriting it.
    $checkKey = $conn->prepare("SELECT id FROM skills WHERE skill_key = ? LIMIT 1");
    $checkKey->bind_param("s", $key);
    $checkKey->execute();
    if ($checkKey->get_result()->fetch_assoc()) {
        $key .= '_' . substr(md5($name . microtime()), 0, 6);
    }

    $ins = $conn->prepare("INSERT INTO skills (skill_key, skill_name, source, norm_name) VALUES (?, ?, 'student_declared', ?)");
    $normName = strtolower($name);
    $ins->bind_param("sss", $key, $name, $normName);
    if (!$ins->execute()) return null;
    return (int)$ins->insert_id;
}

/** The 4 curated roles — small, closed set; no search needed, just list. */
function qoyne_list_career_roles(mysqli $conn): array {
    $res = $conn->query("SELECT id, role_key, role_name FROM career_roles ORDER BY id");
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

const QOYNE_VALID_EXPERIENCE_TYPES = ['internship', 'volunteer', 'employment'];
const QOYNE_VALID_SKILL_LEVELS = ['Beginner', 'Intermediate', 'Advanced'];

/**
 * Validates just the strengths + current-skills part of the wizard payload.
 * Shared by the full-profile validator below and the skills-only save
 * endpoint (student_profile_skills_save.php), so both enforce identical
 * limits.
 */
function qoyne_validate_student_skills_strengths(array $input): array {
    $errors = [];

    $strengths = $input['strengths'] ?? [];
    if (!is_array($strengths) || count($strengths) < 1 || count($strengths) > 5) {
        $errors['strengths'] = 'Select 1 to 5 strengths or things you want to learn.';
    }

    $skills = $input['skills'] ?? [];
    if (!is_array($skills) || count($skills) < 1) {
        $errors['skills'] = 'Add at least one current skill.';
    } else {
        foreach ($skills as $s) {
            $level = $s['level'] ?? '';
            if (!in_array($level, QOYNE_VALID_SKILL_LEVELS, true)) {
                $errors['skills'] = 'Every skill needs a valid level (Beginner/Intermediate/Advanced).';
                break;
            }
            $name = trim((string)($s['name'] ?? ''));
            $id = $s['id'] ?? null;
            if ($name === '' && !$id) {
                $errors['skills'] = 'Every skill entry needs a name.';
                break;
            }
        }
    }

    return $errors;
}

/**
 * Validates the work-experience part of the wizard payload. Shared by the
 * full-profile validator and the section save.
 */
function qoyne_validate_student_experiences(array $input): array {
    $errors = [];

    $hasExperience = !empty($input['has_experience']);
    if (!isset($input['has_experience'])) {
        $errors['has_experience'] = 'Indicate whether you have work/internship experience.';
    }
    if ($hasExperience) {
        $experiences = $input['experiences'] ?? [];
        if (!is_array($experiences) || count($experiences) < 1) {
            $errors['experiences'] = 'Add at least one experience entry, or select "No".';
        } else {
            foreach ($experiences as $e) {
                if (!in_array($e['type'] ?? '', QOYNE_VALID_EXPERIENCE_TYPES, true)) {
                    $errors['experiences'] = 'Each experience needs a valid type.';
                    break;
                }
                if (trim((string)($e['organization'] ?? '')) === '' || trim((string)($e['role_title'] ?? '')) === '') {
                    $errors['experiences'] = 'Each experience needs an organization and role title.';
                    break;
                }
                if (empty($e['start_at'])) {
                    $errors['experiences'] = 'Each experience needs a start date.';
                    break;
                }
            }
        }
    }

    return $errors;
}

/**
 * Validates the full wizard payload server-side (spec §15: "Validate all
 * numeric and text inputs server-side"). Returns a field=>message error
 * map; empty map means valid.
 */
function qoyne_validate_student_profile_intake(mysqli $conn, array $input): array {
    $errors = [];

    $status = $input['status'] ?? '';
    if (!in_array($status, ['student', 'graduate'], true)) {
        $errors['status'] = 'Select Student or Graduate.';
    }

    $studyYear = $input['study_year'] ?? null;
    if ($status === 'student') {
        if ($studyYear === null || $studyYear === '' || !is_numeric($studyYear) || (int)$studyYear < 1 || (int)$studyYear > 7) {
            $errors['study_year'] = 'Select a valid academic year.';
        }
    }

    $majorText = trim((string)($input['major_text'] ?? ''));
    if ($majorText === '' || mb_strlen($majorText) > 200) {
        $errors['major_text'] = 'Major is required (max 200 characters).';
    }

    $gpaValue = $input['gpa_value'] ?? null;
    if ($gpaValue !== null && $gpaValue !== '') {
        if (!is_numeric($gpaValue) || (float)$gpaValue < 0 || (float)$gpaValue > 10) {
            $errors['gpa_value'] = 'GPA must be a number between 0 and 10 (matching your scale).';
        }
    }
    $gpaScale = $input['gpa_scale'] ?? 4.00;
    if (!is_numeric($gpaScale) || (float)$gpaScale <= 0 || (float)$gpaScale > 10) {
        $errors['gpa_scale'] = 'GPA scale must be a positive number.';
    }

    $interests = $input['interests'] ?? [];
    if (!is_array($interests) || count($interests) < 1 || count($interests) > 4) {
        $errors['interests'] = 'Select 1 to 4 career interests.';
    } else {
        $validRoleIds = array_map('intval', array_column(qoyne_list_career_roles($conn), 'id'));
        foreach ($interests as $roleId) {
            if (!in_array((int)$roleId, $validRoleIds, true)) {
                $errors['interests'] = 'One or more selected interests are not recognized roles.';
                break;
            }
        }
        if (count($interests) !== count(array_unique(array_map('intval', $interests)))) {
            $errors['interests'] = 'Duplicate interests selected.';
        }
    }

    $errors += qoyne_validate_student_skills_strengths($input);

    $errors += qoyne_validate_student_experiences($input);

    $goalContext = (string)($input['goal_context'] ?? '');
    if (mb_strlen($goalContext) > 500) {
        $errors['goal_context'] = 'Career goal/context must be 500 characters or fewer.';
    }

    return $errors;
}

/**
 * Replace-all persistence for strengths (student_strength_skills) and
 * current skills (user_skills, source='profile_wizard'). Throws on failure;
 * the caller owns the transaction. Shared by the full wizard save and the
 * skills-only save so the two can never diverge.
 */
function qoyne_persist_student_skills_strengths(mysqli $conn, int $studentId, array $input): void {
    // ---- strengths (replace-all); each may be an existing skill id or a free-typed name to resolve ----
    $del = $conn->prepare("DELETE FROM student_strength_skills WHERE student_id = ?");
    $del->bind_param("i", $studentId);
    $del->execute();
    $insStrength = $conn->prepare("INSERT IGNORE INTO student_strength_skills (student_id, skill_id, rank_position) VALUES (?, ?, ?)");
    $rank = 0;
    foreach ($input['strengths'] as $s) {
        $rank++;
        $skillId = is_array($s) ? ($s['id'] ?? null) : $s;
        if (!$skillId && is_array($s) && !empty($s['name'])) {
            $skillId = qoyne_resolve_or_create_skill($conn, (string)$s['name']);
        }
        if (!$skillId) continue;
        $skillIdInt = (int)$skillId;
        $insStrength->bind_param("iii", $studentId, $skillIdInt, $rank);
        if (!$insStrength->execute()) throw new Exception("STRENGTH_SAVE_FAILED: " . $insStrength->error);
    }

    // ---- current skills w/ level -> user_skills (replace-all for this student) ----
    $del = $conn->prepare("DELETE FROM user_skills WHERE user_id = ? AND source = 'profile_wizard'");
    $del->bind_param("i", $studentId);
    $del->execute();
    // ON DUPLICATE KEY UPDATE is required here: user_skills has
    // UNIQUE KEY uq_user_skill(user_id, skill_id), and a student's
    // skill can already exist under a different source (an earlier
    // 'keyword' extraction, a 'phase3_task_*' row, etc.) before they
    // add the same skill through the wizard. Without this clause the
    // INSERT hits that unique-key collision, execute() returns false,
    // the loop throws, and -- because this whole function runs in one
    // transaction -- the ENTIRE profile save silently rolls back, not
    // just that one skill. Re-saving now promotes the existing row to
    // reflect the student's current wizard entry (source +
    // self-reported level) instead of aborting.
    $insSkill = $conn->prepare("
        INSERT INTO user_skills (user_id, skill_id, source, confidence, self_reported_level)
        VALUES (?, ?, 'profile_wizard', 1, ?)
        ON DUPLICATE KEY UPDATE
          source = 'profile_wizard', confidence = 1, self_reported_level = VALUES(self_reported_level)
    ");
    foreach ($input['skills'] as $s) {
        $skillId = $s['id'] ?? null;
        if (!$skillId && !empty($s['name'])) {
            $skillId = qoyne_resolve_or_create_skill($conn, (string)$s['name']);
        }
        if (!$skillId) continue;
        $level = $s['level'];
        $skillIdInt = (int)$skillId;
        $insSkill->bind_param("iis", $studentId, $skillIdInt, $level);
        if (!$insSkill->execute()) throw new Exception("SKILL_SAVE_FAILED: " . $insSkill->error);
    }
}

/**
 * Replace-all persistence for student_profile_projects (blank titles skipped).
 * Throws on failure; the caller owns the transaction.
 */
function qoyne_persist_student_projects(mysqli $conn, int $studentId, array $input): void {
    // ---- projects (replace-all) ----
    $del = $conn->prepare("DELETE FROM student_profile_projects WHERE student_id = ?");
    $del->bind_param("i", $studentId);
    $del->execute();
    $insProject = $conn->prepare("INSERT INTO student_profile_projects (student_id, title, description, technologies_text) VALUES (?, ?, ?, ?)");
    foreach (($input['projects'] ?? []) as $p) {
        $title = trim((string)($p['title'] ?? ''));
        if ($title === '') continue;
        $desc = trim((string)($p['description'] ?? '')) ?: null;
        $tech = trim((string)($p['technologies_text'] ?? '')) ?: null;
        $insProject->bind_param("isss", $studentId, $title, $desc, $tech);
        if (!$insProject->execute()) throw new Exception("PROJECT_SAVE_FAILED: " . $insProject->error);
    }
}

/**
 * Replace-all persistence for student_profile_courses (blank titles skipped).
 * Throws on failure; the caller owns the transaction.
 */
function qoyne_persist_student_courses(mysqli $conn, int $studentId, array $input): void {
    // ---- courses (replace-all) ----
    $del = $conn->prepare("DELETE FROM student_profile_courses WHERE student_id = ?");
    $del->bind_param("i", $studentId);
    $del->execute();
    $insCourse = $conn->prepare("INSERT INTO student_profile_courses (student_id, title, provider, completed_at) VALUES (?, ?, ?, ?)");
    foreach (($input['courses'] ?? []) as $c) {
        $title = trim((string)($c['title'] ?? ''));
        if ($title === '') continue;
        $provider = trim((string)($c['provider'] ?? '')) ?: null;
        $completedAt = !empty($c['completed_at']) ? $c['completed_at'] : null;
        $insCourse->bind_param("isss", $studentId, $title, $provider, $completedAt);
        if (!$insCourse->execute()) throw new Exception("COURSE_SAVE_FAILED: " . $insCourse->error);
    }
}

/**
 * Replace-all persistence for student_declared_certificates (blank names skipped).
 * Throws on failure; the caller owns the transaction.
 */
function qoyne_persist_student_certificates(mysqli $conn, int $studentId, array $input): void {
    // ---- certificates (replace-all) ----
    $del = $conn->prepare("DELETE FROM student_declared_certificates WHERE student_id = ?");
    $del->bind_param("i", $studentId);
    $del->execute();
    $insCert = $conn->prepare("INSERT INTO student_declared_certificates (student_id, name, provider, issued_at, url) VALUES (?, ?, ?, ?, ?)");
    foreach (($input['certificates'] ?? []) as $c) {
        $name = trim((string)($c['name'] ?? ''));
        if ($name === '') continue;
        $provider = trim((string)($c['provider'] ?? '')) ?: null;
        $issuedAt = !empty($c['issued_at']) ? $c['issued_at'] : null;
        $url = trim((string)($c['url'] ?? '')) ?: null;
        $insCert->bind_param("issss", $studentId, $name, $provider, $issuedAt, $url);
        if (!$insCert->execute()) throw new Exception("CERT_SAVE_FAILED: " . $insCert->error);
    }
}

/**
 * Replace-all persistence for the `experiences` table (cleared when has_experience is false).
 * Throws on failure; the caller owns the transaction.
 */
function qoyne_persist_student_experiences(mysqli $conn, int $studentId, array $input): void {
    // ---- work experience -> existing `experiences` table (replace-all
    // for entries this wizard owns; distinguished by description prefix
    // is NOT used — instead this wizard fully owns and replaces all of
    // this student's `experiences` rows, since that table has no other
    // writer in the codebase (grepped: no other INSERT into
    // `experiences` exists) ----
    $del = $conn->prepare("DELETE FROM experiences WHERE user_id = ?");
    $del->bind_param("i", $studentId);
    $del->execute();
    if (!empty($input['has_experience'])) {
        $insExp = $conn->prepare("
            INSERT INTO experiences (user_id, type, organization, role_title, start_at, end_at, description)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        foreach (($input['experiences'] ?? []) as $e) {
            $type = $e['type'];
            $org = trim((string)$e['organization']);
            $roleTitle = trim((string)$e['role_title']);
            $startAt = $e['start_at'];
            $endAt = !empty($e['end_at']) ? $e['end_at'] : null;
            $desc = trim((string)($e['description'] ?? '')) ?: null;
            $insExp->bind_param("issssss", $studentId, $type, $org, $roleTitle, $startAt, $endAt, $desc);
            if (!$insExp->execute()) throw new Exception("EXPERIENCE_SAVE_FAILED: " . $insExp->error);
        }
    }
}

/**
 * Partial (single-section) saves for the index.php Quick Action modals.
 * Each section maps to the SAME validator slice and persistence helper the
 * full wizard save uses, so limits and write logic can't diverge — only
 * the unrelated sections (study year, interests, ...) are left out.
 */
const QOYNE_PROFILE_SECTIONS = ['skills', 'projects', 'experiences', 'courses', 'certificates'];

function qoyne_validate_student_profile_section(string $section, array $input): array {
    switch ($section) {
        case 'skills':      return qoyne_validate_student_skills_strengths($input);
        case 'experiences': return qoyne_validate_student_experiences($input);
        // projects/courses/certificates have no validation in the full
        // wizard either: blank entries are simply skipped on persist.
        case 'projects':
        case 'courses':
        case 'certificates': return [];
    }
    return ['section' => 'Unknown profile section.'];
}

/**
 * Transactionally persists one section, touching no other wizard-owned
 * table. Assumes qoyne_validate_student_profile_section() returned no errors.
 */
function qoyne_save_student_profile_section(mysqli $conn, int $studentId, string $section, array $input): bool {
    $persist = [
        'skills'       => 'qoyne_persist_student_skills_strengths',
        'projects'     => 'qoyne_persist_student_projects',
        'experiences'  => 'qoyne_persist_student_experiences',
        'courses'      => 'qoyne_persist_student_courses',
        'certificates' => 'qoyne_persist_student_certificates',
    ][$section] ?? null;
    if ($persist === null) return false;

    $conn->begin_transaction();
    try {
        $persist($conn, $studentId, $input);
        $conn->commit();
        return true;
    } catch (Exception $e) {
        $conn->rollback();
        error_log("[student_profile_intake] " . $section . " save failed: " . $e->getMessage());
        return false;
    }
}

/** Skills-only save (the "Update Your Skills" modal). */
function qoyne_save_student_skills_strengths(mysqli $conn, int $studentId, array $input): bool {
    return qoyne_save_student_profile_section($conn, $studentId, 'skills', $input);
}

/**
 * Persists the full wizard payload transactionally. Assumes
 * qoyne_validate_student_profile_intake() already returned no errors.
 * Idempotent per student: existing rows for this student in every
 * wizard-owned table are replaced with this submission (the student "can
 * edit their profile and rerun analysis" per spec §15).
 */
function qoyne_save_student_profile_intake(mysqli $conn, int $studentId, array $input): bool {
    $conn->begin_transaction();
    try {
        $status = $input['status'];
        $studyYear = ($status === 'student') ? (int)$input['study_year'] : null;
        $majorText = trim((string)$input['major_text']);
        $gpaValue = ($input['gpa_value'] ?? '') === '' ? null : (float)$input['gpa_value'];
        $gpaScale = (float)($input['gpa_scale'] ?? 4.00);
        $goalContext = trim((string)($input['goal_context'] ?? ''));
        $goalContext = $goalContext === '' ? null : $goalContext;

        $stmt = $conn->prepare("
            INSERT INTO student_profile_intake (student_id, status, study_year, major_text, gpa_value, gpa_scale, goal_context)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              status = VALUES(status), study_year = VALUES(study_year), major_text = VALUES(major_text),
              gpa_value = VALUES(gpa_value), gpa_scale = VALUES(gpa_scale), goal_context = VALUES(goal_context)
        ");
        $stmt->bind_param("isissds", $studentId, $status, $studyYear, $majorText, $gpaValue, $gpaScale, $goalContext);
        if (!$stmt->execute()) throw new Exception("INTAKE_SAVE_FAILED: " . $stmt->error);

        // ---- interests (replace-all) ----
        $del = $conn->prepare("DELETE FROM student_interest_roles WHERE student_id = ?");
        $del->bind_param("i", $studentId);
        $del->execute();
        $insInterest = $conn->prepare("INSERT INTO student_interest_roles (student_id, role_id, rank_position) VALUES (?, ?, ?)");
        $rank = 0;
        foreach ($input['interests'] as $roleId) {
            $rank++;
            $roleIdInt = (int)$roleId;
            $insInterest->bind_param("iii", $studentId, $roleIdInt, $rank);
            if (!$insInterest->execute()) throw new Exception("INTEREST_SAVE_FAILED: " . $insInterest->error);
        }

        qoyne_persist_student_skills_strengths($conn, $studentId, $input);

        qoyne_persist_student_projects($conn, $studentId, $input);
        qoyne_persist_student_courses($conn, $studentId, $input);
        qoyne_persist_student_certificates($conn, $studentId, $input);
        qoyne_persist_student_experiences($conn, $studentId, $input);

        $conn->commit();
        return true;
    } catch (Exception $e) {
        $conn->rollback();
        error_log("[student_profile_intake] save failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Full read-back for wizard prefill and for the pipeline's evidence
 * gathering. Every value here traces to a real stored row — nothing
 * computed or invented in this function.
 */
function qoyne_get_student_profile_intake(mysqli $conn, int $studentId): array {
    $out = [
        'intake' => null,
        'interests' => [],
        'strengths' => [],
        'skills' => [],
        'projects' => [],
        'courses' => [],
        'certificates' => [],
        'experiences' => [],
    ];

    $stmt = $conn->prepare("SELECT * FROM student_profile_intake WHERE student_id = ? LIMIT 1");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['intake'] = $stmt->get_result()->fetch_assoc() ?: null;

    $stmt = $conn->prepare("
        SELECT sir.role_id, sir.rank_position, cr.role_key, cr.role_name
        FROM student_interest_roles sir
        JOIN career_roles cr ON cr.id = sir.role_id
        WHERE sir.student_id = ?
        ORDER BY sir.rank_position ASC
    ");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['interests'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("
        SELECT sss.skill_id, sss.rank_position, s.skill_name
        FROM student_strength_skills sss
        JOIN skills s ON s.id = sss.skill_id
        WHERE sss.student_id = ?
        ORDER BY sss.rank_position ASC
    ");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['strengths'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("
        SELECT us.skill_id, s.skill_name, us.self_reported_level
        FROM user_skills us
        JOIN skills s ON s.id = us.skill_id
        WHERE us.user_id = ? AND us.source = 'profile_wizard'
        ORDER BY s.skill_name ASC
    ");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['skills'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, title, description, technologies_text FROM student_profile_projects WHERE student_id = ? ORDER BY id ASC");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['projects'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, title, provider, completed_at FROM student_profile_courses WHERE student_id = ? ORDER BY id ASC");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['courses'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, name, provider, issued_at, url FROM student_declared_certificates WHERE student_id = ? ORDER BY id ASC");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['certificates'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare("SELECT id, type, organization, role_title, start_at, end_at, description FROM experiences WHERE user_id = ? ORDER BY start_at DESC");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $out['experiences'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    return $out;
}

/**
 * Store the skills found in the student's CV (job simulator) on their
 * profile, as user_skills rows with source 'cv'. Names are mapped to existing
 * catalog skills first (qoyne_find_catalog_skill), so no duplicates are made.
 * A skill the student already has from another source (profile wizard,
 * course/task evidence) is left exactly as it is. Re-analysing a CV replaces
 * the previous CV-sourced rows only. Returns the stored skill names.
 */
function qoyne_persist_cv_skills(mysqli $conn, int $userId, array $names): array {
    $ids = [];
    foreach ($names as $n) {
        if (!is_scalar($n)) continue;
        $n = trim((string)$n);
        if ($n === '' || mb_strlen($n) > 120) continue;
        $id = qoyne_resolve_or_create_skill($conn, $n);
        if ($id !== null) $ids[$id] = $n;
    }

    $conn->begin_transaction();
    try {
        if ($ids) {
            $place = implode(',', array_fill(0, count($ids), '?'));
            $del = $conn->prepare("DELETE FROM user_skills WHERE user_id = ? AND source = 'cv' AND skill_id NOT IN ($place)");
            $args = array_merge([$userId], array_keys($ids));
            $del->bind_param(str_repeat('i', count($args)), ...$args);
        } else {
            $del = $conn->prepare("DELETE FROM user_skills WHERE user_id = ? AND source = 'cv'");
            $del->bind_param("i", $userId);
        }
        $del->execute();

        $ins = $conn->prepare("INSERT IGNORE INTO user_skills (user_id, skill_id, source, confidence) VALUES (?, ?, 'cv', 0.8)");
        foreach (array_keys($ids) as $sid) {
            $ins->bind_param("ii", $userId, $sid);
            $ins->execute();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return array_values($ids);
}
