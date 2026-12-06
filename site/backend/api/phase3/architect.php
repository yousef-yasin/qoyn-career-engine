<?php
// utbn-backend/api/phase3/architect.php
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/team_lib.php"; // Phase 3.6: shared phase3_compute_dependency_levels(), reused (not duplicated) by the module grouping below and by match.php's team distribution
require_once __DIR__ . "/../../lib/company_opportunity_intake.php"; // Opportunity-level structured skills + company-authored criteria
require_once __DIR__ . "/../../lib/service_urls.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());

require_partner();

/**
 * توحيد role_key ليتوافق مع المسارات الحقيقية في النظام
 */
function normalize_role_key(string $rk): string {
  $rk = strtolower(trim($rk));

  $map = [
    "backend_developer" => "fullstack",
    "frontend_developer" => "fullstack",
    "full_stack_developer" => "fullstack",
    "fullstack_developer" => "fullstack",
    "web_developer" => "fullstack",
"data_scientist" => "ml_engineer",
"data_analyst" => "ml_engineer",
"machine_learning" => "ml_engineer",
    "machine_learning_engineer" => "ml_engineer",
    "ml_engineer" => "ml_engineer",
    "machine_learning_specialist" => "ml_engineer",

    "algorithmic_analyst" => "algorithm_engineer",
    "algorithm_engineer" => "algorithm_engineer",
    "algorithm_specialist" => "algorithm_engineer",

    "security_specialist" => "pentester",
    "security_engineer" => "pentester",
    "penetration_tester" => "pentester",
    "pentester" => "pentester",
    "security_tester" => "pentester",
  ];

  return $map[$rk] ?? $rk;
}

/**
 * اسم role أوضح بعد التطبيع
 */
function normalize_role_name(string $role_key, string $fallbackName = ""): string {
  $role_key = strtolower(trim($role_key));

  $map = [
    "fullstack" => "Fullstack Developer",
    "ml_engineer" => "Machine Learning Engineer",
    "algorithm_engineer" => "Algorithm Engineer",
    "pentester" => "Penetration Tester",
  ];

  return $map[$role_key] ?? ($fallbackName !== "" ? $fallbackName : "Unknown Role");
}

/**
 * Solution B: normalizes a raw roles_needed list (role_key/role_name
 * canonicalized, "project_manager" dropped, exact-role_key deduped --
 * unchanged from what this file always did to the AI's own roles_needed
 * output). Now used on the dedicated /phase3/roles call's response,
 * BEFORE the main /phase3/architect call ever runs, so that call receives
 * an already-clean, fixed role list instead of inventing (and
 * self-policing the consistency of) one itself. Extracted into its own
 * function so both the pre-call normalization and any future caller reuse
 * the exact same logic -- never duplicated.
 */
function phase3_normalize_roles_needed(array $rawRoles, ?string $requiredRoleKey): array {
  $normalizedRoles = [];

  foreach ($rawRoles as $r) {
    if (!is_array($r)) continue;
    $rawRoleKey = (string)($r["role_key"] ?? "");
    // Opportunity's declared Career Path is a fixed constraint, not
    // something a proposed roles_needed list is allowed to override.
    $normRoleKey = $requiredRoleKey !== null ? $requiredRoleKey : normalize_role_key($rawRoleKey);

    // تجاهل project_manager لأنه ليس باث طالب عندك
    if ($requiredRoleKey === null && ($normRoleKey === "project_manager" || $rawRoleKey === "project_manager")) {
      continue;
    }

    // Spec §10 ROLE DESCRIPTION / MY_ROLE/ROLE_GUIDE.md -- additive fields
    // from the same /phase3/roles call, alongside the unchanged role_key/
    // role_name/why. Defensive string/array coercion only (same discipline
    // as every other AI-facing field in this file); never invented here --
    // an AI response missing these simply yields empty values, same as any
    // other under-specified AI output already does.
    $mustUnderstand = array_values(array_filter(array_map(
      fn($x) => trim((string)$x),
      is_array($r["must_understand"] ?? null) ? $r["must_understand"] : []
    ), fn($x) => $x !== ""));
    $notResponsibleFor = array_values(array_filter(array_map(
      fn($x) => trim((string)$x),
      is_array($r["not_responsible_for"] ?? null) ? $r["not_responsible_for"] : []
    ), fn($x) => $x !== ""));
    $workAffects = array_values(array_filter(array_map(
      fn($x) => trim((string)$x),
      is_array($r["work_affects"] ?? null) ? $r["work_affects"] : []
    ), fn($x) => $x !== ""));

    $normalizedRoles[] = [
      "role_key" => $normRoleKey,
      "role_name" => normalize_role_name($normRoleKey, (string)($r["role_name"] ?? "")),
      "why" => (string)($r["why"] ?? ""),
      "responsibility" => (string)($r["responsibility"] ?? ""),
      "must_understand" => $mustUnderstand,
      "not_responsible_for" => $notResponsibleFor,
      "work_affects" => $workAffects,
    ];
  }

  // إزالة التكرار لو backend/frontend صاروا fullstack
  $dedup = [];
  foreach ($normalizedRoles as $r) {
    $dedup[$r["role_key"]] = $r;
  }

  return array_values($dedup);
}

/**
 * Strips a leading "Responsible for " (any case) off an AI-written "why"
 * sentence -- used only by the role-guide fallback generators below so the
 * fallback text doesn't read "you own: Responsible for designing...".
 */
function phase3_strip_responsible_for_prefix(string $s): string {
  return (string)preg_replace('/^\s*responsible for\s+/i', '', trim($s));
}

/**
 * Splits a "why" sentence's core clause (before its first " to ", which is
 * treated as the sentence's purpose/goal clause, e.g. "...data
 * normalization TO ENSURE data consistency") into individual concept
 * phrases on commas/"and". Real, project-specific text every time -- this
 * is a deterministic transformation of the AI's own already-project-
 * specific "why" output, never invented content.
 */
function phase3_split_why_into_phrases(string $why): array {
  $core = phase3_strip_responsible_for_prefix($why);
  $toPos = stripos($core, " to ");
  if ($toPos !== false) {
    $core = substr($core, 0, $toPos);
  }
  $core = trim($core, " .");
  if ($core === "") return [];
  $fragments = preg_split('/,\s*and\s+|,\s*|\s+and\s+/i', $core) ?: [];
  return array_values(array_filter(array_map("trim", $fragments), fn($f) => $f !== ""));
}

/**
 * Spec §10 ROLE DESCRIPTION -- deterministic fallback content for ONE
 * role, used only when /phase3/roles didn't return that field itself
 * (verified: llama3.2:3b reliably omits these 4 fields on real runs even
 * with an extended schema/prompt -- a real, reproducible model-adherence
 * limitation, confirmed by both a live regeneration and an isolated direct
 * call with the same input). Built entirely from data this project's OWN
 * pipeline already produced -- this role's own "why", the project's own
 * title/description, and the OTHER real roles already in this project's
 * roles_needed -- never a static template shared identically across
 * projects, and never a reference to a role that doesn't actually exist
 * in this project.
 */
function phase3_role_guide_fallback(array $role, array $otherRoles, string $projectTitle, string $projectDescription): array {
  $roleName = (string)($role["role_name"] !== "" ? $role["role_name"] : $role["role_key"]);
  $why = trim((string)($role["why"] ?? ""));
  $titleTrim = trim($projectTitle);
  $descTrim = trim($projectDescription);
  $descSnippet = mb_substr($descTrim, 0, 160) . (mb_strlen($descTrim) > 160 ? "..." : "");

  // responsibility: expands the role's own real "why" into a fuller,
  // project-referencing paragraph rather than restating it verbatim.
  $whyBody = phase3_strip_responsible_for_prefix($why);
  $responsibility = "As the {$roleName} on this project" . ($titleTrim !== "" ? " (\"{$titleTrim}\")" : "") . ", you are responsible for "
    . ($whyBody !== "" ? $whyBody : "the technical responsibility this role was proposed for.");
  if ($descSnippet !== "") {
    $responsibility .= " This directly supports the project's goal: {$descSnippet}";
  }

  // must_understand: the role's own "why", split into concrete phrases.
  $mustUnderstand = phase3_split_why_into_phrases($why);
  if (!$mustUnderstand) {
    $mustUnderstand = ["{$roleName}'s core technical responsibility on this project"];
  }

  // not_responsible_for: one explicit boundary per OTHER real role already
  // in this project -- never a role that isn't actually proposed here.
  $notResponsibleFor = [];
  foreach (array_slice($otherRoles, 0, 5) as $other) {
    $otherWhy = trim((string)($other["why"] ?? ""));
    $otherName = (string)($other["role_name"] !== "" ? $other["role_name"] : $other["role_key"]);
    if ($otherWhy !== "") {
      $notResponsibleFor[] = phase3_strip_responsible_for_prefix($otherWhy) . " -- owned by the {$otherName}, not this role.";
    } else {
      $notResponsibleFor[] = "{$otherName}'s own responsibilities on this project.";
    }
  }
  if (!$notResponsibleFor) {
    $notResponsibleFor = ["Work outside {$roleName}'s own defined responsibility for this project."];
  }

  // work_affects: the why's own purpose/goal clause (the part after its
  // first " to "), plus the OTHER real roles this role's work feeds into.
  $workAffects = [];
  $toPos = stripos(phase3_strip_responsible_for_prefix($why), " to ");
  if ($toPos !== false) {
    $purpose = trim(substr(phase3_strip_responsible_for_prefix($why), $toPos + 4), " .");
    if ($purpose !== "") $workAffects[] = $purpose;
  }
  foreach (array_slice($otherRoles, 0, 4) as $other) {
    $otherName = (string)($other["role_name"] !== "" ? $other["role_name"] : $other["role_key"]);
    $workAffects[] = "collaboration with the {$otherName}";
  }
  if (!$workAffects) {
    $workAffects = [$titleTrim !== "" ? "the overall \"{$titleTrim}\" project" : "this project's overall delivery"];
  }

  return [
    "responsibility" => $responsibility,
    "must_understand" => $mustUnderstand,
    "not_responsible_for" => $notResponsibleFor,
    "work_affects" => $workAffects,
  ];
}

/**
 * Spec §10 ROLE DESCRIPTION -- guarantees every role in $roles ends up with
 * non-empty responsibility/must_understand/not_responsible_for/work_affects,
 * using the AI's own values when present (never overwritten) and the
 * deterministic, project-specific fallback above otherwise. Operates
 * strictly IN PLACE on the roles already decided by /phase3/roles -- same
 * array length, same role_keys in, same role_keys out -- so this can never
 * add, remove, or rename a role. No AI call.
 */
function phase3_ensure_role_guide_fields(array $roles, string $projectTitle, string $projectDescription): array {
  foreach ($roles as $i => $role) {
    $needsResponsibility = trim((string)($role["responsibility"] ?? "")) === "";
    $needsMustUnderstand = empty($role["must_understand"]);
    $needsNotResponsibleFor = empty($role["not_responsible_for"]);
    $needsWorkAffects = empty($role["work_affects"]);

    if (!$needsResponsibility && !$needsMustUnderstand && !$needsNotResponsibleFor && !$needsWorkAffects) {
      continue;
    }

    $otherRoles = [];
    foreach ($roles as $j => $r2) {
      if ($j !== $i) $otherRoles[] = $r2;
    }
    $fallback = phase3_role_guide_fallback($role, $otherRoles, $projectTitle, $projectDescription);

    if ($needsResponsibility) $roles[$i]["responsibility"] = $fallback["responsibility"];
    if ($needsMustUnderstand) $roles[$i]["must_understand"] = $fallback["must_understand"];
    if ($needsNotResponsibleFor) $roles[$i]["not_responsible_for"] = $fallback["not_responsible_for"];
    if ($needsWorkAffects) $roles[$i]["work_affects"] = $fallback["work_affects"];
  }
  return $roles;
}

/**
 * Explicit post-normalization validation for the role-guide fields --
 * returns the list of problems found (empty = all good). Given
 * phase3_ensure_role_guide_fields() fills every gap deterministically,
 * this should never find anything in practice; kept as a real, separate,
 * callable check (not just a comment) so a future change to either
 * function can't silently regress this requirement unnoticed. Never
 * fatal -- callers log and continue, same as every other AI-output
 * defensiveness in this file.
 */
function phase3_validate_role_guide(array $roles): array {
  $issues = [];
  $seenKeys = [];
  foreach ($roles as $r) {
    $roleKey = (string)($r["role_key"] ?? "");
    $seenKeys[] = $roleKey;
    if (trim((string)($r["responsibility"] ?? "")) === "") {
      $issues[] = "{$roleKey}: empty responsibility";
    }
    foreach (["must_understand", "not_responsible_for", "work_affects"] as $field) {
      if (empty($r[$field]) || !is_array($r[$field])) {
        $issues[] = "{$roleKey}: {$field} has no real elements";
      }
    }
  }
  // No role_key outside the roles this function was actually given can
  // ever appear here -- this loop only reads $roles, it never invents one.
  return $issues;
}

/**
 * Deterministic reliability backstop for the AI role-classification call
 * (verification-pass fix): a real end-to-end run showed the AI classify a
 * database-schema task as "fullstack" even though "database_specialist"
 * existed among the fixed roles -- an isolated retry with the EXACT same
 * input then correctly classified it, proving the prompt itself is
 * correct and this is real run-to-run model variance (already at
 * temperature 0, the lowest this model supports), not a prompt or
 * pipeline defect.
 *
 * Only two categories are unambiguous enough to safely override
 * deterministically: database-schema work and security/penetration-
 * testing work. Only overrides when the corresponding specialized role
 * actually exists in THIS project's own fixed roles_needed (never invents
 * a role); any task whose text doesn't match one of these narrow phrases
 * is left entirely to the AI's own classification, unchanged. This wins
 * over the AI's own claim for these two categories specifically, so the
 * result is the same every run regardless of model variance.
 */
function phase3_specialized_role_overrides(array $tasks, array $validRoleKeys): array {
  $dbRoleKey = isset($validRoleKeys["database_specialist"]) ? "database_specialist" : null;
  $secRoleKey = isset($validRoleKeys["pentester"]) ? "pentester" : null;
  if ($dbRoleKey === null && $secRoleKey === null) return [];

  $dbKeywords = ["database schema", "data modeling", "data model", "normalization", "database design"];
  $secKeywords = ["penetration testing", "penetration test", "security testing", "vulnerability testing", "vulnerability assessment", "security validation"];

  $overrides = [];
  foreach ($tasks as $t) {
    $text = mb_strtolower(implode(" ", [
      (string)($t["description"] ?? ""),
      implode(" ", (array)($t["technical_requirements"] ?? [])),
      implode(" ", (array)($t["deliverables"] ?? [])),
    ]));

    if ($dbRoleKey !== null) {
      foreach ($dbKeywords as $kw) {
        if (mb_strpos($text, $kw) !== false) { $overrides[$t["task_code"]] = $dbRoleKey; break; }
      }
    }
    if ($secRoleKey !== null && !isset($overrides[$t["task_code"]])) {
      foreach ($secKeywords as $kw) {
        if (mb_strpos($text, $kw) !== false) { $overrides[$t["task_code"]] = $secRoleKey; break; }
      }
    }
  }
  return $overrides;
}

/**
 * Flatten a "dependencies" value into a clean array of non-empty task_code
 * strings. The AI occasionally nests an entry one level deep (e.g.
 * [["BE_DB_01"]] instead of ["BE_DB_01"]) -- recursively flattening here
 * (rather than casting a nested array straight to string, which silently
 * produces the literal string "Array" and drops the edge) preserves the
 * intended dependency instead of losing it.
 */
function phase3_flatten_dependencies($deps): array {
  if (!is_array($deps)) return [];

  $flat = [];
  array_walk_recursive($deps, function ($v) use (&$flat) {
    if (!is_scalar($v)) return;
    $v = trim((string)$v);
    if ($v !== "") $flat[] = $v;
  });

  return array_values(array_unique($flat));
}

/**
 * Reject bare, standalone-generic list entries (e.g. just "works
 * correctly" or "implement API" with nothing else). Deliberately
 * conservative -- exact match only, not a substring check -- so a real,
 * specific entry that happens to contain one of these phrases (e.g. "API
 * endpoints work correctly for all CRUD operations") is never wrongly
 * rejected. Shared by steps/acceptance/definition_of_done validation.
 */
function phase3_is_meaningful_entry(string $c): bool {
  if (mb_strlen($c) < 12) return false; // too short to carry any real specifics

  $genericPhrases = [
    "works correctly", "works as expected", "everything works",
    "meets requirements", "meets the requirements", "task is complete",
    "task is done", "looks good", "is implemented", "is done", "n/a",
    "implement api", "implement the api", "build frontend", "build the frontend",
    "configure database", "configure the database", "build backend", "build the backend",
  ];

  return !in_array(mb_strtolower($c), $genericPhrases, true);
}

/**
 * Trim/dedupe/drop-empty for a simple informational string list (skills,
 * files_components, inputs, outputs, technical_requirements). No count
 * enforced and nothing is fabricated here -- per spec these fields must
 * stay empty rather than invent a filename/technology the project never
 * implies, so this only cleans what the AI actually provided.
 */
function phase3_clean_string_list($items): array {
  if (!is_array($items)) return [];

  $out = [];
  $seen = [];
  foreach ($items as $v) {
    if (!is_scalar($v)) continue;
    $v = trim((string)$v);
    if ($v === "") continue;
    $key = mb_strtolower($v);
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $out[] = $v;
  }
  return $out;
}

/**
 * Validate + backfill a bounded list field (steps / acceptance /
 * definition_of_done) with concrete, distinct, task-specific entries, up to
 * $max -- the guarantee the prompt alone can't provide, since a small local
 * model occasionally under-delivers or emits empty/duplicate/bare-generic
 * entries.
 *
 * Deliberately does NOT make a second AI call (this pipeline's single
 * architect call already takes minutes on the local model, and a retry
 * loop per deficient task would multiply that). Instead it deterministically
 * pulls from $donors -- other fields ALREADY generated for this SAME task
 * (e.g. technical_requirements/deliverables/definition_of_done), tried in
 * priority order, each optionally passed through a formatter -- so any
 * backfill is always task-specific, never generic filler. $donors is an
 * ordered list of ["items" => array, "format" => ?callable(string): string].
 *
 * $min is a target, not a guarantee: the company is not required to have
 * given this task enough real, grounded content to reach it, and the AI's
 * own output may genuinely be thin. When $primary and every donor are
 * exhausted, this returns fewer than $min items -- even zero -- rather than
 * padding with a fabricated placeholder. Callers/rendering must already
 * treat these lists as optional (empty is a valid, honest result).
 */
function phase3_ensure_bounded_list(array $primary, int $min, int $max, array $donors): array {
  $clean = [];
  $seen = [];

  foreach ($primary as $c) {
    if (!is_scalar($c)) continue;
    $c = trim((string)$c);
    if ($c === "" || !phase3_is_meaningful_entry($c)) continue;
    $key = mb_strtolower($c);
    if (isset($seen[$key])) continue; // no duplicates
    $seen[$key] = true;
    $clean[] = $c;
  }

  if (count($clean) > $max) {
    $clean = array_slice($clean, 0, $max);
  }

  if (count($clean) < $min) {
    foreach ($donors as $donor) {
      if (count($clean) >= $min) break;
      $items = is_array($donor["items"] ?? null) ? $donor["items"] : [];
      $formatter = $donor["format"] ?? null;

      foreach ($items as $d) {
        if (count($clean) >= $min || count($clean) >= $max) break;
        if (!is_scalar($d)) continue;
        $d = trim((string)$d);
        if ($d === "") continue;
        $text = trim($formatter ? $formatter($d) : $d);
        if ($text === "") continue;
        $key = mb_strtolower($text);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $clean[] = $text;
      }
    }
    // No further fallback: if the AI's own entries and every donor are
    // exhausted, $clean simply stays under $min. Never padded with
    // generic/fabricated content -- see docblock above.
  }

  return array_values($clean);
}

/** implementation steps: 4-10, backfilled from technical_requirements -> files_components -> deliverables -> description */
function phase3_ensure_steps(array $steps, array $technicalRequirements, array $filesComponents, array $deliverables, string $description): array {
  return phase3_ensure_bounded_list($steps, 4, 10, [
    ["items" => $technicalRequirements, "format" => fn($x) => "Implement: {$x}"],
    ["items" => $filesComponents, "format" => fn($x) => "Create/modify {$x} to implement its core logic"],
    ["items" => $deliverables, "format" => fn($x) => "Produce {$x}"],
    ["items" => $description !== "" ? [$description] : [], "format" => fn($x) => "Implement: {$x}"],
  ]);
}

/**
 * acceptance criteria: 4-7. When $companyCriteria (company-authored, never
 * AI-invented) is non-empty, it is the highest-priority donor -- the
 * authoritative source per the next product-flow link -- ahead of the
 * pre-existing definition_of_done/deliverables/description fallbacks,
 * which remain exactly as they were for any task/project without
 * company-authored criteria (full backward compatibility).
 */
function phase3_ensure_acceptance(array $acceptance, array $deliverables, array $definitionOfDone, string $description, array $companyCriteria = []): array {
  $donors = [];
  if ($companyCriteria) {
    $donors[] = ["items" => $companyCriteria, "format" => null];
  }
  $donors[] = ["items" => $definitionOfDone, "format" => null];
  $donors[] = ["items" => $deliverables, "format" => fn($x) => "{$x} is produced and available for review"];
  $donors[] = ["items" => $description !== "" ? [$description] : [], "format" => fn($x) => "The implementation satisfies: {$x}"];
  return phase3_ensure_bounded_list($acceptance, 4, 7, $donors);
}

/** definition of done: 4-7, backfilled from the (already-finalized) acceptance list -> deliverables -> description */
function phase3_ensure_definition_of_done(array $definitionOfDone, array $acceptance, array $deliverables, string $description): array {
  return phase3_ensure_bounded_list($definitionOfDone, 4, 7, [
    ["items" => $acceptance, "format" => null],
    ["items" => $deliverables, "format" => fn($x) => "{$x} exists and has been verified"],
    ["items" => $description !== "" ? [$description] : [], "format" => fn($x) => "Implementation is complete and satisfies: {$x}"],
  ]);
}

/**
 * Splits any role that ends up with exactly one task into two: Part 1
 * keeps the original task_code (so any existing dependency reference from
 * another task still resolves) and gets the first half of that task's own
 * steps/technical_requirements; Part 2 gets a new task_code, the second
 * half of those same fields, and a dependency on Part 1 (implement, then
 * test/verify that same implementation). skills/acceptance/
 * definition_of_done/deliverables are shared as-is between both parts --
 * both parts are genuinely about the same underlying task, just split into
 * two independently assignable/gradeable units. A role that already has
 * >=2 tasks is left completely untouched.
 */
function phase3_ensure_role_task_floor(array $tasks): array {
  $byRole = [];
  foreach ($tasks as $i => $t) {
    $byRole[$t["role_key"]][] = $i;
  }

  $existingCodes = [];
  foreach ($tasks as $t) $existingCodes[$t["task_code"]] = true;

  foreach ($byRole as $roleKey => $idxs) {
    if (count($idxs) >= 2) continue;

    $solo = $tasks[$idxs[0]];

    $steps = $solo["steps"];
    $halfSteps = (int)ceil(count($steps) / 2);
    $stepsA = array_slice($steps, 0, $halfSteps) ?: $steps;
    $stepsB = array_slice($steps, $halfSteps) ?: $steps;

    $techReq = $solo["technical_requirements"];
    $halfTech = (int)ceil(count($techReq) / 2);
    $techA = array_slice($techReq, 0, $halfTech);
    $techB = array_slice($techReq, $halfTech);

    $partACode = $solo["task_code"];
    $suffix = 2;
    $partBCode = $partACode . "_PART2";
    while (isset($existingCodes[$partBCode])) {
      $suffix++;
      $partBCode = $partACode . "_PART" . $suffix;
    }
    $existingCodes[$partBCode] = true;

    $tasks[$idxs[0]]["description"] = $solo["description"] !== ""
      ? ($solo["description"] . " (Part 1 of 2 — core implementation)")
      : $solo["description"];
    $tasks[$idxs[0]]["steps"] = $stepsA;
    $tasks[$idxs[0]]["technical_requirements"] = $techA;

    $partB = $solo;
    $partB["task_code"] = $partBCode;
    $partB["description"] = $solo["description"] !== ""
      ? ($solo["description"] . " (Part 2 of 2 — testing & verification of {$partACode}'s implementation)")
      : "Testing & verification of {$partACode}'s implementation.";
    $partB["steps"] = $stepsB;
    $partB["technical_requirements"] = $techB;
    $partB["dependencies"] = array_values(array_unique(array_merge($solo["dependencies"], [$partACode])));
    // Marks this task as a verification split of $partACode, so a later
    // AI pass can regenerate its context/acceptance/definition_of_done/
    // deliverables to genuinely reflect "test & verify Part 1" instead of
    // leaving them as Part 1's own "build it" copies (see the
    // "verifies_task" handling around the /phase3/task_relevance call
    // below). Stripped before persistence, same as the other internal
    // "relevant_*" scratch fields.
    $partB["__verifies_task_code"] = $partACode;

    $tasks[] = $partB;
  }

  return array_values($tasks);
}

/**
 * M1 (requirements + traceability, spec §6-7/§18.4/§22/§53.3): builds the
 * final, persist-ready requirements list and a provisional->final key map
 * for rewriting each task's requirement_ids.
 *
 * "source" is never trusted from the AI beyond AI_DERIVED/AI_RECOMMENDATION
 * -- COMPANY_CONFIRMED is assigned ONLY here, deterministically, one per
 * existing company-authored acceptance criterion ($companyCriteria, the
 * same never-AI-invented source phase3_ensure_acceptance() already treats
 * as authoritative). A legacy/direct project with no company-authored
 * criteria therefore has zero COMPANY_CONFIRMED requirements -- honest,
 * not fabricated. An OPEN_QUESTION type is always forced to source=UNKNOWN
 * regardless of what the model said, since an open question is never a
 * confirmed/derived fact.
 *
 * @return array{0:array,1:array} [normalized requirements list, provisional-key(lowercased) => final-key map]
 */
/**
 * Deterministic FR/NFR classification for a company-authored acceptance
 * criterion (verification-pass fix: every criterion was previously forced
 * to type="FR" regardless of content, which is not spec-grounded -- spec
 * §6's own NFR examples are Security/Performance/Usability/Reliability,
 * and closely related quality-attribute vocabulary -- maintainability,
 * testability, documentation -- appears throughout the spec's own
 * requirement/completeness lists (e.g. §18.3's "testing requirements").
 * Keyword-matched only, never AI-driven, so COMPANY_CONFIRMED items stay
 * 100% deterministic; defaults to FR (a concrete behavioral capability --
 * the more common type in every one of the spec's own worked examples)
 * when no NFR-signaling term is present.
 */
function phase3_classify_requirement_type(string $text): string {
  $t = mb_strtolower($text);
  $nfrKeywords = [
    "security", "secure", "encrypt", "password", "authenticat", "authoriz",
    "performance", "latency", "response time", "respond within", "throughput", "scalab",
    "usability", "user-friendly", "responsive", "accessib",
    "reliab", "availab", "uptime", "fault toleran", "recover",
    "maintainab", "readab", "code quality", "clean and maintainable",
    "test", "coverage",
    "document", "readme", "reproducib", "compliance", "regulat", "privacy", "gdpr",
  ];
  foreach ($nfrKeywords as $kw) {
    if (mb_strpos($t, $kw) !== false) return "NFR";
  }
  return "FR";
}

function phase3_normalize_requirements(array $aiRequirements, array $companyCriteria): array {
  $normalized = [];
  $provisionalToFinal = [];
  $counters = ["FR" => 0, "NFR" => 0, "OPEN_QUESTION" => 0];

  $nextKey = function (string $type) use (&$counters): string {
    $counters[$type]++;
    $prefix = $type === "OPEN_QUESTION" ? "OQ" : $type;
    return $prefix . "-" . str_pad((string)$counters[$type], 2, "0", STR_PAD_LEFT);
  };

  foreach ($companyCriteria as $c) {
    $text = trim((string)$c);
    if ($text === "") continue;
    $reqType = phase3_classify_requirement_type($text);
    $normalized[] = [
      "key" => $nextKey($reqType),
      "type" => $reqType,
      "title" => mb_substr($text, 0, 80),
      "description" => $text,
      "source" => "COMPANY_CONFIRMED",
    ];
  }

  $allowedTypes = ["FR", "NFR", "OPEN_QUESTION"];
  foreach ($aiRequirements as $r) {
    if (!is_array($r)) continue;

    $description = trim((string)($r["description"] ?? ""));
    if ($description === "") continue; // nothing real to persist

    $provisionalKey = trim((string)($r["key"] ?? ""));

    $type = strtoupper(trim((string)($r["type"] ?? "FR")));
    if (!in_array($type, $allowedTypes, true)) $type = "FR";

    $title = trim((string)($r["title"] ?? ""));
    if ($title === "") $title = mb_substr($description, 0, 80);

    if ($type === "OPEN_QUESTION") {
      $source = "UNKNOWN";
    } else {
      $rawSource = strtoupper(trim((string)($r["source"] ?? "AI_DERIVED")));
      // Anything the model claims outside its own controllable set --
      // including an attempted "COMPANY_CONFIRMED" -- is downgraded to
      // AI_DERIVED, never trusted at face value.
      $source = in_array($rawSource, ["AI_DERIVED", "AI_RECOMMENDATION"], true) ? $rawSource : "AI_DERIVED";
    }

    $finalKey = $nextKey($type);
    $normalized[] = [
      "key" => $finalKey,
      "type" => $type,
      "title" => $title,
      "description" => $description,
      "source" => $source,
    ];

    if ($provisionalKey !== "") {
      $provisionalToFinal[mb_strtolower($provisionalKey)] = $finalKey;
    }
  }

  return [$normalized, $provisionalToFinal];
}

/**
 * Resolves a task's raw (AI-provisional) requirement_ids against the final
 * key map -- any reference that doesn't resolve (invalid/nonexistent,
 * hallucinated) is silently dropped, never invented into existing, exactly
 * like phase3_topo_sort_tasks() already does for dangling task_code
 * dependency references. A reference to an OPEN_QUESTION key is also
 * dropped -- a task cannot implement something unknown.
 */
function phase3_resolve_requirement_ids(array $rawIds, array $provisionalToFinal, array $openQuestionKeys): array {
  $resolved = [];
  foreach ($rawIds as $id) {
    if (!is_scalar($id)) continue;
    $key = mb_strtolower(trim((string)$id));
    if ($key === "" || !isset($provisionalToFinal[$key])) continue;
    $final = $provisionalToFinal[$key];
    if (in_array($final, $openQuestionKeys, true)) continue;
    if (!in_array($final, $resolved, true)) $resolved[] = $final;
  }
  return $resolved;
}

/**
 * Extracts lowercased, deduplicated "significant" words (length >= 4,
 * not a generic stopword) from a text -- shared building block for the
 * deterministic requirement<->task linking below.
 */
function phase3_significant_words(string $text): array {
  static $stopwords = [
    "the","and","for","with","that","this","from","have","will","shall",
    "system","project","implement","implementation","implements","build",
    "create","provide","allow","allows","using","used","data","user","users",
    "task","tasks","requirement","requirements","support","supports",
    "should","must","need","needs","into","onto","over","under","when",
    "where","which","their","them","then","than","also","only","each",
    "make","makes","work","works","area","module","modules","feature",
    // Verification-pass fix: generic technical nouns common across almost
    // every task/requirement in a typical project -- their presence alone
    // carries no real evidence of a specific relationship.
    "api","model","models","database","server","endpoint","endpoints",
    "service","services","application","code","file","files","component",
    "components","function","functions","method","methods",
  ];
  preg_match_all('/[a-z]{4,}/', mb_strtolower($text), $m);
  $words = array_unique($m[0]);
  return array_values(array_diff($words, $stopwords));
}

/**
 * Backend robustness for unreliable AI compliance (the local 3B model
 * frequently omits per-task "requirement_ids" even when it DOES produce a
 * real "requirements" list -- reproduced live: 1 of 3 tasks linked in one
 * real run, 0 of 3 in another). Rather than trust the model's own
 * cross-referencing, or leave every unlinked task with zero traceability,
 * this deterministically links a task with NO AI-provided requirement_ids
 * to a requirement ONLY when there is a genuine, unambiguous shared
 * vocabulary signal between that task's own already-generated content
 * (description + skills + deliverables) and a candidate requirement's own
 * title/description -- both sides are text the pipeline already produced,
 * nothing is invented. OPEN_QUESTION requirements are never candidates (a
 * task cannot implement something unknown, same rule as AI-declared
 * links). A tie between two-or-more equally-scored requirements, or zero
 * shared significant words, leaves the task unassigned -- ambiguous or
 * absent evidence is never resolved into a fabricated link.
 *
 * Verification-pass fix: requires >=2 shared significant words (was >=1).
 * A single shared word -- even after stopword filtering -- was too weak a
 * bar on its own; generic technical vocabulary (api/model/database/etc.,
 * now also stopworded above) could otherwise produce a link on pure
 * coincidence rather than genuine evidence of relatedness.
 */
function phase3_infer_requirement_link(array $task, array $requirements): ?string {
  $taskText = implode(" ", [
    (string)($task["description"] ?? ""),
    implode(" ", (array)($task["skills"] ?? [])),
    implode(" ", (array)($task["deliverables"] ?? [])),
  ]);
  $taskWords = phase3_significant_words($taskText);
  if (!$taskWords) return null;

  $bestKey = null;
  $bestScore = 0;
  $tied = false;

  foreach ($requirements as $r) {
    if ($r["type"] === "OPEN_QUESTION") continue;
    $reqWords = phase3_significant_words($r["title"] . " " . $r["description"]);
    if (!$reqWords) continue;
    $score = count(array_intersect($taskWords, $reqWords));
    if ($score < 2) continue;

    if ($score > $bestScore) {
      $bestScore = $score;
      $bestKey = $r["key"];
      $tied = false;
    } elseif ($score === $bestScore && $r["key"] !== $bestKey) {
      $tied = true;
    }
  }

  return ($bestKey !== null && !$tied) ? $bestKey : null;
}

/**
 * ===========================================================================
 * M2 Tier 2 -- Student Project Package sections (spec §14).
 * ===========================================================================
 * Same discipline as the M1 requirements normalization above: the AI's raw
 * output is never trusted as-is -- every field is type/shape-validated
 * with safe defaults, arrays are bounded, and nothing here invents content
 * beyond what the model itself produced (empty/missing stays empty, never
 * padded). team_structure, project_map, and security_requirements are
 * NOT AI-generated at all -- they're computed deterministically from data
 * this pipeline already trusts (roles_needed+tasks, architecture.components,
 * and the already-validated M1 requirements list), so they can never
 * contain an invented fact.
 */

function phase3_clean_str($v, int $maxLen = 500): string {
  return mb_substr(trim((string)$v), 0, $maxLen);
}

/** Generic bounded string-list cleaner, reused across every Tier 2 section. */
function phase3_clean_list($v, int $max = 12, int $itemMaxLen = 200): array {
  if (!is_array($v)) return [];
  $out = [];
  foreach ($v as $x) {
    if (!is_scalar($x)) continue;
    $s = phase3_clean_str($x, $itemMaxLen);
    if ($s !== "") $out[] = $s;
    if (count($out) >= $max) break;
  }
  return array_values(array_unique($out));
}

function phase3_normalize_business_context($raw): array {
  $raw = is_array($raw) ? $raw : [];
  return [
    "problem"       => phase3_clean_str($raw["problem"] ?? ""),
    "target_users"  => phase3_clean_list($raw["target_users"] ?? [], 8, 80),
    "business_goal" => phase3_clean_str($raw["business_goal"] ?? ""),
    "key_value"     => phase3_clean_str($raw["key_value"] ?? ""),
  ];
}

function phase3_normalize_architecture($raw): array {
  $raw = is_array($raw) ? $raw : [];
  $rawComponents = is_array($raw["components"] ?? null) ? $raw["components"] : [];

  $components = [];
  $names = [];
  foreach ($rawComponents as $c) {
    if (!is_array($c)) continue;
    $name = phase3_clean_str($c["name"] ?? "", 80);
    if ($name === "" || isset($names[$name])) continue; // no empty/duplicate component names
    $names[$name] = true;
    $components[] = [
      "name"           => $name,
      "responsibility" => phase3_clean_str($c["responsibility"] ?? ""),
      "technologies"   => phase3_clean_list($c["technologies"] ?? [], 8, 60),
      "connects_to"    => phase3_clean_list($c["connects_to"] ?? [], 8, 80),
    ];
    if (count($components) >= 10) break;
  }
  // A connection may only reference another REAL component in this same
  // list -- never a dangling/invented reference (same discipline as
  // dependencies/requirement_ids elsewhere in this file).
  foreach ($components as &$c) {
    $c["connects_to"] = array_values(array_filter($c["connects_to"], function ($target) use ($names, $c) {
      return $target !== $c["name"] && isset($names[$target]);
    }));
  }
  unset($c);

  return [
    "overview"           => phase3_clean_str($raw["overview"] ?? ""),
    "architecture_style" => phase3_clean_str($raw["architecture_style"] ?? "", 80),
    "components"         => $components,
    "data_flow"          => phase3_clean_list($raw["data_flow"] ?? [], 10, 200),
  ];
}

function phase3_normalize_data_model($raw): array {
  $raw = is_array($raw) ? $raw : [];
  $rawEntities = is_array($raw["entities"] ?? null) ? $raw["entities"] : [];
  $entities = [];
  foreach ($rawEntities as $e) {
    if (!is_array($e)) continue;
    $name = phase3_clean_str($e["name"] ?? "", 80);
    if ($name === "") continue;
    $entities[] = [
      "name"          => $name,
      "purpose"       => phase3_clean_str($e["purpose"] ?? ""),
      "attributes"    => phase3_clean_list($e["attributes"] ?? [], 15, 60),
      "relationships" => phase3_clean_list($e["relationships"] ?? [], 8, 120),
    ];
    if (count($entities) >= 12) break;
  }
  return ["entities" => $entities];
}

function phase3_normalize_api_spec($raw): array {
  $raw = is_array($raw) ? $raw : [];
  $rawEndpoints = is_array($raw["endpoints"] ?? null) ? $raw["endpoints"] : [];
  $allowedMethods = ["GET", "POST", "PUT", "PATCH", "DELETE"];
  $endpoints = [];
  foreach ($rawEndpoints as $e) {
    if (!is_array($e)) continue;
    $path = phase3_clean_str($e["path"] ?? "", 120);
    if ($path === "") continue;
    $method = strtoupper(phase3_clean_str($e["method"] ?? "GET", 10));
    if (!in_array($method, $allowedMethods, true)) $method = "GET";
    $endpoints[] = [
      "method"         => $method,
      "path"           => $path,
      "purpose"        => phase3_clean_str($e["purpose"] ?? ""),
      "inputs"         => phase3_clean_list($e["inputs"] ?? [], 8, 80),
      "outputs"        => phase3_clean_list($e["outputs"] ?? [], 8, 80),
      "authentication" => phase3_clean_str($e["authentication"] ?? "", 60),
    ];
    if (count($endpoints) >= 15) break;
  }
  return ["endpoints" => $endpoints];
}

function phase3_normalize_ui_flows($raw): array {
  $raw = is_array($raw) ? $raw : [];
  $rawFlows = is_array($raw["flows"] ?? null) ? $raw["flows"] : [];
  $flows = [];
  foreach ($rawFlows as $f) {
    if (!is_array($f)) continue;
    $name = phase3_clean_str($f["name"] ?? "", 80);
    if ($name === "") continue;
    $flows[] = [
      "name"    => $name,
      "actor"   => phase3_clean_str($f["actor"] ?? "", 60),
      "steps"   => phase3_clean_list($f["steps"] ?? [], 12, 150),
      "screens" => phase3_clean_list($f["screens"] ?? [], 10, 60),
    ];
    if (count($flows) >= 8) break;
  }
  return ["flows" => $flows];
}

function phase3_normalize_testing_strategy($raw): array {
  $raw = is_array($raw) ? $raw : [];
  $rawLevels = is_array($raw["levels"] ?? null) ? $raw["levels"] : [];
  $allowedTypes = ["unit", "integration", "e2e"];
  $levels = [];
  foreach ($rawLevels as $l) {
    if (!is_array($l)) continue;
    $type = strtolower(phase3_clean_str($l["type"] ?? "", 20));
    if (!in_array($type, $allowedTypes, true)) continue;
    $levels[] = [
      "type"    => $type,
      "purpose" => phase3_clean_str($l["purpose"] ?? ""),
      "scope"   => phase3_clean_str($l["scope"] ?? ""),
    ];
    if (count($levels) >= 5) break;
  }
  return [
    "overview"       => phase3_clean_str($raw["overview"] ?? ""),
    "levels"         => $levels,
    "key_test_cases" => phase3_clean_list($raw["key_test_cases"] ?? [], 10, 200),
  ];
}

/**
 * Deterministic, zero-AI: which real tasks (from the final normalized task
 * list) belong to each role_needed entry. Never invented -- role_key/
 * role_name/why come straight from the AI's own (already role-forced-if-
 * applicable) roles_needed list; task_codes are a direct groupby of the
 * real persisted tasks.
 *
 * A role with an empty task_codes list is shown as-is, not hidden: the
 * real fix for "roles_needed and task role_key disagree" is making the AI
 * assign each task's role_key correctly in the first place (see the
 * "role_key" HARD RULE in ai-service/app.py's /phase3/architect prompt) --
 * silently dropping a mismatched role here would only mask a genuine
 * project-completeness signal (a role the AI itself said this project
 * needs, with no task actually assigned to it) rather than fix it.
 */
function phase3_compute_team_structure(array $rolesNeeded, array $tasks): array {
  $taskCodesByRole = [];
  foreach ($tasks as $t) {
    $taskCodesByRole[$t["role_key"]][] = $t["task_code"];
  }

  $roles = [];
  $seenRoleKeys = [];
  foreach ($rolesNeeded as $r) {
    $roleKey = (string)($r["role_key"] ?? "");
    if ($roleKey === "" || isset($seenRoleKeys[$roleKey])) continue;
    $seenRoleKeys[$roleKey] = true;
    $roles[] = [
      "role_key"      => $roleKey,
      "role_name"     => (string)($r["role_name"] ?? $roleKey),
      "responsibility" => (string)($r["why"] ?? ""),
      "task_codes"    => $taskCodesByRole[$roleKey] ?? [],
    ];
  }
  // Any role present in the real tasks but missing from roles_needed
  // (defensive -- roles_needed and tasks are AI-produced somewhat
  // independently) still gets a team_structure entry, so no assigned task
  // is ever silently absent from the team view.
  foreach ($taskCodesByRole as $roleKey => $codes) {
    if (isset($seenRoleKeys[$roleKey])) continue;
    $roles[] = ["role_key" => $roleKey, "role_name" => $roleKey, "responsibility" => "", "task_codes" => $codes];
  }

  return ["roles" => $roles];
}

/**
 * Deterministic, zero-AI: the Project Map is a direct, literal projection
 * of architecture.components[]/connects_to -- never a second, independently
 * generated (and therefore potentially inconsistent) diagram. Satisfies
 * the "must be based on actual generated architecture" requirement by
 * construction: it cannot diverge from $architecture since it IS derived
 * from it.
 */
function phase3_compute_project_map(array $architecture): array {
  $components = $architecture["components"] ?? [];
  $nodes = [];
  $edges = [];
  foreach ($components as $c) {
    $nodes[] = ["id" => $c["name"], "label" => $c["name"], "type" => "component"];
    foreach (($c["connects_to"] ?? []) as $target) {
      $edges[] = ["source" => $c["name"], "target" => $target, "relationship" => "connects_to"];
    }
  }
  return ["nodes" => $nodes, "edges" => $edges];
}

/**
 * Deterministic, zero-AI: a filtered VIEW of the already-validated M1
 * requirements list (never a second, separately-generated list) -- any
 * NFR whose text matches security-related vocabulary. Reuses M1's own
 * persisted requirement_key so this is genuinely the same data, not a
 * parallel/possibly-inconsistent copy.
 */
function phase3_compute_security_requirements(array $normalizedRequirements): array {
  $securityKeywords = [
    "security", "secure", "encrypt", "password", "authenticat", "authoriz",
    "privacy", "compliance", "regulat", "gdpr", "vulnerab", "injection",
    "access control", "permission", "token", "session",
  ];
  $out = [];
  foreach ($normalizedRequirements as $r) {
    if (($r["type"] ?? "") !== "NFR") continue;
    $haystack = mb_strtolower(($r["title"] ?? "") . " " . ($r["description"] ?? ""));
    foreach ($securityKeywords as $kw) {
      if (mb_strpos($haystack, $kw) !== false) {
        $out[] = [
          "key"         => $r["key"],
          "title"       => $r["title"],
          "description" => $r["description"],
        ];
        break;
      }
    }
  }
  return ["requirements" => $out];
}

/**
 * ===========================================================================
 * Task Execution Package -- per-task linking into the project-level Tier 2
 * sections (audit finding: Tier 2 data existed but was entirely
 * project-wide, with zero connection to any individual task -- a student
 * on one task had to manually guess which of the project's components/
 * entities/endpoints/security requirements actually applied to their own
 * work). Deterministic only, zero AI calls: technology-set overlap for
 * architecture components (a task's own "skills" vs a component's own
 * "technologies" -- exact, unambiguous), shared-vocabulary overlap (same
 * phase3_significant_words() already used for requirement linking) for
 * data model entities / API endpoints / security requirements. An empty
 * result for a given task means genuinely no evidence was found -- never
 * padded with an unrelated item just to have something to show.
 * ===========================================================================
 */
function phase3_task_relevance_score(array $taskWords, string $candidateText): int {
  return count(array_intersect($taskWords, phase3_significant_words($candidateText)));
}

/**
 * Deterministic BACKSTOP only (never the primary source -- see
 * phase3_finalize_task_relevance() below, which prefers the AI's own
 * task-specific reasoning and falls back to this purely as a safety net
 * when the AI provided nothing valid for a given category). Kept as a
 * plain keyword/tech-overlap match against the project's own already-
 * validated Tier 2 sections -- cheap, zero-AI, and just reliable enough
 * to avoid an empty section on a task where the AI's own cross-referencing
 * came back empty but real textual evidence still exists.
 */
function phase3_link_task_to_package(array $task, array $architecture, array $dataModel, array $apiSpec, array $securityRequirements): array {
  $taskText = implode(" ", [
    (string)($task["description"] ?? ""),
    implode(" ", (array)($task["deliverables"] ?? [])),
    implode(" ", (array)($task["technical_requirements"] ?? [])),
  ]);
  $taskWords = phase3_significant_words($taskText);
  $taskSkills = array_map("mb_strtolower", (array)($task["skills"] ?? []));

  $components = [];
  foreach (($architecture["components"] ?? []) as $c) {
    $techOverlap = array_intersect($taskSkills, array_map("mb_strtolower", (array)($c["technologies"] ?? [])));
    $textScore = phase3_task_relevance_score($taskWords, ($c["name"] ?? "") . " " . ($c["responsibility"] ?? ""));
    if ($techOverlap || $textScore >= 2) $components[] = $c["name"];
  }

  $entities = [];
  foreach (($dataModel["entities"] ?? []) as $e) {
    if (phase3_task_relevance_score($taskWords, ($e["name"] ?? "") . " " . ($e["purpose"] ?? "")) >= 1) {
      $entities[] = $e["name"];
    }
  }

  // Verification-pass fix: a real end-to-end run showed a foundational
  // DB-schema task backstop-matched into ALL THREE of a project's API
  // endpoints purely because their "purpose" text happened to share one
  // generic domain noun (e.g. "equipment") with the task's own text --
  // misleading, since that task builds no API surface at all. Endpoint
  // purposes and security descriptions are full sentences that share
  // incidental domain vocabulary across nearly every task in a project, so
  // a single shared word is not real evidence here the way it is for a
  // short, distinctive entity/component name -- require the same >=2
  // "real evidence" bar phase3_infer_requirement_link() already uses.
  $endpoints = [];
  foreach (($apiSpec["endpoints"] ?? []) as $ep) {
    if (phase3_task_relevance_score($taskWords, ($ep["path"] ?? "") . " " . ($ep["purpose"] ?? "")) >= 2) {
      $endpoints[] = ["method" => $ep["method"] ?? "GET", "path" => $ep["path"] ?? "", "purpose" => $ep["purpose"] ?? ""];
    }
  }

  $security = [];
  foreach (($securityRequirements["requirements"] ?? []) as $sr) {
    if (phase3_task_relevance_score($taskWords, ($sr["title"] ?? "") . " " . ($sr["description"] ?? "")) >= 2) {
      $security[] = ["key" => $sr["key"] ?? "", "title" => $sr["title"] ?? "", "description" => $sr["description"] ?? ""];
    }
  }

  return [
    "related_components"    => array_values(array_unique($components)),
    "related_entities"      => array_values(array_unique($entities)),
    "related_endpoints"     => $endpoints,
    "related_security"      => $security,
  ];
}

/**
 * ===========================================================================
 * Task Execution Package -- PRIMARY intelligence layer (verification-pass
 * fix: audit found the previous turn's phase3_link_task_to_package() above
 * was the ONLY source of "which parts of the project apply to this task",
 * which is pure keyword overlap and therefore blind to anything the
 * project's own text doesn't literally restate -- exactly backwards from
 * the requirement that the AI, which has already read and designed the
 * WHOLE project in this same call, do this reasoning itself).
 *
 * The AI is asked (see ai-service/app.py prompt) to name, for EACH task,
 * which of the architecture components / data entities / API endpoints /
 * security requirements IT ALREADY DEFINED earlier in this same response
 * actually apply, plus a one-sentence "why". That's real project-wide
 * understanding, not a keyword match. But an AI-authored cross-reference is
 * still untrusted content -- exactly like "dependencies" or "connects_to"
 * elsewhere in this file, every reference here is validated against the
 * REAL, already-normalized list it supposedly points to; anything that
 * doesn't match a real name/key/endpoint is silently dropped, never kept
 * "close enough". Only the validated "why" text is kept from the AI; every
 * other field (real name, real title/description/purpose) is re-pulled from
 * the authoritative section, never taken from the AI's own retelling of it.
 *
 * The deterministic phase3_link_task_to_package() above is used ONLY as a
 * backstop, per category, when the AI supplied nothing valid for it -- it
 * never overrides real AI-authored content.
 * ===========================================================================
 */
function phase3_validate_relevant_components(array $aiItems, array $components): array {
  $byName = [];
  foreach ($components as $c) {
    $name = trim((string)($c["name"] ?? ""));
    if ($name !== "") $byName[mb_strtolower($name)] = $name;
  }
  $out = [];
  $seen = [];
  foreach ($aiItems as $item) {
    if (!is_array($item)) continue;
    $name = trim((string)($item["component"] ?? $item["name"] ?? ""));
    $key = mb_strtolower($name);
    if ($name === "" || !isset($byName[$key]) || isset($seen[$key])) continue;
    $seen[$key] = true;
    $out[] = ["name" => $byName[$key], "why" => trim((string)($item["why"] ?? ""))];
  }
  return $out;
}

function phase3_validate_relevant_entities(array $aiItems, array $entities): array {
  $byName = [];
  foreach ($entities as $e) {
    $name = trim((string)($e["name"] ?? ""));
    if ($name !== "") $byName[mb_strtolower($name)] = $name;
  }
  $out = [];
  $seen = [];
  foreach ($aiItems as $item) {
    if (!is_array($item)) continue;
    $name = trim((string)($item["entity"] ?? $item["name"] ?? ""));
    $key = mb_strtolower($name);
    if ($name === "" || !isset($byName[$key]) || isset($seen[$key])) continue;
    $seen[$key] = true;
    $out[] = ["name" => $byName[$key], "why" => trim((string)($item["why"] ?? ""))];
  }
  return $out;
}

function phase3_validate_relevant_apis(array $aiItems, array $endpoints): array {
  $out = [];
  $seen = [];
  foreach ($aiItems as $item) {
    if (!is_array($item)) continue;
    $method = mb_strtoupper(trim((string)($item["method"] ?? "")));
    $path = trim((string)($item["path"] ?? ""));
    if ($method === "" || $path === "") continue;
    $matchKey = $method . " " . $path;
    if (isset($seen[$matchKey])) continue;
    foreach ($endpoints as $ep) {
      $epMethod = mb_strtoupper(trim((string)($ep["method"] ?? "")));
      $epPath = trim((string)($ep["path"] ?? ""));
      if ($epMethod === $method && $epPath === $path) {
        $seen[$matchKey] = true;
        $out[] = ["method" => $epMethod, "path" => $epPath, "purpose" => $ep["purpose"] ?? "", "why" => trim((string)($item["why"] ?? ""))];
        break;
      }
    }
  }
  return $out;
}

function phase3_validate_relevant_security(array $aiItems, array $securityRequirements): array {
  $byKey = [];
  foreach ($securityRequirements as $sr) {
    $key = trim((string)($sr["key"] ?? ""));
    if ($key !== "") $byKey[mb_strtolower($key)] = $sr;
  }
  $out = [];
  $seen = [];
  foreach ($aiItems as $item) {
    if (!is_array($item)) continue;
    $key = trim((string)($item["key"] ?? ""));
    $lkey = mb_strtolower($key);
    if ($key === "" || !isset($byKey[$lkey]) || isset($seen[$lkey])) continue;
    $seen[$lkey] = true;
    $sr = $byKey[$lkey];
    $out[] = ["key" => $sr["key"] ?? "", "title" => $sr["title"] ?? "", "description" => $sr["description"] ?? "", "why" => trim((string)($item["why"] ?? ""))];
  }
  return $out;
}

/**
 * Same discipline as phase3_validate_relevant_security() above, but against
 * the FULL requirements list (any type) -- lets a task's real API/data work
 * (its already-validated relevant_apis/relevant_data_entities) surface
 * which FR/NFR it actually satisfies, the same way related_security already
 * does for NFRs specifically. OPEN_QUESTION requirements are never valid
 * targets (a task cannot implement something unknown, same rule already
 * enforced for M1 requirement_ids elsewhere in this file).
 */
function phase3_validate_relevant_requirements(array $aiItems, array $requirements): array {
  $byKey = [];
  foreach ($requirements as $r) {
    $key = trim((string)($r["key"] ?? ""));
    $type = (string)($r["type"] ?? "");
    if ($key !== "" && $type !== "OPEN_QUESTION") $byKey[mb_strtolower($key)] = $r;
  }
  $out = [];
  $seen = [];
  foreach ($aiItems as $item) {
    if (!is_array($item)) continue;
    $key = trim((string)($item["key"] ?? ""));
    $lkey = mb_strtolower($key);
    if ($key === "" || !isset($byKey[$lkey]) || isset($seen[$lkey])) continue;
    $seen[$lkey] = true;
    $out[] = ["key" => $byKey[$lkey]["key"] ?? "", "why" => trim((string)($item["why"] ?? ""))];
  }
  return $out;
}

/**
 * Merges the AI's own (validated) task-specific reasoning with the
 * deterministic backstop, per category -- AI wins whenever it produced at
 * least one valid item; the backstop only fills a category the AI left
 * completely empty (converted to the same {..,"why"=>""} shape so the
 * frontend renders both sources identically, minus the "why" a keyword
 * match can't produce).
 */
/**
 * Appends any $secondary item not already present in $primary (by
 * $identityFn) -- used to let the deterministic backstop SUPPLEMENT a
 * partial AI-provided list (verification-pass fix: a real end-to-end run
 * showed the AI list a task's own component but only 1 of its 3 real
 * endpoints, silently omitting the other 2 with no way for the backstop to
 * add them under the old "backstop only if AI gave nothing" rule -- exactly
 * the ambiguity this whole feature exists to prevent). $primary entries
 * always come first and are never removed/reordered.
 */
function phase3_merge_relevance_lists(array $primary, array $secondary, callable $identityFn): array {
  $seen = [];
  foreach ($primary as $item) $seen[$identityFn($item)] = true;
  foreach ($secondary as $item) {
    $id = $identityFn($item);
    if (isset($seen[$id])) continue;
    $seen[$id] = true;
    $primary[] = $item;
  }
  return $primary;
}

function phase3_finalize_task_relevance(array $task, array $architecture, array $dataModel, array $apiSpec, array $securityRequirements): array {
  $aiComponents = is_array($task["relevant_architecture"] ?? null) ? $task["relevant_architecture"] : [];
  $aiEntities = is_array($task["relevant_data_entities"] ?? null) ? $task["relevant_data_entities"] : [];
  $aiApis = is_array($task["relevant_apis"] ?? null) ? $task["relevant_apis"] : [];
  $aiSecurity = is_array($task["relevant_security"] ?? null) ? $task["relevant_security"] : [];

  $components = phase3_validate_relevant_components($aiComponents, $architecture["components"] ?? []);
  $entities = phase3_validate_relevant_entities($aiEntities, $dataModel["entities"] ?? []);
  $apis = phase3_validate_relevant_apis($aiApis, $apiSpec["endpoints"] ?? []);
  $security = phase3_validate_relevant_security($aiSecurity, $securityRequirements["requirements"] ?? []);

  // Backstop always runs and SUPPLEMENTS (additive, deduped) rather than
  // only substituting for a totally-empty category -- safe now that the
  // endpoint/security thresholds require >=2 shared words of real evidence
  // (see phase3_link_task_to_package()), not just 1.
  $backstop = phase3_link_task_to_package($task, $architecture, $dataModel, $apiSpec, $securityRequirements);
  $components = phase3_merge_relevance_lists($components, array_map(fn($n) => ["name" => $n, "why" => ""], $backstop["related_components"]), fn($x) => mb_strtolower($x["name"]));
  $entities = phase3_merge_relevance_lists($entities, array_map(fn($n) => ["name" => $n, "why" => ""], $backstop["related_entities"]), fn($x) => mb_strtolower($x["name"]));
  $apis = phase3_merge_relevance_lists($apis, array_map(fn($e) => $e + ["why" => ""], $backstop["related_endpoints"]), fn($x) => mb_strtoupper($x["method"]) . " " . $x["path"]);
  $security = phase3_merge_relevance_lists($security, array_map(fn($s) => $s + ["why" => ""], $backstop["related_security"]), fn($x) => mb_strtolower($x["key"]));

  return [
    "related_components" => $components,
    "related_entities" => $entities,
    "related_endpoints" => $apis,
    "related_security" => $security,
  ];
}

/**
 * "Out of scope" -- deterministic, derived purely from the real dependency
 * graph: any OTHER task that declares THIS task as one of its own
 * dependencies is, by construction, separate follow-on work this task does
 * NOT need to also implement. Zero invention -- if no task in the project
 * depends on this one, the result is genuinely empty (not "unknown").
 */
function phase3_compute_out_of_scope(string $taskCode, array $allTasks): array {
  $out = [];
  foreach ($allTasks as $t) {
    if (in_array($taskCode, (array)($t["dependencies"] ?? []), true)) {
      $out[] = ["task_code" => $t["task_code"], "description" => $t["description"] ?? ""];
    }
  }
  return $out;
}

/**
 * Topologically sort normalized tasks by their "dependencies" (task_code
 * references), so a task's dependencies always come before it. Tasks with
 * no dependencies have in-degree 0 and naturally surface first.
 *
 * Unknown/dangling dependency references (pointing to a task_code that
 * isn't in this set) are simply ignored as constraints -- they don't block
 * sorting. If the graph can't be built safely (missing/duplicate
 * task_code) or a cycle is detected, the original (AI/insertion) order is
 * returned unchanged.
 */
function phase3_topo_sort_tasks(array $tasks): array {
  $n = count($tasks);
  if ($n <= 1) return $tasks;

  $codeToIndex = [];
  foreach ($tasks as $i => $t) {
    $code = (string)($t["task_code"] ?? "");
    if ($code === "" || isset($codeToIndex[$code])) {
      return $tasks; // empty/duplicate task_code -> graph unreliable, fall back
    }
    $codeToIndex[$code] = $i;
  }

  $adj = array_fill(0, $n, []);
  $inDegree = array_fill(0, $n, 0);

  foreach ($tasks as $i => $t) {
    $deps = is_array($t["dependencies"] ?? null) ? $t["dependencies"] : [];
    foreach ($deps as $depCode) {
      if (!is_scalar($depCode)) continue; // defensive: never string-cast a non-scalar (e.g. a stray nested array)
      $depCode = (string)$depCode;
      if ($depCode === "" || $depCode === (string)$t["task_code"]) continue; // empty/self-dep, ignore
      if (!isset($codeToIndex[$depCode])) continue; // unknown/invalid reference, ignore
      $depIndex = $codeToIndex[$depCode];
      $adj[$depIndex][] = $i;
      $inDegree[$i]++;
    }
  }

  // Kahn's algorithm. Always pick the lowest original index among the
  // currently-available (in-degree 0) tasks, so ordering is deterministic
  // and no-dependency tasks surface first.
  $available = [];
  for ($i = 0; $i < $n; $i++) {
    if ($inDegree[$i] === 0) $available[] = $i;
  }

  $order = [];
  while (!empty($available)) {
    sort($available);
    $i = array_shift($available);
    $order[] = $i;

    foreach ($adj[$i] as $next) {
      $inDegree[$next]--;
      if ($inDegree[$next] === 0) {
        $available[] = $next;
      }
    }
  }

  if (count($order) !== $n) {
    return $tasks; // cycle detected -> unsafe to reorder, fall back
  }

  $sorted = [];
  foreach ($order as $i) {
    $sorted[] = $tasks[$i];
  }
  return $sorted;
}

// دعم JSON body
$raw = file_get_contents("php://input");
if ($raw) {
  $j = json_decode($raw, true);
  if (is_array($j)) {
    foreach ($j as $k => $v) {
      if (!isset($_POST[$k])) $_POST[$k] = $v;
    }
  }
}

$company_id = require_partner_company_id(); // Phase 3.3 (D1, APPROVED): authorization now gates on company_id

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend caller is
// company_phase3.php's postJson() -- already sends X-CSRF-Token (fixed in
// an earlier pass), so this is a backend-only change.
require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok"=>false,"error"=>"project_id required"], 400);
}

// 1) جلب المشروع
$stmt = $conn->prepare("
  SELECT id, capstone_title, capstone_description, opportunity_id
  FROM partner_phase3_projects
  WHERE id=? AND company_id=?
  LIMIT 1
");
if (!$stmt) {
  json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
}

$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
$proj = $stmt->get_result()->fetch_assoc();

if (!$proj) {
  json_out(["ok"=>false,"error"=>"PROJECT_NOT_FOUND"], 404);
}

// Stage 1 (D1/D5, APPROVED): regenerating the task breakdown DELETEs every
// phase3_tasks row of this project -- refuse when students have already
// submitted work or the company has reviewed/selected it. Checked here,
// before the (long) AI calls, and re-checked right before the first write.
$protectedWork = phase3_find_protected_work($conn, $project_id);
if ($protectedWork["protected"]) {
  [$pwCode, $pwBody] = phase3_protected_work_refusal($protectedWork, "Task regeneration");
  json_out($pwBody, $pwCode);
}

/**
 * 1b) Opportunity context (next product-flow link) — when this project
 * was committed from a company Opportunity, that Opportunity's Career
 * Path (company_opportunities.path_id, already decided deterministically
 * by lib/company_path_matching.php or the company's own choice at
 * Opportunity creation) becomes a FIXED CONSTRAINT below, never something
 * the AI is allowed to pick or change -- see the forced role_key
 * assignment in the task-normalization loop. Structured
 * company_opportunity_skills and company-authored
 * company_opportunity_criteria (never AI-invented) are pulled in as real
 * input context/authoritative acceptance source. A project with no
 * opportunity_id (legacy/direct projects) or an opportunity with none of
 * this filled in yet falls through to the exact pre-existing behavior,
 * completely unchanged.
 */
$requiredRoleKey = null;
$requiredRoleName = null;
$opportunityContext = null;
$opportunitySkillNames = [];
$companyCriteria = [];

$opportunity_id = (int)($proj["opportunity_id"] ?? 0);
if ($opportunity_id > 0) {
  $oppStmt = $conn->prepare("
    SELECT co.description, co.deliverables, co.constraints_text, lp.role_key, lp.title AS path_title
    FROM company_opportunities co
    JOIN learning_paths lp ON lp.id = co.path_id
    WHERE co.id=? AND co.company_id=?
    LIMIT 1
  ");
  $oppStmt->bind_param("ii", $opportunity_id, $company_id);
  $oppStmt->execute();
  $oppRow = $oppStmt->get_result()->fetch_assoc();

  if ($oppRow) {
    $requiredRoleKey = normalize_role_key((string)$oppRow["role_key"]);
    $requiredRoleName = normalize_role_name($requiredRoleKey);
    $opportunityContext = [
      "path_title" => $oppRow["path_title"],
      "opportunity_description" => $oppRow["description"],
      "deliverables" => $oppRow["deliverables"],
      "constraints_text" => $oppRow["constraints_text"],
    ];

    foreach (qoyne_get_opportunity_skills($conn, $opportunity_id) as $s) {
      $opportunitySkillNames[] = $s["name"];
    }
    foreach (qoyne_get_opportunity_criteria($conn, $opportunity_id) as $c) {
      $companyCriteria[] = $c["text"];
    }
  }
}

// 2) Determine the fixed roles_needed list BEFORE calling the main
// architect endpoint (Solution B, verification-pass fix). roles_needed
// used to be generated in the same free-form pass as tasks/architecture/
// requirements, with only prose asking the model to keep its own proposed
// roles non-overlapping -- proven unreliable on a real run, and a
// deterministic embedding-similarity merge attempt afterward also failed
// (the real overlapping pair scored LOWER similarity than genuinely
// distinct pairs on this model -- short role text doesn't discriminate
// that way). A separate, small, focused call with nothing else to think
// about is the same strategy that already fixed task-content quality when
// split out of the main call; the main call now receives this as a FIXED
// input it is never allowed to invent, rename, or add to.
if ($requiredRoleKey !== null) {
  // Opportunity-linked project: the role is already a fixed platform
  // constraint (every task is forced to it downstream regardless of what
  // any AI call says) -- no need to ask the model to propose roles at all.
  $fixedRolesNeeded = [[
    "role_key" => $requiredRoleKey,
    "role_name" => $requiredRoleName,
    "why" => "Required by this project's linked company Opportunity.",
    "responsibility" => "",
    "must_understand" => [],
    "not_responsible_for" => [],
    "work_affects" => [],
  ]];
} else {
  $rolesAi = ai_post_json(AI_BASE . "/phase3/roles", [
    "title" => $proj["capstone_title"],
    "description" => $proj["capstone_description"],
  ], 300);
  $rawRoles = (!empty($rolesAi["ok"]) && is_array($rolesAi["json"]["roles_needed"] ?? null))
    ? $rolesAi["json"]["roles_needed"]
    : [];
  $fixedRolesNeeded = phase3_normalize_roles_needed($rawRoles, $requiredRoleKey);
  if (!$fixedRolesNeeded) {
    // Call failed, or returned nothing usable -- fall back to a single
    // safe default role rather than leaving the project with zero roles
    // (D6/team_structure/modules all require at least one valid role to
    // function correctly).
    $fixedRolesNeeded = [[
      "role_key" => "fullstack",
      "role_name" => normalize_role_name("fullstack"),
      "why" => "",
      "responsibility" => "",
      "must_understand" => [],
      "not_responsible_for" => [],
      "work_affects" => [],
    ]];
  }
}

// Spec §10 ROLE DESCRIPTION -- llama3.2:3b reliably omits the 4 role-guide
// fields even with an extended /phase3/roles schema (verified: both a real
// regeneration and an isolated direct call with the same input returned
// only role_key/role_name/why). Rather than depend on the model alone,
// deterministically backfill any field it left empty, using only this
// project's own already-real data (each role's own "why", the project's
// own title/description, and the other real roles already decided above)
// -- no extra AI call, so this adds no pipeline latency. Runs on
// $fixedRolesNeeded regardless of which branch above produced it, so every
// path (normal AI roles, opportunity-linked fixed role, AI-call-failed
// fallback) gets the same guarantee.
$fixedRolesNeeded = phase3_ensure_role_guide_fields(
  $fixedRolesNeeded,
  (string)($proj["capstone_title"] ?? ""),
  (string)($proj["capstone_description"] ?? "")
);
$roleGuideIssues = phase3_validate_role_guide($fixedRolesNeeded);
if ($roleGuideIssues) {
  error_log("phase3 role_guide validation issues for project_id={$project_id}: " . implode(" | ", $roleGuideIssues));
}

// 3) Call AI architect
$payload = [
  "title" => $proj["capstone_title"],
  "description" => $proj["capstone_description"],
  "fixed_roles_needed" => $fixedRolesNeeded,
];
if ($opportunityContext !== null) {
  // Additive context only -- the AI may use this to extract/organize
  // task detail, but the role/path constraint below is enforced
  // deterministically after the response comes back, not trusted from
  // the model's own output.
  $payload["opportunity_context"] = $opportunityContext;
  $payload["required_role_key"] = $requiredRoleKey;
  $payload["required_role_name"] = $requiredRoleName;
  if ($opportunitySkillNames) $payload["required_skills"] = $opportunitySkillNames;
  if ($companyCriteria) $payload["company_acceptance_criteria"] = $companyCriteria;
}

// Measured directly against Ollama (llama3.2:3b): a typical project's full
// task-breakdown prompt/response took ~250s (52s prompt-eval + 199s
// generation) with zero CPU contention -- no safety margin under the
// shared 300s default once Apache/ai-service/MySQL are also competing for
// CPU, which is why this specific call was timing out. Matches the raised
// timeout on ai-service's own /phase3/architect Ollama call
// (ai-service/app.py). Every other ai_post_json() call in this codebase is
// untouched.
$ai = ai_post_json(AI_BASE . "/phase3/architect", $payload, 900);
if (empty($ai["ok"])) {
  json_out(["ok"=>false,"error"=>"AI_ARCHITECT_FAILED","ai"=>$ai], 502);
}

$architect = $ai["json"] ?? [];
$tasks = $architect["tasks"] ?? [];
if (!is_array($tasks)) $tasks = [];

// M1 (requirements + traceability) -- raw AI-proposed requirements, not yet
// normalized/keyed. Missing/non-list is treated as "none proposed", never
// an error (additive feature; an older cached response has no such key).
$aiRequirementsRaw = $architect["requirements"] ?? [];
if (!is_array($aiRequirementsRaw)) $aiRequirementsRaw = [];

// roles_needed is never trusted from the main call's own response --
// forced to the SAME fixed list determined in step 2 above, regardless of
// whether ai-service's own forced-override (see app.py) already did the
// same thing. Belt-and-suspenders: this file never trusts an AI response
// for structural truth it can determine itself (same discipline as
// dependencies/connects_to validation elsewhere in this file).
$architect["architect"]["roles_needed"] = $fixedRolesNeeded;

/**
 * 4) Normalize tasks
 */
$normalizedTasks = [];
$idx = 1;      // counts all incoming AI tasks (used only for task_code fallback naming)
$keptIdx = 0;  // counts kept (non-skipped) tasks, so surviving order has no gaps
$seenTaskCodes = []; // guarantees unique task_code within this project, even if the AI repeats one

foreach ($tasks as $t) {
  $task_code = (string)($t["task_code"] ?? ("T" . $idx));

  $rawRoleKey = (string)($t["role_key"] ?? ($t["role"] ?? "unknown_role"));
  // Same fixed-constraint enforcement as roles_needed above: an
  // Opportunity-linked project can never end up with tasks outside its
  // declared Career Path, regardless of what the AI proposed per task.
  $normRoleKey = $requiredRoleKey !== null ? $requiredRoleKey : normalize_role_key($rawRoleKey);

  $idx++;

  // تجاهل أي task غير مطلوب عندك لو طلع Project Manager مثلًا
  if ($requiredRoleKey === null && $normRoleKey === "project_manager") {
    continue;
  }

  $keptIdx++;

  // Keep task_code unique within the project: if the AI repeats a code,
  // suffix it deterministically instead of silently colliding with an
  // earlier task (dependency references still resolve correctly since
  // they only ever point at the first/original occurrence of a code).
  if ($task_code === "" ) {
    $task_code = "T" . $keptIdx;
  }
  if (isset($seenTaskCodes[$task_code])) {
    $seenTaskCodes[$task_code]++;
    $task_code = $task_code . "_" . $seenTaskCodes[$task_code];
  } else {
    $seenTaskCodes[$task_code] = 1;
  }

  $role_name = normalize_role_name(
    $normRoleKey,
    (string)($t["role_name"] ?? ($t["role"] ?? "Unknown Role"))
  );

  $team_size = (int)($t["team_size"] ?? 0);
  if ($team_size <= 0) $team_size = 1;

  $description = (string)($t["description"] ?? "");     // the task's OBJECTIVE
  $context = trim((string)($t["context"] ?? ""));        // why this task exists / what it consumes from its dependencies
  $skills = phase3_clean_string_list($t["skills"] ?? null);
  $filesComponents = phase3_clean_string_list($t["files_components"] ?? null);
  $inputs = phase3_clean_string_list($t["inputs"] ?? null);
  $outputs = phase3_clean_string_list($t["outputs"] ?? null);
  $technicalRequirements = phase3_clean_string_list($t["technical_requirements"] ?? null);
  $deliverables = phase3_clean_string_list($t["deliverables"] ?? null);

  $rawSteps = is_array($t["steps"] ?? null) ? $t["steps"] : [];
  $steps = phase3_ensure_steps($rawSteps, $technicalRequirements, $filesComponents, $deliverables, $description);

  $rawAcceptance = is_array($t["acceptance"] ?? null) ? $t["acceptance"] : [];
  if ($companyCriteria) {
    // Company-authored criteria are authoritative when present: keep only
    // AI-returned items that verbatim (case-insensitive) match one of the
    // company's own authored criteria -- the AI may SELECT/organize which
    // of the company's criteria apply to this specific task, but any
    // AI-invented text not in that list is dropped, never kept.
    $criteriaLower = array_map('mb_strtolower', $companyCriteria);
    $rawAcceptance = array_values(array_filter($rawAcceptance, function ($c) use ($criteriaLower) {
      return is_scalar($c) && in_array(mb_strtolower(trim((string)$c)), $criteriaLower, true);
    }));
  }
  $rawDefinitionOfDone = is_array($t["definition_of_done"] ?? null) ? $t["definition_of_done"] : [];
  $acceptance = phase3_ensure_acceptance($rawAcceptance, $deliverables, $rawDefinitionOfDone, $description, $companyCriteria);
  $definitionOfDone = phase3_ensure_definition_of_done($rawDefinitionOfDone, $acceptance, $deliverables, $description);

  $normalizedTasks[] = [
    "task_code" => $task_code,
    "task_order" => $keptIdx, // provisional order; finalized by the topological sort below
    "role_key" => $normRoleKey,
    "role_name" => $role_name,
    "description" => $description,
    "context" => $context,
    "skills" => $skills,
    "steps" => $steps,
    "files_components" => $filesComponents,
    "inputs" => $inputs,
    "outputs" => $outputs,
    "technical_requirements" => $technicalRequirements,
    "deliverables" => $deliverables,
    "acceptance" => $acceptance,
    "definition_of_done" => $definitionOfDone,
    "dependencies" => phase3_flatten_dependencies($t["dependencies"] ?? null),
    "team_size" => $team_size,
    // M1: raw, AI-provisional requirement keys -- resolved to final,
    // persisted requirement_key values right below, once the full
    // requirements list (company-confirmed + AI) has been assigned its
    // final keys. Never persisted in this raw form.
    "requirement_ids" => phase3_flatten_dependencies($t["requirement_ids"] ?? null),
  ];
}

// M1 (requirements + traceability, spec §6-7/§22/§59): build the final
// requirements list and rewrite every task's requirement_ids from the AI's
// own provisional keys to the platform's final, stable FR-xx/NFR-xx/OQ-xx
// keys -- must happen BEFORE phase3_ensure_role_task_floor() below so a
// split Part2 task inherits the already-resolved final ids (via that
// function's own full-field-copy), and any invalid/nonexistent reference
// is dropped here, never invented into existing.
[$normalizedRequirements, $requirementKeyMap] = phase3_normalize_requirements($aiRequirementsRaw, $companyCriteria);

// Verification-pass fix: spec §6 "Every project must have understandable
// requirements" is a hard MUST, and §18.2 explicitly forbids the AI
// pretending a project is fully specified. A completely empty requirements
// list must never pass through as a silent success -- if the model
// produced nothing and there was no company-authored input to fall back
// on, that gap is made visible as an explicit OPEN_QUESTION/UNKNOWN entry
// (never a fabricated FR/NFR) rather than an invisible empty array.
if (!$normalizedRequirements) {
  $normalizedRequirements[] = [
    "key" => "OQ-01",
    "type" => "OPEN_QUESTION",
    "title" => "Requirements not identified",
    "description" => "The AI did not identify any structured requirements for this project from the available title/description, and no company-authored acceptance criteria were available. This project's specification is incomplete -- provide more project detail and re-run Analyze with AI.",
    "source" => "UNKNOWN",
  ];
}

$openQuestionKeys = array_values(array_map(fn($r) => $r["key"], array_filter($normalizedRequirements, fn($r) => $r["type"] === "OPEN_QUESTION")));
foreach ($normalizedTasks as &$t) {
  $t["requirement_ids"] = phase3_resolve_requirement_ids($t["requirement_ids"], $requirementKeyMap, $openQuestionKeys);

  // Backend robustness for unreliable AI schema compliance: only fills a
  // GAP (zero AI-provided links) via deterministic shared-vocabulary
  // matching against already-generated content -- never overrides a link
  // the AI itself provided, never guesses when ambiguous/no evidence.
  if (!$t["requirement_ids"]) {
    $inferred = phase3_infer_requirement_link($t, $normalizedRequirements);
    if ($inferred !== null) {
      $t["requirement_ids"] = [$inferred];
    }
  }
}
unset($t);

// match.php's D6 team-distribution rule (APPROVED, phase3/match.php ~line
// 213) requires every role to have >=2 tasks -- a role with only 1 task
// cannot structurally host a second distinct team member, and match.php
// halts the whole project into EXCEPTION_PENDING the moment that happens.
// The AI architect has no such guarantee (it commonly proposes exactly one
// task per distinct role for a multi-role project) -- reproduced live
// against 6/6 of this account's real projects. Deterministically split any
// role that ends up with exactly one task into two sequential tasks,
// backfilled from that SAME task's own already-generated fields (same
// "donor" pattern as phase3_ensure_bounded_list() above), never inventing
// new scope: never applies to a role that already has >=2 tasks.
$normalizedTasks = phase3_ensure_role_task_floor($normalizedTasks);

// Reorder so a task's dependencies always come before it (falls back to
// the insertion order above when the graph is missing/invalid/cyclic),
// then renumber task_order sequentially (1..N) with no gaps.
$normalizedTasks = phase3_topo_sort_tasks($normalizedTasks);
foreach ($normalizedTasks as $i => &$t) {
  $t["task_order"] = $i + 1;
}
unset($t);

$tasks = $normalizedTasks;
$architect["tasks"] = $tasks;

// Normalize "analysis" to a consistent shape so the frontend never has to
// guess whether it's missing (e.g. projects analyzed before this field
// existed) -- defaults to empty strings, never invents content.
$analysisIn = $architect["architect"]["analysis"] ?? [];
$architect["architect"]["analysis"] = [
  "summary" => is_array($analysisIn) ? (string)($analysisIn["summary"] ?? "") : "",
  "rationale" => is_array($analysisIn) ? (string)($analysisIn["rationale"] ?? "") : "",
];

// M1: the final, normalized requirements list (already resolved above),
// embedded into the same architect_json blob so project_review_get.php can
// read it without a second query -- additive key, existing readers of
// architect_json are unaffected.
$architect["requirements"] = $normalizedRequirements;

// M2 Tier 2 -- AI-generated sections, validated/bounded (never trusted
// as-is, same discipline as requirements above).
$normalizedBusinessContext = phase3_normalize_business_context($architect["business_context"] ?? null);
$normalizedArchitectureSection = phase3_normalize_architecture($architect["architecture"] ?? null);
$normalizedDataModel = phase3_normalize_data_model($architect["data_model"] ?? null);
$normalizedApiSpec = phase3_normalize_api_spec($architect["api_spec"] ?? null);
$normalizedUiFlows = phase3_normalize_ui_flows($architect["ui_flows"] ?? null);
$normalizedTestingStrategy = phase3_normalize_testing_strategy($architect["testing_strategy"] ?? null);

$architect["business_context"] = $normalizedBusinessContext;
$architect["architecture"] = $normalizedArchitectureSection;
$architect["data_model"] = $normalizedDataModel;
$architect["api_spec"] = $normalizedApiSpec;
$architect["ui_flows"] = $normalizedUiFlows;
$architect["testing_strategy"] = $normalizedTestingStrategy;

// M2 Tier 2 -- deterministic, zero-AI sections (never invented; see each
// function's own docblock for exactly what real, already-trusted data
// each is derived from). team_structure/modules are computed further
// below, AFTER role_key correction, so they reflect the FINAL role
// assignment rather than the model's possibly-inconsistent first pass.
$architect["project_map"] = phase3_compute_project_map($normalizedArchitectureSection);
$computedSecurityRequirements = phase3_compute_security_requirements($normalizedRequirements);
$architect["security_requirements"] = $computedSecurityRequirements;

// Role Assignment: a SEPARATE, small, focused AI call -- role
// classification ONLY, nothing else to distract it -- run BEFORE the D6
// floor and BEFORE the full task-execution-package call below.
//
// "roles_needed" and each task's own "role_key" are two separate things
// the main call generates somewhat independently, and they don't always
// agree (observed live: roles_needed proposed 3 distinct roles, every task
// ended up tagged with the same one). A clarifying instruction in the main
// prompt alone did NOT fix this on a real run -- this dedicated call (the
// same approach that already fixed task-content quality) asks the model to
// re-classify each task's role_key from the real roles_needed list.
//
// Verification-pass fix: this used to run AFTER the full task-execution-
// package call, so any PART2 task the D6 floor created in *response* to a
// role correction was never included in that call's payload and ended up
// with a completely empty execution package. Doing role correction (and
// the resulting D6 re-floor) FIRST means the full-relevance call further
// below always runs on the truly final task list.
$rolesNeededForCall = array_map(fn($r) => [
  "role_key" => (string)($r["role_key"] ?? ""),
  "role_name" => (string)($r["role_name"] ?? ""),
  "why" => (string)($r["why"] ?? ""),
], is_array($architect["architect"]["roles_needed"] ?? null) ? $architect["architect"]["roles_needed"] : []);
$condensedTasksForRoles = array_map(fn($t) => [
  "task_code" => $t["task_code"],
  "description" => $t["description"],
  "context" => $t["context"],
  "skills" => $t["skills"],
], $tasks);
$roleAssignmentByCode = [];
$roleAi = ai_post_json(AI_BASE . "/phase3/task_relevance", [
  "tasks" => $condensedTasksForRoles,
  "roles_needed" => $rolesNeededForCall,
  // Deliberately empty -- this pass is role classification only, kept as
  // small/focused as the task-content-quality lesson above requires.
  "architecture" => [], "data_model" => [], "api_spec" => [], "security_requirements" => [],
], 250);
if (!empty($roleAi["ok"]) && is_array($roleAi["json"]["role_assignment"] ?? null)) {
  $roleAssignmentByCode = $roleAi["json"]["role_assignment"];
}

// Apply the AI's role classification -- validated against the REAL
// roles_needed list (never trust a claimed role_key that isn't one the
// project itself proposed, same discipline as every other AI cross-
// reference in this file). A task with no/invalid classification simply
// keeps its original role_key -- never left without one.
$validRoleKeys = [];
foreach ($rolesNeededForCall as $r) {
  if ($r["role_key"] !== "") $validRoleKeys[$r["role_key"]] = $r["role_name"];
}
$roleKeyChanged = false;
if ($validRoleKeys) {
  // Deterministic backstop for the two specialized categories where the
  // AI's classification (correct in isolation) has been observed to vary
  // run-to-run on identical input -- takes priority over the AI's own
  // $claimed value, then flows through the same validate-and-apply logic
  // below as everything else.
  $specializedOverrides = phase3_specialized_role_overrides($tasks, $validRoleKeys);
  foreach ($tasks as &$t) {
    $claimed = (string)($roleAssignmentByCode[$t["task_code"]] ?? "");
    if (isset($specializedOverrides[$t["task_code"]])) {
      $claimed = $specializedOverrides[$t["task_code"]];
    }
    if ($claimed !== "" && isset($validRoleKeys[$claimed]) && $claimed !== $t["role_key"]) {
      $t["role_key"] = $claimed;
      $t["role_name"] = $validRoleKeys[$claimed];
      $roleKeyChanged = true;
    }
  }
  unset($t);
}

// D6 (match.php team distribution) requires >=2 tasks per role. The first
// pass already enforced this (phase3_ensure_role_task_floor() above), but
// role correction can change which tasks share a role_key -- e.g. two
// tasks that shared one role_key (already >=2, no split needed) can end up
// reassigned to two DIFFERENT correct roles, each now with only 1 task
// again. Re-running the same, already-safe, idempotent floor logic (only
// acts on a role that currently has exactly 1 task) restores the
// invariant; re-sorting/renumbering afterward accounts for any new PART2
// task it added. Runs BEFORE the full task-execution-package call below,
// so any newly-created PART2 task is included in it.
if ($roleKeyChanged) {
  $tasks = phase3_ensure_role_task_floor($tasks);
  $tasks = phase3_topo_sort_tasks($tasks);
  foreach ($tasks as $i => &$t) {
    $t["task_order"] = $i + 1;
  }
  unset($t);
}
$architect["tasks"] = $tasks;

/**
 * Build "modules" (work areas) — dependency-aware, computed from the FINAL
 * (role-corrected) tasks above, so it stays consistent with the actual,
 * final task set.
 *
 * Verification-pass fix: module naming used $levelByTaskCode's GLOBAL
 * level directly, so a role whose first task has a cross-role dependency
 * (e.g. an API task depending on a different role's DB task) inherited a
 * global level >=1 and its modules started at "M2"/"M3" with no "M1"
 * anywhere -- read as a missing/duplicated module. Each role's own levels
 * are re-indexed relative to that role's own minimum ONLY for
 * "module_name" below, so naming always starts at M1 per role;
 * $levelByTaskCode and "dependency_level" stay the original GLOBAL values
 * everywhere else (team_lib's D2.5 role-quota matching and anything else
 * that reads them are unaffected).
 */
$whyByRole = [];
foreach ($rolesNeededForCall as $r) {
  if ($r["role_key"] !== "" && !isset($whyByRole[$r["role_key"]])) {
    $whyByRole[$r["role_key"]] = $r["why"];
  }
}

$levelByTaskCode = phase3_compute_dependency_levels($tasks);

$minLevelByRole = [];
foreach ($tasks as $t) {
  $lvl = $levelByTaskCode[$t["task_code"]] ?? 0;
  if (!isset($minLevelByRole[$t["role_key"]]) || $lvl < $minLevelByRole[$t["role_key"]]) {
    $minLevelByRole[$t["role_key"]] = $lvl;
  }
}

$moduleMap = []; // "{role_key}::{level}" => module
foreach ($tasks as $t) {
  $rk = $t["role_key"];
  $level = $levelByTaskCode[$t["task_code"]] ?? 0; // GLOBAL -- unchanged
  $relativeLevel = $level - ($minLevelByRole[$rk] ?? 0); // per-role, naming only
  $moduleKey = $rk . "::" . $level;
  if (!isset($moduleMap[$moduleKey])) {
    $moduleMap[$moduleKey] = [
      "role_key" => $rk,
      "role_name" => $t["role_name"],
      "why" => $whyByRole[$rk] ?? "",
      "dependency_level" => $level,
      "module_name" => $t["role_name"] . " — M" . ($relativeLevel + 1),
      "task_codes" => [],
    ];
  }
  $moduleMap[$moduleKey]["task_codes"][] = $t["task_code"];
}
// Deterministic order: role (first appearance in the topo-sorted task list), then level ascending.
$roleOrder = [];
foreach ($tasks as $t) {
  if (!in_array($t["role_key"], $roleOrder, true)) $roleOrder[] = $t["role_key"];
}
usort($moduleMap, function ($a, $b) use ($roleOrder) {
  $ra = array_search($a["role_key"], $roleOrder, true);
  $rb = array_search($b["role_key"], $roleOrder, true);
  if ($ra !== $rb) return $ra <=> $rb;
  return $a["dependency_level"] <=> $b["dependency_level"];
});
$architect["architect"]["modules"] = array_values($moduleMap);

$architect["team_structure"] = phase3_compute_team_structure($architect["architect"]["roles_needed"] ?? [], $tasks);

// Student Task Execution Package + Requirement Cross-Linking + PART2
// Verification Framing: a SEPARATE, focused AI call, run on the FINAL
// (role-corrected, D6-complete) task list so no PART2 split is ever
// missing from it (see the role-classification call above). Never fails
// the whole request -- a failed/slow/malformed response just leaves every
// task's AI-provided relevance/requirements empty (the deterministic
// backstop in phase3_finalize_task_relevance() covers relevance) and every
// PART2 task keeps the safe mechanical copy phase3_ensure_role_task_floor()
// already made.
$taskByCode = [];
foreach ($tasks as $t) { $taskByCode[$t["task_code"]] = $t; }

$condensedTasksForRelevance = array_map(function ($t) use ($taskByCode) {
  $entry = [
    "task_code" => $t["task_code"],
    "description" => $t["description"],
    "context" => $t["context"],
    "skills" => $t["skills"],
  ];
  $verifiesCode = (string)($t["__verifies_task_code"] ?? "");
  if ($verifiesCode !== "" && isset($taskByCode[$verifiesCode])) {
    $p1 = $taskByCode[$verifiesCode];
    $entry["verifies_task"] = [
      "task_code" => $p1["task_code"],
      "description" => $p1["description"],
      "steps" => $p1["steps"],
      "technical_requirements" => $p1["technical_requirements"],
      "deliverables" => $p1["deliverables"],
      "acceptance" => $p1["acceptance"],
      "definition_of_done" => $p1["definition_of_done"],
    ];
  }
  return $entry;
}, $tasks);

$requirementsForCall = array_values(array_map(fn($r) => [
  "key" => $r["key"] ?? "",
  "type" => $r["type"] ?? "",
  "title" => $r["title"] ?? "",
  "description" => $r["description"] ?? "",
], array_filter($normalizedRequirements, fn($r) => ($r["type"] ?? "") !== "OPEN_QUESTION")));

$taskRelevanceByCode = [];
$relevanceAi = ai_post_json(AI_BASE . "/phase3/task_relevance", [
  "tasks" => $condensedTasksForRelevance,
  "architecture" => $normalizedArchitectureSection,
  "data_model" => $normalizedDataModel,
  "api_spec" => $normalizedApiSpec,
  "security_requirements" => $computedSecurityRequirements,
  "requirements" => $requirementsForCall,
], 500);
if (!empty($relevanceAi["ok"]) && is_array($relevanceAi["json"]["task_relevance"] ?? null)) {
  $taskRelevanceByCode = $relevanceAi["json"]["task_relevance"];
}

// Student Task Execution Package: the AI's own (validated) cross-references
// into the project-level Tier 2 data, from the call just above, backstopped
// by deterministic linking only where the AI left a category empty, plus
// the deterministic "out of scope" list and bounded testing/scope/
// assumption fields -- embedded directly into each task's own entry in
// $tasks (the SAME architect_json.tasks[] array the frontend's
// findTaskDetail() already reads by task_code), not a new table/column.
foreach ($tasks as &$t) {
  $aiRelevance = is_array($taskRelevanceByCode[$t["task_code"]] ?? null) ? $taskRelevanceByCode[$t["task_code"]] : [];
  $t["relevant_architecture"] = is_array($aiRelevance["relevant_architecture"] ?? null) ? $aiRelevance["relevant_architecture"] : [];
  $t["relevant_data_entities"] = is_array($aiRelevance["relevant_data_entities"] ?? null) ? $aiRelevance["relevant_data_entities"] : [];
  $t["relevant_apis"] = is_array($aiRelevance["relevant_apis"] ?? null) ? $aiRelevance["relevant_apis"] : [];
  $t["relevant_security"] = is_array($aiRelevance["relevant_security"] ?? null) ? $aiRelevance["relevant_security"] : [];
  $t["relevant_requirements"] = is_array($aiRelevance["relevant_requirements"] ?? null) ? $aiRelevance["relevant_requirements"] : [];
  $t["testing_instructions"] = is_array($aiRelevance["testing_instructions"] ?? null) ? $aiRelevance["testing_instructions"] : [];
  $t["scope_boundaries"] = is_array($aiRelevance["scope_boundaries"] ?? null) ? $aiRelevance["scope_boundaries"] : [];
  $t["assumptions"] = is_array($aiRelevance["assumptions"] ?? null) ? $aiRelevance["assumptions"] : [];

  $relevance = phase3_finalize_task_relevance($t, $normalizedArchitectureSection, $normalizedDataModel, $normalizedApiSpec, $computedSecurityRequirements);
  $t["related_components"] = $relevance["related_components"];
  $t["related_entities"] = $relevance["related_entities"];
  $t["related_endpoints"] = $relevance["related_endpoints"];
  $t["related_security"] = $relevance["related_security"];
  // The Requirements section's "implemented by" status (my_tasks.php) is
  // computed purely from each task's own "requirement_ids" -- it has no
  // visibility into related_security/relevant_requirements otherwise, so a
  // requirement this task's own Project Context panel says applies to it
  // could still show "not yet implemented by any task" elsewhere on the
  // same page. Both sources below already reference REAL, validated
  // requirement keys (phase3_validate_relevant_security() /
  // phase3_validate_relevant_requirements()) -- folding them into
  // requirement_ids is the same kind of link the AI/keyword fallback
  // already produce, just from a source this task's own package already
  // established as genuinely relevant. NFRs are cross-cutting concerns
  // multiple tasks can legitimately each help satisfy; FRs from
  // relevant_requirements are grounded in this task's own real, validated
  // endpoints/entities, not a guess.
  foreach ($relevance["related_security"] as $sr) {
    $key = $sr["key"] ?? "";
    if ($key !== "" && !in_array($key, $t["requirement_ids"], true)) {
      $t["requirement_ids"][] = $key;
    }
  }
  $validatedRequirements = phase3_validate_relevant_requirements($t["relevant_requirements"], $normalizedRequirements);
  foreach ($validatedRequirements as $rr) {
    $key = $rr["key"] ?? "";
    if ($key !== "" && !in_array($key, $t["requirement_ids"], true)) {
      $t["requirement_ids"][] = $key;
    }
  }

  $t["out_of_scope"] = phase3_compute_out_of_scope($t["task_code"], $tasks);
  // Task-specific, AI-authored only -- no deterministic backstop exists for
  // these (nothing else in the pipeline can honestly derive testing steps
  // or scope caveats), so an empty result here is a genuine "nothing to
  // add," never padded.
  $t["testing_instructions"] = phase3_ensure_bounded_list($t["testing_instructions"], 0, 5, []);
  $t["scope_boundaries"] = phase3_ensure_bounded_list($t["scope_boundaries"], 0, 4, []);
  $t["assumptions"] = phase3_ensure_bounded_list($t["assumptions"], 0, 4, []);

  // PART2 verification framing: if this task verifies another one, and the
  // AI provided real regenerated context/acceptance/definition_of_done/
  // deliverables for it, use those instead of the mechanical copy
  // phase3_ensure_role_task_floor() made (which restates Part 1's own
  // "build it" framing). Never blindly trust an empty/malformed AI
  // response -- an empty result here just keeps the safe copy, exactly as
  // before this fix.
  if (!empty($t["__verifies_task_code"])) {
    $newContext = trim((string)($aiRelevance["context"] ?? ""));
    if ($newContext !== "") $t["context"] = $newContext;
    $newAcceptance = phase3_ensure_bounded_list(is_array($aiRelevance["acceptance"] ?? null) ? $aiRelevance["acceptance"] : [], 0, 7, []);
    if ($newAcceptance) $t["acceptance"] = $newAcceptance;
    $newDod = phase3_ensure_bounded_list(is_array($aiRelevance["definition_of_done"] ?? null) ? $aiRelevance["definition_of_done"] : [], 0, 7, []);
    if ($newDod) $t["definition_of_done"] = $newDod;
    $newDeliverables = phase3_ensure_bounded_list(is_array($aiRelevance["deliverables"] ?? null) ? $aiRelevance["deliverables"] : [], 0, 5, []);
    if ($newDeliverables) $t["deliverables"] = $newDeliverables;
  }

  // Superseded/internal scratch fields -- drop before persistence so
  // architect_json only ever persists validated, authoritative content.
  unset($t["relevant_architecture"], $t["relevant_data_entities"], $t["relevant_apis"], $t["relevant_security"], $t["relevant_requirements"], $t["__verifies_task_code"]);
}
unset($t);
$architect["tasks"] = $tasks; // re-sync: $architect["tasks"] was captured by value earlier, before this mutation

$architect_json = json_encode($architect, JSON_UNESCAPED_UNICODE);
$tasks_json = json_encode($tasks, JSON_UNESCAPED_UNICODE);

// Stage 1 (R1/R4 fix): hold the per-project lock (shared with Auto Assign,
// Convert to QOYN, submissions, reviews and selections) from the re-check
// below through the rewrite of this project's tasks; released at shutdown or
// by the server when the connection closes. Taken only now -- after the long
// AI calls -- so no other operation ever waits on the AI.
if (phase3_project_lock($conn, $project_id) === false) {
  [$pwCode, $pwBody] = phase3_project_busy_refusal("Task regeneration");
  json_out($pwBody, $pwCode);
}

// Stage 1 (D1/D5): re-check immediately before the first write (the UPDATE
// below, then DELETE FROM phase3_tasks), in case work was submitted or
// reviewed while the AI calls above were running. Nothing written yet.
$protectedWork = phase3_find_protected_work($conn, $project_id);
if ($protectedWork["protected"]) {
  [$pwCode, $pwBody] = phase3_protected_work_refusal($protectedWork, "Task regeneration");
  json_out($pwBody, $pwCode);
}

// 5) حفظ architect_json + tasks_json + status
// M0 (Company Approval Gate, spec §29 "Task Regeneration"): regenerating
// the task breakdown always invalidates any prior approval -- a company
// that approved an earlier specification never approved THIS one, so
// Auto Assign must require a fresh approval again. Safe to always clear
// unconditionally: a not-yet-approved project's approved_at is already NULL.
$up = $conn->prepare("
  UPDATE partner_phase3_projects
  SET architect_json=?, tasks_json=?, status='ANALYZED', approved_at=NULL, approved_by=NULL
  WHERE id=?
");
if (!$up) {
  json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
}

$up->bind_param("ssi", $architect_json, $tasks_json, $project_id);
$up->execute();

// 6) إعادة إنشاء phase3_tasks
$del = $conn->prepare("DELETE FROM phase3_tasks WHERE project_id=?");
if (!$del) {
  json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
}
$del->bind_param("i", $project_id);
$del->execute();

$ins = $conn->prepare("
  INSERT INTO phase3_tasks
  (project_id, task_code, task_order, role_key, role_name, description,
   skills_json, acceptance_json, dependencies_json, requirement_ids_json,
   assigned_user_id, status, created_at)
  VALUES (?,?,?,?,?,?,?,?,?,?, NULL,'OPEN', NOW())
");
if (!$ins) {
  json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
}

$inserted = 0;


foreach ($tasks as $t) {
  $task_code = (string)($t["task_code"] ?? "");
  $task_order = (int)($t["task_order"] ?? 1);
  $role_key = (string)($t["role_key"] ?? "unknown_role");
  $role_name = (string)($t["role_name"] ?? "Unknown Role");
  $description = (string)($t["description"] ?? "");

  $skills_json = json_encode($t["skills"] ?? [], JSON_UNESCAPED_UNICODE);
  $acceptance_json = json_encode($t["acceptance"] ?? [], JSON_UNESCAPED_UNICODE);
  $dependencies_json = json_encode($t["dependencies"] ?? [], JSON_UNESCAPED_UNICODE);
  $requirement_ids_json = json_encode($t["requirement_ids"] ?? [], JSON_UNESCAPED_UNICODE);

  $ins->bind_param(
    "isisssssss",
    $project_id,
    $task_code,
    $task_order,
    $role_key,
    $role_name,
    $description,
    $skills_json,
    $acceptance_json,
    $dependencies_json,
    $requirement_ids_json
  );
  $ins->execute();

  if ($ins->affected_rows > 0) {
    $inserted++;
  }
}

// 7) إعادة إنشاء phase3_project_requirements (M1) -- same replace-all
// pattern as phase3_tasks above, kept in sync with it since both are
// regenerated together on every "Analyze with AI" run.
$delReq = $conn->prepare("DELETE FROM phase3_project_requirements WHERE project_id=?");
if (!$delReq) {
  json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
}
$delReq->bind_param("i", $project_id);
$delReq->execute();

$insReq = $conn->prepare("
  INSERT INTO phase3_project_requirements
  (project_id, requirement_key, req_type, title, description, source, display_order)
  VALUES (?,?,?,?,?,?,?)
");
if (!$insReq) {
  json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
}
foreach ($normalizedRequirements as $i => $r) {
  $reqKey = (string)$r["key"];
  $reqType = (string)$r["type"];
  $reqTitle = (string)$r["title"];
  $reqDesc = (string)$r["description"];
  $reqSource = (string)$r["source"];
  $displayOrder = $i;
  $insReq->bind_param(
    "isssssi",
    $project_id,
    $reqKey,
    $reqType,
    $reqTitle,
    $reqDesc,
    $reqSource,
    $displayOrder
  );
  $insReq->execute();
}

json_out([
  "ok"=>true,
  "project_id"=>$project_id,
  "tasks_inserted"=>$inserted,
  "requirements_inserted"=>count($normalizedRequirements),
  "architect"=>$architect
]);