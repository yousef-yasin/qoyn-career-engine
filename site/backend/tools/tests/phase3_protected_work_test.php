<?php
/**
 * utbn-backend/tools/tests/phase3_protected_work_test.php
 *
 * Stage 1 (D1/D4/D5) tests:
 *   A. phase3_find_protected_work(): every protected category, a clean project,
 *      and fail-closed behaviour.
 *   B. The REAL endpoints api/phase3/match.php (Auto Assign) and
 *      api/phase3/architect.php (Task Architect), run as PHP processes: a
 *      project with protected work is refused with 409 PROTECTED_WORK_EXISTS
 *      and NOT ONE ROW of the database changes (no partial deletion); a clean
 *      project passes the guard.
 *   C. lib/luma_convert.php (Convert to QOYN): refused for protected work,
 *      same-version no-op unaffected, clean project still converts.
 *   D. Static order: each guard sits before the first destructive statement.
 *   E. db/migrations/2026_phase3_orphan_team_close.php: dry run, apply,
 *      idempotency, rollback, refusal on any unexpected state, and its effect
 *      on match.php's pool-exclusion clause.
 *
 *   C:\xampp\php\php.exe tools\tests\phase3_protected_work_test.php
 *
 * Safety (same pattern as tools/tests/luma_retry_test.php):
 *   - NEVER writes to the real database. Creates a throwaway database
 *     (PHASE3_TEST_DB, default utbn_db_luma_migration_test), copies only
 *     table STRUCTURES (CREATE TABLE ... LIKE), uses synthetic rows only, and
 *     drops it at the end. Refuses to run if it already exists.
 *   - The endpoints run in child processes whose DB credentials are replaced
 *     (auto_prepend_file) by the throwaway database's; the AI service URL is
 *     a closed local port, so no AI service is ever called.
 *   - The real database is only read (CHECKSUM TABLE) before and after, to
 *     prove it did not change.
 */
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }
require_once __DIR__ . "/../../lib/db_credentials.php";
require_once __DIR__ . "/../../api/phase3/team_lib.php";
require_once __DIR__ . "/../../lib/luma_convert.php";
mysqli_report(MYSQLI_REPORT_OFF);

$ROOT = realpath(__DIR__ . "/../..");
$creds = qoyne_load_db_credentials();
if ($creds === null) { fwrite(STDERR, "DB credentials missing\n"); exit(2); }
$realDb = $creds["dbname"];
$testDb = getenv("PHASE3_TEST_DB") ?: "utbn_db_luma_migration_test";
if ($testDb === $realDb) { fwrite(STDERR, "Refusing: test DB equals real DB\n"); exit(2); }

$admin = new mysqli($creds["host"], $creds["user"], $creds["pass"], $realDb, $creds["port"]);
$admin->set_charset("utf8mb4");
if ($admin->query("SHOW DATABASES LIKE '" . $admin->real_escape_string($testDb) . "'")->num_rows) {
  fwrite(STDERR, "Refusing: database {$testDb} already exists\n"); exit(2);
}

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $detail = ""): void {
  global $pass, $fail;
  if ($ok) { $pass++; echo "  PASS  {$name}\n"; } else { $fail++; echo "  FAIL  {$name}" . ($detail !== "" ? " -- {$detail}" : "") . "\n"; }
}

// ---------------------------------------------------------------- live baseline (read-only)
function live_checksums(mysqli $c): array {
  $out = [];
  $tables = array_column($c->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetch_all(), 0);
  foreach ($tables as $t) $out[$t] = $c->query("CHECKSUM TABLE `{$t}` EXTENDED")->fetch_assoc()["Checksum"];
  return $out;
}
$liveBefore = live_checksums($admin);

// ---------------------------------------------------------------- throwaway DB (structures only)
if (!$admin->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4")) { fwrite(STDERR, "CREATE DATABASE failed: {$admin->error}\n"); exit(2); }
$TMP = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "p3t_" . bin2hex(random_bytes(4));
mkdir($TMP . DIRECTORY_SEPARATOR . "sess", 0700, true);
register_shutdown_function(function () use ($admin, $testDb, $TMP) {
  $admin->query("DROP DATABASE IF EXISTS `{$testDb}`");
  foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($TMP, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
    $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
  }
  @rmdir($TMP);
  echo "\n(dropped throwaway database {$testDb})\n";
});
foreach (array_column($admin->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetch_all(), 0) as $t) {
  if (!$admin->query("CREATE TABLE `{$testDb}`.`{$t}` LIKE `{$realDb}`.`{$t}`")) { fwrite(STDERR, "CREATE TABLE {$t} failed\n"); exit(2); }
}
$conn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);
$conn->set_charset("utf8mb4");
if ($conn->query("SELECT DATABASE()")->fetch_row()[0] !== $testDb) { fwrite(STDERR, "Not on the test DB\n"); exit(2); }
$q = function (string $sql) use ($conn) { if (!$conn->query($sql)) { fwrite(STDERR, "fixture failed: {$conn->error}\n{$sql}\n"); exit(2); } };

// ---------------------------------------------------------------- synthetic fixtures
const COMPANY = 900; const PARTNER_USER = 900;
$q("INSERT INTO partners (id, company_name, email, partner_type, password_hash) VALUES (900, 'Test Co', 'p3t@test.invalid', 'company', 'x')");
$scenarios = [
  101 => ["clean (assigned only)",              false],
  102 => ["reviewed task + partner review",     true],
  103 => ["submitted task (awaiting review)",   true],
  104 => ["finalized team review only",         true],
  105 => ["selection outcome",                  true],
  106 => ["legacy GRADED task",                 true],
  107 => ["submission row only",                true],
  108 => ["partner review row only",            true],
];
foreach ($scenarios as $pid => [$label, $_]) {
  $q("INSERT INTO partner_phase3_projects (id, partner_user_id, company_id, capstone_title, capstone_description, status, approved_at)
      VALUES ({$pid}, " . PARTNER_USER . ", " . COMPANY . ", 'Test {$pid}', 'Synthetic', 'MATCHED', NOW())");
  $team = 9000 + $pid;
  $q("INSERT INTO phase3_teams (id, project_id, team_no, team_name, required_members, actual_members, status) VALUES ({$team}, {$pid}, 1, 'T', 2, 2, 'ACTIVE')");
  foreach ([1, 2] as $k) {
    $sid = 70000 + $pid * 10 + $k; $tid = $pid * 100 + $k;
    $q("INSERT INTO phase3_team_members (team_id, project_id, student_id, role_key, role_name, member_status) VALUES ({$team}, {$pid}, {$sid}, 'ml_engineer', 'ML', 'ACTIVE')");
    $q("INSERT INTO phase3_tasks (id, project_id, team_id, task_code, task_order, role_key, role_name, description, skills_json, assigned_user_id, status)
        VALUES ({$tid}, {$pid}, {$team}, 'ML_0{$k}', {$k}, 'ml_engineer', 'ML', 'd', '[\"python\"]', {$sid}, 'ASSIGNED')");
    $q("INSERT INTO phase3_task_assignments (project_id, task_id, task_code, student_id, match_score, reason, status) VALUES ({$pid}, {$tid}, 'ML_0{$k}', {$sid}, 0.5, 't', 'ASSIGNED')");
  }
}
$t = fn($pid) => $pid * 100 + 1; $s = fn($pid) => 70000 + $pid * 10 + 1;
$q("UPDATE phase3_tasks SET status='REVIEWED' WHERE id={$t(102)}");
$q("UPDATE phase3_task_assignments SET status='REVIEWED' WHERE task_id={$t(102)}");
$q("INSERT INTO phase3_partner_reviews (project_id, team_id, task_id, student_id, partner_id, rating, final_decision) VALUES (102, 9102, {$t(102)}, {$s(102)}, 900, 5, 'PASS')");
$q("UPDATE phase3_tasks SET status='SUBMITTED' WHERE id={$t(103)}");
$q("UPDATE phase3_task_assignments SET status='WAITING_COMPANY_REVIEW' WHERE task_id={$t(103)}");
$q("INSERT INTO phase3_task_submissions (project_id, team_id, task_id, student_id, selection_status, submitted_at) VALUES (103, 9103, {$t(103)}, {$s(103)}, 'PENDING', NOW())");
$q("INSERT INTO phase3_team_reviews (project_id, team_id, partner_id, avg_score, final_score, final_decision) VALUES (104, 9104, 900, 80, 82, 'PASS')");
$q("UPDATE phase3_tasks SET status='SELECTED' WHERE id={$t(105)}");
$q("UPDATE phase3_task_assignments SET status='SELECTED' WHERE task_id={$t(105)}");
$q("INSERT INTO phase3_task_submissions (id, project_id, team_id, task_id, student_id, selection_status, submitted_at) VALUES (5105, 105, 9105, {$t(105)}, {$s(105)}, 'SELECTED', NOW())");
$q("INSERT INTO phase3_task_selection (project_id, task_id, student_id, submission_id, selected_by_partner_id) VALUES (105, {$t(105)}, {$s(105)}, 5105, 900)");
$q("UPDATE phase3_tasks SET status='GRADED' WHERE id={$t(106)}");
$q("INSERT INTO phase3_task_submissions (project_id, team_id, task_id, student_id, selection_status, submitted_at) VALUES (107, 9107, {$t(107)}, {$s(107)}, 'PENDING', NOW())");
$q("INSERT INTO phase3_partner_reviews (project_id, team_id, task_id, student_id, partner_id, rating, final_decision) VALUES (108, 9108, {$t(108)}, {$s(108)}, 900, 4, 'PASS')");

function snapshot(mysqli $c): array {
  $out = [];
  foreach (array_column($c->query("SHOW TABLES")->fetch_all(), 0) as $tb) $out[$tb] = $c->query("CHECKSUM TABLE `{$tb}` EXTENDED")->fetch_assoc()["Checksum"];
  return $out;
}
function changed_tables(array $a, array $b): array { return array_keys(array_diff_assoc($b, $a) + array_diff_assoc($a, $b)); }

// ---------------------------------------------------------------- A. helper
echo "A. phase3_find_protected_work()\n";
foreach ($scenarios as $pid => [$label, $expect]) {
  $r = phase3_find_protected_work($conn, $pid);
  check("project {$pid} {$label}: protected=" . json_encode($expect), $r["check_ok"] && $r["protected"] === $expect, json_encode($r));
}
$r = phase3_find_protected_work($conn, 102);
check("protected task list names the reviewed task", count($r["tasks"]) === 1 && $r["tasks"][0]["task_status"] === "REVIEWED" && $r["tasks"][0]["assignment_status"] === "REVIEWED", json_encode($r["tasks"]));
check("unknown project is not protected", phase3_find_protected_work($conn, 999)["protected"] === false);
$q("UPDATE phase3_tasks SET status='reviewed' WHERE id={$t(106)}");
check("status match is case/space-insensitive", phase3_find_protected_work($conn, 106)["counts"]["tasks"] === 1);
$q("UPDATE phase3_tasks SET status='GRADED' WHERE id={$t(106)}");
$q("RENAME TABLE phase3_team_reviews TO phase3_team_reviews_hidden");
$r = phase3_find_protected_work($conn, 101);
[$code, $body] = phase3_protected_work_refusal($r, "Auto Assign");
check("fail-closed: a check that cannot run refuses (500 PROTECTION_CHECK_FAILED)", $r["protected"] && !$r["check_ok"] && $code === 500 && $body["error"] === "PROTECTION_CHECK_FAILED");
$q("RENAME TABLE phase3_team_reviews_hidden TO phase3_team_reviews");
[$code, $body] = phase3_protected_work_refusal(phase3_find_protected_work($conn, 102), "Auto Assign");
check("refusal is 409 PROTECTED_WORK_EXISTS with a message", $code === 409 && $body["error"] === "PROTECTED_WORK_EXISTS" && strpos($body["message"], "Nothing was changed") !== false);

// ---------------------------------------------------------------- B. real endpoints, child processes
$prepend = $TMP . DIRECTORY_SEPARATOR . "prepend.php";
file_put_contents($prepend, '<?php
function qoyne_load_db_credentials(): ?array { return json_decode((string)getenv("P3T_CREDS"), true); }
if (!function_exists("getallheaders")) { function getallheaders() { return []; } }
$__s = getenv("P3T_SESSION");
if ($__s) {
  session_save_path((string)getenv("P3T_SESSDIR"));
  session_id("p3t" . getmypid());
  session_start();
  $_SESSION = json_decode($__s, true);
  $_POST = json_decode((string)getenv("P3T_POST"), true) ?: [];
  $_SERVER["REQUEST_METHOD"] = "POST";
}
');
$childEnv = array_merge(getenv(), [
  "P3T_CREDS" => json_encode(array_merge($creds, ["dbname" => $testDb])),
  "P3T_SESSDIR" => $TMP . DIRECTORY_SEPARATOR . "sess",
  "AI_SERVICE_URL" => "http://127.0.0.1:9",           // closed port: no AI service is ever reached
]);
function run_php(string $script, array $args, array $env, ?array $post): array {
  global $prepend;
  $e = $env;
  if ($post !== null) {
    $e["P3T_SESSION"] = json_encode(["user_id" => PARTNER_USER, "role" => "partner", "email" => "p3t@test.invalid", "csrf_token" => "tok"]);
    $e["P3T_POST"] = json_encode($post + ["csrf_token" => "tok"]);
  }
  $cmd = array_merge([PHP_BINARY, "-d", "auto_prepend_file=" . $prepend, "-d", "display_errors=stderr", $script], $args);
  $p = proc_open($cmd, [1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pipes, null, $e);
  $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
  fclose($pipes[1]); fclose($pipes[2]);
  $rc = proc_close($p);
  return ["rc" => $rc, "out" => $out, "err" => $err, "json" => json_decode($out, true)];
}

echo "\nB. Real endpoints (Auto Assign = match.php, Task Architect = architect.php)\n";
foreach (["match.php" => "Auto Assign", "architect.php" => "Task regeneration"] as $ep => $action) {
  foreach ($scenarios as $pid => [$label, $expect]) {
    $before = snapshot($conn);
    $r = run_php("{$ROOT}/api/phase3/{$ep}", [], $childEnv, ["project_id" => (string)$pid]);
    $after = snapshot($conn);
    $err = $r["json"]["error"] ?? ("(no json) " . substr($r["out"] . $r["err"], 0, 200));
    $diff = changed_tables($before, $after);
    if ($expect) {
      check("{$ep} project {$pid} {$label}: refused PROTECTED_WORK_EXISTS, 0 rows changed",
            $err === "PROTECTED_WORK_EXISTS" && !$diff && strpos($r["json"]["message"] ?? "", $action) === 0,
            "error={$err} changed=" . json_encode($diff));
    } else {
      check("{$ep} project {$pid} {$label}: guard lets it through (it stops later, before any write: {$err}), 0 rows changed",
            $err !== "PROTECTED_WORK_EXISTS" && $err !== "PROTECTION_CHECK_FAILED" && !$diff,
            "error={$err} changed=" . json_encode($diff));
    }
  }
}

// ---------------------------------------------------------------- C. Convert to QOYN
echo "\nC. Convert to QOYN (lib/luma_convert.php)\n";
$bp = json_encode(["tasks" => [["task_code" => "LUMA_01", "description" => "Synthetic task", "role_key" => "ml_engineer", "role_name" => "ML"]],
                   "milestones" => [], "requirements" => [], "skills" => []]);
foreach ([102, 101] as $pid) {
  $st = $conn->prepare("INSERT INTO phase3_luma_blueprints (project_id, run_id, version, blueprint_json, compiled_markdown, status) VALUES (?, 1, 2, ?, '', 'final')");
  $st->bind_param("is", $pid, $bp); $st->execute();
}
$before = snapshot($conn);
[$code, $body] = qoyneP3_luma_convert_to_qoyn($conn, 102, PARTNER_USER);
check("convert new blueprint on protected project 102: 409 PROTECTED_WORK_EXISTS, 0 rows changed",
      $code === 409 && ($body["error"] ?? "") === "PROTECTED_WORK_EXISTS" && !changed_tables($before, snapshot($conn)), json_encode([$code, $body["error"] ?? null]));
$bpRow = $conn->query("SELECT id, version FROM phase3_luma_blueprints WHERE project_id=102")->fetch_assoc();
$hash = qoyneP3_luma_conversion_hash(102, (int)$bpRow["id"], (int)$bpRow["version"]);
$q("INSERT INTO phase3_luma_conversions (project_id, blueprint_id, blueprint_version, conversion_hash, status, tasks_created, created_by_user_id)
    VALUES (102, {$bpRow["id"]}, {$bpRow["version"]}, '{$hash}', 'completed', 1, 900)");
$before = snapshot($conn);
[$code, $body] = qoyneP3_luma_convert_to_qoyn($conn, 102, PARTNER_USER);
check("same-version re-click on protected project stays the existing no-op (200 already_converted, 0 rows changed)",
      $code === 200 && !empty($body["already_converted"]) && !changed_tables($before, snapshot($conn)), json_encode([$code, $body]));
[$code, $body] = qoyneP3_luma_convert_to_qoyn($conn, 101, PARTNER_USER);
$n = (int)$conn->query("SELECT COUNT(*) FROM phase3_tasks WHERE project_id=101 AND task_code='LUMA_01'")->fetch_row()[0];
check("clean project 101 still converts (200, task created in the throwaway DB)", $code === 200 && $n === 1, json_encode([$code, $body["error"] ?? null]));

// ---------------------------------------------------------------- D. static order of the guards
echo "\nD. Guard placement (before any destructive statement)\n";
function pos_all(string $src, string $needle): array { $o = []; $i = 0; while (($i = strpos($src, $needle, $i)) !== false) { $o[] = $i; $i++; } return $o; }
function first_write(string $src, int $from = 0): int {
  $m = PHP_INT_MAX;
  foreach (['prepare("DELETE', "prepare(\"\n  UPDATE", "prepare(\"\n    UPDATE", 'prepare("UPDATE', "prepare(\"\n  INSERT", "prepare(\"\n    INSERT", 'prepare("INSERT', 'prepare("DELETE ', "->begin_transaction("] as $n) {
    $p = strpos($src, $n, $from); if ($p !== false && $p < $m) $m = $p;
  }
  if (preg_match('/->prepare\(\s*"\s*(UPDATE|DELETE|INSERT)/', $src, $mm, PREG_OFFSET_CAPTURE, $from) && $mm[0][1] < $m) $m = $mm[0][1];
  return $m;
}
$src = str_replace("\r\n", "\n", file_get_contents("{$ROOT}/api/phase3/match.php"));
$g = pos_all($src, "phase3_find_protected_work(\$conn, \$project_id)");
$ai = strpos($src, "ai_post_json(");
check("match.php: guard #1 before the AI call and before any write", count($g) === 2 && $g[0] < $ai && $g[0] < first_write($src));
check("match.php: guard #2 after the AI call, before the first DELETE", $g[1] > $ai && $g[1] < first_write($src, $ai) && $g[1] < strpos($src, "DELETE cm"));
$src = str_replace("\r\n", "\n", file_get_contents("{$ROOT}/api/phase3/architect.php"));
$g = pos_all($src, "phase3_find_protected_work(\$conn, \$project_id)");
$entry = strpos($src, "\$project_id = (int)(\$_POST[\"project_id\"]");
$ai = strpos($src, "ai_post_json(", $entry);
$fw = first_write($src, $entry);
check("architect.php: guard #1 before the first AI call", count($g) === 2 && $g[0] > $entry && $g[0] < $ai);
check("architect.php: guard #2 before the first write (UPDATE project, DELETE tasks)", $g[1] < $fw && $fw < strpos($src, '$conn->prepare("DELETE FROM phase3_tasks'), "guard={$g[1]} first_write={$fw}");
$src = file_get_contents("{$ROOT}/lib/luma_convert.php");
$g = strpos($src, "phase3_find_protected_work(\$conn, \$projectId)");
check("luma_convert.php: guard after the no-op check, before begin_transaction and DELETE",
      $g !== false && $g > strpos($src, "already_converted") && $g < strpos($src, "\$conn->begin_transaction()") && $g < strpos($src, "DELETE FROM {\$table}"));

// ---------------------------------------------------------------- E. project 53 cleanup script
echo "\nE. Orphan cleanup script (throwaway DB only)\n";
$MIG = "{$ROOT}/db/migrations/2026_phase3_orphan_team_close.php";
$migEnv = $childEnv;
$migEnv["QOYN_MIGRATION_BACKUP_DIR"] = $TMP . DIRECTORY_SEPARATOR . "backups";
function seed_orphan(callable $q): void {
  $q("DELETE FROM phase3_teams WHERE id=34"); $q("DELETE FROM phase3_team_members WHERE team_id=34");
  $q("DELETE FROM partner_phase3_projects WHERE id=53");
  $q("INSERT INTO phase3_teams (id, project_id, team_no, team_name, required_members, actual_members, status) VALUES (34, 53, 1, 'T', 1, 1, 'active')");
  $q("INSERT INTO phase3_team_members (id, team_id, project_id, student_id, role_key, role_name, member_status) VALUES (73, 34, 53, 2, 'ml_engineer', 'ML Engineer', 'active')");
}
$q("INSERT INTO phase3_tasks (id, project_id, team_id, task_code, task_order, role_key, role_name, description, status) VALUES (343, 53, 34, 'T1', 1, 'ml_engineer', 'ML', 'd', 'OPEN')");
$q("INSERT INTO phase3_task_submissions (id, project_id, team_id, task_id, student_id, selection_status, submitted_at) VALUES (44, 53, 34, 343, 2, 'PENDING', NOW())");
$q("INSERT INTO phase3_task_selection (id, project_id, task_id, student_id, submission_id, selected_by_partner_id) VALUES (6, 53, 343, 2, 0, 0)");
$q("INSERT INTO phase3_team_reviews (id, project_id, team_id, partner_id, avg_score, final_score, final_decision) VALUES (21, 53, 34, 0, 85, 87.5, 'pass')");
seed_orphan($q);
$statuses = fn() => $conn->query("SELECT (SELECT status FROM phase3_teams WHERE id=34) t, (SELECT member_status FROM phase3_team_members WHERE id=73) m")->fetch_assoc();
$untouched = fn() => json_encode([
  $conn->query("SELECT * FROM phase3_tasks WHERE id=343")->fetch_assoc(), $conn->query("SELECT * FROM phase3_task_submissions WHERE id=44")->fetch_assoc(),
  $conn->query("SELECT * FROM phase3_task_selection WHERE id=6")->fetch_assoc(), $conn->query("SELECT * FROM phase3_team_reviews WHERE id=21")->fetch_assoc()]);
$work0 = $untouched();
// match.php's pool-exclusion clause, verbatim (other project id 20)
$blocked = fn() => (int)$conn->query("SELECT COUNT(*) FROM phase3_team_members m2 JOIN phase3_teams t2 ON t2.id = m2.team_id
   WHERE m2.student_id = 2 AND m2.project_id <> 20 AND m2.member_status = 'ACTIVE' AND t2.status = 'ACTIVE'")->fetch_row()[0] > 0;
check("before: student 2 is excluded from other pools ('active' matches 'ACTIVE')", $blocked());

$before = snapshot($conn);
$r = run_php($MIG, [], $migEnv, null);
check("dry run (default): exit 0, says DRY RUN, 0 rows changed", $r["rc"] === 0 && strpos($r["out"], "MODE: DRY RUN") !== false && !changed_tables($before, snapshot($conn)), $r["out"] . $r["err"]);
check("dry run reports the throwaway DB, not the live one", strpos($r["out"], "DATABASE: {$testDb}") !== false);

$r = run_php($MIG, ["--apply"], $migEnv, null);
$after = snapshot($conn);
check("apply: exit 0, both fields now ORPHANED", $r["rc"] === 0 && $statuses() == ["t" => "ORPHANED", "m" => "ORPHANED"], $r["out"] . $r["err"]);
check("apply: only phase3_teams and phase3_team_members changed", changed_tables($before, $after) == ["phase3_team_members", "phase3_teams"] || changed_tables($before, $after) == ["phase3_teams", "phase3_team_members"], json_encode(changed_tables($before, $after)));
check("apply: task 343, submission 44, selection 6, team review 21 untouched", $untouched() === $work0);
$backups = glob($TMP . DIRECTORY_SEPARATOR . "backups" . DIRECTORY_SEPARATOR . "*.json");
check("apply: a backup of the before-rows was written", count($backups) === 1 && strpos(file_get_contents($backups[0]), '"status": "active"') !== false);
check("after: student 2 is no longer excluded from pools", !$blocked());

$snap = snapshot($conn);
$r = run_php($MIG, ["--apply"], $migEnv, null);
check("re-run is idempotent ('Nothing to do', 0 rows changed)", $r["rc"] === 0 && strpos($r["out"], "Nothing to do") !== false && !changed_tables($snap, snapshot($conn)));

$r = run_php($MIG, ["--rollback=" . $backups[0]], $migEnv, null);
check("rollback dry run: 0 rows changed", $r["rc"] === 0 && strpos($r["out"], "dry run") !== false && !changed_tables($snap, snapshot($conn)), $r["out"] . $r["err"]);
$r = run_php($MIG, ["--rollback=" . $backups[0], "--apply"], $migEnv, null);
check("rollback --apply restores exactly 'active'/'active'", $r["rc"] === 0 && $statuses() == ["t" => "active", "m" => "active"], $r["out"] . $r["err"]);
check("rollback restores the whole DB state byte-for-byte (checksums equal to before apply)", !changed_tables($before, snapshot($conn)));

$tamper = [
  "member already upper-case 'ACTIVE'"    => ["UPDATE phase3_team_members SET member_status='ACTIVE' WHERE id=73"],
  "extra member row on team 34"          => ["INSERT INTO phase3_team_members (team_id, project_id, student_id, member_status) VALUES (34, 53, 5, 'active')"],
  "project 53 exists again"              => ["INSERT INTO partner_phase3_projects (id, partner_user_id, capstone_title, capstone_description) VALUES (53, 1, 'x', 'y')"],
  "team 34 points at another project"    => ["UPDATE phase3_teams SET project_id=54 WHERE id=34"],
  "member row is a different student"    => ["UPDATE phase3_team_members SET student_id=3 WHERE id=73"],
  "team status changed to COMPLETED"     => ["UPDATE phase3_teams SET status='COMPLETED' WHERE id=34"],
  "team 34 missing"                      => ["DELETE FROM phase3_teams WHERE id=34"],
];
foreach ($tamper as $label => $sqls) {
  seed_orphan($q);
  foreach ($sqls as $sql) $q($sql);
  $snap = snapshot($conn);
  $r = run_php($MIG, ["--apply"], $migEnv, null);
  check("refuses when {$label}: non-zero exit, 'REFUSED', 0 rows changed",
        $r["rc"] !== 0 && strpos($r["err"], "REFUSED") !== false && !changed_tables($snap, snapshot($conn)), trim($r["err"]));
}
seed_orphan($q);
$r = run_php($MIG, ["--rollback=" . $TMP . DIRECTORY_SEPARATOR . "nope.json", "--apply"], $migEnv, null);
check("rollback with a missing backup file refuses", $r["rc"] !== 0 && strpos($r["err"], "REFUSED") !== false);
$r = run_php($MIG, ["--rollback=" . $backups[0], "--apply"], $migEnv, null);
check("rollback refuses when the rows are not in the ORPHANED state", $r["rc"] !== 0 && strpos($r["err"], "REFUSED") !== false);

// ---------------------------------------------------------------- live DB unchanged
echo "\nLive database\n";
$liveAfter = live_checksums($admin);
check("every table of {$realDb} has an identical checksum after the run (" . count($liveAfter) . " tables)", $liveBefore === $liveAfter, json_encode(changed_tables($liveBefore, $liveAfter)));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
