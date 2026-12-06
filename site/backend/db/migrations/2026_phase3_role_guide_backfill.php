<?php
// utbn-backend/db/migrations/2026_phase3_role_guide_backfill.php
//
// ONE-TIME, CLI-ONLY data backfill. NOT an HTTP endpoint, not part of the
// live Phase 3 pipeline, not called by any other file.
//
// Problem: architect.php's Role Guide feature (phase3_ensure_role_guide_fields()
// -- responsibility/must_understand/not_responsible_for/work_affects on
// each roles_needed[] entry) only runs during a fresh /phase3/architect
// call. Projects generated before that feature existed have roles_needed
// entries with only role_key/role_name/why -- so a currently-visible
// student on one of those older projects never sees a Role Guide, not
// because of a rendering bug, but because the persisted data predates the
// feature (diagnosed and confirmed in a prior turn: Project 11's
// architect_json has exactly this shape).
//
// This script backfills those 4 fields into ALREADY-PERSISTED projects,
// without calling any AI, without touching anything else in each
// project's architect_json, using the EXACT SAME deterministic functions
// architect.php itself uses for a fresh regeneration (copied verbatim
// below -- this script never imports architect.php directly, since that
// file is a full HTTP endpoint with top-level side-effecting code
// (session_start, POST parsing, auth) that would fire the moment it's
// included from a CLI context).
//
// Scope, deliberately narrow:
//   - Only projects whose status is one my_tasks.php actually serves to
//     students (MATCHED/PUBLISHED/REVIEWING/FINAL) -- the same
//     reachability definition already used to diagnose this.
//   - Only $architect_json["architect"]["roles_needed"][*]'s 4 new fields.
//     Every other key, at every level of the JSON blob (team_structure,
//     tasks, requirements, business_context, architecture, ...), and
//     every other column on the row (tasks_json, match_json, status,
//     approved_at, ...), is left completely untouched.
//   - Only fields that are missing/empty are filled in -- an already-
//     populated field (shouldn't exist yet on any current project, but
//     defensive anyway) is never overwritten.
//   - phase3_tasks, phase3_task_assignments, phase3_teams,
//     phase3_team_members are never read or written by this script.
//
// Usage:
//   php 2026_phase3_role_guide_backfill.php            (dry run -- default, no DB write)
//   php 2026_phase3_role_guide_backfill.php --apply     (performs the UPDATE)
//
// Safe to re-run: any project whose roles already have all 4 fields is
// reported as "already complete, skipped" and never touched again.

if (php_sapi_name() !== "cli") {
  http_response_code(403);
  echo "This is a CLI-only one-time migration script.\n";
  exit(1);
}

require_once __DIR__ . "/../../config/db.php";

$APPLY = in_array("--apply", $argv, true);

/* =========================================================================
 * Copied VERBATIM from api/phase3/architect.php (same functions the live
 * pipeline uses for a fresh regeneration) -- not reimplemented, not
 * altered. If architect.php's versions ever change, resync this block.
 * ========================================================================= */

function phase3_strip_responsible_for_prefix(string $s): string {
  return (string)preg_replace('/^\s*responsible for\s+/i', '', trim($s));
}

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

function phase3_role_guide_fallback(array $role, array $otherRoles, string $projectTitle, string $projectDescription): array {
  $roleName = (string)($role["role_name"] !== "" ? $role["role_name"] : $role["role_key"]);
  $why = trim((string)($role["why"] ?? ""));
  $titleTrim = trim($projectTitle);
  $descTrim = trim($projectDescription);
  $descSnippet = mb_substr($descTrim, 0, 160) . (mb_strlen($descTrim) > 160 ? "..." : "");

  $whyBody = phase3_strip_responsible_for_prefix($why);
  $responsibility = "As the {$roleName} on this project" . ($titleTrim !== "" ? " (\"{$titleTrim}\")" : "") . ", you are responsible for "
    . ($whyBody !== "" ? $whyBody : "the technical responsibility this role was proposed for.");
  if ($descSnippet !== "") {
    $responsibility .= " This directly supports the project's goal: {$descSnippet}";
  }

  $mustUnderstand = phase3_split_why_into_phrases($why);
  if (!$mustUnderstand) {
    $mustUnderstand = ["{$roleName}'s core technical responsibility on this project"];
  }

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

function phase3_validate_role_guide(array $roles): array {
  $issues = [];
  foreach ($roles as $r) {
    $roleKey = (string)($r["role_key"] ?? "");
    if (trim((string)($r["responsibility"] ?? "")) === "") {
      $issues[] = "{$roleKey}: empty responsibility";
    }
    foreach (["must_understand", "not_responsible_for", "work_affects"] as $field) {
      if (empty($r[$field]) || !is_array($r[$field])) {
        $issues[] = "{$roleKey}: {$field} has no real elements";
      }
    }
  }
  return $issues;
}

/* =========================================================================
 * Migration
 * ========================================================================= */

echo $APPLY ? "MODE: APPLY (will write to DB)\n" : "MODE: DRY RUN (no DB write -- pass --apply to write)\n";
echo str_repeat("=", 70) . "\n";

// Same reachability definition my_tasks.php uses to decide whether a
// student can ever see a project -- this IS "student-visible projects".
$res = $conn->query("
  SELECT id, capstone_title, capstone_description, architect_json
  FROM partner_phase3_projects
  WHERE status IN ('MATCHED','PUBLISHED','REVIEWING','FINAL')
  ORDER BY id
");

$totalProjects = 0;
$totalUpdated = 0;
$totalSkippedComplete = 0;
$totalSkippedError = 0;

while ($row = $res->fetch_assoc()) {
  $totalProjects++;
  $projectId = (int)$row["id"];
  $title = (string)$row["capstone_title"];
  $description = (string)$row["capstone_description"];

  echo "\n--- Project {$projectId}: \"{$title}\" ---\n";

  $architectJson = json_decode($row["architect_json"] ?? "", true);
  if (json_last_error() !== JSON_ERROR_NONE) {
    echo "  SKIP (error): architect_json failed to decode: " . json_last_error_msg() . "\n";
    $totalSkippedError++;
    continue;
  }
  if (!isset($architectJson["architect"]["roles_needed"]) || !is_array($architectJson["architect"]["roles_needed"])) {
    echo "  SKIP (error): no architect.roles_needed array found\n";
    $totalSkippedError++;
    continue;
  }

  $originalRoles = $architectJson["architect"]["roles_needed"];
  $originalRoleKeys = array_map(fn($r) => $r["role_key"] ?? "", $originalRoles);

  $needsAny = false;
  foreach ($originalRoles as $r) {
    if (trim((string)($r["responsibility"] ?? "")) === "" || empty($r["must_understand"]) || empty($r["not_responsible_for"]) || empty($r["work_affects"])) {
      $needsAny = true;
      break;
    }
  }

  if (!$needsAny) {
    echo "  Already complete -- skipped, nothing to do.\n";
    $totalSkippedComplete++;
    continue;
  }

  $filledRoles = phase3_ensure_role_guide_fields($originalRoles, $title, $description);

  // Safety assertions -- must hold before this project is ever written.
  $filledRoleKeys = array_map(fn($r) => $r["role_key"] ?? "", $filledRoles);
  if ($filledRoleKeys !== $originalRoleKeys) {
    echo "  SKIP (safety check failed): role_key list changed (" . implode(",", $originalRoleKeys) . " -> " . implode(",", $filledRoleKeys) . ")\n";
    $totalSkippedError++;
    continue;
  }
  $roleKeyChanged = false;
  foreach ($filledRoles as $i => $r) {
    foreach (["role_key", "role_name", "why"] as $preserveField) {
      if (($r[$preserveField] ?? null) !== ($originalRoles[$i][$preserveField] ?? null)) {
        $roleKeyChanged = true;
      }
    }
  }
  if ($roleKeyChanged) {
    echo "  SKIP (safety check failed): role_key/role_name/why would be altered -- refusing to write\n";
    $totalSkippedError++;
    continue;
  }

  $issues = phase3_validate_role_guide($filledRoles);
  if ($issues) {
    echo "  SKIP (validation failed after backfill): " . implode(" | ", $issues) . "\n";
    $totalSkippedError++;
    continue;
  }

  foreach ($filledRoles as $i => $r) {
    $before = $originalRoles[$i];
    $changedFields = [];
    foreach (["responsibility", "must_understand", "not_responsible_for", "work_affects"] as $f) {
      $wasEmpty = trim((string)($before[$f] ?? "")) === "" && empty($before[$f]);
      if ($wasEmpty) $changedFields[] = $f;
    }
    echo "  role_key={$r["role_key"]} ({$r["role_name"]}) -- backfilling: " . implode(", ", $changedFields) . "\n";
    echo "    responsibility: " . mb_substr($r["responsibility"], 0, 100) . "...\n";
    echo "    must_understand: " . json_encode($r["must_understand"], JSON_UNESCAPED_UNICODE) . "\n";
    echo "    not_responsible_for: " . json_encode(array_map(fn($x) => mb_substr($x, 0, 60) . "...", $r["not_responsible_for"]), JSON_UNESCAPED_UNICODE) . "\n";
    echo "    work_affects: " . json_encode($r["work_affects"], JSON_UNESCAPED_UNICODE) . "\n";
  }

  $architectJson["architect"]["roles_needed"] = $filledRoles;
  $newJson = json_encode($architectJson, JSON_UNESCAPED_UNICODE);

  if ($APPLY) {
    $up = $conn->prepare("UPDATE partner_phase3_projects SET architect_json=? WHERE id=?");
    $up->bind_param("si", $newJson, $projectId);
    $up->execute();
    if ($up->affected_rows >= 0 && !$conn->error) {
      echo "  WRITTEN.\n";
      $totalUpdated++;
    } else {
      echo "  WRITE FAILED: " . $conn->error . "\n";
      $totalSkippedError++;
    }
    $up->close();
  } else {
    echo "  (dry run -- not written)\n";
    $totalUpdated++; // counted as "would update"
  }
}

echo "\n" . str_repeat("=", 70) . "\n";
echo "Projects scanned: {$totalProjects}\n";
echo ($APPLY ? "Updated: " : "Would update: ") . "{$totalUpdated}\n";
echo "Already complete (skipped): {$totalSkippedComplete}\n";
echo "Skipped due to error/safety check: {$totalSkippedError}\n";
