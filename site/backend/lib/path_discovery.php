<?php
/**
 * utbn-backend/lib/path_discovery.php
 *
 * "Discover Your Best Path" — student-facing career discovery.
 *
 * Reuses, does not duplicate:
 *  - lib/student_ai_pipeline.php (qoyne_build_student_ai_profile, the
 *    Gemini/JSON-validation/upsert conventions, and the async refresh
 *    queue) — the exact same "real profile in, one grounded Gemini call,
 *    validate JSON, upsert" pattern every Sprint 6 student pipeline stage
 *    already uses.
 *  - lib/gemini_client.php (qoyne_gemini_ask) via student_ai_pipeline.php.
 *  - lib/ai_pipeline_helpers.php (qoyne_pipeline_prompt_field,
 *    qoyne_pipeline_strip_json_fences) via student_ai_pipeline.php.
 *
 * There is no external career/market-data API configured anywhere in this
 * project (verified — only GEMINI_API_KEY/GEMINI_MODEL and the local
 * ai-service exist in .env). So recommendations combine two real sources
 * only:
 *  (a) QOYN's own internal career_roles/role_skills data — real, deterministic
 *      skill-coverage percentages computed directly from role_skills vs
 *      user_skills, the same formula api/get_top_roles.php already uses.
 *  (b) Gemini's own general knowledge for careers outside QOYN's system,
 *      explicitly instructed never to invent statistics, named reports, or
 *      companies it cannot verify — and to say so plainly in "source".
 */

require_once __DIR__ . '/student_ai_pipeline.php';

/**
 * Fixed questionnaire — 6 questions covering interests, problem-solving /
 * work preference, experience, career goal, priorities, and environment
 * fit. Single source of truth: the frontend renders these as given, the
 * backend validates answers against this same list, so the two can never
 * drift apart.
 */
function qoyne_path_discovery_questions(): array {
  return [
    [
      "id" => "interests",
      "type" => "multi",
      "max_select" => 3,
      "text" => "Which of these fields genuinely excite you?",
      "subtitle" => "Pick up to 3 — go with what draws you in, not what sounds impressive.",
      "options" => [
        ["value" => "web_apps", "label" => "Building websites & mobile apps"],
        ["value" => "data_ai", "label" => "Data, AI & Machine Learning"],
        ["value" => "cybersecurity", "label" => "Cybersecurity & ethical hacking"],
        ["value" => "algorithms", "label" => "Algorithms & problem solving"],
        ["value" => "design_ux", "label" => "Design & user experience"],
        ["value" => "business_product", "label" => "Business & product strategy"],
        ["value" => "infrastructure", "label" => "Infrastructure, cloud & systems"],
        ["value" => "research_science", "label" => "Research & applied science"],
      ],
    ],
    [
      "id" => "work_style",
      "type" => "single",
      "text" => "How do you like to work and solve problems day-to-day?",
      "subtitle" => "There's no wrong answer here — pick what feels most like you.",
      "options" => [
        ["value" => "deep_solo", "label" => "Deep, focused solo problem-solving"],
        ["value" => "team_collab", "label" => "Collaborating closely with a team"],
        ["value" => "fast_building", "label" => "Fast-paced building & shipping"],
        ["value" => "data_analysis", "label" => "Analyzing data & finding patterns"],
        ["value" => "investigating", "label" => "Investigating & breaking down complex systems"],
        ["value" => "leading", "label" => "Leading and organizing people & projects"],
      ],
    ],
    [
      "id" => "experience_level",
      "type" => "single",
      "text" => "Where are you right now in your technical journey?",
      "subtitle" => "Be honest — this helps us recommend the right starting point.",
      "options" => [
        ["value" => "beginner", "label" => "Just starting out, little to no experience"],
        ["value" => "self_taught", "label" => "Some self-taught learning or coursework"],
        ["value" => "few_projects", "label" => "Built a few personal or class projects"],
        ["value" => "internship", "label" => "Have internship or real work experience"],
        ["value" => "advanced", "label" => "Comfortable delivering real-world projects"],
      ],
    ],
    [
      "id" => "career_goal",
      "type" => "single",
      "text" => "What are you hoping to achieve in your career right now?",
      "subtitle" => "Choose the one that matters most to you today.",
      "options" => [
        ["value" => "first_job", "label" => "Land my first tech job quickly"],
        ["value" => "deep_expertise", "label" => "Build deep technical expertise"],
        ["value" => "start_company", "label" => "Start my own company or product"],
        ["value" => "big_tech", "label" => "Work at a well-known, large tech company"],
        ["value" => "real_impact", "label" => "Make a real-world impact (health, security, society)"],
        ["value" => "not_sure", "label" => "Keep my options open / not sure yet"],
      ],
    ],
    [
      "id" => "priorities",
      "type" => "multi",
      "max_select" => 3,
      "text" => "What matters most to you in a career?",
      "subtitle" => "Pick up to 3 — these help us weigh the trade-offs for you.",
      "options" => [
        ["value" => "salary", "label" => "High salary potential"],
        ["value" => "job_security", "label" => "Job security & strong market demand"],
        ["value" => "creative_freedom", "label" => "Creative freedom"],
        ["value" => "work_life_balance", "label" => "Work-life balance"],
        ["value" => "fast_growth", "label" => "Fast growth & steep learning curve"],
        ["value" => "remote_flexibility", "label" => "Remote work flexibility"],
        ["value" => "prestige", "label" => "Prestige & recognition"],
      ],
    ],
    [
      "id" => "environment",
      "type" => "single",
      "text" => "What kind of environment do you see yourself thriving in?",
      "subtitle" => "Think about where you'd actually do your best work.",
      "options" => [
        ["value" => "startup", "label" => "Startup — fast & scrappy"],
        ["value" => "large_company", "label" => "Large company — stable & structured"],
        ["value" => "freelance", "label" => "Freelance / independent"],
        ["value" => "research_academic", "label" => "Research or academic setting"],
        ["value" => "agency", "label" => "Agency — varied client projects"],
        ["value" => "no_preference", "label" => "No strong preference"],
      ],
    ],
  ];
}

/**
 * Validates raw {question_id, value} / {question_id, values} answers against
 * qoyne_path_discovery_questions(), and resolves each answer to its real
 * option label(s) for the prompt (never trusts client-supplied labels).
 * Returns null if the answers are malformed or incomplete.
 */
function qoyne_path_discovery_validate_answers(array $rawAnswers): ?array {
  $questions = qoyne_path_discovery_questions();
  $byId = [];
  foreach ($questions as $q) $byId[$q["id"]] = $q;

  $answered = [];
  foreach ($rawAnswers as $entry) {
    if (!is_array($entry) || !isset($entry["question_id"])) continue;
    $answered[(string)$entry["question_id"]] = $entry;
  }

  $resolved = [];
  foreach ($questions as $q) {
    $entry = $answered[$q["id"]] ?? null;
    if (!$entry) return null; // every question is required

    $validValues = array_column($q["options"], "value");
    $labelByValue = array_combine($validValues, array_column($q["options"], "label"));

    if ($q["type"] === "multi") {
      $values = is_array($entry["values"] ?? null) ? $entry["values"] : [];
      $values = array_values(array_unique(array_map("strval", $values)));
      $values = array_values(array_filter($values, fn($v) => in_array($v, $validValues, true)));
      if (!$values) return null;
      $max = (int)($q["max_select"] ?? count($validValues));
      if (count($values) > $max) $values = array_slice($values, 0, $max);
      $resolved[] = [
        "question_id" => $q["id"],
        "question_text" => $q["text"],
        "values" => $values,
        "labels" => array_map(fn($v) => $labelByValue[$v], $values),
      ];
    } else {
      $value = (string)($entry["value"] ?? "");
      if (!in_array($value, $validValues, true)) return null;
      $resolved[] = [
        "question_id" => $q["id"],
        "question_text" => $q["text"],
        "values" => [$value],
        "labels" => [$labelByValue[$value]],
      ];
    }
  }

  return $resolved;
}

/**
 * Real, deterministic skill-coverage per internal QOYN role for this
 * student — same weighted formula as api/get_top_roles.php (SUM(weight *
 * confidence) / SUM(weight)), computed for ALL roles (not just top 3) so
 * the AI has grounded, real data for every internal candidate, plus the
 * real required/missing skill names so it never has to invent them.
 */
function qoyne_path_discovery_internal_candidates(mysqli $conn, int $student_id): array {
  $rolesRes = $conn->query("SELECT id, role_key, role_name FROM career_roles ORDER BY id");
  $roles = $rolesRes ? $rolesRes->fetch_all(MYSQLI_ASSOC) : [];

  $out = [];
  foreach ($roles as $role) {
    $roleId = (int)$role["id"];

    $totalStmt = $conn->prepare("SELECT COALESCE(SUM(weight), 0) AS total FROM role_skills WHERE role_id = ?");
    $totalStmt->bind_param("i", $roleId);
    $totalStmt->execute();
    $totalWeight = (float)($totalStmt->get_result()->fetch_assoc()["total"] ?? 0);

    $coveredStmt = $conn->prepare("
      SELECT COALESCE(SUM(rs.weight * COALESCE(us.confidence, 0)), 0) AS covered
      FROM role_skills rs
      LEFT JOIN user_skills us ON us.skill_id = rs.skill_id AND us.user_id = ?
      WHERE rs.role_id = ?
    ");
    $coveredStmt->bind_param("ii", $student_id, $roleId);
    $coveredStmt->execute();
    $coveredWeight = (float)($coveredStmt->get_result()->fetch_assoc()["covered"] ?? 0);

    $coveragePercent = $totalWeight > 0 ? round(($coveredWeight / $totalWeight) * 100) : 0;

    $skillsStmt = $conn->prepare("
      SELECT s.skill_name, rs.weight,
             (rs.skill_id IN (SELECT skill_id FROM user_skills WHERE user_id = ?)) AS has_it
      FROM role_skills rs
      JOIN skills s ON s.id = rs.skill_id
      WHERE rs.role_id = ?
      ORDER BY rs.weight DESC
      LIMIT 15
    ");
    $skillsStmt->bind_param("ii", $student_id, $roleId);
    $skillsStmt->execute();
    $skillRows = $skillsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $required = array_column($skillRows, "skill_name");
    $missing = array_column(array_filter($skillRows, fn($r) => !$r["has_it"]), "skill_name");

    $out[] = [
      "role_id" => $roleId,
      "role_key" => $role["role_key"],
      "role_name" => $role["role_name"],
      "coverage_percent" => $coveragePercent,
      "required_skills" => array_values($required),
      "missing_skills" => array_values($missing),
    ];
  }

  return $out;
}

function qoyne_path_discovery_build_prompt(array $profile, array $answers, array $internalCandidates): string {
  $skillsText = $profile["skills"] ? implode(", ", $profile["skills"]) : "";
  $projectsText = $profile["project_lines"] ? implode("; ", $profile["project_lines"]) : "";
  $certsText = $profile["certificate_titles"] ? implode(", ", $profile["certificate_titles"]) : "";
  $selectedPathText = $profile["selected_path"] ? ($profile["selected_path"]["title"] . " (" . $profile["selected_path"]["role_key"] . ")") : "";

  $profileLines = [
    "Skills: " . qoyne_pipeline_prompt_field($skillsText),
    "Progress: " . qoyne_pipeline_prompt_field($profile["progress_summary"]),
    "Real projects: " . qoyne_pipeline_prompt_field($projectsText),
    "Certificates: " . qoyne_pipeline_prompt_field($certsText),
    "Currently selected QOYN path: " . qoyne_pipeline_prompt_field($selectedPathText),
  ];
  // Skills/projects/certificates may genuinely all be empty for a brand-new
  // student — that's a real, valid state; qoyne_pipeline_prompt_field()
  // already renders it as "not provided" rather than blocking anything.

  $answerLines = [];
  foreach ($answers as $a) {
    $answerLines[] = $a["question_text"] . ": " . implode(", ", $a["labels"]);
  }

  $roleLines = [];
  foreach ($internalCandidates as $c) {
    $roleLines[] =
      "Role key: {$c['role_key']}\n" .
      "  Role name: " . qoyne_pipeline_prompt_field($c["role_name"]) . "\n" .
      "  Student's current real skill coverage for this role: {$c['coverage_percent']}%\n" .
      "  Required skills: " . qoyne_pipeline_prompt_field(implode(", ", $c["required_skills"])) . "\n" .
      "  Skills the student is still missing for this role: " . qoyne_pipeline_prompt_field(implode(", ", $c["missing_skills"]));
  }

  return
    "You are an AI career-discovery assistant for the QOYN learning platform. A student wants to know " .
    "which career direction best fits them.\n\n" .
    "Only reason from the real information given below. Never invent specific statistics, named reports, " .
    "surveys, companies, or sources you cannot verify. When describing market demand, describe general, " .
    "widely-known, well-established industry trends in plain language instead of specific numbers or " .
    "citations you cannot verify.\n\n" .
    "=== Student profile (real data from the platform; \"not provided\" is a genuine gap, not something " .
    "to guess) ===\n- " . implode("\n- ", $profileLines) . "\n\n" .
    "=== Questionnaire answers ===\n- " . implode("\n- ", $answerLines) . "\n\n" .
    "=== QOYN's own internal career roles (real, already-computed skill coverage for this student) ===\n\n" .
    implode("\n\n", $roleLines) . "\n\n" .
    "=== Task ===\n" .
    "Recommend the TOP 3 career paths for this student, considering BOTH (a) QOYN's internal roles listed " .
    "above, and (b) broader real-world career directions outside QOYN's system, whichever genuinely fit " .
    "this student best based on their profile and answers. Do not favor internal roles just because they " .
    "are listed — recommend an external career if it is a better fit.\n\n" .
    "Return ONLY a single valid JSON array of exactly 3 objects — no markdown, no code fences, no " .
    "commentary before or after it — ordered by score, highest first, in exactly this shape:\n" .
    "[\n" .
    "  {\n" .
    "    \"title\": \"short career title\",\n" .
    "    \"is_internal\": true,\n" .
    "    \"role_key\": \"the exact role_key from the list above if is_internal is true, otherwise null\",\n" .
    "    \"score\": 0,\n" .
    "    \"why_it_matches\": \"2-3 sentences explaining the fit, referencing only the student data and answers given\",\n" .
    "    \"strengths\": [\"short phrase\", \"...\"],\n" .
    "    \"skill_gaps\": [\"short phrase\", \"...\"],\n" .
    "    \"market_demand\": \"one or two sentences on general, well-known demand/outlook, no invented statistics or sources\",\n" .
    "    \"required_skills\": [\"skill\", \"...\"],\n" .
    "    \"source\": \"one short sentence: for internal roles say this is based on QOYN's own internal skill/role data; for others say this is a general AI-generated analysis based on widely-known career knowledge, not a specific external source\"\n" .
    "  }\n" .
    "]\n\n" .
    "\"score\" must be an integer from 0 to 100. Do not recommend the same career twice.";
}

/**
 * Main orchestration: validate answers -> load real student profile
 * (reused, not re-derived) -> real internal-role coverage -> one grounded
 * Gemini call -> validate/clamp JSON -> persist session.
 */
function qoyne_run_path_discovery(mysqli $conn, int $student_id, array $rawAnswers): array {
  $answers = qoyne_path_discovery_validate_answers($rawAnswers);
  if ($answers === null) {
    return [400, ["ok" => false, "error" => "INVALID_ANSWERS"]];
  }

  $profile = qoyne_build_student_ai_profile($conn, $student_id);
  if (!$profile) {
    return [404, ["ok" => false, "error" => "STUDENT_NOT_FOUND"]];
  }

  $internalCandidates = qoyne_path_discovery_internal_candidates($conn, $student_id);
  $knownRoleKeys = array_column($internalCandidates, "role_key");

  $prompt = qoyne_path_discovery_build_prompt($profile, $answers, $internalCandidates);

  $result = qoyne_gemini_ask($prompt);
  if (!$result["ok"]) {
    error_log("[path_discovery.php] GEMINI_CALL_FAILED: " . $result["error"]);
    return [502, ["ok" => false, "error" => "GEMINI_CALL_FAILED"]];
  }

  $text = qoyne_pipeline_strip_json_fences((string)$result["text"]);
  $rawResults = json_decode($text, true);
  if (!is_array($rawResults) || !$rawResults) {
    error_log("[path_discovery.php] DISCOVERY_INVALID_JSON raw=" . substr((string)$text, 0, 500));
    return [502, ["ok" => false, "error" => "DISCOVERY_INVALID_JSON"]];
  }

  $validated = [];
  foreach ($rawResults as $entry) {
    if (!is_array($entry)) continue;
    $title = trim((string)($entry["title"] ?? ""));
    if ($title === "") continue;

    $roleKey = isset($entry["role_key"]) ? trim((string)$entry["role_key"]) : "";
    $isInternal = !empty($entry["is_internal"]) && $roleKey !== "" && in_array($roleKey, $knownRoleKeys, true);
    if (!$isInternal) $roleKey = "";

    $score = is_numeric($entry["score"] ?? null) ? (int)round((float)$entry["score"]) : 0;
    $score = max(0, min(100, $score));

    $toStringList = function ($v): array {
      if (!is_array($v)) return [];
      $out = [];
      foreach ($v as $item) {
        $s = trim((string)$item);
        if ($s !== "") $out[] = $s;
      }
      return $out;
    };

    $validated[] = [
      "title" => $title,
      "is_internal" => $isInternal,
      "role_key" => $isInternal ? $roleKey : null,
      "score" => $score,
      "why_it_matches" => trim((string)($entry["why_it_matches"] ?? "")),
      "strengths" => $toStringList($entry["strengths"] ?? null),
      "skill_gaps" => $toStringList($entry["skill_gaps"] ?? null),
      "market_demand" => trim((string)($entry["market_demand"] ?? "")),
      "required_skills" => $toStringList($entry["required_skills"] ?? null),
      "source" => trim((string)($entry["source"] ?? "")),
    ];
  }

  if (!$validated) {
    error_log("[path_discovery.php] DISCOVERY_NO_VALID_ENTRIES raw=" . substr((string)$text, 0, 500));
    return [502, ["ok" => false, "error" => "DISCOVERY_NO_VALID_ENTRIES"]];
  }

  usort($validated, fn($a, $b) => $b["score"] <=> $a["score"]);
  $validated = array_slice($validated, 0, 3);

  $model = (string)($result["model"] ?? "");
  $answersJson = json_encode($answers, JSON_UNESCAPED_UNICODE);
  $resultsJson = json_encode($validated, JSON_UNESCAPED_UNICODE);

  $saveStmt = $conn->prepare("
    INSERT INTO student_path_discovery_sessions (student_id, answers_json, results_json, ai_model)
    VALUES (?, ?, ?, ?)
  ");
  if (!$saveStmt) { error_log("[path_discovery.php] PREPARE_FAILED_SAVE: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED_SAVE"]]; }
  $saveStmt->bind_param("isss", $student_id, $answersJson, $resultsJson, $model);
  if (!$saveStmt->execute()) {
    error_log("[path_discovery.php] SAVE_FAILED: " . $saveStmt->error);
    return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
  }

  return [200, [
    "ok" => true,
    "session_id" => $saveStmt->insert_id,
    "ai_model" => $model,
    "results" => $validated,
  ]];
}

/**
 * Student explicitly chooses ONE of the 3 saved results. Internal QOYN
 * matches are routed into the existing user_selected_path / user_selected_role
 * tables — the exact same upserts api/set_selected_path.php and
 * api/set_user_role.php already perform — so the manual Path-selection
 * system (and its async refresh trigger) is reused unchanged. External
 * picks are recorded on the session only; no QOYN path/company/course rows
 * are fabricated for them.
 */
function qoyne_select_discovery_result(mysqli $conn, int $student_id, int $session_id, int $result_index): array {
  $stmt = $conn->prepare("SELECT results_json FROM student_path_discovery_sessions WHERE id = ? AND student_id = ? LIMIT 1");
  if (!$stmt) { error_log("[path_discovery.php] PREPARE_FAILED (select_discovery_result): " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED"]]; }
  $stmt->bind_param("ii", $session_id, $student_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row) {
    return [404, ["ok" => false, "error" => "SESSION_NOT_FOUND"]];
  }

  $results = json_decode((string)$row["results_json"], true);
  if (!is_array($results) || !isset($results[$result_index])) {
    return [400, ["ok" => false, "error" => "INVALID_RESULT_INDEX"]];
  }
  $picked = $results[$result_index];

  $isInternal = !empty($picked["is_internal"]) && !empty($picked["role_key"]);
  $roleKey = $isInternal ? (string)$picked["role_key"] : "";

  if ($isInternal) {
    // Re-verify against real data rather than trusting the stored JSON alone.
    $roleStmt = $conn->prepare("SELECT id, role_name FROM career_roles WHERE role_key = ? LIMIT 1");
    $roleStmt->bind_param("s", $roleKey);
    $roleStmt->execute();
    $roleRow = $roleStmt->get_result()->fetch_assoc();

    if (!$roleRow) {
      $isInternal = false; // hallucinated/stale role_key — fall back to external handling
    } else {
      $roleName = (string)$roleRow["role_name"];
      $score = is_numeric($picked["score"] ?? null) ? (float)$picked["score"] : 0;

      $pathStmt = $conn->prepare("SELECT id FROM learning_paths WHERE role_key = ? AND is_published = 1 LIMIT 1");
      $pathStmt->bind_param("s", $roleKey);
      $pathStmt->execute();
      $pathRow = $pathStmt->get_result()->fetch_assoc();
      $pathId = $pathRow ? (int)$pathRow["id"] : null;

      if ($pathId) {
        $upsertPath = $conn->prepare("
          INSERT INTO user_selected_path (user_id, path_id)
          VALUES (?, ?)
          ON DUPLICATE KEY UPDATE path_id = VALUES(path_id), selected_at = CURRENT_TIMESTAMP()
        ");
        $upsertPath->bind_param("ii", $student_id, $pathId);
        $upsertPath->execute();
      }

      $upsertRole = $conn->prepare("
        INSERT INTO user_selected_role (user_id, role_key, role_name, score)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE role_key = VALUES(role_key), role_name = VALUES(role_name), score = VALUES(score)
      ");
      $upsertRole->bind_param("issd", $student_id, $roleKey, $roleName, $score);
      $upsertRole->execute();

      qoyne_enqueue_student_refresh($conn, $student_id, "progress_changed");
      qoyne_trigger_student_async_worker();

      $updateStmt = $conn->prepare("
        UPDATE student_path_discovery_sessions
        SET selected_result_index = ?, selected_is_internal = 1, selected_at = CURRENT_TIMESTAMP()
        WHERE id = ? AND student_id = ?
      ");
      $updateStmt->bind_param("iii", $result_index, $session_id, $student_id);
      $updateStmt->execute();

      return [200, [
        "ok" => true,
        "mode" => "internal",
        "role_key" => $roleKey,
        "role_name" => $roleName,
        "path_id" => $pathId,
        "redirect_url" => "my_courses.php?role_key=" . urlencode($roleKey),
      ]];
    }
  }

  // External career recommendation — recorded, no QOYN path/company/course fabricated.
  $updateStmt = $conn->prepare("
    UPDATE student_path_discovery_sessions
    SET selected_result_index = ?, selected_is_internal = 0, selected_at = CURRENT_TIMESTAMP()
    WHERE id = ? AND student_id = ?
  ");
  $updateStmt->bind_param("iii", $result_index, $session_id, $student_id);
  $updateStmt->execute();

  return [200, [
    "ok" => true,
    "mode" => "external",
    "title" => (string)($picked["title"] ?? ""),
  ]];
}
