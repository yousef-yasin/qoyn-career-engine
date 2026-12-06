<?php
/**
 * utbn-backend/lib/phase3_role_keys.php
 *
 * Shared, small role-key normalization for anything that produces Phase 3
 * work assigned to a student. QOYN's real, matchable student roles are
 * exactly the 4 career_roles/learning_paths rows verified live:
 * fullstack, ml_engineer, pentester, algorithm_engineer (see
 * api/phase3/architect.php's own normalize_role_key(), which this mirrors
 * for the same 4-role set so an AI-proposed role -- from either the
 * existing single-shot architect pipeline or Luma's own agents -- always
 * lands on a role matching_engine.py and phase3_team_members.role_key
 * actually understand). architect.php's own function is left untouched
 * (a large, working, already-tested file); this is a fresh, independent
 * copy of just the mapping table so Luma's new code has a reusable,
 * non-duplicative home for it rather than redefining the map inline at
 * every call site.
 */

function qoyneP3_normalize_role_key(string $rk): string {
  $rk = strtolower(trim($rk));
  $rk = preg_replace('/[^a-z0-9_]+/', '_', $rk) ?? $rk;

  static $map = [
    "backend_developer" => "fullstack",
    "frontend_developer" => "fullstack",
    "full_stack_developer" => "fullstack",
    "fullstack_developer" => "fullstack",
    "web_developer" => "fullstack",
    "software_engineer" => "fullstack",

    "data_scientist" => "ml_engineer",
    "data_analyst" => "ml_engineer",
    "machine_learning" => "ml_engineer",
    "machine_learning_engineer" => "ml_engineer",
    "ml_engineer" => "ml_engineer",
    "machine_learning_specialist" => "ml_engineer",
    "ai_engineer" => "ml_engineer",

    "algorithmic_analyst" => "algorithm_engineer",
    "algorithm_engineer" => "algorithm_engineer",
    "algorithm_specialist" => "algorithm_engineer",

    "security_specialist" => "pentester",
    "security_engineer" => "pentester",
    "penetration_tester" => "pentester",
    "pentester" => "pentester",
    "security_tester" => "pentester",
    "cybersecurity_engineer" => "pentester",
  ];

  return $map[$rk] ?? $rk;
}

function qoyneP3_normalize_role_name(string $roleKey, string $fallbackName = ""): string {
  $roleKey = strtolower(trim($roleKey));
  static $map = [
    "fullstack" => "Fullstack Developer",
    "ml_engineer" => "Machine Learning Engineer",
    "algorithm_engineer" => "Algorithm Engineer",
    "pentester" => "Penetration Tester",
  ];
  return $map[$roleKey] ?? ($fallbackName !== "" ? $fallbackName : "Unknown Role");
}

/** The 4 real, matchable role_key values -- never invented beyond this set. */
function qoyneP3_valid_role_keys(): array {
  return ["fullstack", "ml_engineer", "algorithm_engineer", "pentester"];
}
