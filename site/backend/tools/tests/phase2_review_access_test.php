<?php
/**
 * Phase 2 company-review ownership (lib/phase2_review_access.php).
 *
 *   php tools/tests/phase2_review_access_test.php
 *
 * *_test database only; writes nothing persistent (TEMPORARY table copies).
 *
 * Bug: company_phase2_queue / _download / _review_submit only checked the
 * partner role, so any partner could list, download and review every
 * student's Phase 2 submission. Rule now: allowlisted QOYN reviewers
 * (PHASE2_REVIEWER_PARTNER_IDS) OR a company with an OPEN/MATCHING
 * opportunity on the project's path.
 */
if (PHP_SAPI !== "cli") exit(1);
$ROOT = realpath(__DIR__ . "/../..");
require_once "$ROOT/lib/db_credentials.php";
$c = qoyne_load_db_credentials();
$db = $c["dbname"];
if (!preg_match('/_test$/', $db)) { echo "REFUSED: '$db' is not a *_test database\n"; exit(2); }
putenv("PHASE2_REVIEWER_PARTNER_IDS=");             // start with no allowlist
require_once "$ROOT/lib/phase2_review_access.php";
$conn = new mysqli($c["host"], $c["user"], $c["pass"], $db, (int)$c["port"]);

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

foreach (["partners", "company_opportunities", "phase2_projects", "phase2_submissions"] as $t) {
  $ddl = $conn->query("SHOW CREATE TABLE `$t`")->fetch_row()[1];
  $ddl = preg_replace('/,\s*CONSTRAINT [^\n]*(?=\n)/', '', $ddl);
  $conn->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
// companies: 501 path-20 company, 502 unrelated company, 503 archived-only, 504 QOYN staff
foreach ([501 => "owner@x.invalid", 502 => "other@x.invalid", 503 => "archived@x.invalid", 504 => "staff@x.invalid"] as $id => $em) {
  $conn->query("INSERT INTO partners (id, company_name, email, password_hash) VALUES ($id, 'C$id', '$em', 'x')");
}
$conn->query("INSERT INTO company_opportunities (company_id, path_id, title, status) VALUES (501, 20, 'Web', 'OPEN'), (502, 7, 'ML', 'OPEN'), (503, 20, 'Old', 'ARCHIVED')");
$conn->query("INSERT INTO phase2_projects (id, user_id, path_id, title) VALUES (900, 1, 20, 'P20'), (901, 1, 7, 'P7')");
$conn->query("INSERT INTO phase2_submissions (id, user_id, project_id, status, review_mode) VALUES (9000, 1, 900, 'awaiting_company', 'both'), (9001, 1, 901, 'awaiting_company', 'both')");

$asPartner = function (?string $email) { $_SESSION = $email === null ? [] : ["role" => "partner", "email" => $email, "user_id" => 1]; };
$queue = function (int $company) use ($conn) {
  [$cond, $types, $vals] = qoyne_phase2_reviewable_sql($company, "p");
  $st = $conn->prepare("SELECT s.id FROM phase2_submissions s JOIN phase2_projects p ON p.id = s.project_id WHERE s.status = 'awaiting_company' AND $cond ORDER BY s.id");
  if ($types !== "") $st->bind_param($types, ...$vals);
  $st->execute();
  return array_map("intval", array_column($st->get_result()->fetch_all(), 0));
};

echo "1. Session -> company\n";
$asPartner("owner@x.invalid");  check("partner session resolves to its partners.id", qoyne_phase2_session_company_id($conn) === 501);
$asPartner("nobody@x.invalid"); check("partner without a company profile -> null", qoyne_phase2_session_company_id($conn) === null);
$_SESSION = ["role" => "student", "email" => "owner@x.invalid"]; check("non-partner session -> null", qoyne_phase2_session_company_id($conn) === null);

echo "\n2. Authorized vs unauthorized (no allowlist)\n";
check("company with OPEN opportunity on the path may review that project", qoyne_phase2_company_can_review($conn, 501, 900));
check("...but not a project on another path", !qoyne_phase2_company_can_review($conn, 501, 901));
check("unrelated company refused", !qoyne_phase2_company_can_review($conn, 502, 900));
check("ARCHIVED opportunity grants nothing", !qoyne_phase2_company_can_review($conn, 503, 900));
check("staff company not yet allowlisted refused", !qoyne_phase2_company_can_review($conn, 504, 900));
check("null / unknown project refused", !qoyne_phase2_company_can_review($conn, null, 900) && !qoyne_phase2_company_can_review($conn, 501, 999999));
check("queue: owner sees only its path's submission", $queue(501) === [9000], $queue(501));
check("queue: archived/unrelated companies see nothing of path 20", !in_array(9000, $queue(502), true) && $queue(503) === []);

echo "\n3. Allowlisted QOYN reviewers\n";
putenv("PHASE2_REVIEWER_PARTNER_IDS=504, 777");
check("allowlist parsed", qoyne_phase2_reviewer_allowlist() === [504, 777], qoyne_phase2_reviewer_allowlist());
check("allowlisted company may review any project", qoyne_phase2_company_can_review($conn, 504, 900) && qoyne_phase2_company_can_review($conn, 504, 901));
check("allowlisted company's queue shows every submission", $queue(504) === [9000, 9001], $queue(504));
check("allowlist does not widen other companies", !qoyne_phase2_company_can_review($conn, 502, 900));
putenv("PHASE2_REVIEWER_PARTNER_IDS=");

echo "\n4. Endpoints enforce the rule\n";
foreach (["api/company_phase2_review_submit.php" => "FORBIDDEN_NOT_PROJECT_REVIEWER", "api/company_phase2_download.php" => "qoyne_phase2_company_can_review",
          "api/company_phase2_queue.php" => "qoyne_phase2_reviewable_sql"] as $f => $needle) {
  check("$f enforces ownership", strpos(file_get_contents("$ROOT/$f"), $needle) !== false);
}

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
