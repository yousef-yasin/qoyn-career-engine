<?php
// utbn-backend/db/migrations/2026_phase3_deep_enrichment_backfill.php
//
// ONE-TIME, CLI-ONLY data backfill. Not an HTTP endpoint, not part of the
// live Phase 3 pipeline, not called by any other file.
//
// Approved plan: enrich an old, pre-M2-Tier-2 project's persisted data with
// System-level content (business_context/architecture/data_model/api_spec/
// ui_flows/security_requirements/testing_strategy/project_map/modules/
// analysis), real M1 requirements, per-task implementation depth (context/
// steps/technical_requirements/files_components/inputs/outputs/
// deliverables/definition_of_done), and improved acceptance criteria --
// all grounded in the project's own real title/description and its
// EXISTING, FIXED tasks. This is deliberately NOT a call to
// /phase3/architect: task decomposition, role assignment, task ids, and
// dependencies are never re-decided -- they are read from phase3_tasks and
// passed to the new /phase3/enrich_project AI call as immutable, fixed
// input. This script:
//   - NEVER calls /phase3/architect.
//   - NEVER deletes or re-inserts phase3_tasks rows.
//   - NEVER changes task_code, role_key, dependencies_json, or any task id.
//   - NEVER touches phase3_task_assignments, phase3_task_submissions, or
//     phase3_partner_reviews (not even read, except via a row-count
//     snapshot used only to prove they weren't touched).
//   - Only writes: partner_phase3_projects.architect_json (merged, not
//     replaced), new rows in phase3_project_requirements (was empty), and
//     -- only when the CURRENT acceptance is placeholder-quality --
//     phase3_tasks.acceptance_json for that specific task (same id/code/
//     role_key, content only).
//
// Usage:
//   php 2026_phase3_deep_enrichment_backfill.php                  (dry run, project 11)
//   php 2026_phase3_deep_enrichment_backfill.php --project-id=12   (dry run, project 12)
//   php 2026_phase3_deep_enrichment_backfill.php --apply           (writes, project 11)
//
// Idempotent: a project that already has architecture+business_context is
// reported "already enriched -- skipped" and left untouched on any re-run.

if (php_sapi_name() !== "cli") {
  http_response_code(403);
  echo "This is a CLI-only one-time migration script.\n";
  exit(1);
}

require_once __DIR__ . "/../../config/db.php";
require_once __DIR__ . "/../../api/phase3/team_lib.php"; // phase3_compute_dependency_levels() -- pure function library, no side effects

if (!defined("AI_BASE")) define("AI_BASE", "http://127.0.0.1:5006");

$APPLY = in_array("--apply", $argv, true);
$projectIds = [];
foreach ($argv as $a) {
  if (preg_match('/^--project-id=(\d+)$/', $a, $m)) $projectIds[] = (int)$m[1];
}
if (!$projectIds) $projectIds = [11]; // scope approved for this run

function phase3_backfill_ai_call(string $path, array $payload, int $timeout): array {
  $ch = curl_init(AI_BASE . $path);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_POST, true);
  curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
  curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
  curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
  $raw = curl_exec($ch);
  $err = curl_error($ch);
  $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $json = json_decode($raw, true);
  if (!is_array($json)) return ["ok" => false, "error" => "INVALID_JSON", "raw" => mb_substr((string)$raw, 0, 500)];
  return ["ok" => $status === 200, "status" => $status, "json" => $json];
}

/* =========================================================================
 * Deterministic helpers -- copied verbatim from api/phase3/architect.php
 * (not reimplemented, not altered). If architect.php's versions ever
 * change, resync this block.
 * ========================================================================= */

function phase3_normalize_requirements_simple(array $aiRequirements): array {
  $normalized = [];
  $provisionalToFinal = [];
  $counters = ["FR" => 0, "NFR" => 0, "OPEN_QUESTION" => 0];
  $nextKey = function (string $type) use (&$counters): string {
    $counters[$type]++;
    $prefix = $type === "OPEN_QUESTION" ? "OQ" : $type;
    return $prefix . "-" . str_pad((string)$counters[$type], 2, "0", STR_PAD_LEFT);
  };
  $allowedTypes = ["FR", "NFR", "OPEN_QUESTION"];
  foreach ($aiRequirements as $r) {
    if (!is_array($r)) continue;
    $description = trim((string)($r["description"] ?? ""));
    if ($description === "") continue;
    $provisionalKey = trim((string)($r["key"] ?? ""));
    $type = strtoupper(trim((string)($r["type"] ?? "FR")));
    if (!in_array($type, $allowedTypes, true)) $type = "FR";
    $title = trim((string)($r["title"] ?? ""));
    if ($title === "") $title = mb_substr($description, 0, 80);
    if ($type === "OPEN_QUESTION") {
      $source = "UNKNOWN";
    } else {
      $rawSource = strtoupper(trim((string)($r["source"] ?? "AI_DERIVED")));
      $source = in_array($rawSource, ["AI_DERIVED", "AI_RECOMMENDATION"], true) ? $rawSource : "AI_DERIVED";
    }
    $finalKey = $nextKey($type);
    $normalized[] = ["key" => $finalKey, "type" => $type, "title" => $title, "description" => $description, "source" => $source];
    if ($provisionalKey !== "") $provisionalToFinal[mb_strtolower($provisionalKey)] = $finalKey;
  }
  return [$normalized, $provisionalToFinal];
}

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
        $out[] = ["key" => $r["key"], "title" => $r["title"], "description" => $r["description"]];
        break;
      }
    }
  }
  return ["requirements" => $out];
}

function phase3_compute_project_map(array $architecture): array {
  $components = $architecture["components"] ?? [];
  $nodes = [];
  $edges = [];
  foreach ($components as $c) {
    $nodes[] = ["id" => $c["name"] ?? "", "label" => $c["name"] ?? "", "type" => "component"];
    foreach (($c["connects_to"] ?? []) as $target) {
      $edges[] = ["source" => $c["name"] ?? "", "target" => $target, "relationship" => "connects_to"];
    }
  }
  return ["nodes" => $nodes, "edges" => $edges];
}

function phase3_compute_team_structure(array $rolesNeeded, array $tasks): array {
  $taskCodesByRole = [];
  foreach ($tasks as $t) $taskCodesByRole[$t["role_key"]][] = $t["task_code"];
  $roles = [];
  $seenRoleKeys = [];
  foreach ($rolesNeeded as $r) {
    $roleKey = (string)($r["role_key"] ?? "");
    if ($roleKey === "" || isset($seenRoleKeys[$roleKey])) continue;
    $seenRoleKeys[$roleKey] = true;
    $roles[] = [
      "role_key" => $roleKey,
      "role_name" => (string)($r["role_name"] ?? $roleKey),
      "responsibility" => (string)($r["why"] ?? ""),
      "task_codes" => $taskCodesByRole[$roleKey] ?? [],
    ];
  }
  foreach ($taskCodesByRole as $roleKey => $codes) {
    if (isset($seenRoleKeys[$roleKey])) continue;
    $roles[] = ["role_key" => $roleKey, "role_name" => $roleKey, "responsibility" => "", "task_codes" => $codes];
  }
  return ["roles" => $roles];
}

function phase3_compute_modules_backfill(array $tasks): array {
  $levelInput = array_map(fn($t) => ["task_code" => $t["task_code"], "dependencies" => $t["dependencies"]], $tasks);
  $levelByTaskCode = phase3_compute_dependency_levels($levelInput);
  $minLevelByRole = [];
  foreach ($tasks as $t) {
    $lvl = $levelByTaskCode[$t["task_code"]] ?? 0;
    if (!isset($minLevelByRole[$t["role_key"]]) || $lvl < $minLevelByRole[$t["role_key"]]) {
      $minLevelByRole[$t["role_key"]] = $lvl;
    }
  }
  $moduleMap = [];
  foreach ($tasks as $t) {
    $rk = $t["role_key"];
    $level = $levelByTaskCode[$t["task_code"]] ?? 0;
    $relativeLevel = $level - ($minLevelByRole[$rk] ?? 0);
    $moduleKey = $rk . "::" . $level;
    if (!isset($moduleMap[$moduleKey])) {
      $moduleMap[$moduleKey] = [
        "role_key" => $rk, "role_name" => $t["role_name"], "why" => "",
        "dependency_level" => $level, "module_name" => $t["role_name"] . " — M" . ($relativeLevel + 1),
        "task_codes" => [],
      ];
    }
    $moduleMap[$moduleKey]["task_codes"][] = $t["task_code"];
  }
  $roleOrder = [];
  foreach ($tasks as $t) if (!in_array($t["role_key"], $roleOrder, true)) $roleOrder[] = $t["role_key"];
  usort($moduleMap, function ($a, $b) use ($roleOrder) {
    $ra = array_search($a["role_key"], $roleOrder, true);
    $rb = array_search($b["role_key"], $roleOrder, true);
    if ($ra !== $rb) return $ra <=> $rb;
    return $a["dependency_level"] <=> $b["dependency_level"];
  });
  return array_values($moduleMap);
}

// A current acceptance list counts as "placeholder" only when EVERY item
// is purely punctuation/whitespace once alphanumerics are stripped (e.g.
// ["...", "..."]) -- any real short criterion ("Login works") is left
// alone, never overwritten.
function phase3_is_placeholder_acceptance(array $acc): bool {
  if (!$acc) return true;
  foreach ($acc as $item) {
    $stripped = preg_replace('/[^a-zA-Z0-9]/', '', (string)$item);
    if ($stripped !== '') return false;
  }
  return true;
}

/* =========================================================================
 * Main
 * ========================================================================= */

echo $APPLY ? "MODE: APPLY (will write to DB)\n" : "MODE: DRY RUN (no DB write -- pass --apply to write)\n";
echo "Projects in scope: " . implode(", ", $projectIds) . "\n";
echo str_repeat("=", 70) . "\n";

foreach ($projectIds as $projectId) {
  echo "\n=== Project {$projectId} ===\n";

  $p = $conn->query("SELECT id, capstone_title, capstone_description, status, architect_json FROM partner_phase3_projects WHERE id=" . (int)$projectId)->fetch_assoc();
  if (!$p) { echo "  SKIP: project not found\n"; continue; }

  $architectJson = json_decode($p["architect_json"] ?? "", true);
  if (json_last_error() !== JSON_ERROR_NONE || !is_array($architectJson)) {
    echo "  SKIP (error): architect_json failed to decode: " . json_last_error_msg() . "\n";
    continue;
  }

  $needsSystemEnrichment = empty($architectJson["architecture"]) || empty($architectJson["business_context"]);
  $anyTaskMissingRelevance = false;
  foreach (($architectJson["tasks"] ?? []) as $t) {
    if (empty($t["testing_instructions"]) && empty($t["related_architecture"]) && empty($t["related_data_entities"]) && empty($t["related_apis"])) {
      $anyTaskMissingRelevance = true;
      break;
    }
  }
  if (!$needsSystemEnrichment && !$anyTaskMissingRelevance) {
    echo "  Already fully enriched (System-level + task relevance) -- skipped, nothing to do.\n";
    continue;
  }

  $rolesNeeded = $architectJson["architect"]["roles_needed"] ?? [];
  if (!$rolesNeeded || !is_array($rolesNeeded)) {
    echo "  SKIP: no architect.roles_needed to ground enrichment in\n";
    continue;
  }

  // Real, authoritative tasks -- READ ONLY. This is also the BEFORE
  // snapshot for the identity safety-check further down.
  $taskRows = $conn->query("
    SELECT id, task_code, role_key, role_name, description, skills_json, dependencies_json, acceptance_json, requirement_ids_json
    FROM phase3_tasks WHERE project_id=" . (int)$projectId . " ORDER BY task_order, id
  ")->fetch_all(MYSQLI_ASSOC);
  if (!$taskRows) { echo "  SKIP: no phase3_tasks rows for this project\n"; continue; }

  $fixedTasks = [];
  $beforeIdentity = [];
  foreach ($taskRows as $t) {
    $skills = json_decode($t["skills_json"] ?? "[]", true) ?: [];
    $deps = json_decode($t["dependencies_json"] ?? "[]", true) ?: [];
    $fixedTasks[] = [
      "task_code" => $t["task_code"], "role_key" => $t["role_key"], "role_name" => $t["role_name"],
      "description" => $t["description"], "skills" => $skills, "dependencies" => $deps,
    ];
    $beforeIdentity[] = ["id" => (int)$t["id"], "task_code" => $t["task_code"], "role_key" => $t["role_key"], "dependencies" => $deps];
  }

  // Snapshot of everything this script must never touch.
  $beforeAssignments = (int)$conn->query("SELECT COUNT(*) c FROM phase3_task_assignments WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];
  $beforeSubmissions = (int)$conn->query("SELECT COUNT(*) c FROM phase3_task_submissions WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];
  $beforeReviews = (int)$conn->query("SELECT COUNT(*) c FROM phase3_partner_reviews WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];

  $existingTasksByCode = [];
  foreach (($architectJson["tasks"] ?? []) as $i => $t) {
    if (isset($t["task_code"])) $existingTasksByCode[$t["task_code"]] = $i;
  }

  $normalizedReqs = [];
  $acceptanceUpdates = []; // task_code => new acceptance array, for phase3_tasks.acceptance_json
  $requirementIdUpdates = []; // task_code => new requirement_ids array, for phase3_tasks.requirement_ids_json
  $abortedThisProject = false;

  if (!$needsSystemEnrichment) {
    echo "  System-level content already present -- skipping /phase3/enrich_project.\n";
  } else {
  echo "  Calling /phase3/enrich_project (real AI call, grounded in " . count($fixedTasks) . " fixed, existing tasks)...\n";
  $ai = phase3_backfill_ai_call("/phase3/enrich_project", [
    "title" => $p["capstone_title"],
    "description" => $p["capstone_description"],
    "fixed_roles_needed" => $rolesNeeded,
    "fixed_tasks" => $fixedTasks,
  ], 500);

  if (!$ai["ok"]) {
    echo "  ABORT (AI call failed) -- nothing written for this project: " . json_encode($ai) . "\n";
    $abortedThisProject = true;
  } else {
  $result = $ai["json"];
  if (empty($result["ok"])) {
    echo "  ABORT: AI response missing ok=true -- nothing written.\n";
    $abortedThisProject = true;
  } else {

  [$normalizedReqs, $provisionalToFinal] = phase3_normalize_requirements_simple($result["requirements"] ?? []);
  $remapReqIds = function (array $ids) use ($provisionalToFinal): array {
    $out = [];
    foreach ($ids as $id) {
      $key = mb_strtolower(trim((string)$id));
      if (isset($provisionalToFinal[$key])) $out[] = $provisionalToFinal[$key];
    }
    return array_values(array_unique($out));
  };

  $taskDetails = is_array($result["task_details"] ?? null) ? $result["task_details"] : [];

  foreach ($fixedTasks as $t) {
    $code = $t["task_code"];
    $detail = is_array($taskDetails[$code] ?? null) ? $taskDetails[$code] : null;
    $idx = $existingTasksByCode[$code] ?? null;
    if ($detail === null || $idx === null) continue; // nothing to enrich this task with -- leave as-is

    if (is_string($detail["context"] ?? null) && trim($detail["context"]) !== "" && empty($architectJson["tasks"][$idx]["context"])) {
      $architectJson["tasks"][$idx]["context"] = trim($detail["context"]);
    }
    foreach (["steps", "files_components", "inputs", "outputs", "technical_requirements", "deliverables", "definition_of_done"] as $field) {
      $val = $detail[$field] ?? null;
      if (is_array($val) && $val && empty($architectJson["tasks"][$idx][$field])) {
        $architectJson["tasks"][$idx][$field] = array_values(array_map("strval", $val));
      }
    }
    if (is_array($detail["requirement_ids"] ?? null) && $detail["requirement_ids"] && empty($architectJson["tasks"][$idx]["requirement_ids"])) {
      $remapped = $remapReqIds($detail["requirement_ids"]);
      if ($remapped) {
        $architectJson["tasks"][$idx]["requirement_ids"] = $remapped;
        // phase3_tasks.requirement_ids_json is the column my_tasks.php
        // actually reads for the student-facing traceability line -- must
        // stay in sync with architect_json's copy, same discipline as the
        // acceptance upgrade below. Only fills it when currently NULL/empty
        // on the real row, matched against the row's OWN existing value,
        // not the (possibly stale) architect_json copy.
        $rowIdx = null;
        foreach ($taskRows as $ri => $tr) { if ($tr["task_code"] === $code) { $rowIdx = $ri; break; } }
        if ($rowIdx !== null) {
          $currentReqIds = json_decode($taskRows[$rowIdx]["requirement_ids_json"] ?? "[]", true);
          if (empty($currentReqIds)) $requirementIdUpdates[$code] = $remapped;
        }
      }
    }

    $currentAcc = $architectJson["tasks"][$idx]["acceptance"] ?? [];
    if (phase3_is_placeholder_acceptance(is_array($currentAcc) ? $currentAcc : [])) {
      $newAcc = is_array($detail["acceptance"] ?? null)
        ? array_values(array_filter(array_map("strval", $detail["acceptance"]), fn($x) => trim($x) !== ""))
        : [];
      if ($newAcc && !phase3_is_placeholder_acceptance($newAcc)) {
        $architectJson["tasks"][$idx]["acceptance"] = $newAcc;
        $acceptanceUpdates[$code] = $newAcc;
      }
    }
  }

  foreach (["business_context", "architecture", "data_model", "api_spec", "ui_flows", "testing_strategy"] as $key) {
    if (empty($architectJson[$key]) && !empty($result[$key])) {
      $architectJson[$key] = $result[$key];
    }
  }
  if (!empty($normalizedReqs)) {
    $architectJson["security_requirements"] = phase3_compute_security_requirements($normalizedReqs);
  }
  if (!empty($architectJson["architecture"])) {
    $architectJson["project_map"] = phase3_compute_project_map($architectJson["architecture"]);
  }
  if (empty($architectJson["architect"]["analysis"]) && !empty($result["analysis"])) {
    $architectJson["architect"]["analysis"] = $result["analysis"];
  }
  if (empty($architectJson["architect"]["modules"])) {
    $architectJson["architect"]["modules"] = phase3_compute_modules_backfill($fixedTasks);
  }
  if (empty($architectJson["team_structure"])) {
    $architectJson["team_structure"] = phase3_compute_team_structure($rolesNeeded, $fixedTasks);
  }

  } // close: result ok=true
  } // close: ai call ok
  } // close: needsSystemEnrichment

  if ($abortedThisProject) { continue; }

  // ---- Phase 2: per-task cross-referencing (testing_instructions,
  // related_architecture/data_entities/apis/security, scope_boundaries,
  // assumptions) via the EXISTING, unmodified /phase3/task_relevance
  // endpoint -- exactly the same call architect.php already makes for a
  // fresh project's "full relevance" pass, just pointed at this project's
  // now-populated System-level data and its own FIXED tasks. Never touches
  // task_code/role_key/dependencies (task_relevance doesn't return them).
  // Runs independently of Phase 1's own idempotency check, so a project
  // that already had System-level content (or got it just above) but is
  // still missing this cross-referencing still gets it.
  $tasksNeedRelevance = false;
  foreach (($architectJson["tasks"] ?? []) as $t) {
    if (empty($t["testing_instructions"]) && empty($t["related_architecture"]) && empty($t["related_data_entities"]) && empty($t["related_apis"])) {
      $tasksNeedRelevance = true;
      break;
    }
  }
  $hasRelevanceSignal = !empty($architectJson["architecture"]["components"])
    || !empty($architectJson["data_model"]["entities"])
    || !empty($architectJson["api_spec"]["endpoints"])
    || !empty($architectJson["security_requirements"]["requirements"]);

  if (!$tasksNeedRelevance) {
    echo "  Task relevance (testing_instructions/related_*) already present -- skipping /phase3/task_relevance.\n";
  } elseif (!$hasRelevanceSignal) {
    echo "  No architecture/data_model/api_spec/security_requirements to cross-reference against -- skipping /phase3/task_relevance.\n";
  } else {
    echo "  Calling /phase3/task_relevance (existing, unmodified endpoint) for per-task testing/related content...\n";
    $condensedForRelevance = array_map(fn($t) => [
      "task_code" => $t["task_code"], "description" => $t["description"],
      "context" => $architectJson["tasks"][$existingTasksByCode[$t["task_code"]]]["context"] ?? "",
      "skills" => $t["skills"],
    ], $fixedTasks);
    $relAi = phase3_backfill_ai_call("/phase3/task_relevance", [
      "tasks" => $condensedForRelevance,
      "roles_needed" => [], // single role per task already fixed -- never ask this call to reclassify roles
      "architecture" => $architectJson["architecture"] ?? [],
      "data_model" => $architectJson["data_model"] ?? [],
      "api_spec" => $architectJson["api_spec"] ?? [],
      "security_requirements" => $architectJson["security_requirements"] ?? [],
      "requirements" => [], // requirement linking already handled by Phase 1 / requirement_ids
    ], 500);

    if ($relAi["ok"] && is_array($relAi["json"]["task_relevance"] ?? null)) {
      $relevanceByCode = $relAi["json"]["task_relevance"];
      foreach ($fixedTasks as $t) {
        $code = $t["task_code"];
        $idx = $existingTasksByCode[$code] ?? null;
        $rel = is_array($relevanceByCode[$code] ?? null) ? $relevanceByCode[$code] : null;
        if ($idx === null || $rel === null) continue;
        foreach (["testing_instructions", "scope_boundaries", "assumptions"] as $field) {
          $val = $rel[$field] ?? null;
          if (is_array($val) && $val && empty($architectJson["tasks"][$idx][$field])) {
            $architectJson["tasks"][$idx][$field] = array_values(array_map("strval", $val));
          }
        }
        foreach (["relevant_architecture" => "related_architecture", "relevant_data_entities" => "related_data_entities", "relevant_apis" => "related_apis", "relevant_security" => "related_security"] as $srcField => $destField) {
          $val = $rel[$srcField] ?? null;
          if (is_array($val) && $val && empty($architectJson["tasks"][$idx][$destField])) {
            $architectJson["tasks"][$idx][$destField] = $val;
          }
        }
      }
      echo "  task_relevance applied to " . count(array_intersect_key($relevanceByCode, $existingTasksByCode)) . " task(s).\n";
    } else {
      echo "  NOTE: /phase3/task_relevance call did not return usable data -- System-level enrichment above is unaffected, task-level testing/related content simply stays as-is for this run.\n";
    }
  }

  // ---- SAFETY CHECK: task identity (code/role_key/dependencies) untouched,
  //      and no task added/removed -- must hold before ANY write happens. ----
  $identityOk = true;
  foreach ($beforeIdentity as $b) {
    $found = null;
    foreach (($architectJson["tasks"] ?? []) as $t) {
      if (($t["task_code"] ?? null) === $b["task_code"]) { $found = $t; break; }
    }
    if (!$found || ($found["role_key"] ?? null) !== $b["role_key"]) { $identityOk = false; break; }
    if (json_encode($found["dependencies"] ?? []) !== json_encode($b["dependencies"])) { $identityOk = false; break; }
  }
  $beforeCodes = array_column($beforeIdentity, "task_code"); sort($beforeCodes);
  $afterCodes = array_column($architectJson["tasks"] ?? [], "task_code"); sort($afterCodes);
  if ($beforeCodes !== $afterCodes) $identityOk = false;

  if (!$identityOk) {
    echo "  ABORT (safety check failed): task identity would change -- nothing written for this project.\n";
    continue;
  }

  echo "  requirements to insert (" . count($normalizedReqs) . "):\n";
  foreach ($normalizedReqs as $r) echo "    [{$r["key"]}] ({$r["type"]}, {$r["source"]}) {$r["title"]}\n";

  $systemKeysAdded = array_values(array_filter(
    ["business_context", "architecture", "data_model", "api_spec", "ui_flows", "testing_strategy", "security_requirements", "project_map"],
    fn($k) => !empty($architectJson[$k])
  ));
  echo "  system-level keys present after merge: " . implode(", ", $systemKeysAdded) . "\n";
  echo "  modules: " . count($architectJson["architect"]["modules"] ?? []) . " | team_structure roles: " . count($architectJson["team_structure"]["roles"] ?? []) . "\n";

  foreach ($fixedTasks as $t) {
    $code = $t["task_code"];
    $idx = $existingTasksByCode[$code];
    $enriched = $architectJson["tasks"][$idx];
    $fields = array_values(array_filter(
      ["context", "steps", "files_components", "inputs", "outputs", "technical_requirements", "deliverables", "definition_of_done"],
      fn($f) => !empty($enriched[$f])
    ));
    echo "  task {$code}: detail fields = [" . implode(",", $fields) . "]"
       . (isset($acceptanceUpdates[$code]) ? " | acceptance UPGRADED (" . count($acceptanceUpdates[$code]) . " items, was placeholder)" : " | acceptance unchanged")
       . (isset($requirementIdUpdates[$code]) ? " | requirement_ids FILLED (" . implode(",", $requirementIdUpdates[$code]) . ")" : "")
       . "\n";
  }

  if ($APPLY) {
    $newArchitectJson = json_encode($architectJson, JSON_UNESCAPED_UNICODE);
    $up = $conn->prepare("UPDATE partner_phase3_projects SET architect_json=? WHERE id=?");
    $up->bind_param("si", $newArchitectJson, $projectId);
    $up->execute();

    if ($normalizedReqs) {
      $insReq = $conn->prepare("
        INSERT INTO phase3_project_requirements
        (project_id, requirement_key, req_type, title, description, source, display_order)
        VALUES (?,?,?,?,?,?,?)
      ");
      foreach ($normalizedReqs as $i => $r) {
        $reqKey = $r["key"]; $reqType = $r["type"]; $reqTitle = $r["title"]; $reqDesc = $r["description"]; $reqSource = $r["source"]; $order = $i;
        $insReq->bind_param("isssssi", $projectId, $reqKey, $reqType, $reqTitle, $reqDesc, $reqSource, $order);
        $insReq->execute();
      }
    }

    foreach ($acceptanceUpdates as $code => $newAcc) {
      $accJson = json_encode($newAcc, JSON_UNESCAPED_UNICODE);
      $upT = $conn->prepare("UPDATE phase3_tasks SET acceptance_json=? WHERE project_id=? AND task_code=?");
      $upT->bind_param("sis", $accJson, $projectId, $code);
      $upT->execute();
    }

    foreach ($requirementIdUpdates as $code => $reqIds) {
      $reqIdsJson = json_encode($reqIds, JSON_UNESCAPED_UNICODE);
      $upR = $conn->prepare("UPDATE phase3_tasks SET requirement_ids_json=? WHERE project_id=? AND task_code=? AND (requirement_ids_json IS NULL OR requirement_ids_json='[]')");
      $upR->bind_param("sis", $reqIdsJson, $projectId, $code);
      $upR->execute();
    }

    $afterAssignments = (int)$conn->query("SELECT COUNT(*) c FROM phase3_task_assignments WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];
    $afterSubmissions = (int)$conn->query("SELECT COUNT(*) c FROM phase3_task_submissions WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];
    $afterReviews = (int)$conn->query("SELECT COUNT(*) c FROM phase3_partner_reviews WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];
    $afterTaskCount = (int)$conn->query("SELECT COUNT(*) c FROM phase3_tasks WHERE project_id=" . (int)$projectId)->fetch_assoc()["c"];
    $ok = ($afterAssignments === $beforeAssignments) && ($afterSubmissions === $beforeSubmissions)
        && ($afterReviews === $beforeReviews) && ($afterTaskCount === count($taskRows));

    echo "  WRITTEN. Post-write check: assignments {$beforeAssignments}->{$afterAssignments}, "
       . "submissions {$beforeSubmissions}->{$afterSubmissions}, reviews {$beforeReviews}->{$afterReviews}, "
       . "task_count=" . $afterTaskCount . " " . ($ok ? "[OK]" : "[MISMATCH -- INVESTIGATE]") . "\n";
  } else {
    echo "  (dry run -- not written)\n";
  }
}

echo "\n" . str_repeat("=", 70) . "\nDone.\n";
