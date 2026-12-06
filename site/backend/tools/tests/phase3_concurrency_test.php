<?php
/**
 * utbn-backend/tools/tests/phase3_concurrency_test.php
 *
 * Stage 1 (R1/R4 fix) concurrency tests for the per-project advisory lock
 * (api/phase3/team_lib.php phase3_project_lock) shared by Auto Assign,
 * Task Architect, Convert to QOYN, submissions (student upload, GitHub
 * submit, GitHub webhook), partner review and selection.
 *
 *   C:\xampp\php\php.exe tools\tests\phase3_concurrency_test.php
 *
 * Runs the REAL endpoints as concurrent OS processes (different PHP sessions,
 * i.e. different logins -- so PHP's per-session lock does not serialise
 * them), the webhook through php-cgi (real raw body + signature header), and
 * a local stub AI service (threaded, with delays) so Auto Assign / Task
 * Architect really reach their write phase.
 *
 * Safety: same as phase3_protected_work_test.php -- throwaway database
 * (PHASE3_TEST_DB, default utbn_db_luma_migration_test) with copied table
 * STRUCTURES only and synthetic rows, refused if it already exists, dropped at
 * the end; the real database is only read (CHECKSUM TABLE) to prove it is
 * unchanged. Project ids used are >= 910000 so lock names cannot collide with
 * a live project.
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
function live_checksums(mysqli $c): array {
  $out = [];
  foreach (array_column($c->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetch_all(), 0) as $t)
    $out[$t] = $c->query("CHECKSUM TABLE `{$t}` EXTENDED")->fetch_assoc()["Checksum"];
  return $out;
}
$liveBefore = live_checksums($admin);

// ------------------------------------------------------------------ throwaway DB + temp dir + stub AI
if (!$admin->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4")) { fwrite(STDERR, "CREATE DATABASE failed\n"); exit(2); }
$TMP = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "p3c_" . bin2hex(random_bytes(4));
mkdir($TMP . DIRECTORY_SEPARATOR . "sess", 0700, true);
$STUB = null;
register_shutdown_function(function () use ($admin, $testDb, $TMP, &$STUB) {
  if (is_resource($STUB)) { proc_terminate($STUB); }
  $admin->query("DROP DATABASE IF EXISTS `{$testDb}`");
  foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($TMP, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f)
    $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
  @rmdir($TMP);
  echo "\n(dropped throwaway database {$testDb}; stub AI stopped)\n";
});
foreach (array_column($admin->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetch_all(), 0) as $t) {
  if (!$admin->query("CREATE TABLE `{$testDb}`.`{$t}` LIKE `{$realDb}`.`{$t}`")) { fwrite(STDERR, "CREATE TABLE {$t} failed\n"); exit(2); }
}
$conn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);
$conn->set_charset("utf8mb4");
$q = function (string $sql) use ($conn) { if (!$conn->query($sql)) { fwrite(STDERR, "fixture failed: {$conn->error}\n{$sql}\n"); exit(2); } };
// A second connection = "another request" holding / probing locks.
$other = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);

// Stub AI service (threaded): delays per path are re-read from delays.json on every request.
$delays = $TMP . DIRECTORY_SEPARATOR . "delays.json";
file_put_contents($delays, "{}");
$stubPy = $TMP . DIRECTORY_SEPARATOR . "stub_ai.py";
file_put_contents($stubPy, <<<'PY'
import json, sys, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
DELAYS = sys.argv[1]
class H(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers.get("Content-Length") or 0)) or b"{}")
        try: d = json.load(open(DELAYS)).get(self.path, 0)
        except Exception: d = 0
        time.sleep(d / 1000.0)
        if self.path == "/phase3/match":
            used, out = set(), []
            for t in body.get("tasks", []):
                sid = next((s["id"] for s in body.get("students", []) if s["id"] not in used), None)
                if sid: used.add(sid)
                out.append({"task_id": 0, "task_code": t["task_code"], "role_key": t["role_key"], "top_candidates": [],
                            "assigned_student_id": sid, "assigned_score": 0.5 if sid else 0.0})
            r = {"ok": True, "assignments": out}
        elif self.path == "/phase3/roles":
            r = {"roles_needed": [{"role_key": "ml_engineer", "role_name": "ML Engineer", "why": "x"},
                                  {"role_key": "fullstack_developer", "role_name": "Fullstack Developer", "why": "y"}]}
        elif self.path == "/phase3/architect":
            r = {"tasks": [{"task_code": c, "role_key": rk, "role_name": rk, "description": "Regenerated " + c,
                            "skills": ["python"], "acceptance": ["works"], "dependencies": []}
                           for c, rk in (("ML_R1", "ml_engineer"), ("ML_R2", "ml_engineer"),
                                         ("FS_R1", "fullstack_developer"), ("FS_R2", "fullstack_developer"))],
                 "requirements": []}
        else:
            r = {"ok": True}
        b = json.dumps(r).encode()
        self.send_response(200); self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(b))); self.end_headers(); self.wfile.write(b)
srv = ThreadingHTTPServer(("127.0.0.1", 0), H)
print(srv.server_address[1], flush=True)
srv.serve_forever()
PY);
$STUB = proc_open([getenv("PYTHON_BIN") ?: "python", $stubPy, $delays], [1 => ["pipe", "w"], 2 => ["pipe", "w"]], $stubPipes);
$port = (int)trim(fgets($stubPipes[1]));
if ($port <= 0) { fwrite(STDERR, "stub AI did not start\n"); exit(2); }
function set_delays(array $d): void { global $delays; file_put_contents($delays, json_encode($d)); }

// ------------------------------------------------------------------ child processes
$WEBHOOK_SECRET = bin2hex(random_bytes(16)); // test-only, never the real one
$prepend = $TMP . DIRECTORY_SEPARATOR . "prepend.php";
file_put_contents($prepend, '<?php
function qoyne_load_db_credentials(): ?array { return json_decode((string)getenv("P3T_CREDS"), true); }
if (getenv("P3T_WEBHOOK_SECRET")) { function qoyne_github_parsed_env(): array { return ["GITHUB_WEBHOOK_SECRET" => (string)getenv("P3T_WEBHOOK_SECRET")]; } }
if (!function_exists("getallheaders")) { function getallheaders() { return []; } }
$__s = getenv("P3T_SESSION");
if ($__s) {
  session_save_path((string)getenv("P3T_SESSDIR"));
  session_id("p3c" . getmypid() . bin2hex(random_bytes(3)));
  session_start();
  $_SESSION = json_decode($__s, true);
  $_POST = json_decode((string)getenv("P3T_POST"), true) ?: [];
  $_SERVER["REQUEST_METHOD"] = "POST";
}
');
$baseEnv = array_merge(getenv(), [
  "P3T_CREDS" => json_encode(array_merge($creds, ["dbname" => $testDb])),
  "P3T_SESSDIR" => $TMP . DIRECTORY_SEPARATOR . "sess",
  "AI_SERVICE_URL" => "http://127.0.0.1:{$port}",
  "P3T_WEBHOOK_SECRET" => $WEBHOOK_SECRET,
]);
const PARTNER = ["user_id" => 900, "role" => "partner", "email" => "p3c@test.invalid", "csrf_token" => "tok"];
function student_session(int $sid): array { return ["user_id" => $sid, "role" => "student", "email" => "s{$sid}@test.invalid", "csrf_token" => "tok"]; }

function out_files(): array { global $TMP; static $n = 0; $n++; return [1 => "{$TMP}/out{$n}.txt", 2 => "{$TMP}/err{$n}.txt"]; }
/** Starts a real endpoint as its own process (own PHP session = own login). */
function start_ep(string $endpoint, array $session, array $post): array {
  global $prepend, $baseEnv, $ROOT;
  $env = $baseEnv + [];
  $env["P3T_SESSION"] = json_encode($session);
  $env["P3T_POST"] = json_encode($post + ["csrf_token" => "tok"]);
  // Output goes to files, not pipes: an unread pipe fills up (large responses) and would block the child
  // inside json_out -- i.e. while it still holds the project lock -- which is a harness artefact.
  $files = out_files();
  $p = proc_open([PHP_BINARY, "-d", "auto_prepend_file={$prepend}", "-d", "display_errors=stderr", "{$ROOT}/api/phase3/{$endpoint}"],
                 [1 => ["file", $files[1], "w"], 2 => ["file", $files[2], "w"]], $pipes, null, $env);
  return [$p, $files, "cli"];
}
/** The webhook through php-cgi: real raw body on stdin + real signature header. */
function start_webhook(array $payload): array {
  global $prepend, $baseEnv, $ROOT;
  $body = json_encode($payload);
  $env = $baseEnv + [];
  $env += ["REQUEST_METHOD" => "POST", "CONTENT_TYPE" => "application/json", "CONTENT_LENGTH" => (string)strlen($body),
           "SCRIPT_FILENAME" => "{$ROOT}/api/phase3/github_webhook.php", "REDIRECT_STATUS" => "200",
           "HTTP_X_GITHUB_EVENT" => "pull_request",
           "HTTP_X_HUB_SIGNATURE_256" => "sha256=" . hash_hmac("sha256", $body, $GLOBALS["WEBHOOK_SECRET"])];
  $cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . "php-cgi.exe";
  $files = out_files();
  $p = proc_open([$cgi, "-d", "auto_prepend_file={$prepend}"], [0 => ["pipe", "r"], 1 => ["file", $files[1], "w"], 2 => ["file", $files[2], "w"]], $pipes, null, $env);
  fwrite($pipes[0], $body); fclose($pipes[0]);
  return [$p, $files, "cgi"];
}
function finish(array $h): array {
  [$p, $files, $kind] = $h;
  proc_close($p);
  $out = (string)file_get_contents($files[1]); $err = (string)file_get_contents($files[2]);
  @unlink($files[1]); @unlink($files[2]);
  $status = null;
  if ($kind === "cgi") {
    [$head, $out] = array_pad(explode("\r\n\r\n", $out, 2), 2, "");
    if (preg_match('/^Status:\s*(\d+)/mi', $head, $m)) $status = (int)$m[1]; else $status = 200;
  }
  $j = json_decode(trim($out), true);
  return ["json" => is_array($j) ? $j : null, "raw" => substr($out . $err, 0, 400), "status" => $status];
}
function err_of(array $r): string { return $r["json"] === null ? "(no json) " . $r["raw"] : (string)($r["json"]["error"] ?? (($r["json"]["ok"] ?? false) ? "OK" : "?")); }

// ------------------------------------------------------------------ fixtures
$q("INSERT INTO partners (id, company_name, email, partner_type, password_hash) VALUES (900, 'Test Co', 'p3c@test.invalid', 'company', 'x')");
$STUDENTS = range(81001, 81008);
foreach ($STUDENTS as $sid) $q("INSERT INTO users (id, full_name, email, role, coins) VALUES ({$sid}, 'S{$sid}', 's{$sid}@test.invalid', 'student', 30000)");

const P3_TABLES = ["phase3_tasks", "phase3_task_assignments", "phase3_teams", "phase3_team_members", "phase3_task_submissions",
  "phase3_partner_reviews", "phase3_team_reviews", "phase3_task_selection", "phase3_task_prs", "phase3_luma_blueprints",
  "phase3_luma_conversions", "phase3_project_requirements", "phase3_milestones", "phase3_project_skills", "chat_threads", "chat_messages"];
function reset_project(int $pid): void {
  global $conn;
  foreach (P3_TABLES as $t) {
    $col = in_array($t, ["chat_threads"], true) ? "phase3_project_id" : "project_id";
    if ($t === "chat_messages") { $conn->query("DELETE cm FROM chat_messages cm JOIN chat_threads ct ON ct.id=cm.thread_id WHERE ct.phase3_project_id={$pid}"); continue; }
    $conn->query("DELETE FROM `{$t}` WHERE `{$col}`={$pid}");
  }
  $conn->query("UPDATE phase3_teams SET status='COMPLETED' WHERE project_id<>{$pid}");
  $conn->query("UPDATE phase3_team_members SET member_status='COMPLETED' WHERE project_id<>{$pid}");
  $conn->query("DELETE FROM partner_phase3_projects WHERE id={$pid}");
  $conn->query("INSERT INTO partner_phase3_projects (id, partner_user_id, company_id, capstone_title, capstone_description, status, approved_at)
                VALUES ({$pid}, 900, 900, 'C{$pid}', 'Synthetic', 'PROJECT_READY_FOR_STUDENTS', NOW())");
  foreach ([["ML_01", "ml_engineer"], ["ML_02", "ml_engineer"], ["FS_01", "fullstack_developer"], ["FS_02", "fullstack_developer"]] as $i => [$c, $rk])
    $conn->query("INSERT INTO phase3_tasks (project_id, task_code, task_order, role_key, role_name, description, skills_json, status)
                  VALUES ({$pid}, '{$c}', " . ($i + 1) . ", '{$rk}', '{$rk}', 'd', '[\"python\"]', 'OPEN')");
}
function rows(string $sql): array { global $conn; $r = $conn->query($sql); return $r ? $r->fetch_all(MYSQLI_ASSOC) : []; }
function scalar(string $sql) { global $conn; $r = $conn->query($sql); return $r ? ($r->fetch_row()[0] ?? null) : null; }
function project_state(int $pid): string {
  $s = [];
  foreach (P3_TABLES as $t) {
    if ($t === "chat_messages") continue;
    $col = $t === "chat_threads" ? "phase3_project_id" : "project_id";
    $s[$t] = rows("SELECT * FROM `{$t}` WHERE `{$col}`={$pid} ORDER BY id");
  }
  $s["project"] = rows("SELECT * FROM partner_phase3_projects WHERE id={$pid}");
  return md5(json_encode($s));
}
/** Structural integrity of a project after concurrent operations. Returns violations. */
function integrity(int $pid): array {
  $v = [];
  $teams = rows("SELECT id FROM phase3_teams WHERE project_id={$pid}");
  if (count($teams) > 1) $v[] = count($teams) . " teams";
  $teamIds = array_map("intval", array_column($teams, "id"));
  if ((int)scalar("SELECT COUNT(*) FROM phase3_team_members WHERE project_id={$pid} AND team_id NOT IN (SELECT id FROM phase3_teams)") > 0) $v[] = "members of deleted teams";
  if ((int)scalar("SELECT COUNT(*) FROM (SELECT task_id FROM phase3_task_assignments WHERE project_id={$pid} GROUP BY task_id HAVING COUNT(*)>1) x") > 0) $v[] = "task with >1 assignment";
  if ((int)scalar("SELECT COUNT(*) FROM phase3_task_assignments a LEFT JOIN phase3_tasks t ON t.id=a.task_id WHERE a.project_id={$pid} AND t.id IS NULL") > 0
      && scalar("SELECT approved_at FROM partner_phase3_projects WHERE id={$pid}") !== null) $v[] = "assignments to deleted tasks on an approved project";
  if ($teamIds && (int)scalar("SELECT COUNT(*) FROM phase3_task_assignments a WHERE a.project_id={$pid} AND NOT EXISTS
        (SELECT 1 FROM phase3_team_members m WHERE m.project_id={$pid} AND m.student_id=a.student_id AND m.team_id IN (" . implode(",", $teamIds) . "))") > 0) $v[] = "assigned student not on the team";
  if ((int)scalar("SELECT COUNT(*) FROM (SELECT task_code FROM phase3_tasks WHERE project_id={$pid} GROUP BY task_code HAVING COUNT(*)>1) x") > 0) $v[] = "duplicate task codes";
  // D1: work that has a submission must still show it.
  foreach (rows("SELECT s.task_id, s.student_id, t.status ts FROM phase3_task_submissions s LEFT JOIN phase3_tasks t ON t.id=s.task_id WHERE s.project_id={$pid}") as $r) {
    if ($r["ts"] === null) $v[] = "submitted task {$r["task_id"]} was deleted";
    elseif (!in_array(strtoupper($r["ts"]), ["SUBMITTED", "REVIEWED", "SELECTED", "NOT_SELECTED", "GRADED"], true)) $v[] = "submitted task {$r["task_id"]} reset to {$r["ts"]}";
  }
  return $v;
}
function lock_free(int $pid): bool { return scalar("SELECT IS_USED_LOCK('" . phase3_project_lock_name($pid) . "')") === null; }
function hold(int $pid): void { global $other; $other->query("SELECT GET_LOCK('" . phase3_project_lock_name($pid) . "', 5)"); }
function unhold(int $pid): void { global $other; $other->query("SELECT RELEASE_LOCK('" . phase3_project_lock_name($pid) . "')"); }
/** Initial (sequential) Auto Assign so the project has a team, members and assignments. */
function initial_assign(int $pid): bool {
  set_delays([]);
  $r = finish(start_ep("match.php", PARTNER, ["project_id" => (string)$pid]));
  return ($r["json"]["ok"] ?? false) === true;
}

// ================================================================== F0. lock helper
echo "F0. Lock helper\n";
$P = 910000;
check("acquire -> 'acquired'", phase3_project_lock($conn, $P) === "acquired");
check("same request again -> 'held' (no double acquire)", phase3_project_lock($conn, $P) === "held");
check("another connection cannot take it while held", (int)$other->query("SELECT GET_LOCK('" . phase3_project_lock_name($P) . "', 0)")->fetch_row()[0] === 0);
phase3_project_unlock($conn, $P);
check("after unlock it is free", lock_free($P));
hold($P);
$t0 = microtime(true);
$r = phase3_project_lock($conn, $P, 1);
check("held elsewhere -> false after the timeout (~1 s)", $r === false && microtime(true) - $t0 >= 0.9, json_encode($r));
unhold($P);
check("busy refusal is 409 PROJECT_BUSY with a message", (function () { [$c, $b] = phase3_project_busy_refusal("X"); return $c === 409 && $b["error"] === "PROJECT_BUSY" && $b["message"] !== ""; })());

// lock released when the holding request ends in every way
$lockScript = $TMP . DIRECTORY_SEPARATOR . "lock_child.php";
file_put_contents($lockScript, '<?php
require "' . str_replace("\\", "/", $ROOT) . '/api/phase3/team_lib.php";
mysqli_report(MYSQLI_REPORT_OFF);
$c = qoyne_load_db_credentials();
$conn = new mysqli($c["host"], $c["user"], $c["pass"], $c["dbname"], $c["port"]);
if (phase3_project_lock($conn, (int)$argv[1]) !== "acquired") { echo "NOLOCK"; exit(3); }
echo "LOCKED";
switch ($argv[2]) {
  case "exit": exit(0);
  case "exception": throw new RuntimeException("boom");
  case "fatal": undefined_function_xyz();
  case "json_out": function json_out($d, $c) { echo json_encode($d); exit; } json_out(["ok" => false], 500);
  case "kill": sleep(30);
}
');
foreach (["exit", "exception", "fatal", "json_out"] as $how) {
  $p = proc_open([PHP_BINARY, "-d", "auto_prepend_file={$prepend}", $lockScript, (string)$P, $how], [1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pp, null, $baseEnv);
  $o = stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($p);
  check("lock released after the request ends by {$how}", strpos($o, "LOCKED") === 0 && lock_free($P), $o);
}
$p = proc_open([PHP_BINARY, "-d", "auto_prepend_file={$prepend}", $lockScript, (string)$P, "kill"], [1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pp, null, $baseEnv);
fread($pp[1], 6); usleep(300000);
$heldWhileAlive = !lock_free($P);
proc_terminate($p, 9); fclose($pp[1]); fclose($pp[2]); proc_close($p);
$freed = false; for ($i = 0; $i < 50 && !$freed; $i++) { usleep(100000); $freed = lock_free($P); }
check("lock released by the server when the process is killed (connection dropped)", $heldWhileAlive && $freed);

// ================================================================== F1. two concurrent Auto Assigns (two logins)
echo "\nF1. Two concurrent Auto Assigns from two different sessions\n";
$P = 910001;
for ($i = 1; $i <= 8; $i++) {
  reset_project($P);
  set_delays(["/phase3/match" => 1200]);
  $a = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
  $b = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
  $ra = finish($a); $rb = finish($b);
  $v = integrity($P);
  check("run {$i}: both serialised and completed (" . err_of($ra) . " / " . err_of($rb) . "), exactly 1 team, consistent assignments",
        err_of($ra) === "OK" && err_of($rb) === "OK" && !$v && (int)scalar("SELECT COUNT(*) FROM phase3_teams WHERE project_id={$P}") === 1
        && (int)scalar("SELECT COUNT(*) FROM phase3_task_assignments WHERE project_id={$P}") === 4, json_encode($v) . " | A: " . $ra["raw"] . " | B: " . $rb["raw"]);
}
check("no lock left behind", lock_free($P));

// ================================================================== F2. Task Architect concurrent with Auto Assign
echo "\nF2. Task Architect concurrent with Auto Assign\n";
$P = 910002;
reset_project($P);
set_delays(["/phase3/match" => 2500, "/phase3/architect" => 200]);
$m = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
usleep(300000);
$ar = start_ep("architect.php", PARTNER, ["project_id" => (string)$P]);
$rar = finish($ar); $rm = finish($m);
$codes = array_column(rows("SELECT task_code FROM phase3_tasks WHERE project_id={$P} ORDER BY task_code"), "task_code");
check("architect rewrote the tasks while Auto Assign was in its AI call (" . err_of($rar) . ")", err_of($rar) === "OK" && $codes === ["FS_R1", "FS_R2", "ML_R1", "ML_R2"], json_encode($codes));
check("Auto Assign then refused with PROJECT_CHANGED and wrote nothing (no team, no assignment)",
      err_of($rm) === "PROJECT_CHANGED" && (int)scalar("SELECT COUNT(*) FROM phase3_teams WHERE project_id={$P}") === 0
      && (int)scalar("SELECT COUNT(*) FROM phase3_task_assignments WHERE project_id={$P}") === 0, err_of($rm));
check("integrity holds, lock free", !integrity($P) && lock_free($P), json_encode(integrity($P)));

reset_project($P);
set_delays(["/phase3/match" => 0, "/phase3/architect" => 1500]);
$ar = start_ep("architect.php", PARTNER, ["project_id" => (string)$P]);
usleep(300000);
$m = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
$rm = finish($m); $rar = finish($ar);
$n = (int)scalar("SELECT COUNT(*) FROM phase3_tasks WHERE project_id={$P}");
check("reverse order: Auto Assign finished first (" . err_of($rm) . "), architect then regenerated (" . err_of($rar) . "): exactly one task set, approval reset",
      err_of($rm) === "OK" && err_of($rar) === "OK" && $n === 4 && scalar("SELECT approved_at FROM partner_phase3_projects WHERE id={$P}") === null, "tasks={$n}");

reset_project($P);
set_delays(["/phase3/architect" => 800]);
$a1 = start_ep("architect.php", PARTNER, ["project_id" => (string)$P]);
$a2 = start_ep("architect.php", PARTNER, ["project_id" => (string)$P]);
$r1 = finish($a1); $r2 = finish($a2);
$n = (int)scalar("SELECT COUNT(*) FROM phase3_tasks WHERE project_id={$P}");
check("two concurrent Task Architect runs: both OK, exactly one task set (no duplicates)", err_of($r1) === "OK" && err_of($r2) === "OK" && $n === 4 && !integrity($P), "tasks={$n}");
check("no lock left behind", lock_free($P));

// ================================================================== F3. submission concurrent with Auto Assign
echo "\nF3. Student submission concurrent with Auto Assign\n";
$P = 910003;
reset_project($P);
check("setup: initial Auto Assign", initial_assign($P));
// (a) submission lands while Auto Assign is in its AI call -> Auto Assign must then refuse.
$asg = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
set_delays(["/phase3/match" => 2000]);
$m = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
usleep(400000);
$rs = finish(start_ep("task_submit.php", student_session((int)$asg["student_id"]), ["task_id" => (string)$asg["task_id"], "repo_url" => "https://example.invalid/repo"]));
$before = project_state($P);
$rm = finish($m);
check("(a) submission recorded during the AI call (" . err_of($rs) . "); Auto Assign then refused PROTECTED_WORK_EXISTS with 0 changes",
      err_of($rs) === "OK" && err_of($rm) === "PROTECTED_WORK_EXISTS" && project_state($P) === $before, err_of($rs) . " / " . err_of($rm));
check("(a) integrity: submitted task still SUBMITTED, assignment WAITING_COMPANY_REVIEW",
      !integrity($P) && scalar("SELECT status FROM phase3_task_assignments WHERE task_id={$asg["task_id"]} AND student_id={$asg["student_id"]}") === "WAITING_COMPANY_REVIEW", json_encode(integrity($P)));
// (b) both blocked on the lock, released together, repeated: whatever wins, no protected work is lost.
$outcomes = [];
for ($i = 1; $i <= 6; $i++) {
  reset_project($P); initial_assign($P);
  $asg = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
  set_delays([]);
  hold($P);
  $m = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
  $s = start_ep("task_submit.php", student_session((int)$asg["student_id"]), ["task_id" => (string)$asg["task_id"], "repo_url" => "https://example.invalid/r{$i}"]);
  usleep(700000);
  unhold($P);
  $rm = finish($m); $rs = finish($s);
  $subs = (int)scalar("SELECT COUNT(*) FROM phase3_task_submissions WHERE project_id={$P}");
  $o = err_of($rm) . "+" . err_of($rs);
  $outcomes[$o] = ($outcomes[$o] ?? 0) + 1;
  $ok = (err_of($rm) === "PROTECTED_WORK_EXISTS" && err_of($rs) === "OK" && $subs === 1)
     || (err_of($rm) === "OK" && err_of($rs) === "SUBMISSION_STATE_CHANGED" && $subs === 0);
  check("(b) run {$i}: serialised outcome {$o}; integrity", $ok && !integrity($P) && lock_free($P), "subs={$subs} " . json_encode(integrity($P)));
}
echo "      outcomes seen: " . json_encode($outcomes) . "\n";

// ================================================================== F4. GitHub webhook concurrent with re-distribution
echo "\nF4. GitHub webhook (merged PR) concurrent with Auto Assign\n";
$P = 910004;
$secretOk = true; // test-only secret injected into the webhook child (see prepend)
if (!$secretOk) {
  check("GITHUB_WEBHOOK_SECRET configured (needed to sign test deliveries)", false, "not configured -- webhook fails closed; tests skipped");
} else {
  $whOutcomes = [];
  for ($i = 1; $i <= 6; $i++) {
    reset_project($P); initial_assign($P);
    $asg = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
    $q("INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, pr_number, status) VALUES ({$P}, {$asg["task_id"]}, {$asg["student_id"]}, 'test/repo{$P}', {$i}, 'OPEN')");
    $payload = ["action" => "closed", "pull_request" => ["number" => $i, "merged" => true, "html_url" => "https://example.invalid/pr/{$i}"], "repository" => ["full_name" => "test/repo{$P}"]];
    set_delays([]);
    hold($P);
    $m = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
    $w = start_webhook($payload);
    usleep(700000);
    unhold($P);
    $rm = finish($m); $rw = finish($w);
    $subs = (int)scalar("SELECT COUNT(*) FROM phase3_task_submissions WHERE project_id={$P}");
    $wo = ($rw["json"]["detail"] ?? $rw["json"]["ignored"] ?? err_of($rw));
    $o = err_of($rm) . "+" . $wo;
    $whOutcomes[$o] = ($whOutcomes[$o] ?? 0) + 1;
    $ok = (err_of($rm) === "PROTECTED_WORK_EXISTS" && $wo === "RECORDED" && $subs === 1)
       || (err_of($rm) === "OK" && in_array($wo, ["RECORDED", "TEAM_NOT_FOUND_FOR_STUDENT"], true) && $subs === ($wo === "RECORDED" ? 1 : 0));
    check("run {$i}: serialised outcome {$o}; integrity (a recorded merge is never reset)", $ok && !integrity($P) && lock_free($P), "subs={$subs} " . $rw["raw"]);
  }
  echo "      outcomes seen: " . json_encode($whOutcomes) . "\n";
  // busy: lock held longer than the webhook's 8 s wait -> 503, nothing written (not even the PR status)
  reset_project($P); initial_assign($P);
  $asg = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
  $q("INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, pr_number, status) VALUES ({$P}, {$asg["task_id"]}, {$asg["student_id"]}, 'test/repo{$P}', 99, 'OPEN')");
  $before = project_state($P);
  hold($P);
  $rw = finish(start_webhook(["action" => "closed", "pull_request" => ["number" => 99, "merged" => true], "repository" => ["full_name" => "test/repo{$P}"]]));
  unhold($P);
  check("webhook while the project stays busy > 8 s: 503 PROJECT_BUSY (redeliverable), nothing written", $rw["status"] === 503 && err_of($rw) === "PROJECT_BUSY" && project_state($P) === $before, $rw["status"] . " " . $rw["raw"]);
}

// ================================================================== F5. review / selection with concurrent operations
echo "\nF5. Review and selection concurrent with Auto Assign / Convert to QOYN\n";
$P = 910005;
reset_project($P); initial_assign($P);
$asg = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
check("setup: submission", err_of(finish(start_ep("task_submit.php", student_session((int)$asg["student_id"]), ["task_id" => (string)$asg["task_id"], "repo_url" => "https://example.invalid/x"]))) === "OK");
hold($P);
$rv = start_ep("partner_review_save.php", PARTNER, ["project_id" => (string)$P, "task_id" => (string)$asg["task_id"], "student_id" => (string)$asg["student_id"], "score" => "90", "rating" => "5", "final_decision" => "PASS", "comment" => "good"]);
$m = start_ep("match.php", PARTNER, ["project_id" => (string)$P]);
usleep(700000);
unhold($P);
$rrv = finish($rv); $rm = finish($m);
check("review + Auto Assign released together: review saved (" . err_of($rrv) . "), Auto Assign refused PROTECTED_WORK_EXISTS",
      err_of($rrv) === "OK" && err_of($rm) === "PROTECTED_WORK_EXISTS"
      && scalar("SELECT status FROM phase3_tasks WHERE id={$asg["task_id"]}") === "REVIEWED" && !integrity($P), err_of($rrv) . " / " . err_of($rm));
// Regression (partner_review_save.php bind types "isissiii" wrote grade_json as 0).
$saved = rows("SELECT score, decision, grade_json, partner_rating, partner_comment FROM phase3_task_submissions WHERE project_id={$P} AND task_id={$asg["task_id"]} LIMIT 1")[0];
$gj = json_decode((string)$saved["grade_json"], true);
check("review persisted exactly: grade_json is the company review JSON, rating/comment/score/decision intact",
      is_array($gj) && ($gj["company_score"] ?? null) === 90 && ($gj["company_decision"] ?? null) === "PASS" && ($gj["company_feedback"] ?? null) === "good"
      && ($gj["rating"] ?? null) === 5 && ($gj["review_mode"] ?? null) === "COMPANY"
      && (int)$saved["score"] === 90 && $saved["decision"] === "PASS" && (int)$saved["partner_rating"] === 5 && $saved["partner_comment"] === "good", json_encode($saved));
$sub = rows("SELECT id FROM phase3_task_submissions WHERE project_id={$P} LIMIT 1")[0]["id"];
$bp = json_encode(["tasks" => [["task_code" => "LUMA_01", "description" => "x", "role_key" => "ml_engineer", "role_name" => "ML"]], "milestones" => [], "requirements" => [], "skills" => []]);
$st = $conn->prepare("INSERT INTO phase3_luma_blueprints (project_id, run_id, version, blueprint_json, compiled_markdown, status) VALUES (?, 1, 2, ?, '', 'final')");
$st->bind_param("is", $P, $bp); $st->execute();
hold($P);
$sl = start_ep("select_student.php", PARTNER, ["project_id" => (string)$P, "task_id" => (string)$asg["task_id"], "student_id" => (string)$asg["student_id"], "submission_id" => (string)$sub]);
usleep(500000);
$convConn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);
unhold($P);
[$cc, $cb] = qoyneP3_luma_convert_to_qoyn($convConn, $P, 900);
$rsl = finish($sl);
check("selection + Convert to QOYN: selection saved (" . err_of($rsl) . "), Convert refused (" . ($cb["error"] ?? "OK") . "), tasks kept",
      err_of($rsl) === "OK" && $cc === 409 && ($cb["error"] ?? "") === "PROTECTED_WORK_EXISTS"
      && (int)scalar("SELECT COUNT(*) FROM phase3_tasks WHERE project_id={$P} AND task_code='LUMA_01'") === 0 && !integrity($P), err_of($rsl));
check("Convert released its lock (finally)", lock_free($P));

// ================================================================== F6. every guarded operation refuses cleanly while the project stays busy
echo "\nF6. Project busy (lock held > 15 s by another operation): every path refuses, nothing changes\n";
$P = 910006;
reset_project($P); initial_assign($P);
$asg = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
$q("INSERT INTO phase3_task_submissions (id, project_id, team_id, task_id, student_id, selection_status, submitted_at) VALUES (99001, {$P}, 0, {$asg["task_id"]}, 81008, 'PENDING', NOW())");
$st = $conn->prepare("INSERT INTO phase3_luma_blueprints (project_id, run_id, version, blueprint_json, compiled_markdown, status) VALUES (?, 1, 3, ?, '', 'final')");
$st->bind_param("is", $P, $bp); $st->execute();
$P2 = 910008;                       // a project WITHOUT protected work: Auto Assign / Architect reach the lock
reset_project($P2); initial_assign($P2);
$before = project_state($P);
$before2 = project_state($P2);
set_delays([]);
hold($P);
hold($P2);
$t0 = microtime(true);
$hs = [
  "Auto Assign (unprotected project)"    => start_ep("match.php", PARTNER, ["project_id" => (string)$P2]),
  "Task Architect (unprotected project)" => start_ep("architect.php", PARTNER, ["project_id" => (string)$P2]),
  "Auto Assign"     => start_ep("match.php", PARTNER, ["project_id" => (string)$P]),
  "Task Architect"  => start_ep("architect.php", PARTNER, ["project_id" => (string)$P]),
  "Submission"      => start_ep("task_submit.php", student_session((int)$asg["student_id"]), ["task_id" => (string)$asg["task_id"], "repo_url" => "https://example.invalid/busy"]),
  "Review"          => start_ep("partner_review_save.php", PARTNER, ["project_id" => (string)$P, "task_id" => (string)$asg["task_id"], "student_id" => "81008", "score" => "80", "rating" => "4", "final_decision" => "PASS"]),
  "Selection"       => start_ep("select_student.php", PARTNER, ["project_id" => (string)$P, "task_id" => (string)$asg["task_id"], "student_id" => "81008", "submission_id" => "99001"]),
];
[$cc, $cb] = qoyneP3_luma_convert_to_qoyn($convConn, $P, 900);
$res = [];
foreach ($hs as $k => $h) $res[$k] = err_of(finish($h));
$res["Convert to QOYN"] = $cb["error"] ?? "OK";
unhold($P);
unhold($P2);
// Auto Assign stops at its protected-work guard BEFORE the lock (the project has a submission) -- refused either way.
$expected = ["Auto Assign (unprotected project)" => "PROJECT_BUSY", "Task Architect (unprotected project)" => "PROJECT_BUSY",
             "Auto Assign" => "PROTECTED_WORK_EXISTS", "Task Architect" => "PROTECTED_WORK_EXISTS", "Submission" => "PROJECT_BUSY",
             "Review" => "PROJECT_BUSY", "Selection" => "PROJECT_BUSY", "Convert to QOYN" => "PROJECT_BUSY"];
foreach ($expected as $k => $e) check("{$k}: {$res[$k]}", $res[$k] === $e, "expected {$e}");
check("waited for the lock (>= 15 s) rather than failing early", microtime(true) - $t0 >= 14.5);
check("nothing changed in either project (all rows identical)", project_state($P) === $before && project_state($P2) === $before2);
check("no lock left behind after the refusals", lock_free($P) && lock_free($P2));

// ================================================================== F7. section 10 last line of defence (direct)
echo "\nF7. match.php section 10 never resets a protected task\n";
$src = str_replace("\r\n", "\n", file_get_contents("{$ROOT}/api/phase3/match.php"));
check("section 10 UPDATE excludes protected statuses",
      strpos($src, "AND (status IS NULL OR UPPER(TRIM(status)) NOT IN ('SUBMITTED','REVIEWED','GRADED','SELECTED','NOT_SELECTED'))") !== false);
$P = 910007;
reset_project($P);
$q("UPDATE phase3_tasks SET status='SUBMITTED' WHERE project_id={$P} AND task_code='ML_01'");
$q("UPDATE phase3_tasks SET status=NULL WHERE project_id={$P} AND task_code='FS_02'");
$sql = "UPDATE phase3_tasks SET team_id=777, assigned_user_id=NULL, status='ASSIGNED' WHERE project_id={$P}
        AND (status IS NULL OR UPPER(TRIM(status)) NOT IN ('SUBMITTED','REVIEWED','GRADED','SELECTED','NOT_SELECTED'))";
$q($sql);
$st = array_column(rows("SELECT task_code, status FROM phase3_tasks WHERE project_id={$P}"), "status", "task_code");
check("the exact clause keeps SUBMITTED, still updates OPEN and NULL-status tasks", $st["ML_01"] === "SUBMITTED" && $st["ML_02"] === "ASSIGNED" && $st["FS_02"] === "ASSIGNED", json_encode($st));

// ================================================================== F8. R2: webhook attribution after reassignment + redelivery
echo "\nF8. R2: merged PR attribution after a reassignment, and repeated deliveries\n";
$P = 910009;
function wh_detail(array $r): string { return (string)($r["json"]["detail"] ?? $r["json"]["ignored"] ?? err_of($r)); }
function merge_payload(int $pid, int $n): array { return ["action" => "closed", "pull_request" => ["number" => $n, "merged" => true, "html_url" => "https://example.invalid/pr/{$n}"], "repository" => ["full_name" => "test/repo{$pid}"]]; }
reset_project($P); initial_assign($P);
[$a1, $a2] = rows("SELECT a.task_id, a.student_id FROM phase3_task_assignments a JOIN phase3_tasks t ON t.id=a.task_id WHERE a.project_id={$P} AND t.role_key='ml_engineer' ORDER BY a.task_id");
// X opened a PR on task T1 while it was hers; then Auto Assign re-ran and swapped the two ML tasks (both stay on the team).
$q("INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, pr_number, status) VALUES ({$P}, {$a1["task_id"]}, {$a1["student_id"]}, 'test/repo{$P}', 1, 'OPEN')");
$q("UPDATE phase3_task_assignments SET student_id=IF(task_id={$a1["task_id"]}, {$a2["student_id"]}, {$a1["student_id"]}) WHERE project_id={$P} AND task_id IN ({$a1["task_id"]}, {$a2["task_id"]})");
$results = [];
for ($d = 1; $d <= 3; $d++) $results[] = finish(start_webhook(merge_payload($P, 1)));
$subs = (int)scalar("SELECT COUNT(*) FROM phase3_task_submissions WHERE project_id={$P}");
check("reassigned task: merge by the former owner is NOT recorded (3 deliveries: " . implode(", ", array_map("wh_detail", $results)) . "), all 200",
      $subs === 0 && count(array_filter($results, fn($r) => $r["status"] === 200 && wh_detail($r) === "SUBMISSION_STATE_CHANGED")) === 3, "subs={$subs}");
check("the new owner's task stays open (not SUBMITTED), PR marked MERGED",
      scalar("SELECT status FROM phase3_tasks WHERE id={$a1["task_id"]}") !== "SUBMITTED" && scalar("SELECT status FROM phase3_task_prs WHERE project_id={$P} AND pr_number=1") === "MERGED");
$rs = finish(start_ep("task_submit.php", student_session((int)$a2["student_id"]), ["task_id" => (string)$a1["task_id"], "repo_url" => "https://example.invalid/new-owner"]));
check("the new owner can still submit that task (" . err_of($rs) . ")", err_of($rs) === "OK");
// Legitimate: the PR author still owns the task -> recorded once, redeliveries are 200 no-ops.
$q("INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, pr_number, status) VALUES ({$P}, {$a2["task_id"]}, {$a1["student_id"]}, 'test/repo{$P}', 2, 'OPEN')");
$results = [];
for ($d = 1; $d <= 3; $d++) $results[] = finish(start_webhook(merge_payload($P, 2)));
$n = (int)scalar("SELECT COUNT(*) FROM phase3_task_submissions WHERE project_id={$P} AND task_id={$a2["task_id"]}");
check("owner's merge: recorded once, redeliveries are 200 TASK_ALREADY_SUBMITTED (" . implode(", ", array_map("wh_detail", $results)) . ")",
      $n === 1 && wh_detail($results[0]) === "RECORDED" && wh_detail($results[1]) === "TASK_ALREADY_SUBMITTED" && wh_detail($results[2]) === "TASK_ALREADY_SUBMITTED"
      && count(array_filter($results, fn($r) => $r["status"] === 200)) === 3, "rows={$n}");
// Busy -> 503 -> GitHub redelivery later records it.
reset_project($P); initial_assign($P);
$a = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
$q("INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, pr_number, status) VALUES ({$P}, {$a["task_id"]}, {$a["student_id"]}, 'test/repo{$P}', 3, 'OPEN')");
hold($P);
$r1 = finish(start_webhook(merge_payload($P, 3)));
unhold($P);
$r2 = finish(start_webhook(merge_payload($P, 3)));
check("busy delivery 503 writes nothing; the redelivery records it exactly once",
      $r1["status"] === 503 && $r2["status"] === 200 && wh_detail($r2) === "RECORDED"
      && (int)scalar("SELECT COUNT(*) FROM phase3_task_submissions WHERE project_id={$P}") === 1 && lock_free($P));

// ================================================================== F9. R3: duplicate submissions under contention
echo "\nF9. R3: concurrent submissions for the same task through all three entry points\n";
$P = 910010;
reset_project($P); initial_assign($P);
$a = rows("SELECT task_id, student_id FROM phase3_task_assignments WHERE project_id={$P} ORDER BY task_id LIMIT 1")[0];
$q("INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, pr_number, status) VALUES ({$P}, {$a["task_id"]}, {$a["student_id"]}, 'test/repo{$P}', 5, 'OPEN')");
hold($P);
$hs = [];
for ($i = 0; $i < 4; $i++) $hs[] = start_ep("task_submit.php", student_session((int)$a["student_id"]), ["task_id" => (string)$a["task_id"], "repo_url" => "https://example.invalid/dup{$i}"]);
for ($i = 0; $i < 3; $i++) $hs[] = start_webhook(merge_payload($P, 5));
usleep(800000);
unhold($P);
$outs = array_map(fn($h) => ($r = finish($h))["json"]["detail"] ?? err_of($r), $hs);
$n = (int)scalar("SELECT COUNT(*) FROM phase3_task_submissions WHERE project_id={$P} AND task_id={$a["task_id"]} AND student_id={$a["student_id"]}");
check("7 simultaneous submissions (4 upload + 3 webhook) -> exactly 1 row (" . json_encode(array_count_values($outs)) . ")", $n === 1, "rows={$n}");

// ================================================================== live DB
echo "\nLive database\n";
$liveAfter = live_checksums($admin);
check("every table of {$realDb} has an identical checksum after the run (" . count($liveAfter) . " tables)", $liveBefore === $liveAfter);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
