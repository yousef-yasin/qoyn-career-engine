<?php
/**
 * utbn-backend/lib/skill_fit.php
 *
 * Single source of truth for the deterministic, weighted Company <-> Student
 * skill-fit calculation, shared by BOTH directions of Career Fit:
 *  - Student -> Company (lib/student_company_fit.php)
 *  - Company -> Student (lib/company_student_fit.php)
 *
 * Formula (implemented exactly once, here, and nowhere else):
 *   fit_percent = sum(weight of this company's company_technical_skills
 *                 rows whose NAME fuzzy-matches (qoyne_skill_names_similar(),
 *                 defined below) any of the student's user_skills)
 *                 / sum(weight of ALL of this company's
 *                 company_technical_skills rows)
 *                 * 100
 *
 * Membership was originally exact skill_id equality. Changed to a fuzzy
 * NAME match for the same reason lib/company_path_matching.php's coverage
 * calculation already needed it (see qoyne_skill_names_similar()'s own
 * docblock): the same real-world skill routinely ends up as two different
 * skill_id rows -- a student's profile-wizard-resolved "machine learning"
 * (ESCO) vs a company PDF's AI-extracted "Machine Learning (ML)"
 * (student_declared) -- because qoyne_resolve_or_create_skill() only does
 * exact case-insensitive string matching. Under the old exact-ID rule this
 * genuine overlap silently scored as zero matching skills. Still fully
 * deterministic/auditable -- no AI/LLM call, same proven normalize +
 * alias + substring + Jaccard algorithm already used for company<->path
 * matching, just applied here too.
 *
 * No AI call, no role-level coverage_score, no company_career_path_matches
 * / company_path_matches involvement of any kind. A company with zero
 * company_technical_skills rows returns has_company_skills_data=false and
 * fit_percent=0 -- an honest "requirements not available yet" state, never
 * a fabricated score.
 */
function qoyne_compute_company_student_skill_fit(mysqli $conn, int $companyId, int $studentId): array {
  $companySkillsStmt = $conn->prepare("
    SELECT cts.skill_id, s.skill_name, cts.weight
    FROM company_technical_skills cts
    JOIN skills s ON s.id = cts.skill_id
    WHERE cts.company_id = ?
    ORDER BY cts.weight DESC, s.skill_name ASC
  ");
  $companySkillsStmt->bind_param("i", $companyId);
  $companySkillsStmt->execute();
  $companySkills = $companySkillsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

  $totalWeight = array_sum(array_column($companySkills, "weight"));

  $studentSkillsStmt = $conn->prepare("SELECT s.skill_name FROM user_skills us JOIN skills s ON s.id = us.skill_id WHERE us.user_id = ?");
  $studentSkillsStmt->bind_param("i", $studentId);
  $studentSkillsStmt->execute();
  $studentSkillNames = array_column($studentSkillsStmt->get_result()->fetch_all(MYSQLI_ASSOC), "skill_name");

  $matchingSkills = [];
  $missingSkills = [];
  foreach ($companySkills as $cs) {
    $isMatch = false;
    foreach ($studentSkillNames as $ssName) {
      if (qoyne_student_skill_matches($cs["skill_name"], $ssName)) { $isMatch = true; break; }
    }
    if ($isMatch) $matchingSkills[] = $cs; else $missingSkills[] = $cs;
  }

  $matchedWeight = array_sum(array_column($matchingSkills, "weight"));
  $fitPercent = $totalWeight > 0 ? round(($matchedWeight / $totalWeight) * 100, 2) : 0.0;

  return [
    "fit_percent" => $fitPercent,
    "has_company_skills_data" => $totalWeight > 0,
    "matching_skills" => $matchingSkills,
    "missing_skills" => $missingSkills,
    "matching_skill_count" => count($matchingSkills),
    "missing_skill_count" => count($missingSkills),
  ];
}

/**
 * Deterministic, dependency-free text-similarity check for job-role/title
 * comparison -- mirrors the normalize/substring/Jaccard logic already
 * proven in ai-service/services/skill_gap_engine.py (normalize_text() +
 * skills_similar()), ported as a small pure PHP function rather than a
 * per-(company,student) network round-trip to ai-service for a trivial
 * string compare. Used only for the role-alignment bonus in
 * lib/student_company_fit.php -- never for skill-name matching, which
 * stays the exact-skill_id overlap above.
 */
function qoyne_normalize_role_text($s): string {
  $s = mb_strtolower(trim((string)($s ?? '')));
  $s = str_replace(['،', ';', '|'], ',', $s);
  $s = str_replace(['/', '-', '_'], ' ', $s);
  $s = preg_replace('/[^\p{L}\p{N}+#.\s,]/u', ' ', $s);
  $s = preg_replace('/\s+/', ' ', $s);
  return trim((string)$s);
}

function qoyne_role_token_set(string $s): array {
  static $stopwords = ['and', 'or', 'the', 'a', 'an', 'of', 'to', 'for', 'in', 'on', 'with'];
  $s = qoyne_normalize_role_text($s);
  if ($s === '') return [];
  $tokens = preg_split('/\s+/', $s) ?: [];
  $tokens = array_filter($tokens, fn($t) => $t !== '' && !in_array($t, $stopwords, true));
  return array_values(array_unique($tokens));
}

/**
 * Deterministic skill-name similarity -- ported from the exact algorithm
 * already proven in ai-service/services/skill_gap_engine.py
 * (canonical_skill_name() + skills_similar(): normalize, common
 * abbreviation aliases, substring containment, then word-set Jaccard
 * >= 0.5). Needed because qoyne_resolve_or_create_skill() (lib/student_profile_intake.php)
 * only does exact case-insensitive string matching -- an AI-extracted
 * skill name (e.g. "Penetration Testing") essentially never exact-matches
 * the ESCO-sourced vocabulary role_skills is built from (e.g. "penetration
 * testing tool", "identify ICT system weaknesses"), so a strict skill_id
 * membership test against role_skills silently scores near-zero for every
 * AI-extracted company profile even when the real overlap is strong. This
 * is used ONLY for the company<->career-path coverage calculation below
 * (lib/company_path_matching.php) -- it does not change skill resolution/
 * storage anywhere, including for students, so existing skill_id-based
 * matching (lib/skill_fit.php's own company<->student formula above) is
 * completely unaffected.
 */
function qoyne_canonical_skill_name($s): string {
  $s = qoyne_normalize_role_text($s);
  $s = preg_replace('/[^a-z0-9+#.\s]/', ' ', $s);
  $s = preg_replace('/\s+/', ' ', $s);
  $s = trim((string)$s);

  static $aliases = [
    'ml' => 'machine learning', 'ai' => 'artificial intelligence', 'js' => 'javascript',
    'ts' => 'typescript', 'py' => 'python', 'cv' => 'computer vision',
    'nlp' => 'natural language processing', 'dl' => 'deep learning', 'nn' => 'neural networks',
    'neural network' => 'neural networks', 'sql db' => 'sql', 'mysql database' => 'mysql',
    'rest api' => 'api', 'restful api' => 'api',
  ];
  return $aliases[$s] ?? $s;
}

function qoyne_skill_token_set(string $s): array {
  static $stopwords = ['and', 'or', 'the', 'a', 'an', 'of', 'to', 'for', 'in', 'on', 'with',
    'using', 'use', 'basic', 'advanced', 'intro', 'introduction', 'skill', 'skills',
    'knowledge', 'competence', 'competencies'];
  $s = qoyne_canonical_skill_name($s);
  if ($s === '') return [];
  $tokens = preg_split('/\s+/', $s) ?: [];
  $tokens = array_filter($tokens, fn($t) => $t !== '' && !in_array($t, $stopwords, true) && mb_strlen($t) > 1);
  return array_values(array_unique($tokens));
}

/**
 * True if $needle appears in $haystack as a whole word/phrase -- bounded
 * on both sides by a non-alphanumeric character or the string's edge, not
 * merely as raw characters inside a longer word. Both inputs are already
 * canonical (lowercase, letters/digits/+/#/. only) by the time this is
 * called, so `.`, spaces, and string edges are exactly the valid
 * boundaries; another letter or digit immediately touching $needle is not.
 */
function qoyne_skill_bounded_in(string $needle, string $haystack): bool {
  if ($needle === '' || $haystack === '') return false;
  $pattern = '/(?<![a-z0-9])' . preg_quote($needle, '/') . '(?![a-z0-9])/u';
  return (bool)preg_match($pattern, $haystack);
}

/**
 * "Is this the same skill?" for a STUDENT's skill against a required skill
 * (student<->project and company<->student fit). Stricter than
 * qoyne_skill_names_similar(), whose containment / 50 % word-overlap rules are
 * right for company<->ESCO path coverage but made "React" satisfy
 * "React Forms" and "React Router", and "CSS" satisfy "Tailwind CSS".
 * Same skill = equal after canonicalisation and dropping spelling-only noise
 * (".js"/"js" suffix, "framework", "library", version numbers), so
 * "React" == "React.js" == "ReactJS 18", "Node" == "Node.js", but
 * "React" != "React Router".
 */
function qoyne_skill_core_name(string $s): string {
  $s = qoyne_canonical_skill_name($s);
  $s = preg_replace('/\.?js\b/', '', $s);                       // react.js / reactjs / node.js
  $s = preg_replace('/\b(framework|library|lib|programming|language|v?\d+(\.\d+)*)\b/', ' ', $s);
  $s = preg_replace('/[.\s]+/', ' ', (string)$s);
  return trim((string)$s);
}

function qoyne_student_skill_matches(string $required, string $studentSkill): bool {
  $a = qoyne_canonical_skill_name($required);
  $b = qoyne_canonical_skill_name($studentSkill);
  if ($a === '' || $b === '') return false;
  if ($a === $b) return true;
  $ca = qoyne_skill_core_name($a);
  $cb = qoyne_skill_core_name($b);
  return $ca !== '' && $ca === $cb;
}

function qoyne_skill_names_similar(string $a, string $b): bool {
  $a = qoyne_canonical_skill_name($a);
  $b = qoyne_canonical_skill_name($b);
  if ($a === '' || $b === '') return false;
  if ($a === $b) return true;
  // Substring containment is only meaningful once both sides have some
  // real length -- without this guard, a very short skill name (e.g. a
  // single-letter ESCO entry like "R", meaning the R programming
  // language) trivially appears as a raw substring inside almost any
  // longer skill name (e.g. "Network Security" contains the letter "r"),
  // producing false-positive matches against nearly everything. The
  // shorter side must be at least 3 characters for containment to count.
  //
  // Containment also requires a real word boundary on the containing
  // side, not a raw character substring -- without this, "java" is a raw
  // substring of "javascript" (a well-known false-friend pair: two
  // genuinely different skills) and would wrongly match. A boundary is
  // "not immediately preceded/followed by another letter or digit", so
  // "react" still correctly matches inside "react.js" (bounded by the
  // string edges and a ".") while "java" does NOT match inside
  // "javascript" (immediately followed by "s", not a boundary).
  if (mb_strlen($a) >= 3 && mb_strlen($b) >= 3 && (qoyne_skill_bounded_in($a, $b) || qoyne_skill_bounded_in($b, $a))) return true;

  $ta = qoyne_skill_token_set($a);
  $tb = qoyne_skill_token_set($b);
  if (!$ta || !$tb) return false;

  $inter = count(array_intersect($ta, $tb));
  $union = count(array_unique(array_merge($ta, $tb)));
  if ($union === 0) return false;

  return ($inter / $union) >= 0.5;
}

function qoyne_roles_similar(string $a, string $b): bool {
  $a = qoyne_normalize_role_text($a);
  $b = qoyne_normalize_role_text($b);
  if ($a === '' || $b === '') return false;
  if ($a === $b) return true;
  // Word-boundary-bounded containment (see qoyne_skill_bounded_in()) --
  // same false-friend risk as skill names (e.g. a short role name
  // embedded as raw characters inside an unrelated longer one).
  if (qoyne_skill_bounded_in($a, $b) || qoyne_skill_bounded_in($b, $a)) return true;

  $ta = qoyne_role_token_set($a);
  $tb = qoyne_role_token_set($b);
  if (!$ta || !$tb) return false;

  $inter = count(array_intersect($ta, $tb));
  $union = count(array_unique(array_merge($ta, $tb)));
  if ($union === 0) return false;

  return ($inter / $union) >= 0.5;
}

/**
 * THE single canonical student<->company match calculation. Both
 * directions -- lib/student_company_fit.php's qoyne_run_student_company_fit()
 * (student's Career Fit page) and lib/company_student_fit.php's
 * qoyne_run_company_student_fit() (company's Matched Students panel) --
 * call this one function instead of each independently blending the
 * skill-fit base with a role-alignment bonus, so a given (student,
 * company) pair always produces byte-identical results regardless of
 * which direction asked. Previously the role-alignment bonus existed only
 * inside the student->company direction; the company->student direction
 * called qoyne_compute_company_student_skill_fit() directly and so
 * silently disagreed with the other direction for the same pair.
 *
 * Base: qoyne_compute_company_student_skill_fit()'s weighted, fuzzy-name
 * skill overlap -- exposed unchanged as skill_fit_percent.
 *
 * Bonus: if the student's selected path's career role fuzzy-matches
 * (qoyne_roles_similar()) any of the company's posted job roles, a flat
 * +10 is added to produce fit_percent -- but ONLY when skill_fit_percent
 * is already > 0. This is a real, fixed defect: the bonus previously
 * applied unconditionally (min(100, skill_fit_percent * 0.85 + 15)), so a
 * company/student pair with ZERO actual skill overlap could still show a
 * 15% "Skill Fit" purely from role alignment -- exactly the misleading
 * number a real bug report was filed against. Role alignment can no
 * longer manufacture a nonzero score by itself; skill_fit_percent is
 * always returned alongside fit_percent so a caller can show the real
 * skill-only number and the bonus separately if it wants to.
 */
function qoyne_compute_student_company_match(mysqli $conn, int $studentId, int $companyId): array {
  $fit = qoyne_compute_company_student_skill_fit($conn, $companyId, $studentId);
  $skillFitPercent = $fit["fit_percent"];

  $roleAligned = false;
  if ($fit["has_company_skills_data"]) {
    $roleNameStmt = $conn->prepare("
      SELECT cr.role_name
      FROM user_selected_path usp
      JOIN learning_paths lp ON lp.id = usp.path_id
      LEFT JOIN career_roles cr ON cr.role_key = lp.role_key
      WHERE usp.user_id = ? LIMIT 1
    ");
    $roleNameStmt->bind_param("i", $studentId);
    $roleNameStmt->execute();
    $studentRoleName = $roleNameStmt->get_result()->fetch_assoc()["role_name"] ?? null;

    if ($studentRoleName) {
      $roleTitlesStmt = $conn->prepare("SELECT role_title FROM company_roles WHERE company_id = ?");
      $roleTitlesStmt->bind_param("i", $companyId);
      $roleTitlesStmt->execute();
      foreach ($roleTitlesStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (qoyne_roles_similar($studentRoleName, (string)$row["role_title"])) { $roleAligned = true; break; }
      }
    }
  }

  // The bonus amplifies a real match; it never creates one. Role
  // alignment with zero real skill overlap leaves fit_percent at 0 -- the
  // UI's "Skill Fit" must never read as a match when there isn't one.
  $fit["fit_percent"] = ($roleAligned && $skillFitPercent > 0)
    ? min(100.0, round($skillFitPercent + 10, 2))
    : $skillFitPercent;
  $fit["skill_fit_percent"] = $skillFitPercent;
  $fit["role_alignment_bonus_applied"] = $roleAligned;

  return $fit;
}

/**
 * QOYN Phase 3 Luma -- student <-> PROJECT skill fit. Deliberately a
 * separate function from qoyne_compute_student_company_match() above (a
 * Phase 3 project's required skills are the AI-decomposed task skill set
 * for ONE specific project, not a company's whole company_technical_skills
 * profile -- a genuinely different scope, per the Luma spec's own
 * instruction to "extend carefully rather than duplicating"), but it
 * reuses the exact same fuzzy-matching primitives this file already
 * proved out for the company direction (qoyne_skill_names_similar(),
 * qoyne_roles_similar()) instead of inventing a second matching algorithm.
 * Formula matches the Luma spec's own recommended shape exactly:
 *   base_skill_fit = weighted_overlap(student_skills, project_required_skills)
 *   role_bonus = bounded bonus when the student's selected path's role
 *                aligns with one of the project's real task role_keys
 *   project_match = min(100, round(base_skill_fit * 0.85 + role_bonus))
 * A project with zero phase3_project_skills rows (not yet converted, or a
 * genuinely skill-less blueprint) returns has_project_skills_data=false and
 * fit_percent=0 -- honest, never fabricated. Zero real overlap is always 0,
 * never a role-bonus-only nonzero score (same rule as the company
 * direction above).
 */
function qoyne_compute_student_project_skill_fit(mysqli $conn, int $projectId, int $studentId): array {
  $projSkillsStmt = $conn->prepare("
    SELECT skill_name, weight
    FROM phase3_project_skills
    WHERE project_id = ?
    ORDER BY weight DESC, skill_name ASC
  ");
  $projSkillsStmt->bind_param("i", $projectId);
  $projSkillsStmt->execute();
  $projectSkills = $projSkillsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

  $totalWeight = array_sum(array_column($projectSkills, "weight"));

  $studentSkillsStmt = $conn->prepare("SELECT s.skill_name FROM user_skills us JOIN skills s ON s.id = us.skill_id WHERE us.user_id = ?");
  $studentSkillsStmt->bind_param("i", $studentId);
  $studentSkillsStmt->execute();
  $studentSkillNames = array_column($studentSkillsStmt->get_result()->fetch_all(MYSQLI_ASSOC), "skill_name");

  $matchingSkills = [];
  $missingSkills = [];
  foreach ($projectSkills as $ps) {
    $isMatch = false;
    foreach ($studentSkillNames as $ssName) {
      if (qoyne_student_skill_matches($ps["skill_name"], $ssName)) { $isMatch = true; break; }
    }
    if ($isMatch) $matchingSkills[] = $ps; else $missingSkills[] = $ps;
  }

  $matchedWeight = array_sum(array_column($matchingSkills, "weight"));
  $baseSkillFit = $totalWeight > 0 ? round(($matchedWeight / $totalWeight) * 100, 2) : 0.0;

  return [
    "base_skill_fit" => $baseSkillFit,
    "has_project_skills_data" => $totalWeight > 0,
    "matching_skills" => $matchingSkills,
    "missing_skills" => $missingSkills,
    "matching_skill_count" => count($matchingSkills),
    "missing_skill_count" => count($missingSkills),
  ];
}

function qoyne_compute_student_project_match(mysqli $conn, int $studentId, int $projectId): array {
  $fit = qoyne_compute_student_project_skill_fit($conn, $projectId, $studentId);
  $baseSkillFit = $fit["base_skill_fit"];

  $roleAligned = false;
  if ($fit["has_project_skills_data"]) {
    $roleNameStmt = $conn->prepare("
      SELECT cr.role_name
      FROM user_selected_path usp
      JOIN learning_paths lp ON lp.id = usp.path_id
      LEFT JOIN career_roles cr ON cr.role_key = lp.role_key
      WHERE usp.user_id = ? LIMIT 1
    ");
    $roleNameStmt->bind_param("i", $studentId);
    $roleNameStmt->execute();
    $studentRoleName = $roleNameStmt->get_result()->fetch_assoc()["role_name"] ?? null;

    if ($studentRoleName) {
      $projRolesStmt = $conn->prepare("SELECT DISTINCT role_name FROM phase3_tasks WHERE project_id = ? AND role_name IS NOT NULL AND role_name <> ''");
      $projRolesStmt->bind_param("i", $projectId);
      $projRolesStmt->execute();
      foreach ($projRolesStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (qoyne_roles_similar($studentRoleName, (string)$row["role_name"])) { $roleAligned = true; break; }
      }
    }
  }

  // Bounded bonus (+10), and -- same rule as the company direction -- it
  // can only amplify a real match, never manufacture one out of zero real
  // skill overlap.
  $fit["fit_percent"] = ($roleAligned && $baseSkillFit > 0)
    ? min(100.0, round($baseSkillFit * 0.85 + 10, 2))
    : ($baseSkillFit > 0 ? min(100.0, round($baseSkillFit * 0.85, 2)) : 0.0);
  $fit["role_alignment_bonus_applied"] = $roleAligned;

  return $fit;
}
