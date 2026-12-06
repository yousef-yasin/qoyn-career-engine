<?php
/**
 * Phase 3 eligibility (coins OR a passed Phase 2 project).
 *
 *   php tools/tests/phase3_eligibility_test.php
 *
 * *_test database only; writes nothing persistent (TEMPORARY table copies).
 *
 * Bug: Auto Assign only considered students with users.coins > 20000. Phase 2
 * pays at most its 15000-coin pool, and only after a company review, so a
 * student who genuinely passed Phase 2 could never reach Phase 3 without
 * coins being granted by hand.
 */
if (PHP_SAPI !== "cli") exit(1);
$ROOT = realpath(__DIR__ . "/../..");
require_once "$ROOT/lib/db_credentials.php";
require_once "$ROOT/lib/student_progress.php";

$c = qoyne_load_db_credentials();
$db = getenv("CV_TEST_DB") ?: $c["dbname"];
if (!preg_match('/_test$/', $db)) { echo "REFUSED: '$db' is not a *_test database\n"; exit(2); }
$conn = new mysqli($c["host"], $c["user"], $c["pass"], $db, (int)($c["port"] ?? 3306));

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

foreach (["users", "phase2_submissions"] as $t) {
  $ddl = $conn->query("SHOW CREATE TABLE `$t`")->fetch_row()[1];
  $ddl = preg_replace('/,\s*CONSTRAINT [^\n]*(?=\n)/', '', $ddl);
  $conn->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
// id => [coins, [review_mode, decision, final_decision] ...]
$cases = [
  1 => [25000, []],                                   // legacy coin path
  2 => [20000, []],                                   // exactly at the gate: not eligible (strict >)
  3 => [0,     [["ai", "PASS", null]]],               // AI-only review passed
  4 => [0,     [["both", "PENDING", null]]],          // awaiting company review
  5 => [0,     [["both", "NEEDS_FIX", "PASS"]]],      // company final PASS overrides AI
  6 => [0,     [["company", "PENDING", "NEEDS_FIX"]]],// company final NEEDS_FIX
  7 => [0,     [["both", "PASS", "NEEDS_FIX"]]],      // AI PASS but company said no
  8 => [0,     [["ai", "FAIL", null], ["ai", "NEEDS_FIX", null], ["ai", "PASS", null]]], // passed on a later attempt
  9 => [0,     []],                                   // fresh student
];
foreach ($cases as $id => [$coins, $subs]) {
  $conn->query("INSERT INTO users (id, full_name, email, password_hash, role, coins) VALUES ($id, 'S$id', 's$id@example.invalid', 'x', 'student', $coins)");
  foreach ($subs as [$mode, $dec, $fin]) {
    $st = $conn->prepare("INSERT INTO phase2_submissions (user_id, project_id, status, review_mode, decision, final_decision) VALUES (?, 1, 'reviewed', ?, ?, ?)");
    $st->bind_param("isss", $id, $mode, $dec, $fin);
    $st->execute();
  }
}
$want = [1 => "coins", 2 => null, 3 => "phase2_pass", 4 => null, 5 => "phase2_pass", 6 => null, 7 => null, 8 => "phase2_pass", 9 => null];
$labels = [1 => "coins > 20000", 2 => "coins == 20000", 3 => "AI-only review PASS", 4 => "awaiting company review",
           5 => "company final PASS", 6 => "company final NEEDS_FIX", 7 => "AI PASS overruled by company", 8 => "passed on a later attempt", 9 => "fresh student"];
echo "1. Per-student eligibility\n";
foreach ($want as $id => $via) {
  $e = qoyne_student_phase3_eligibility($conn, $id);
  check(sprintf("%-30s -> %s", $labels[$id], $via ?? "not eligible"), $e["via"] === $via && $e["eligible"] === ($via !== null), $e);
}

echo "\n2. Auto Assign pool SQL agrees with the per-student rule\n";
$pool = array_map("intval", array_column($conn->query("SELECT u.id FROM users u WHERE u.role='student' AND " . qoyne_phase3_eligible_sql("u") . " ORDER BY u.id")->fetch_all(MYSQLI_ASSOC), "id"));
check("pool = [1, 3, 5, 8]", $pool === [1, 3, 5, 8], $pool);
$src = file_get_contents("$ROOT/api/phase3/match.php");
check("match.php uses the shared rule, no bare coin gate", strpos($src, 'qoyne_phase3_eligible_sql("u")') !== false && !preg_match('/AND\s+u\.coins\s*>\s*20000/', $src));
check("no coins were changed", (int)$conn->query("SELECT SUM(coins) FROM users")->fetch_row()[0] === 45000);

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
