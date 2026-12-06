<?php
/**
 * utbn-backend/lib/luma_blueprint_compiler.php
 *
 * Deterministic cross-agent reconciliation + canonical Blueprint
 * compilation (QOYN Phase 3 Luma spec, sections 10 and 24). Never an AI
 * call itself -- takes the 11 agents' already-validated envelopes and
 * turns them into ONE consistent, persistable structure, fixing what can
 * be fixed deterministically (dedupe keys, drop dangling references, break
 * dependency cycles, force an unrecognized role_key onto a real QOYN role)
 * and recording every fix as a "conflicts" note rather than silently
 * discarding the discrepancy. Mirrors the same "AI drafts, deterministic
 * code finalizes" discipline api/phase3/architect.php already uses for the
 * existing single-shot pipeline.
 */

require_once __DIR__ . "/phase3_role_keys.php";
require_once __DIR__ . "/skill_fit.php";

function qoyneP3_luma_str($v, int $max = 2000): string {
  return mb_substr(trim((string)($v ?? "")), 0, $max);
}

function qoyneP3_luma_list($v, int $maxItems = 60): array {
  if (!is_array($v)) return [];
  $out = [];
  foreach ($v as $x) {
    if (is_array($x)) continue; // this helper is for scalar lists only
    $s = qoyneP3_luma_str($x, 400);
    if ($s !== "") $out[] = $s;
    if (count($out) >= $maxItems) break;
  }
  return $out;
}

/**
 * Extracts lowercased, deduplicated "significant" words (length >= 4, not a
 * generic stopword) -- ported from api/phase3/architect.php's own
 * phase3_significant_words() (that file is left untouched; this is an
 * independent copy for Luma's own compiler, same small-utility tradeoff
 * already made for the role-key map in lib/phase3_role_keys.php).
 */
function qoyneP3_luma_significant_words(string $text): array {
  static $stopwords = [
    "the","and","for","with","that","this","from","have","will","shall",
    "system","project","implement","implementation","implements","build",
    "create","provide","allow","allows","using","used","data","user","users",
    "task","tasks","requirement","requirements","support","supports",
    "should","must","need","needs","into","onto","over","under","when",
    "where","which","their","them","then","than","also","only","each",
    "make","makes","work","works","area","module","modules","feature",
    "api","model","models","database","server","endpoint","endpoints",
    "service","services","application","code","file","files","component",
    "components","function","functions","method","methods",
  ];
  preg_match_all('/[a-z]{4,}/', mb_strtolower($text), $m);
  $words = array_unique($m[0]);
  return array_values(array_diff($words, $stopwords));
}

/**
 * Deterministic fallback link: given a piece of text and a list of
 * candidates (each ["key"=>.., "text"=>..]), returns the candidate key with
 * the strongest >=2-shared-significant-word overlap, or null if no
 * candidate clears that bar or two candidates tie. Same discipline as
 * api/phase3/architect.php's phase3_infer_requirement_link() -- never
 * invents a link on weak/coincidental evidence.
 */
function qoyneP3_luma_infer_link(string $text, array $candidates): ?string {
  $words = qoyneP3_luma_significant_words($text);
  if (!$words) return null;
  $bestKey = null; $bestScore = 0; $tied = false;
  foreach ($candidates as $c) {
    $cWords = qoyneP3_luma_significant_words((string)($c["text"] ?? ""));
    if (!$cWords) continue;
    $score = count(array_intersect($words, $cWords));
    if ($score < 2) continue;
    if ($score > $bestScore) { $bestScore = $score; $bestKey = $c["key"]; $tied = false; }
    elseif ($score === $bestScore && $c["key"] !== $bestKey) { $tied = true; }
  }
  return (!$tied && $bestKey !== null) ? $bestKey : null;
}

/**
 * Kahn's-algorithm topological sort. Returns [orderedCodes, droppedEdges]
 * -- any edge that would create a cycle is dropped (never silently kept),
 * so the returned dependency graph is always acyclic.
 */
function qoyneP3_luma_topo_sort(array $taskCodes, array $depsByCode): array {
  $inDegree = array_fill_keys($taskCodes, 0);
  $adj = array_fill_keys($taskCodes, []);
  $droppedEdges = [];

  foreach ($taskCodes as $code) {
    foreach ($depsByCode[$code] ?? [] as $dep) {
      if (!isset($adj[$dep])) continue; // dangling, already filtered by caller
      $adj[$dep][] = $code;
      $inDegree[$code]++;
    }
  }

  $queue = array_values(array_filter($taskCodes, fn($c) => $inDegree[$c] === 0));
  $ordered = [];
  while ($queue) {
    $n = array_shift($queue);
    $ordered[] = $n;
    foreach ($adj[$n] as $m) {
      $inDegree[$m]--;
      if ($inDegree[$m] === 0) $queue[] = $m;
    }
  }

  if (count($ordered) < count($taskCodes)) {
    // A cycle exists among the remaining nodes -- break it by dropping
    // every dependency edge still pointing at an unresolved node, then
    // append the rest in their original order. Rare in practice (Gemini
    // rarely proposes a real cycle), but never left unresolved.
    $remaining = array_values(array_diff($taskCodes, $ordered));
    foreach ($remaining as $code) {
      foreach ($depsByCode[$code] ?? [] as $dep) {
        if (in_array($dep, $remaining, true)) {
          $droppedEdges[] = "{$code} -> {$dep}";
        }
      }
    }
    $ordered = array_merge($ordered, $remaining);
  }

  return [$ordered, $droppedEdges];
}

function qoyneP3_luma_compile_blueprint(mysqli $conn, int $projectId, array $priorOutputsMap): array {
  $get = function (string $agentId) use ($priorOutputsMap): array {
    $o = $priorOutputsMap[$agentId]["output"] ?? [];
    return is_array($o) ? $o : [];
  };

  $p1 = $get("agent_01_product");
  $p2 = $get("agent_02_requirements");
  $p3 = $get("agent_03_domain");
  $p4 = $get("agent_04_architecture");
  $p5 = $get("agent_05_data");
  $p6 = $get("agent_06_api");
  $p7 = $get("agent_07_ux");
  $p8 = $get("agent_08_security");
  $p9 = $get("agent_09_ai");
  $p10 = $get("agent_10_testing");
  $p11 = $get("agent_11_delivery");

  $conflicts = [];
  $openDecisions = [];
  // ---- Structured Consistency Validation (spec section 24 + Y) --------
  // Every deterministic fix/flag the compiler makes below is recorded here
  // as a real structured record (issue/severity/affected_artifact/
  // explanation/resolution), not just a flat string -- this is what
  // populates the "Y. Consistency Validation" section. $conflicts (a flat
  // string list) is kept in parallel purely for backward compatibility
  // with the code that already reads it (Project Context / B section,
  // audit trail) -- every call site writes both from one place so they
  // can never drift apart.
  $structuredIssues = [];
  $addIssue = function (string $issue, string $severity, string $artifact, string $explanation, string $resolution) use (&$structuredIssues, &$conflicts) {
    $structuredIssues[] = ["issue" => $issue, "severity" => $severity, "affected_artifact" => $artifact, "explanation" => $explanation, "resolution" => $resolution];
    $conflicts[] = "{$issue} -- {$explanation}";
  };

  foreach ($priorOutputsMap as $agentId => $env) {
    foreach (($env["unknowns"] ?? []) as $u) {
      $openDecisions[] = "[{$agentId}] " . qoyneP3_luma_str($u, 300);
    }
    foreach (($env["conflicts"] ?? []) as $c) {
      $text = qoyneP3_luma_str($c, 300);
      $conflicts[] = "[{$agentId}] " . $text;
      $structuredIssues[] = ["issue" => "Agent-reported conflict", "severity" => "medium", "affected_artifact" => $agentId,
        "explanation" => $text, "resolution" => "open: reviewed by no deterministic rule -- flagged by the agent itself, needs human judgment"];
    }
  }

  // ---- Requirements (from agent_02) -- dedupe + reassign final keys ----
  $reqMap = []; // lowercased provisional key -> final key
  $requirements = [];
  $counters = ["FR" => 0, "NFR" => 0];
  foreach (($p2["requirements"] ?? []) as $r) {
    if (!is_array($r)) continue;
    $desc = qoyneP3_luma_str($r["description"] ?? "");
    if ($desc === "") continue;
    $type = strtoupper((string)($r["type"] ?? "FR"));
    if (!in_array($type, ["FR", "NFR"], true)) $type = "FR";
    $counters[$type]++;
    $finalKey = $type . "-" . str_pad((string)$counters[$type], 2, "0", STR_PAD_LEFT);
    $provisional = qoyneP3_luma_str($r["key"] ?? "", 40);
    if ($provisional !== "") $reqMap[mb_strtolower($provisional)] = $finalKey;

    $source = (string)($r["source"] ?? "derived_recommendation");
    if (!in_array($source, ["source_fact", "derived_recommendation"], true)) $source = "derived_recommendation";

    $priority = strtolower((string)($r["priority"] ?? "medium"));
    if (!in_array($priority, ["high", "medium", "low"], true)) $priority = "medium";

    $category = strtolower(qoyneP3_luma_str($r["category"] ?? "", 30));
    $validCategories = ["security", "performance", "availability", "usability", "accessibility", "maintainability", "scalability", "compatibility", "privacy"];
    if ($type !== "NFR" || !in_array($category, $validCategories, true)) $category = "";

    $requirements[] = [
      "key" => $finalKey,
      "type" => $type,
      "title" => qoyneP3_luma_str($r["title"] ?? $desc, 120),
      "description" => $desc,
      "priority" => $priority,
      "acceptance_criteria" => qoyneP3_luma_list($r["acceptance_criteria"] ?? []),
      "source" => $source,
      "related_actor" => qoyneP3_luma_str($r["related_actor"] ?? "", 100),
      "category" => $category,
      "rationale" => qoyneP3_luma_str($r["rationale"] ?? ""),
      "business_rule" => qoyneP3_luma_str($r["business_rule"] ?? ""),
      "depends_on" => qoyneP3_luma_list($r["depends_on"] ?? [], 10),
    ];
  }

  // ---- Milestones (from agent_11) ----
  $milestoneKeys = [];
  $milestones = [];
  foreach (($p11["milestones"] ?? []) as $i => $m) {
    if (!is_array($m)) continue;
    $title = qoyneP3_luma_str($m["title"] ?? "", 150);
    if ($title === "") continue;
    $rawKey = qoyneP3_luma_str($m["key"] ?? ("M" . ($i + 1)), 20);
    $key = $rawKey !== "" ? $rawKey : ("M" . ($i + 1));
    if (isset($milestoneKeys[$key])) {
      $addIssue("Duplicate milestone key", "medium", "Milestone \"{$key}\"",
        "More than one milestone was proposed with the same key.", "auto-resolved: renamed to \"{$key}_" . ($i + 1) . "\"");
      $key = $key . "_" . ($i + 1);
    }
    $milestoneKeys[$key] = true;
    $milestones[] = [
      "key" => $key,
      "title" => $title,
      "sequence" => (int)($m["sequence"] ?? ($i + 1)),
      "estimate_label" => qoyneP3_luma_str($m["estimate_label"] ?? "", 60),
      "objective" => qoyneP3_luma_str($m["objective"] ?? ""),
      "dependencies" => qoyneP3_luma_list($m["dependencies"] ?? [], 10),
      "deliverables" => qoyneP3_luma_list($m["deliverables"] ?? []),
      "exit_criteria" => qoyneP3_luma_list($m["exit_criteria"] ?? []),
    ];
  }
  $hasUnplanned = false;

  // ---- Tasks (from agent_11) -- the critical Convert-to-QOYN input ----
  $validRoles = array_flip(qoyneP3_valid_role_keys());
  $rawTasks = is_array($p11["tasks"] ?? null) ? $p11["tasks"] : [];
  $seenCodes = [];
  $prelim = [];
  foreach ($rawTasks as $i => $t) {
    if (!is_array($t)) continue;
    $desc = qoyneP3_luma_str($t["description"] ?? "");
    $title = qoyneP3_luma_str($t["title"] ?? "", 150);
    if ($desc === "" && $title === "") continue;

    $code = qoyneP3_luma_str($t["task_code"] ?? "", 60);
    if ($code === "") $code = "TASK-" . str_pad((string)($i + 1), 3, "0", STR_PAD_LEFT);
    $origCode = $code;
    $suffix = 2;
    while (isset($seenCodes[$code])) {
      $code = $origCode . "_" . $suffix;
      $suffix++;
    }
    $seenCodes[$code] = true;

    $roleKeyRaw = (string)($t["role_key"] ?? "");
    $roleKey = qoyneP3_normalize_role_key($roleKeyRaw);
    if (!isset($validRoles[$roleKey])) {
      $addIssue("Unrecognized task role_key", "medium", "Task {$code}",
        "role_key \"{$roleKeyRaw}\" is not one of QOYN's 4 real student roles.", "auto-resolved: forced to \"fullstack\"");
      $roleKey = "fullstack";
    }

    $milestoneKey = qoyneP3_luma_str($t["milestone_key"] ?? "", 20);
    if ($milestoneKey === "" || !isset($milestoneKeys[$milestoneKey])) {
      if (!$hasUnplanned) {
        $milestones[] = ["key" => "M0", "title" => "Unplanned", "sequence" => 0, "estimate_label" => "",
          "objective" => "Tasks the AI planner did not assign to a real milestone.", "dependencies" => [], "deliverables" => [], "exit_criteria" => []];
        $milestoneKeys["M0"] = true;
        $hasUnplanned = true;
      }
      if ($milestoneKey !== "") {
        $addIssue("Dangling milestone reference on task", "medium", "Task {$code}",
          "milestone_key \"{$milestoneKey}\" does not match any real milestone.", "auto-resolved: moved to Unplanned (M0)");
      }
      $milestoneKey = "M0";
    }

    $priority = strtolower((string)($t["priority"] ?? "medium"));
    if (!in_array($priority, ["high", "medium", "low"], true)) $priority = "medium";
    $effort = strtolower((string)($t["estimated_effort"] ?? "medium"));
    if (!in_array($effort, ["small", "medium", "large"], true)) $effort = "medium";
    $difficulty = strtolower((string)($t["difficulty"] ?? "intermediate"));
    if (!in_array($difficulty, ["beginner", "intermediate", "advanced"], true)) $difficulty = "intermediate";

    $skills = [];
    foreach ((is_array($t["required_skills"] ?? null) ? $t["required_skills"] : []) as $s) {
      if (!is_array($s)) continue;
      $name = qoyneP3_luma_str($s["name"] ?? "", 100);
      if ($name === "") continue;
      $level = strtolower((string)($s["level"] ?? "intermediate"));
      if (!in_array($level, ["beginner", "intermediate", "advanced"], true)) $level = "intermediate";
      $weight = (int)($s["weight"] ?? 1);
      $weight = max(1, min(5, $weight));
      $skills[] = ["name" => $name, "level" => $level, "weight" => $weight];
    }

    $reqIds = [];
    foreach (qoyneP3_luma_list($t["requirement_ids"] ?? [], 10) as $rid) {
      $final = $reqMap[mb_strtolower($rid)] ?? null;
      if ($final !== null && !in_array($final, $reqIds, true)) $reqIds[] = $final;
    }

    $prelim[$code] = [
      "task_code" => $code,
      "title" => $title !== "" ? $title : mb_substr($desc, 0, 150),
      "description" => $desc,
      "role_key" => $roleKey,
      "role_name" => qoyneP3_normalize_role_name($roleKey),
      "milestone_key" => $milestoneKey,
      "priority" => $priority,
      "estimated_effort" => $effort,
      "difficulty" => $difficulty,
      "prerequisites" => qoyneP3_luma_list($t["prerequisites"] ?? []),
      "dependencies" => array_values(array_unique(array_map(fn($d) => qoyneP3_luma_str($d, 60), is_array($t["dependencies"] ?? null) ? $t["dependencies"] : []))),
      "required_skills" => $skills,
      "deliverables" => qoyneP3_luma_list($t["deliverables"] ?? []),
      "affected_artifacts" => qoyneP3_luma_list($t["affected_artifacts"] ?? []),
      "acceptance_criteria" => qoyneP3_luma_list($t["acceptance_criteria"] ?? []),
      "requirement_ids" => $reqIds,
    ];

    // CRITICAL rule: tasks must map to requirements and skills (spec's own
    // explicit rule #10) -- flagged, never silently accepted as complete.
    if (!$skills) {
      $addIssue("Task has no required skills", "medium", "Task {$code}",
        "A task with zero required_skills cannot be matched to a student by skill.", "open: review recommended -- add at least one required skill");
    }
    if (!$reqIds) {
      $addIssue("Task not linked to any requirement", "low", "Task {$code}",
        "A task with zero requirement_ids has no traceability back to why it exists.", "open: review recommended -- link to the requirement(s) it implements");
    }
  }

  $taskCodes = array_keys($prelim);
  $taskCodeSet = array_flip($taskCodes);
  $depsByCode = [];
  foreach ($prelim as $code => $t) {
    $filtered = array_values(array_filter($t["dependencies"], function ($d) use ($taskCodeSet, $code, $addIssue) {
      if ($d === $code) {
        $addIssue("Self-dependency on task", "medium", "Task {$code}", "A task listed itself as its own dependency.", "auto-resolved: self-dependency removed");
        return false;
      }
      if (!isset($taskCodeSet[$d])) {
        $addIssue("Dangling task dependency", "medium", "Task {$code}", "Dependency references unknown task \"{$d}\".", "auto-resolved: dangling dependency removed");
        return false;
      }
      return true;
    }));
    $depsByCode[$code] = $filtered;
    $prelim[$code]["dependencies"] = $filtered;
  }

  [$orderedCodes, $droppedEdges] = qoyneP3_luma_topo_sort($taskCodes, $depsByCode);
  foreach ($droppedEdges as $edge) {
    $addIssue("Circular task dependency", "high", "Tasks", "Dependency cycle detected: {$edge}.", "auto-resolved: cycle-causing edge dropped so the dependency graph stays acyclic");
    [$fromCode, $toCode] = array_map("trim", explode("->", $edge));
    if (isset($prelim[$fromCode])) {
      $prelim[$fromCode]["dependencies"] = array_values(array_diff($prelim[$fromCode]["dependencies"], [$toCode]));
    }
  }

  $tasks = [];
  foreach ($orderedCodes as $code) {
    if (isset($prelim[$code])) $tasks[] = $prelim[$code];
  }

  // Milestones actually used, re-sequenced by their first task's topo position.
  $usedMilestoneKeys = array_values(array_unique(array_column($tasks, "milestone_key")));
  $milestones = array_values(array_filter($milestones, fn($m) => in_array($m["key"], $usedMilestoneKeys, true)));
  usort($milestones, fn($a, $b) => $a["sequence"] <=> $b["sequence"]);

  // Milestone dependencies -- same dangling-reference and cycle discipline
  // already applied to task dependencies above (CRITICAL rule: validate
  // dependencies, duplicates, dangling references and circular
  // dependencies -- not just for tasks).
  $milestoneKeySet = array_flip(array_column($milestones, "key"));
  $milestoneDepsByKey = [];
  foreach ($milestones as &$m) {
    $mKey = $m["key"];
    $filtered = [];
    foreach ($m["dependencies"] as $dep) {
      if ($dep === $mKey) {
        $addIssue("Self-dependency on milestone", "medium", "Milestone {$mKey}", "A milestone listed itself as its own dependency.", "auto-resolved: self-dependency removed");
        continue;
      }
      if (!isset($milestoneKeySet[$dep])) {
        $addIssue("Dangling milestone dependency", "medium", "Milestone {$mKey}", "Dependency references unknown/unused milestone \"{$dep}\".", "auto-resolved: dangling dependency removed");
        continue;
      }
      $filtered[] = $dep;
    }
    $m["dependencies"] = $filtered;
    $milestoneDepsByKey[$mKey] = $filtered;
  }
  unset($m);
  [, $milestoneDroppedEdges] = qoyneP3_luma_topo_sort(array_keys($milestoneDepsByKey), $milestoneDepsByKey);
  foreach ($milestoneDroppedEdges as $edge) {
    $addIssue("Circular milestone dependency", "high", "Milestones", "Dependency cycle detected: {$edge}.", "auto-resolved: cycle-causing edge dropped");
    [$fromKey, $toKey] = array_map("trim", explode("->", $edge));
    foreach ($milestones as &$m) {
      if ($m["key"] === $fromKey) $m["dependencies"] = array_values(array_diff($m["dependencies"], [$toKey]));
    }
    unset($m);
  }

  // ---- Team roles -- keep only roles with >= 1 real task (spec section 24) ----
  $rolesWithTasks = array_flip(array_unique(array_column($tasks, "role_key")));
  $teamRoles = [];
  $seenRoleKeys = [];
  foreach (($p11["team_roles"] ?? []) as $r) {
    if (!is_array($r)) continue;
    $roleKey = qoyneP3_normalize_role_key((string)($r["role_key"] ?? ""));
    if (!isset($validRoles[$roleKey]) || !isset($rolesWithTasks[$roleKey]) || isset($seenRoleKeys[$roleKey])) continue;
    $seenRoleKeys[$roleKey] = true;
    $teamRoles[] = [
      "role_key" => $roleKey,
      "role_name" => qoyneP3_normalize_role_name($roleKey, (string)($r["role_name"] ?? "")),
      "why" => qoyneP3_luma_str($r["why"] ?? "", 500),
      "collaboration_notes" => qoyneP3_luma_str($r["collaboration_notes"] ?? ""),
      "dependencies" => array_values(array_unique(array_intersect(
        array_map("qoyneP3_normalize_role_key", qoyneP3_luma_list($r["dependencies"] ?? [], 5)),
        qoyneP3_valid_role_keys()
      ))),
    ];
  }
  foreach ($rolesWithTasks as $roleKey => $_) {
    if (isset($seenRoleKeys[$roleKey])) continue;
    $teamRoles[] = ["role_key" => $roleKey, "role_name" => qoyneP3_normalize_role_name($roleKey), "why" => "", "collaboration_notes" => "", "dependencies" => []];
  }
  // Which tasks each role actually owns -- deterministic, used by Team Roles (S) and Skill Matrix (T).
  $taskCodesByRole = [];
  foreach ($tasks as $t) { $taskCodesByRole[$t["role_key"]][] = $t["task_code"]; }
  foreach ($teamRoles as &$tr) { $tr["task_codes"] = $taskCodesByRole[$tr["role_key"]] ?? []; }
  unset($tr);

  // ---- Project-level skills -- dedupe by canonical name, sum weight ----
  $skillAgg = []; // canonical name -> ["name"=>display,"weight"=>int,"source"=>str]
  $projStmt = $conn->prepare("SELECT luma_brief_json FROM partner_phase3_projects WHERE id = ? LIMIT 1");
  $projStmt->bind_param("i", $projectId);
  $projStmt->execute();
  $briefRow = $projStmt->get_result()->fetch_assoc();
  $briefArr = is_array($briefRow) ? (json_decode((string)($briefRow["luma_brief_json"] ?? ""), true) ?: []) : [];
  $preferredTechText = mb_strtolower((string)($briefArr["preferred_technologies"] ?? ""));

  $sourceFiles = [];
  $srcStmt = $conn->prepare("SELECT original_name FROM phase3_luma_sources WHERE project_id = ? AND extraction_status = 'DONE' ORDER BY id ASC");
  $srcStmt->bind_param("i", $projectId);
  $srcStmt->execute();
  foreach ($srcStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $sf) { $sourceFiles[] = (string)$sf["original_name"]; }

  // Aggregated, per-agent-attributed source_facts / derived_recommendations
  // (spec section 9: keep these visibly distinct from each other and from
  // unknowns/conflicts at the Blueprint level, not just inside each raw
  // agent envelope).
  $allSourceFacts = [];
  $allRecommendations = [];
  foreach ($priorOutputsMap as $agentId => $env) {
    foreach (($env["source_facts"] ?? []) as $f) { $allSourceFacts[] = "[{$agentId}] " . qoyneP3_luma_str($f, 300); }
    foreach (($env["derived_recommendations"] ?? []) as $rec) { $allRecommendations[] = "[{$agentId}] " . qoyneP3_luma_str($rec, 300); }
  }

  foreach ($tasks as $t) {
    foreach ($t["required_skills"] as $s) {
      $canon = qoyne_canonical_skill_name($s["name"]);
      if ($canon === "") continue;
      if (!isset($skillAgg[$canon])) {
        $isCompanyConfirmed = $preferredTechText !== "" && mb_strpos($preferredTechText, mb_strtolower($s["name"])) !== false;
        $skillAgg[$canon] = ["name" => $s["name"], "weight" => 0, "source" => $isCompanyConfirmed ? "COMPANY_CONFIRMED" : "AI_DERIVED"];
      }
      $skillAgg[$canon]["weight"] += $s["weight"];
    }
  }
  $projectSkills = [];
  foreach ($skillAgg as $s) {
    $projectSkills[] = ["name" => $s["name"], "category" => "technical", "weight" => min(10, $s["weight"]), "source" => $s["source"]];
  }
  usort($projectSkills, fn($a, $b) => $b["weight"] <=> $a["weight"]);

  // ---- Risks ----
  $risks = [];
  foreach (($p11["risks"] ?? []) as $r) {
    if (!is_array($r)) continue;
    $name = qoyneP3_luma_str($r["name"] ?? "", 150);
    if ($name === "") continue;
    $probability = strtolower((string)($r["probability"] ?? "medium"));
    if (!in_array($probability, ["low", "medium", "high"], true)) $probability = "medium";
    $impact = strtolower((string)($r["impact"] ?? "medium"));
    if (!in_array($impact, ["low", "medium", "high"], true)) $impact = "medium";
    $severity = strtolower((string)($r["severity"] ?? ""));
    if (!in_array($severity, ["low", "medium", "high", "critical"], true)) {
      // Deterministic fallback so every risk always has a real severity,
      // never an empty field: probability x impact, the standard risk-matrix
      // combination, only used when the AI didn't provide one directly.
      $rank = ["low" => 1, "medium" => 2, "high" => 3];
      $score = $rank[$probability] * $rank[$impact];
      $severity = $score >= 9 ? "critical" : ($score >= 6 ? "high" : ($score >= 3 ? "medium" : "low"));
    }
    $risks[] = [
      "name" => $name,
      "probability" => $probability,
      "impact" => $impact,
      "severity" => $severity,
      "mitigation" => qoyneP3_luma_str($r["mitigation"] ?? "", 400),
      "contingency" => qoyneP3_luma_str($r["contingency"] ?? ""),
      "owner" => qoyneP3_luma_str($r["owner"] ?? "", 100),
    ];
  }

  // ---- Deterministic consistency validation (spec section 24) ----
  // Three rules that are enforced here as REAL code, not prompt-only:
  //  1. Every API endpoint maps to a requirement/use case.
  //  2. Every database entity referenced by an API endpoint exists in the
  //     proposed schema (agent_05's entity list).
  //  3. Every security-critical requirement is represented in both the
  //     Security section and the Testing section.
  // Each check prefers the AI's own explicit link (agent_06's
  // requirement_ids/related_entities) and only falls back to a
  // deterministic word-overlap match (same >=2-shared-significant-word bar
  // api/phase3/architect.php already proved out for exactly this kind of
  // link) when the AI provided nothing usable. A link that resolves to
  // nothing real, either way, is recorded as a concrete validation issue --
  // never silently treated as satisfied.
  $entityNames = [];
  $entities = [];
  foreach (($p5["entities"] ?? []) as $e) {
    if (!is_array($e)) continue;
    $name = qoyneP3_luma_str($e["name"] ?? "", 80);
    if ($name === "") continue;
    if (in_array($name, $entityNames, true)) {
      $addIssue("Duplicate database entity", "medium", "Entity \"{$name}\"", "More than one entity was proposed with the same name.", "auto-resolved: later duplicate discarded, first definition kept");
      continue;
    }
    $entityNames[] = $name;

    $attributes = [];
    foreach ((is_array($e["attributes"] ?? null) ? $e["attributes"] : []) as $a) {
      if (!is_array($a)) continue;
      $an = qoyneP3_luma_str($a["name"] ?? "", 80);
      if ($an === "") continue;
      $attributes[] = ["name" => $an, "type" => qoyneP3_luma_str($a["type"] ?? "string", 60),
        "required" => (bool)($a["required"] ?? false), "default_value" => qoyneP3_luma_str($a["default_value"] ?? "", 100)];
    }
    $foreignKeys = [];
    foreach ((is_array($e["foreign_keys"] ?? null) ? $e["foreign_keys"] : []) as $fk) {
      if (!is_array($fk)) continue;
      $field = qoyneP3_luma_str($fk["field"] ?? "", 80);
      $refEntity = qoyneP3_luma_str($fk["references_entity"] ?? "", 80);
      if ($field === "" || $refEntity === "") continue;
      $foreignKeys[] = ["field" => $field, "references_entity" => $refEntity];
    }

    $entities[] = [
      "name" => $name,
      "purpose" => qoyneP3_luma_str($e["purpose"] ?? ""),
      "attributes" => $attributes,
      "primary_key" => qoyneP3_luma_str($e["primary_key"] ?? "id", 60),
      "foreign_keys" => $foreignKeys,
      "relationships" => qoyneP3_luma_list($e["relationships"] ?? []),
      "constraints" => qoyneP3_luma_list($e["constraints"] ?? []),
      "indexes" => qoyneP3_luma_list($e["indexes"] ?? []),
      "validation_rules" => qoyneP3_luma_list($e["validation_rules"] ?? []),
      "lifecycle" => qoyneP3_luma_str($e["lifecycle"] ?? ""),
      "delete_behavior" => qoyneP3_luma_str($e["delete_behavior"] ?? ""),
    ];
  }
  // Foreign keys may only reference another REAL entity in this same list
  // -- never a dangling/invented reference (same discipline the task
  // dependency graph already uses below).
  foreach ($entities as &$ent) {
    $ent["foreign_keys"] = array_values(array_filter($ent["foreign_keys"], function ($fk) use ($entityNames, $ent, $addIssue) {
      if (in_array($fk["references_entity"], $entityNames, true)) return true;
      $addIssue("Dangling foreign key", "high", "Entity \"{$ent['name']}\".{$fk['field']}",
        "Foreign key references unknown entity \"{$fk['references_entity']}\".", "auto-resolved: dangling foreign key removed");
      return false;
    }));
  }
  unset($ent);

  $endpoints = [];
  $seenEndpointKeys = [];
  foreach (($p6["endpoints"] ?? []) as $ep) {
    if (!is_array($ep)) continue;
    $path = qoyneP3_luma_str($ep["path"] ?? "", 150);
    if ($path === "") continue;
    $method = strtoupper(qoyneP3_luma_str($ep["method"] ?? "GET", 10));
    if (!in_array($method, ["GET", "POST", "PUT", "PATCH", "DELETE"], true)) $method = "GET";
    $purpose = qoyneP3_luma_str($ep["purpose"] ?? "");

    $endpointKey = "{$method} {$path}";
    if (isset($seenEndpointKeys[$endpointKey])) {
      $addIssue("Duplicate API endpoint", "medium", "API {$endpointKey}", "The same method+path was proposed more than once.", "auto-resolved: later duplicate discarded, first definition kept");
      continue;
    }
    $seenEndpointKeys[$endpointKey] = true;

    // Rule 1 -- requirement/use-case link.
    $reqLinks = [];
    foreach (qoyneP3_luma_list($ep["requirement_ids"] ?? [], 10) as $rid) {
      $final = $reqMap[mb_strtolower($rid)] ?? null;
      if ($final !== null && !in_array($final, $reqLinks, true)) $reqLinks[] = $final;
    }
    if (!$reqLinks) {
      $inferred = qoyneP3_luma_infer_link(
        $purpose . " " . $path,
        array_map(fn($r) => ["key" => $r["key"], "text" => $r["title"] . " " . $r["description"]], $requirements)
      );
      if ($inferred !== null) $reqLinks[] = $inferred;
    }
    if (!$reqLinks) {
      $addIssue("API endpoint not linked to any requirement", "medium", "API {$method} {$path}",
        "No explicit or inferable link to a requirement or use case.", "open: review recommended -- link this endpoint to the requirement(s) it implements");
    }

    // Rule 2 -- database entity link (only meaningful when a schema exists at all).
    $entityLinks = [];
    foreach (qoyneP3_luma_list($ep["related_entities"] ?? [], 8) as $en) {
      foreach ($entityNames as $realName) {
        if (mb_strtolower($en) === mb_strtolower($realName) && !in_array($realName, $entityLinks, true)) {
          $entityLinks[] = $realName;
        }
      }
    }
    if (!$entityLinks && $entityNames) {
      $inferred = qoyneP3_luma_infer_link(
        $purpose . " " . $path,
        array_map(fn($n) => ["key" => $n, "text" => $n], $entityNames)
      );
      if ($inferred !== null) $entityLinks[] = $inferred;
    }
    if (!$entityLinks && $entityNames) {
      $addIssue("API endpoint not linked to any database entity", "low", "API {$method} {$path}",
        "No explicit or inferable link to a proposed database entity.", "open: review recommended -- link this endpoint to the entity/entities it operates on");
    }

    $successResponses = [];
    foreach ((is_array($ep["success_responses"] ?? null) ? $ep["success_responses"] : []) as $sr) {
      if (!is_array($sr)) continue;
      $code = qoyneP3_luma_str($sr["code"] ?? "", 10);
      if ($code === "") continue;
      $successResponses[] = ["code" => $code, "description" => qoyneP3_luma_str($sr["description"] ?? "", 300)];
    }
    $errorResponses = [];
    foreach ((is_array($ep["error_responses"] ?? null) ? $ep["error_responses"] : []) as $er) {
      if (!is_array($er)) continue;
      $code = qoyneP3_luma_str($er["code"] ?? "", 10);
      if ($code === "") continue;
      $errorResponses[] = ["code" => $code, "description" => qoyneP3_luma_str($er["description"] ?? "", 300)];
    }
    // Legacy flat "errors" strings (older stored blueprints / a terse AI
    // response) are folded in as error rows with no code, so nothing that
    // was already captured is ever lost by this richer shape.
    foreach (qoyneP3_luma_list($ep["errors"] ?? [], 10) as $legacyErr) {
      $errorResponses[] = ["code" => "", "description" => $legacyErr];
    }

    $endpoints[] = [
      "method" => $method, "path" => $path, "purpose" => $purpose,
      "auth" => qoyneP3_luma_str($ep["auth"] ?? "", 100),
      "authorization" => qoyneP3_luma_str($ep["authorization"] ?? ""),
      "request_params" => qoyneP3_luma_list($ep["request_params"] ?? [], 15),
      "request_shape" => qoyneP3_luma_str($ep["request_shape"] ?? ""),
      "request_example" => qoyneP3_luma_str($ep["request_example"] ?? "", 800),
      "response_shape" => qoyneP3_luma_str($ep["response_shape"] ?? ""),
      "response_example" => qoyneP3_luma_str($ep["response_example"] ?? "", 800),
      "success_responses" => $successResponses,
      "error_responses" => $errorResponses,
      "validation_rules" => qoyneP3_luma_list($ep["validation_rules"] ?? []),
      "business_rules" => qoyneP3_luma_list($ep["business_rules"] ?? []),
      "side_effects" => qoyneP3_luma_list($ep["side_effects"] ?? []),
      "requirement_ids" => $reqLinks,
      "related_entities" => $entityLinks,
    ];
  }

  // Rule 3 -- every security-critical requirement is represented in both
  // the Security section (agent_08) and the Testing section (agent_10).
  $securityKeywords = ["security", "secure", "encrypt", "password", "authenticat", "authoriz",
    "privacy", "compliance", "regulat", "gdpr", "vulnerab", "injection", "access control", "permission", "token", "session"];
  $securityBlobText = mb_strtolower(implode(" ", [
    (string)($p8["authentication"] ?? ""), (string)($p8["authorization"] ?? ""),
    (string)($p8["input_validation"] ?? ""), (string)($p8["file_security"] ?? ""),
    (string)($p8["secrets_handling"] ?? ""), (string)($p8["privacy_notes"] ?? ""),
    implode(" ", array_map(fn($t) => is_array($t) ? (($t["name"] ?? "") . " " . ($t["description"] ?? "") . " " . ($t["mitigation"] ?? "")) : "", $p8["threats"] ?? [])),
  ]));
  $testingBlobText = mb_strtolower(implode(" ", array_merge(
    (array)($p10["security_tests"] ?? []),
    array_map(fn($a) => is_array($a) ? (($a["requirement_ref"] ?? "") . " " . ($a["method"] ?? "")) : "", $p10["acceptance_tests"] ?? [])
  )));

  foreach ($requirements as $r) {
    $haystack = mb_strtolower($r["title"] . " " . $r["description"]);
    $isSecurityCritical = false;
    foreach ($securityKeywords as $kw) {
      if (mb_strpos($haystack, $kw) !== false) { $isSecurityCritical = true; break; }
    }
    if (!$isSecurityCritical) continue;

    // Not just "does the security section mention some generic security
    // keyword" (that's almost always true and would make this check a
    // tautology) -- require a real, requirement-specific significant word
    // (e.g. "authenticat", "password", the actual subject of this
    // requirement) to also appear, same discipline as the testing check
    // right below.
    $reqWords = qoyneP3_luma_significant_words($r["title"] . " " . $r["description"]);
    $inSecuritySection = false;
    foreach ($reqWords as $w) {
      if (mb_strpos($securityBlobText, $w) !== false) { $inSecuritySection = true; break; }
    }
    $inTestingSection = mb_strpos($testingBlobText, mb_strtolower($r["key"])) !== false;
    if (!$inTestingSection) {
      foreach ($reqWords as $w) {
        if (mb_strpos($testingBlobText, $w) !== false) { $inTestingSection = true; break; }
      }
    }

    if (!$inSecuritySection) {
      $addIssue("Security-critical requirement not covered by Security section", "high", "Requirement {$r['key']} ({$r['title']})",
        "This requirement matches security-sensitive vocabulary but the Security & Privacy section does not address it.", "open: review recommended -- add a corresponding control to the Security & Privacy section");
    }
    if (!$inTestingSection) {
      $addIssue("Security-critical requirement not covered by a test", "high", "Requirement {$r['key']} ({$r['title']})",
        "This requirement matches security-sensitive vocabulary but no test in the Testing & QA section covers it.", "open: review recommended -- add a security or acceptance test for this requirement");
    }
  }

  // ---- Diagrams ----
  $diagrams = [];
  $erd = qoyneP3_luma_str($p5["erd_mermaid"] ?? "", 6000);
  if ($erd !== "") $diagrams[] = ["key" => "erd", "title" => "Entity-Relationship Diagram", "mermaid" => $erd];

  $archLines = ["graph TD"];
  $compNames = [];
  foreach (($p4["components"] ?? []) as $c) {
    if (!is_array($c)) continue;
    $name = qoyneP3_luma_str($c["name"] ?? "", 60);
    if ($name === "") continue;
    $id = preg_replace('/[^A-Za-z0-9]/', '_', $name) ?: ("C" . count($compNames));
    $compNames[$name] = $id;
    $archLines[] = "  {$id}[\"" . str_replace('"', "'", $name) . "\"]";
  }
  foreach (($p4["components"] ?? []) as $c) {
    if (!is_array($c)) continue;
    $name = qoyneP3_luma_str($c["name"] ?? "", 60);
    $fromId = $compNames[$name] ?? null;
    if ($fromId === null) continue;
    foreach ((array)($c["connects_to"] ?? []) as $target) {
      $toId = $compNames[qoyneP3_luma_str($target, 60)] ?? null;
      if ($toId !== null) $archLines[] = "  {$fromId} --> {$toId}";
    }
  }
  if (count($compNames) > 0) $diagrams[] = ["key" => "architecture", "title" => "System Architecture", "mermaid" => implode("\n", $archLines)];

  $sitemapLines = ["graph TD"];
  $screenIds = [];
  foreach (($p7["screens"] ?? []) as $i => $s) {
    if (!is_array($s)) continue;
    $name = qoyneP3_luma_str($s["name"] ?? "", 60);
    if ($name === "") continue;
    $id = "S" . $i;
    $screenIds[$name] = $id;
    $sitemapLines[] = "  {$id}[\"" . str_replace('"', "'", $name) . "\"]";
  }
  if (count($screenIds) > 0) $diagrams[] = ["key" => "sitemap", "title" => "Sitemap / Screen Flow", "mermaid" => implode("\n", $sitemapLines)];

  // ---- Sections (A-Y) for display / PDF / copy -- SRS/SDD-grade depth,
  // built entirely from real agent output fields (never filler text; a
  // field left blank by the agent renders as an honest "Not specified"). ----
  $sections = [];

  // A. Executive Summary
  $scopeSummary = qoyneP3_luma_list($p1["in_scope"] ?? []);
  $sections[] = ["key" => "A", "title" => "Executive Summary", "kind" => "text", "content" => trim(implode("\n\n", array_filter([
    $p1["target_outcome"] ? "Purpose: " . qoyneP3_luma_str($p1["target_outcome"]) : "",
    $p1["problem_statement"] ? "Problem: " . qoyneP3_luma_str($p1["problem_statement"]) : "",
    $p1["target_users"] ? "Target Users: " . qoyneP3_luma_str($p1["target_users"]) : "",
    $p1["business_value"] ? "Business Value: " . qoyneP3_luma_str($p1["business_value"]) : "",
    $scopeSummary ? "Scope: " . implode("; ", $scopeSummary) : "",
    $p1["desired_future_state"] ? "Expected Outcome: " . qoyneP3_luma_str($p1["desired_future_state"]) : "",
  ])))];

  // B. Project Context
  $sections[] = ["key" => "B", "title" => "Project Context", "kind" => "context", "context" => [
    "company_context" => (string)($briefArr["business_objective"] ?? ""),
    "constraints" => qoyneP3_luma_list([$briefArr["constraints"] ?? "", $briefArr["existing_systems"] ?? "", $briefArr["preferred_technologies"] ?? ""]),
    "source_files" => $sourceFiles,
    "source_facts" => $allSourceFacts,
    "recommendations" => $allRecommendations,
    "assumptions" => qoyneP3_luma_list($p1["assumptions"] ?? []),
    "unknowns" => $openDecisions,
  ]];

  // C. Problem Definition
  $sections[] = ["key" => "C", "title" => "Problem Definition", "kind" => "text", "content" => trim(implode("\n\n", array_filter([
    $p1["root_problem"] ? "Root Problem: " . qoyneP3_luma_str($p1["root_problem"]) : "",
    $p1["current_state_pain_points"] ? "Current-State Pain Points:\n" . implode("\n", array_map(fn($x) => "- {$x}", qoyneP3_luma_list($p1["current_state_pain_points"] ?? []))) : "",
    $p1["affected_users"] ? "Affected Users: " . implode(", ", qoyneP3_luma_list($p1["affected_users"] ?? [])) : "",
    $p1["desired_future_state"] ? "Desired Future State: " . qoyneP3_luma_str($p1["desired_future_state"]) : "",
    $p1["business_impact"] ? "Business Impact: " . qoyneP3_luma_str($p1["business_impact"]) : "",
  ])))];

  // D. Objectives & Success Metrics
  $kpiLines = [];
  foreach ((is_array($p1["kpis"] ?? null) ? $p1["kpis"] : []) as $k) {
    if (!is_array($k)) continue;
    $kn = qoyneP3_luma_str($k["name"] ?? "", 150);
    if ($kn === "") continue;
    $kt = qoyneP3_luma_str($k["target"] ?? "");
    $kpiLines[] = "KPI: {$kn}" . ($kt !== "" ? " (target: {$kt})" : "");
  }
  $sections[] = ["key" => "D", "title" => "Objectives & Success Metrics", "kind" => "list", "items" => array_merge(
    array_map(fn($x) => "Objective: {$x}", qoyneP3_luma_list($p1["objectives"] ?? [])),
    $kpiLines,
    array_map(fn($x) => "Success indicator: {$x}", qoyneP3_luma_list($p1["success_criteria"] ?? [])))];

  // E. Scope
  $sections[] = ["key" => "E", "title" => "Scope", "kind" => "list", "items" => array_merge(
    array_map(fn($x) => "In scope: {$x}", qoyneP3_luma_list($p1["in_scope"] ?? [])),
    array_map(fn($x) => "Out of scope: {$x}", qoyneP3_luma_list($p1["out_of_scope"] ?? [])),
    array_map(fn($x) => "Excluded: {$x}", qoyneP3_luma_list($p1["exclusions"] ?? [])),
    array_map(fn($x) => "Assumption: {$x}", qoyneP3_luma_list($p1["assumptions"] ?? [])))];

  // F. Actors & Personas
  $actors = [];
  foreach ((is_array($p3["actors"] ?? null) ? $p3["actors"] : []) as $a) {
    if (!is_array($a)) continue;
    $an = qoyneP3_luma_str($a["name"] ?? "", 100);
    if ($an === "") continue;
    $actors[] = [
      "name" => $an, "description" => qoyneP3_luma_str($a["description"] ?? ""),
      "responsibilities" => qoyneP3_luma_list($a["responsibilities"] ?? []),
      "goals" => qoyneP3_luma_list($a["goals"] ?? []),
      "permissions" => qoyneP3_luma_list($a["permissions"] ?? []),
      "interacts_with" => qoyneP3_luma_str($a["interacts_with"] ?? "", 300),
      "needs_constraints" => qoyneP3_luma_list($a["needs_constraints"] ?? []),
    ];
  }
  $personas = [];
  foreach ((is_array($p3["personas"] ?? null) ? $p3["personas"] : []) as $p) {
    if (!is_array($p)) continue;
    $pn = qoyneP3_luma_str($p["name"] ?? "", 100);
    if ($pn === "") continue;
    $personas[] = ["name" => $pn, "goals" => qoyneP3_luma_list($p["goals"] ?? []), "pain_points" => qoyneP3_luma_list($p["pain_points"] ?? [])];
  }
  $sections[] = ["key" => "F", "title" => "Actors & Personas", "kind" => "actors", "actors" => $actors, "personas" => $personas];

  // G/H. Requirements
  $sections[] = ["key" => "G", "title" => "Functional Requirements", "kind" => "requirements", "requirements" => array_values(array_filter($requirements, fn($r) => $r["type"] === "FR"))];
  $sections[] = ["key" => "H", "title" => "Non-Functional Requirements", "kind" => "requirements", "requirements" => array_values(array_filter($requirements, fn($r) => $r["type"] === "NFR"))];

  // I. User Journeys & Use Cases
  $useCases = [];
  foreach ((is_array($p3["use_cases"] ?? null) ? $p3["use_cases"] : []) as $uc) {
    if (!is_array($uc)) continue;
    $ucn = qoyneP3_luma_str($uc["name"] ?? "", 150);
    if ($ucn === "") continue;
    $relReqs = [];
    foreach (qoyneP3_luma_list($uc["related_requirements"] ?? [], 10) as $rid) {
      $final = $reqMap[mb_strtolower($rid)] ?? null;
      if ($final !== null && !in_array($final, $relReqs, true)) $relReqs[] = $final;
    }
    $useCases[] = [
      "name" => $ucn, "actor" => qoyneP3_luma_str($uc["actor"] ?? "", 100),
      "preconditions" => qoyneP3_luma_list($uc["preconditions"] ?? []),
      "trigger" => qoyneP3_luma_str($uc["trigger"] ?? "", 300),
      "happy_path" => qoyneP3_luma_list($uc["happy_path"] ?? []),
      "alternative_flows" => qoyneP3_luma_list($uc["alternative_flows"] ?? []),
      "exceptions" => qoyneP3_luma_list($uc["exceptions"] ?? []),
      "postconditions" => qoyneP3_luma_list($uc["postconditions"] ?? []),
      "related_requirements" => $relReqs,
    ];
  }
  $journeys = [];
  foreach ((is_array($p3["user_journeys"] ?? null) ? $p3["user_journeys"] : []) as $j) {
    if (!is_array($j)) continue;
    $jn = qoyneP3_luma_str($j["name"] ?? "", 150);
    if ($jn === "") continue;
    $journeys[] = ["name" => $jn, "actor" => qoyneP3_luma_str($j["actor"] ?? "", 100), "steps" => qoyneP3_luma_list($j["steps"] ?? [])];
  }
  $sections[] = ["key" => "I", "title" => "User Journeys & Use Cases", "kind" => "usecases", "use_cases" => $useCases, "journeys" => $journeys];

  // J. System Architecture
  $sections[] = ["key" => "J", "title" => "System Architecture", "kind" => "text", "content" => trim(implode("\n\n", array_filter([
    $p4["overview"] ? qoyneP3_luma_str($p4["overview"]) : "",
    "Architecture style: " . qoyneP3_luma_str($p4["architecture_style"] ?? "Not specified"),
    $p4["layers"] ? "Layers:\n" . implode("\n", array_map(fn($l) => is_array($l) ? "- " . ($l["name"] ?? "") . ": " . ($l["description"] ?? "") : "", $p4["layers"])) : "",
    $p4["external_integrations"] ? "External integrations: " . implode(", ", qoyneP3_luma_list($p4["external_integrations"] ?? [])) : "",
    "Deployment topology: " . qoyneP3_luma_str($p4["deployment_topology"] ?? "Not specified"),
    $p4["required_technologies"] ? "Required technologies: " . implode(", ", qoyneP3_luma_list($p4["required_technologies"] ?? [])) : "",
    $p4["recommended_technologies"] ? "Recommended technologies: " . implode(", ", qoyneP3_luma_list($p4["recommended_technologies"] ?? [])) : "",
    $p4["technology_rationale"] ? "Rationale: " . qoyneP3_luma_str($p4["technology_rationale"]) : "",
  ])))];

  // K. Database Design
  $sections[] = ["key" => "K", "title" => "Database Design", "kind" => "entities", "entities" => $entities];

  // L. API Specification
  $sections[] = ["key" => "L", "title" => "API Specification", "kind" => "endpoints", "endpoints" => $endpoints];

  // M. UI/UX Specification
  $screens = [];
  foreach ((is_array($p7["screens"] ?? null) ? $p7["screens"] : []) as $s) {
    if (!is_array($s)) continue;
    $sn = qoyneP3_luma_str($s["name"] ?? "", 100);
    if ($sn === "") continue;
    $screens[] = [
      "name" => $sn, "purpose" => qoyneP3_luma_str($s["purpose"] ?? ""),
      "user" => qoyneP3_luma_str($s["user"] ?? "", 100),
      "entry_point" => qoyneP3_luma_str($s["entry_point"] ?? "", 200),
      "layout" => qoyneP3_luma_str($s["layout"] ?? ""),
      "components" => qoyneP3_luma_list($s["components"] ?? []),
      "fields" => qoyneP3_luma_list($s["fields"] ?? []),
      "loading_state" => qoyneP3_luma_str($s["loading_state"] ?? "", 300),
      "empty_state" => qoyneP3_luma_str($s["empty_state"] ?? "", 300),
      "error_state" => qoyneP3_luma_str($s["error_state"] ?? "", 300),
      "success_state" => qoyneP3_luma_str($s["success_state"] ?? "", 300),
      "states" => qoyneP3_luma_list($s["states"] ?? []),
    ];
  }
  $forms = [];
  foreach ((is_array($p7["forms"] ?? null) ? $p7["forms"] : []) as $f) {
    if (!is_array($f)) continue;
    $fn = qoyneP3_luma_str($f["name"] ?? "", 100);
    if ($fn === "") continue;
    $forms[] = ["name" => $fn, "fields" => qoyneP3_luma_list($f["fields"] ?? []), "validation" => qoyneP3_luma_list($f["validation"] ?? [])];
  }
  $sections[] = ["key" => "M", "title" => "UI/UX Specification", "kind" => "screens", "screens" => $screens, "forms" => $forms,
    "navigation" => qoyneP3_luma_list($p7["navigation"] ?? []),
    "responsive_notes" => qoyneP3_luma_str($p7["responsive_notes"] ?? ""),
    "accessibility_notes" => qoyneP3_luma_str($p7["accessibility_notes"] ?? "")];

  // N. Security & Privacy
  $sections[] = ["key" => "N", "title" => "Security & Privacy", "kind" => "text", "content" => trim(implode("\n\n", array_filter([
    "Authentication: " . qoyneP3_luma_str($p8["authentication"] ?? "Not specified"),
    "Authorization: " . qoyneP3_luma_str($p8["authorization"] ?? "Not specified"),
    $p8["session_security"] ? "Session Security: " . qoyneP3_luma_str($p8["session_security"]) : "",
    $p8["csrf_protection"] ? "CSRF Protection: " . qoyneP3_luma_str($p8["csrf_protection"]) : "",
    "Input Validation: " . qoyneP3_luma_str($p8["input_validation"] ?? "Not specified"),
    $p8["output_encoding"] ? "Output Encoding: " . qoyneP3_luma_str($p8["output_encoding"]) : "",
    $p8["file_security"] ? "File Security: " . qoyneP3_luma_str($p8["file_security"]) : "",
    "Secrets Handling: " . qoyneP3_luma_str($p8["secrets_handling"] ?? "Not specified"),
    "Privacy: " . qoyneP3_luma_str($p8["privacy_notes"] ?? "Not specified"),
    $p8["threats"] ? "Threats:\n" . implode("\n", array_map(fn($t) => is_array($t) ? "- {$t['name']}: {$t['description']} -- Mitigation: {$t['mitigation']}" : "", $p8["threats"])) : "",
    $p8["abuse_cases"] ? "Abuse Cases: " . implode("; ", qoyneP3_luma_list($p8["abuse_cases"] ?? [])) : "",
    $p8["audit_events"] ? "Audit Events: " . implode(", ", qoyneP3_luma_list($p8["audit_events"] ?? [])) : "",
    $p8["security_requirements"] ? "Security Requirements:\n" . implode("\n", array_map(fn($x) => "- {$x}", qoyneP3_luma_list($p8["security_requirements"] ?? []))) : "",
  ])))];

  // O. AI/ML/Data Layer
  $aiApplicable = (bool)($p9["applicable"] ?? false);
  if (!$aiApplicable) {
    $oContent = "Not applicable to this project. " . qoyneP3_luma_str($p9["not_applicable_reason"] ?? "No AI/ML component is genuinely implied by the project material.");
  } else {
    $useCaseLines = [];
    foreach ((is_array($p9["ai_use_cases"] ?? null) ? $p9["ai_use_cases"] : []) as $u) {
      if (!is_array($u)) continue;
      $un = qoyneP3_luma_str($u["name"] ?? "", 150);
      if ($un === "") continue;
      $useCaseLines[] = "- {$un}: inputs=" . qoyneP3_luma_str($u["inputs"] ?? "", 150) . "; outputs=" . qoyneP3_luma_str($u["outputs"] ?? "", 150)
        . "; approach=" . qoyneP3_luma_str($u["model_approach"] ?? "", 200)
        . ($u["model_candidates"] ?? null ? "; candidates=" . implode(",", qoyneP3_luma_list($u["model_candidates"] ?? [])) : "")
        . ($u["data"] ?? null ? "; data=" . qoyneP3_luma_str($u["data"], 200) : "")
        . ($u["preprocessing"] ?? null ? "; preprocessing=" . qoyneP3_luma_str($u["preprocessing"], 200) : "")
        . ($u["limitations"] ?? null ? "; limitations=" . implode(",", qoyneP3_luma_list($u["limitations"] ?? [])) : "");
    }
    $oContent = trim(implode("\n\n", array_filter([
      $useCaseLines ? "AI/ML Use Cases:\n" . implode("\n", $useCaseLines) : "",
      $p9["datasets_needed"] ? "Datasets needed: " . implode(", ", qoyneP3_luma_list($p9["datasets_needed"] ?? [])) : "",
      $p9["evaluation_approach"] ? "Evaluation approach: " . qoyneP3_luma_str($p9["evaluation_approach"]) : "",
      $p9["fallback_behavior"] ? "Fallback behavior: " . qoyneP3_luma_str($p9["fallback_behavior"]) : "",
      $p9["monitoring_notes"] ? "Monitoring: " . qoyneP3_luma_str($p9["monitoring_notes"]) : "",
    ])));
  }
  $sections[] = ["key" => "O", "title" => "AI/ML/Data Layer", "kind" => "text", "content" => $oContent];

  // P. Testing & QA
  $acceptanceTestLines = [];
  foreach ((is_array($p10["acceptance_tests"] ?? null) ? $p10["acceptance_tests"] : []) as $at) {
    if (!is_array($at)) continue;
    $final = $reqMap[mb_strtolower((string)($at["requirement_ref"] ?? ""))] ?? qoyneP3_luma_str($at["requirement_ref"] ?? "", 20);
    $method = qoyneP3_luma_str($at["method"] ?? "", 300);
    if ($method === "") continue;
    $expected = qoyneP3_luma_str($at["expected_result"] ?? "", 300);
    $acceptanceTestLines[] = "Acceptance test for {$final}: {$method}" . ($expected !== "" ? " -- expected: {$expected}" : "");
  }
  $sections[] = ["key" => "P", "title" => "Testing & QA", "kind" => "list", "items" => array_merge(
    array_map(fn($x) => "Unit: {$x}", qoyneP3_luma_list($p10["unit_tests"] ?? [])),
    array_map(fn($x) => "Integration: {$x}", qoyneP3_luma_list($p10["integration_tests"] ?? [])),
    array_map(fn($x) => "API: {$x}", qoyneP3_luma_list($p10["api_tests"] ?? [])),
    array_map(fn($x) => "E2E: {$x}", qoyneP3_luma_list($p10["e2e_tests"] ?? [])),
    array_map(fn($x) => "Security: {$x}", qoyneP3_luma_list($p10["security_tests"] ?? [])),
    array_map(fn($x) => "Performance: {$x}", qoyneP3_luma_list($p10["performance_tests"] ?? [])),
    array_map(fn($x) => "Accessibility: {$x}", qoyneP3_luma_list($p10["accessibility_tests"] ?? [])),
    $acceptanceTestLines,
    $p10["traceability_notes"] ? ["Traceability notes: " . qoyneP3_luma_str($p10["traceability_notes"])] : [])];

  // Q. Project Plan
  $sections[] = ["key" => "Q", "title" => "Project Plan", "kind" => "milestones", "milestones" => $milestones];

  // R. Student Task Decomposition
  $sections[] = ["key" => "R", "title" => "Student Task Decomposition", "kind" => "tasks", "tasks" => $tasks];

  // S. Team Roles
  $sections[] = ["key" => "S", "title" => "Team Roles", "kind" => "roles", "roles" => $teamRoles];

  // T. Skill Matrix -- enrich with which roles/tasks actually need each skill.
  foreach ($projectSkills as &$ps) {
    $relatedRoles = []; $relatedTasks = [];
    foreach ($tasks as $t) {
      foreach ($t["required_skills"] as $sk) {
        if (qoyne_canonical_skill_name($sk["name"]) !== qoyne_canonical_skill_name($ps["name"])) continue;
        if (!in_array($t["role_name"], $relatedRoles, true)) $relatedRoles[] = $t["role_name"];
        if (!in_array($t["task_code"], $relatedTasks, true)) $relatedTasks[] = $t["task_code"];
      }
    }
    $ps["related_roles"] = $relatedRoles;
    $ps["related_tasks"] = $relatedTasks;
  }
  unset($ps);
  $sections[] = ["key" => "T", "title" => "Skill Matrix", "kind" => "skills", "skills" => $projectSkills];

  // U. Risks & Mitigations
  $sections[] = ["key" => "U", "title" => "Risks & Mitigations", "kind" => "risks", "risks" => $risks];

  // V. Deliverables -- project-level plus every milestone's own deliverables.
  $deliverableLines = array_map(fn($x) => "Project: {$x}", qoyneP3_luma_list($p11["deliverables"] ?? []));
  foreach ($milestones as $m) {
    foreach ($m["deliverables"] as $d) { $deliverableLines[] = "{$m['key']} ({$m['title']}): {$d}"; }
  }
  $sections[] = ["key" => "V", "title" => "Deliverables", "kind" => "list", "items" => $deliverableLines];

  // W. Definition of Done -- REAL, human-readable completion criteria: the
  // actual acceptance criteria of every high-priority requirement, plus
  // every milestone's own exit criteria. Never a bare "verified via
  // acceptance criteria" placeholder, and never internal array indexes
  // (the root cause of that bug was array_filter() leaving non-sequential
  // PHP keys, which json_encode() then serializes as a JSON OBJECT instead
  // of an array -- array_values() below is the fix, applied consistently
  // with every other array_filter() call in this file).
  $doneCriteria = [];
  foreach (array_values(array_filter($requirements, fn($r) => $r["priority"] === "high")) as $r) {
    if ($r["acceptance_criteria"]) {
      foreach ($r["acceptance_criteria"] as $ac) { $doneCriteria[] = "{$r['key']} ({$r['title']}) is done when: {$ac}"; }
    } else {
      $doneCriteria[] = "{$r['key']} ({$r['title']}) is implemented and verified against its own requirement description.";
    }
  }
  foreach ($milestones as $m) {
    foreach ($m["exit_criteria"] as $ec) { $doneCriteria[] = "{$m['key']} ({$m['title']}) is done when: {$ec}"; }
  }
  $sections[] = ["key" => "W", "title" => "Definition of Done", "kind" => "list", "items" => $doneCriteria ?: ["No high-priority requirements or milestone exit criteria were produced -- Definition of Done is unknown."]];

  // X. Traceability Matrix -- requirement-centric: requirement -> actor ->
  // tasks -> endpoints -> tests, the real chain the spec asks for.
  $tasksByReq = []; $endpointsByReq = []; $testsByReq = [];
  foreach ($tasks as $t) { foreach ($t["requirement_ids"] as $rid) { $tasksByReq[$rid][] = $t["task_code"]; } }
  foreach ($endpoints as $e) { foreach ($e["requirement_ids"] as $rid) { $endpointsByReq[$rid][] = "{$e['method']} {$e['path']}"; } }
  foreach ((is_array($p10["acceptance_tests"] ?? null) ? $p10["acceptance_tests"] : []) as $at) {
    if (!is_array($at)) continue;
    $final = $reqMap[mb_strtolower((string)($at["requirement_ref"] ?? ""))] ?? null;
    if ($final !== null) $testsByReq[$final][] = qoyneP3_luma_str($at["method"] ?? "");
  }
  $traceRows = [];
  foreach ($requirements as $r) {
    $traceRows[] = [
      "task_code" => $r["key"],
      "requirement_ids" => array_values(array_unique(array_merge(
        $tasksByReq[$r["key"]] ?? [], $endpointsByReq[$r["key"]] ?? [], $testsByReq[$r["key"]] ?? []
      ))),
    ];
  }
  $sections[] = ["key" => "X", "title" => "Traceability Matrix", "kind" => "traceability", "rows" => $traceRows];

  // Y. Consistency Validation
  $sections[] = ["key" => "Y", "title" => "Consistency Validation", "kind" => "validation", "issues" => $structuredIssues,
    "summary" => $structuredIssues
      ? count($structuredIssues) . " issue(s) found across " . count($requirements) . " requirements, " . count($tasks) . " tasks, " . count($entities) . " entities and " . count($endpoints) . " API endpoints."
      : "All " . count($requirements) . " requirements, " . count($tasks) . " tasks, " . count($entities) . " entities, " . count($endpoints) . " API endpoints, and every security-critical requirement passed deterministic consistency validation with no issues found."];

  $projStmt2 = $conn->prepare("SELECT capstone_title, company_id FROM partner_phase3_projects WHERE id = ? LIMIT 1");
  $projStmt2->bind_param("i", $projectId);
  $projStmt2->execute();
  $projRow = $projStmt2->get_result()->fetch_assoc() ?: [];
  $companyName = "";
  if (!empty($projRow["company_id"])) {
    $cStmt = $conn->prepare("SELECT company_name FROM partners WHERE id = ? LIMIT 1");
    $cStmt->bind_param("i", $projRow["company_id"]);
    $cStmt->execute();
    $companyName = (string)($cStmt->get_result()->fetch_assoc()["company_name"] ?? "");
  }

  $blueprint = [
    "generated_at" => date("c"),
    "project" => ["id" => $projectId, "title" => (string)($projRow["capstone_title"] ?? ""), "company_name" => $companyName],
    "sections" => $sections,
    "diagrams" => $diagrams,
    "requirements" => $requirements,
    "milestones" => $milestones,
    "tasks" => $tasks,
    "roles" => $teamRoles,
    "skills" => $projectSkills,
    "risks" => $risks,
    "open_decisions" => $openDecisions,
    "conflicts" => $conflicts,
    "endpoints" => $endpoints,
    "entities" => $entityNames,
    "validation" => [
      "rules_checked" => [
        "api_requirement_mapping",
        "db_entity_api_mapping",
        "security_requirement_testing_coverage",
        "task_requirement_skill_mapping",
        "duplicate_keys",
        "dangling_references",
        "circular_dependencies",
      ],
      "issues" => $structuredIssues,
      "passed" => empty($structuredIssues),
      "high_severity_count" => count(array_filter($structuredIssues, fn($i) => $i["severity"] === "high")),
    ],
  ];

  $markdown = qoyneP3_luma_render_markdown($blueprint);

  return ["blueprint" => $blueprint, "markdown" => $markdown];
}

function qoyneP3_luma_render_markdown(array $blueprint): string {
  $lines = [];
  $lines[] = "# " . ($blueprint["project"]["title"] ?: "Project") . " -- QOYN Phase 3 Blueprint";
  $lines[] = "Company: " . ($blueprint["project"]["company_name"] ?: "-");
  $lines[] = "Generated: " . $blueprint["generated_at"];
  $lines[] = "";

  foreach ($blueprint["sections"] as $s) {
    $lines[] = "## {$s['key']}. {$s['title']}";
    switch ($s["kind"]) {
      case "text":
        $lines[] = trim((string)$s["content"]) !== "" ? $s["content"] : "_Not specified._";
        break;
      case "list":
        $items = array_values(array_filter($s["items"] ?? [], fn($x) => trim((string)$x) !== ""));
        $lines = array_merge($lines, $items ? array_map(fn($x) => "- {$x}", $items) : ["_None recorded._"]);
        break;
      case "context":
        $ctx = $s["context"] ?? [];
        if (!empty($ctx["company_context"])) $lines[] = "**Company context:** " . $ctx["company_context"];
        if (!empty($ctx["constraints"])) { $lines[] = "**Constraints:**"; foreach ($ctx["constraints"] as $x) $lines[] = "- {$x}"; }
        if (!empty($ctx["source_files"])) { $lines[] = "**Source files provided:**"; foreach ($ctx["source_files"] as $x) $lines[] = "- {$x}"; }
        if (!empty($ctx["source_facts"])) { $lines[] = "**Provided facts (source_facts):**"; foreach ($ctx["source_facts"] as $x) $lines[] = "- {$x}"; }
        if (!empty($ctx["recommendations"])) { $lines[] = "**Recommendations (derived_recommendations):**"; foreach ($ctx["recommendations"] as $x) $lines[] = "- {$x}"; }
        if (!empty($ctx["assumptions"])) { $lines[] = "**Assumptions:**"; foreach ($ctx["assumptions"] as $x) $lines[] = "- {$x}"; }
        if (!empty($ctx["unknowns"])) { $lines[] = "**Unknowns:**"; foreach ($ctx["unknowns"] as $x) $lines[] = "- {$x}"; }
        break;
      case "actors":
        foreach (($s["actors"] ?? []) as $a) {
          $lines[] = "- **{$a['name']}** -- {$a['description']}";
          if ($a["responsibilities"]) $lines[] = "  - Responsibilities: " . implode("; ", $a["responsibilities"]);
          if ($a["goals"]) $lines[] = "  - Goals: " . implode("; ", $a["goals"]);
          if ($a["permissions"]) $lines[] = "  - Permissions: " . implode("; ", $a["permissions"]);
          if ($a["interacts_with"]) $lines[] = "  - Interaction: " . $a["interacts_with"];
          if ($a["needs_constraints"]) $lines[] = "  - Needs/constraints: " . implode("; ", $a["needs_constraints"]);
        }
        foreach (($s["personas"] ?? []) as $p) {
          $lines[] = "- **Persona: {$p['name']}** -- goals: " . implode("; ", $p["goals"]) . "; pain points: " . implode("; ", $p["pain_points"]);
        }
        if (empty($s["actors"]) && empty($s["personas"])) $lines[] = "_None recorded._";
        break;
      case "usecases":
        foreach (($s["use_cases"] ?? []) as $uc) {
          $lines[] = "- **{$uc['name']}** (actor: {$uc['actor']})";
          if ($uc["preconditions"]) $lines[] = "  - Preconditions: " . implode("; ", $uc["preconditions"]);
          if ($uc["trigger"]) $lines[] = "  - Trigger: " . $uc["trigger"];
          if ($uc["happy_path"]) $lines[] = "  - Main flow: " . implode(" -> ", $uc["happy_path"]);
          if ($uc["alternative_flows"]) $lines[] = "  - Alternative flows: " . implode("; ", $uc["alternative_flows"]);
          if ($uc["exceptions"]) $lines[] = "  - Exceptions: " . implode("; ", $uc["exceptions"]);
          if ($uc["postconditions"]) $lines[] = "  - Postconditions: " . implode("; ", $uc["postconditions"]);
          if ($uc["related_requirements"]) $lines[] = "  - Related requirements: " . implode(", ", $uc["related_requirements"]);
        }
        foreach (($s["journeys"] ?? []) as $j) {
          $lines[] = "- **Journey: {$j['name']}** (actor: {$j['actor']}) -- " . implode(" -> ", $j["steps"]);
        }
        if (empty($s["use_cases"]) && empty($s["journeys"])) $lines[] = "_None recorded._";
        break;
      case "entities":
        foreach (($s["entities"] ?? []) as $e) {
          $attrList = implode(", ", array_map(fn($a) => "{$a['name']} ({$a['type']}" . ($a["required"] ? ", required" : "") . ($a["default_value"] !== "" ? ", default: {$a['default_value']}" : "") . ")", $e["attributes"]));
          $lines[] = "- **{$e['name']}** -- {$e['purpose']}";
          $lines[] = "  - PK: {$e['primary_key']}; Attributes: {$attrList}";
          if ($e["foreign_keys"]) $lines[] = "  - FKs: " . implode(", ", array_map(fn($fk) => "{$fk['field']} -> {$fk['references_entity']}", $e["foreign_keys"]));
          if ($e["relationships"]) $lines[] = "  - Relationships: " . implode("; ", $e["relationships"]);
          if ($e["constraints"]) $lines[] = "  - Constraints: " . implode("; ", $e["constraints"]);
          if ($e["indexes"]) $lines[] = "  - Indexes: " . implode("; ", $e["indexes"]);
          if ($e["validation_rules"]) $lines[] = "  - Validation: " . implode("; ", $e["validation_rules"]);
          if ($e["lifecycle"]) $lines[] = "  - Lifecycle: " . $e["lifecycle"];
          if (!empty($e["delete_behavior"])) $lines[] = "  - Delete/update behavior: " . $e["delete_behavior"];
        }
        if (empty($s["entities"])) $lines[] = "_None recorded._";
        break;
      case "endpoints":
        foreach (($s["endpoints"] ?? []) as $e) {
          $lines[] = "- **{$e['method']} {$e['path']}** -- {$e['purpose']}";
          $lines[] = "  - Auth: {$e['auth']}; Authorization: {$e['authorization']}";
          if ($e["request_params"]) $lines[] = "  - Params: " . implode(", ", $e["request_params"]);
          if ($e["request_example"]) $lines[] = "  - Request example: `{$e['request_example']}`";
          if ($e["response_example"]) $lines[] = "  - Response example: `{$e['response_example']}`";
          if ($e["success_responses"]) $lines[] = "  - Success: " . implode("; ", array_map(fn($r) => "{$r['code']} {$r['description']}", $e["success_responses"]));
          if ($e["error_responses"]) $lines[] = "  - Errors: " . implode("; ", array_map(fn($r) => trim("{$r['code']} {$r['description']}"), $e["error_responses"]));
          if ($e["validation_rules"]) $lines[] = "  - Validation: " . implode("; ", $e["validation_rules"]);
          if (!empty($e["business_rules"])) $lines[] = "  - Business rules: " . implode("; ", $e["business_rules"]);
          if (!empty($e["side_effects"])) $lines[] = "  - Side effects: " . implode("; ", $e["side_effects"]);
          $lines[] = "  - " . ($e["requirement_ids"] ? "Implements: " . implode(",", $e["requirement_ids"]) : "UNLINKED -- see Consistency Validation")
            . ($e["related_entities"] ? " | Entities: " . implode(",", $e["related_entities"]) : "");
        }
        if (empty($s["endpoints"])) $lines[] = "_None recorded._";
        break;
      case "screens":
        foreach (($s["screens"] ?? []) as $sc) {
          $lines[] = "- **{$sc['name']}** ({$sc['user']}) -- {$sc['purpose']}";
          if ($sc["entry_point"]) $lines[] = "  - Entry point: {$sc['entry_point']}";
          if ($sc["layout"]) $lines[] = "  - Layout: {$sc['layout']}";
          if ($sc["components"]) $lines[] = "  - Components: " . implode(", ", $sc["components"]);
          if ($sc["fields"]) $lines[] = "  - Fields: " . implode(", ", $sc["fields"]);
          $states = array_filter(["loading" => $sc["loading_state"], "empty" => $sc["empty_state"], "error" => $sc["error_state"], "success" => $sc["success_state"]]);
          if ($states) $lines[] = "  - States: " . implode("; ", array_map(fn($k, $v) => "{$k}: {$v}", array_keys($states), $states));
        }
        foreach (($s["forms"] ?? []) as $f) {
          $lines[] = "- **Form: {$f['name']}** -- fields: " . implode(", ", $f["fields"]) . "; validation: " . implode("; ", $f["validation"]);
        }
        if (!empty($s["navigation"])) { $lines[] = "**Navigation:**"; foreach ($s["navigation"] as $n) $lines[] = "- {$n}"; }
        if (!empty($s["responsive_notes"])) $lines[] = "**Responsive:** " . $s["responsive_notes"];
        if (!empty($s["accessibility_notes"])) $lines[] = "**Accessibility:** " . $s["accessibility_notes"];
        if (empty($s["screens"]) && empty($s["forms"])) $lines[] = "_None recorded._";
        break;
      case "requirements":
        foreach (($s["requirements"] ?? []) as $r) {
          $lines[] = "- **{$r['key']}** [{$r['priority']}]" . (!empty($r["category"]) ? " ({$r['category']})" : "") . " {$r['title']} -- {$r['description']} (_{$r['source']}_)";
          if (!empty($r["related_actor"])) $lines[] = "  - Related actor: {$r['related_actor']}";
          if (!empty($r["rationale"])) $lines[] = "  - Rationale: {$r['rationale']}";
          if (!empty($r["business_rule"])) $lines[] = "  - Business rule: {$r['business_rule']}";
          if ($r["acceptance_criteria"]) $lines[] = "  - Acceptance: " . implode("; ", $r["acceptance_criteria"]);
          if ($r["depends_on"]) $lines[] = "  - Depends on: " . implode(", ", $r["depends_on"]);
        }
        if (empty($s["requirements"])) $lines[] = "_None recorded._";
        break;
      case "milestones":
        foreach (($s["milestones"] ?? []) as $m) {
          $lines[] = "- **{$m['key']}** {$m['title']} ({$m['estimate_label']})";
          if ($m["objective"]) $lines[] = "  - Objective: {$m['objective']}";
          if ($m["dependencies"]) $lines[] = "  - Depends on: " . implode(", ", $m["dependencies"]);
          if ($m["deliverables"]) $lines[] = "  - Deliverables: " . implode("; ", $m["deliverables"]);
          if ($m["exit_criteria"]) $lines[] = "  - Exit criteria: " . implode("; ", $m["exit_criteria"]);
        }
        break;
      case "tasks":
        foreach (($s["tasks"] ?? []) as $t) {
          $skillNames = implode(", ", array_map(fn($sk) => $sk["name"], $t["required_skills"]));
          $lines[] = "- **{$t['task_code']}** [{$t['role_name']}, {$t['milestone_key']}, {$t['difficulty']}] {$t['title']}";
          $lines[] = "  - {$t['description']}";
          $lines[] = "  - Skills: {$skillNames}";
          if ($t["prerequisites"]) $lines[] = "  - Prerequisites: " . implode("; ", $t["prerequisites"]);
          if ($t["dependencies"]) $lines[] = "  - Depends on: " . implode(", ", $t["dependencies"]);
          if ($t["deliverables"]) $lines[] = "  - Deliverables: " . implode("; ", $t["deliverables"]);
          if (!empty($t["affected_artifacts"])) $lines[] = "  - Affected artifacts: " . implode(", ", $t["affected_artifacts"]);
          if ($t["acceptance_criteria"]) $lines[] = "  - Acceptance: " . implode("; ", $t["acceptance_criteria"]);
          if ($t["requirement_ids"]) $lines[] = "  - Implements: " . implode(", ", $t["requirement_ids"]);
        }
        break;
      case "roles":
        foreach (($s["roles"] ?? []) as $r) {
          $lines[] = "- **{$r['role_name']}** -- {$r['why']}";
          if (!empty($r["task_codes"])) $lines[] = "  - Owns tasks: " . implode(", ", $r["task_codes"]);
          if (!empty($r["collaboration_notes"])) $lines[] = "  - Collaboration: {$r['collaboration_notes']}";
          if (!empty($r["dependencies"])) $lines[] = "  - Depends on roles: " . implode(", ", $r["dependencies"]);
        }
        break;
      case "skills":
        foreach (($s["skills"] ?? []) as $sk) {
          $lines[] = "- {$sk['name']} (weight {$sk['weight']}, {$sk['source']})" .
            (!empty($sk["related_roles"]) ? " -- roles: " . implode(", ", $sk["related_roles"]) : "") .
            (!empty($sk["related_tasks"]) ? "; tasks: " . implode(", ", $sk["related_tasks"]) : "");
        }
        break;
      case "risks":
        foreach (($s["risks"] ?? []) as $r) {
          $lines[] = "- **{$r['name']}** [{$r['probability']}/{$r['impact']}, severity: {$r['severity']}] -- {$r['mitigation']}";
          if (!empty($r["contingency"])) $lines[] = "  - Contingency: {$r['contingency']}";
          if (!empty($r["owner"])) $lines[] = "  - Owner: {$r['owner']}";
        }
        break;
      case "traceability":
        foreach (($s["rows"] ?? []) as $r) {
          $lines[] = "- {$r['task_code']} -> " . implode(", ", $r["requirement_ids"]);
        }
        break;
      case "validation":
        $lines[] = $s["summary"] ?? "";
        $lines[] = "";
        foreach (($s["issues"] ?? []) as $iss) {
          $lines[] = "- **[{$iss['severity']}] {$iss['issue']}** -- {$iss['affected_artifact']}";
          $lines[] = "  - {$iss['explanation']}";
          $lines[] = "  - Resolution: {$iss['resolution']}";
        }
        break;
    }
    $lines[] = "";
  }

  if (!empty($blueprint["diagrams"])) {
    $lines[] = "## Diagrams";
    foreach ($blueprint["diagrams"] as $d) {
      $lines[] = "### {$d['title']}";
      $lines[] = "```mermaid";
      $lines[] = $d["mermaid"];
      $lines[] = "```";
      $lines[] = "";
    }
  }

  return implode("\n", $lines);
}
