<?php
/**
 * utbn-backend/tools/phase3_protected_work_report.php
 *
 * Stage 1 (D1/D3, APPROVED) -- READ-ONLY report. CLI only. Never writes.
 *
 *   C:\xampp\php\php.exe tools\phase3_protected_work_report.php [--json]
 *
 * 1. Per Phase 3 project: does it hold protected work (the exact
 *    phase3_find_protected_work() definition that Auto Assign, the Task
 *    Architect and Convert to QOYN now enforce)? Those workflows refuse to run
 *    on such a project.
 * 2. Every CURRENT assignment checked against TODAY's role gate -- the
 *    unmodified ai-service matching_engine.is_role_compatible(), fed the same
 *    role fields match.php sends (user_selected_path -> learning_paths.role_key,
 *    rank-1 student_interest_roles -> career_roles.role_key, lower/trim like
 *    phase3_normalize_role_key()). Nothing is re-implemented here.
 *    An incompatible assignment is NOT changed, NOT grandfathered and NOT
 *    reassigned: it is listed so the company/admin can decide (D3).
 *      - "preserved (reviewed/protected)": its work is protected, kept as-is.
 *      - "needs decision (unreviewed)": not yet protected work; a later
 *        approved step decides what happens to it.
 * 3. Phase 3 teams/members still ACTIVE whose project no longer exists
 *    (the project 53 class of orphan; see
 *    db/migrations/2026_phase3_orphan_team_close.php).
 *
 * Output contains ids, codes, statuses and role keys only -- no names.
 */
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }

require_once __DIR__ . "/../lib/db_credentials.php";
require_once __DIR__ . "/../api/phase3/team_lib.php";
mysqli_report(MYSQLI_REPORT_OFF);

$asJson = in_array("--json", $argv, true);
$creds = qoyne_load_db_credentials();
if ($creds === null) { fwrite(STDERR, "DB credentials missing\n"); exit(2); }
$conn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $creds["dbname"], $creds["port"]);
if ($conn->connect_error) { fwrite(STDERR, "DB connection failed\n"); exit(2); }
$conn->set_charset("utf8mb4");
// Belt and braces: this session cannot write even by mistake.
$conn->query("SET SESSION TRANSACTION READ ONLY");
$conn->query("START TRANSACTION READ ONLY");

$report = ["database" => $creds["dbname"], "projects" => [], "gate_audit" => [], "orphan_active_teams" => []];

// 1. protected work per project
$projects = $conn->query("SELECT id, status FROM partner_phase3_projects ORDER BY id")->fetch_all(MYSQLI_ASSOC);
foreach ($projects as $p) {
  $pw = phase3_find_protected_work($conn, (int)$p["id"]);
  $report["projects"][] = [
    "project_id" => (int)$p["id"],
    "status" => $p["status"],
    "guarded_workflows_refused" => $pw["protected"],
    "check_ok" => $pw["check_ok"],
    "counts" => $pw["counts"],
    "protected_tasks" => $pw["tasks"],
  ];
}

// 2. current assignments vs today's gate (unmodified matching_engine)
$rows = $conn->query("
  SELECT a.project_id, a.task_id, a.task_code, a.student_id, a.status AS assignment_status,
         t.status AS task_status, t.role_key AS task_role_key,
         lp.role_key AS selected_path_role_key, cr_interest.role_key AS selected_role_key
  FROM phase3_task_assignments a
  JOIN phase3_tasks t ON t.id = a.task_id
  LEFT JOIN user_selected_path usp ON usp.user_id = a.student_id
  LEFT JOIN learning_paths lp ON lp.id = usp.path_id
  LEFT JOIN student_interest_roles sir ON sir.student_id = a.student_id AND sir.rank_position = 1
  LEFT JOIN career_roles cr_interest ON cr_interest.id = sir.role_id
  ORDER BY a.project_id, a.task_id, a.student_id
")->fetch_all(MYSQLI_ASSOC);

$norm = fn($v) => strtolower(trim((string)$v));
$pairs = [];
foreach ($rows as $r) {
  $pairs[] = [
    "student" => ["selected_path_role_key" => $norm($r["selected_path_role_key"]), "selected_role_key" => $norm($r["selected_role_key"])],
    "task" => ["role_key" => $norm($r["task_role_key"])],
  ];
}
$verdicts = phase3_report_gate_verdicts($pairs);
if ($verdicts === null) { fwrite(STDERR, "Could not run matching_engine.is_role_compatible (python)\n"); exit(3); }

$protectedProjects = [];
foreach ($report["projects"] as $p) if ($p["guarded_workflows_refused"]) $protectedProjects[$p["project_id"]] = true;
$protectedAssign = ["WAITING_COMPANY_REVIEW", "REVIEWED", "SELECTED", "NOT_SELECTED"];
$protectedTask = ["SUBMITTED", "REVIEWED", "GRADED", "SELECTED", "NOT_SELECTED"];
foreach ($rows as $i => $r) {
  if ($verdicts[$i]) continue;
  $workProtected = in_array(strtoupper(trim((string)$r["assignment_status"])), $protectedAssign, true)
                || in_array(strtoupper(trim((string)$r["task_status"])), $protectedTask, true);
  $report["gate_audit"][] = [
    "project_id" => (int)$r["project_id"],
    "task_id" => (int)$r["task_id"],
    "task_code" => $r["task_code"],
    "task_role_key" => $r["task_role_key"],
    "task_status" => $r["task_status"],
    "assignment_status" => $r["assignment_status"],
    "student_id" => (int)$r["student_id"],
    "student_path_role_key" => $r["selected_path_role_key"],
    "student_interest_role_key" => $r["selected_role_key"],
    "passes_current_gate" => false,
    "handling" => $workProtected ? "preserved (reviewed/protected work) -- not reassigned, not counted as eligible for new work"
                                 : "needs decision (unreviewed) -- reported only; not changed, not grandfathered, not reassigned",
    "project_reruns_blocked" => isset($protectedProjects[(int)$r["project_id"]]),
  ];
}

// 3. ACTIVE teams/members whose project no longer exists
$report["orphan_active_teams"] = $conn->query("
  SELECT t.id AS team_id, t.project_id, t.status AS team_status,
         m.id AS member_row_id, m.student_id, m.member_status
  FROM phase3_teams t
  LEFT JOIN partner_phase3_projects p ON p.id = t.project_id
  LEFT JOIN phase3_team_members m ON m.team_id = t.id
  WHERE p.id IS NULL AND UPPER(TRIM(t.status)) = 'ACTIVE'
  ORDER BY t.id, m.id
")->fetch_all(MYSQLI_ASSOC);

$conn->query("ROLLBACK");

if ($asJson) { echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n"; exit(0); }

echo "Phase 3 protected-work report (READ-ONLY) -- database {$report["database"]}\n\n";
echo "1) Projects where Auto Assign / Task regeneration / Convert to QOYN are refused:\n";
$n = 0;
foreach ($report["projects"] as $p) {
  if (!$p["guarded_workflows_refused"]) continue;
  $n++;
  $c = [];
  foreach ($p["counts"] as $k => $v) if ($v) $c[] = "{$k}={$v}";
  echo "   project {$p["project_id"]} ({$p["status"]}): " . implode(", ", $c) . ($p["check_ok"] ? "" : "  [CHECK FAILED -> refused]") . "\n";
  foreach ($p["protected_tasks"] as $t) {
    echo "      task {$t["task_id"]} {$t["task_code"]}: task=" . ($t["task_status"] ?? "-") . " assignment=" . ($t["assignment_status"] ?? "-") . "\n";
  }
}
if (!$n) echo "   (none)\n";
echo "\n2) Current assignments that FAIL today's role gate (not changed; listed for decision):\n";
if (!$report["gate_audit"]) echo "   (none)\n";
foreach ($report["gate_audit"] as $g) {
  echo "   project {$g["project_id"]} task {$g["task_id"]} {$g["task_code"]} (role {$g["task_role_key"]}, task={$g["task_status"]}, assignment={$g["assignment_status"]})"
     . " student {$g["student_id"]} path={$g["student_path_role_key"]} interest=" . ($g["student_interest_role_key"] ?? "-") . "\n"
     . "      -> {$g["handling"]}" . ($g["project_reruns_blocked"] ? "; project re-runs blocked" : "") . "\n";
}
echo "\n3) ACTIVE Phase 3 teams whose project no longer exists:\n";
if (!$report["orphan_active_teams"]) echo "   (none)\n";
foreach ($report["orphan_active_teams"] as $o) {
  echo "   team {$o["team_id"]} (project {$o["project_id"]}, status {$o["team_status"]}) member row " . ($o["member_row_id"] ?? "-")
     . " student " . ($o["student_id"] ?? "-") . " ({$o["member_status"]})\n";
}

/**
 * Runs the UNMODIFIED ai-service matching_engine.is_role_compatible() on each
 * {student, task} pair. Returns a bool per pair (same order), or null on failure.
 */
function phase3_report_gate_verdicts(array $pairs): ?array {
  if (!$pairs) return [];
  $python = getenv("PYTHON_BIN") ?: "python";
  $aiDir = realpath(__DIR__ . "/../ai-service");
  $code = "import sys, json; sys.path.insert(0, sys.argv[1]);"
        . "from services.matching_engine import is_role_compatible;"
        . "p = json.load(sys.stdin);"
        . "print(json.dumps([bool(is_role_compatible(x['student'], x['task'])) for x in p]))";
  $proc = proc_open([$python, "-c", $code, $aiDir], [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pipes);
  if (!is_resource($proc)) return null;
  fwrite($pipes[0], json_encode($pairs));
  fclose($pipes[0]);
  $out = stream_get_contents($pipes[1]);
  $err = stream_get_contents($pipes[2]);
  fclose($pipes[1]); fclose($pipes[2]);
  if (proc_close($proc) !== 0) { fwrite(STDERR, $err); return null; }
  $v = json_decode(trim($out), true);
  return (is_array($v) && count($v) === count($pairs)) ? $v : null;
}
