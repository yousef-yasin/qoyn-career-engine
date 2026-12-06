<?php
// utbn-backend/db/migrations/2026_phase3_orphan_team_close.php
//
// ONE-TIME, CLI-ONLY, REVERSIBLE data correction. NOT an HTTP endpoint, not
// part of any live pipeline, not called by any other file.
//
// *** Stage 1: PREPARED ONLY. Do NOT run with --apply against the live
// *** database without the owner's separate, explicit approval.
//
// Problem (diagnosed read-only, 2026-12-05):
//   phase3_teams id 34 and phase3_team_members id 73 (student 2) belong to
//   project 53, which does not exist in partner_phase3_projects (ids 50-55
//   are all absent). Both rows still carry status 'active' (lower-case,
//   written by no code path in this repo -- a one-batch fixture/manual insert
//   at 2026-08-30 18:31:24). api/phase3/match.php excludes from EVERY other
//   project's pool any student with
//       m2.member_status = 'ACTIVE' AND t2.status = 'ACTIVE'
//   and the columns' collation (utf8mb4_general_ci) is case-insensitive, so
//   'active' matches: student 2 is silently unmatchable everywhere.
//
// Change (the ONLY change): exactly two status fields --
//   phase3_teams.status              id 34   'active' -> 'ORPHANED'
//   phase3_team_members.member_status id 73  'active' -> 'ORPHANED'
// Nothing is deleted. Untouched: phase3_tasks 343, phase3_task_submissions
// 44, phase3_task_selection 6, phase3_team_reviews 21 (the student's work and
// its outcome), every other column of rows 34/73, and every other row.
//
// Why 'ORPHANED' is safe -- every reader of these two columns, verified:
//   - match.php pool exclusion (= 'ACTIVE'): 'ORPHANED' <> 'ACTIVE' under any
//     collation -> student 2 is no longer blocked (the intended effect).
//   - team_lib.php phase3_refresh_team_actual_members() counts
//     member_status='ACTIVE' only for a team of the project being matched;
//     project 53 cannot be matched (no project row -> PROJECT_NOT_FOUND).
//   - team_lib.php completion step sets team/member COMPLETED only
//     "WHERE ... member_status='ACTIVE'" / for the project being completed:
//     an ORPHANED row can never be moved to COMPLETED or back to ACTIVE.
//   - project_teams.php, team_members.php, company_dashboard_get.php,
//     partner_project_submissions.php: all JOIN/scope through
//     partner_phase3_projects / company_id -> project 53 never appears.
//   - chat (team_thread.php, threads.php, start_thread.php): keyed on
//     chat_threads; team 34 has no thread.
//   - utbn-web: status is only DISPLAYED (badges), never branched on for
//     these rows; github_app_client.php's 'ACTIVE' is a different table.
//   - No code anywhere UPDATEs a team/member status back to ACTIVE (ACTIVE is
//     only the INSERT default), so 'ORPHANED' cannot re-activate the rows.
//   - Column type varchar(30): 'ORPHANED' fits; no enum, no FK, no trigger.
//
// Safety:
//   - Dry run by default. --apply is required to write.
//   - Verifies the EXACT expected state first (project 53 absent; team 34 =
//     project 53, status exactly 'active'; exactly one member row, id 73,
//     student 2, member_status exactly 'active'). Any difference -> refuses,
//     writes nothing.
//   - Writes a JSON backup of the full before-rows to
//     cache/migration_backups/ (gitignored; QOYN_MIGRATION_BACKUP_DIR overrides,
//     used by the tests) BEFORE any UPDATE; no backup -> no write.
//   - One transaction; rows locked (FOR UPDATE) and re-verified inside it;
//     each UPDATE is guarded by id + parent ids + exact old value and must
//     affect exactly 1 row, else ROLLBACK.
//   - Idempotent: already ORPHANED -> "nothing to do".
//   - --rollback=<backup.json> restores the backed-up values with the same
//     guards (dry run unless --apply is also given).
//
// Usage:
//   php 2026_phase3_orphan_team_close.php                           (dry run)
//   php 2026_phase3_orphan_team_close.php --apply                   (writes; needs approval)
//   php 2026_phase3_orphan_team_close.php --rollback=<backup.json>  (dry-run rollback)
//   php 2026_phase3_orphan_team_close.php --rollback=<backup.json> --apply

if (php_sapi_name() !== "cli") {
  http_response_code(403);
  echo "This is a CLI-only one-time migration script.\n";
  exit(1);
}

require_once __DIR__ . "/../../lib/db_credentials.php";
mysqli_report(MYSQLI_REPORT_OFF);

const ORPH_PROJECT_ID = 53;
const ORPH_TEAM_ID = 34;
const ORPH_MEMBER_ROW_ID = 73;
const ORPH_STUDENT_ID = 2;
const ORPH_OLD_STATUS = "active";   // exact, case-sensitive
const ORPH_NEW_STATUS = "ORPHANED";

$APPLY = in_array("--apply", $argv, true);
$ROLLBACK = null;
foreach ($argv as $a) if (strpos($a, "--rollback=") === 0) $ROLLBACK = substr($a, strlen("--rollback="));

$creds = qoyne_load_db_credentials();
if ($creds === null) { fwrite(STDERR, "DB credentials missing\n"); exit(2); }
$conn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $creds["dbname"], $creds["port"]);
if ($conn->connect_error) { fwrite(STDERR, "DB connection failed\n"); exit(2); }
$conn->set_charset("utf8mb4");

echo "DATABASE: {$creds["dbname"]}\n";
echo $APPLY ? "MODE: APPLY (will write to DB)\n" : "MODE: DRY RUN (no DB write -- pass --apply to write)\n";

function orph_fail(mysqli $conn, string $msg, bool $inTx = false): void {
  if ($inTx) $conn->rollback();
  fwrite(STDERR, "REFUSED: {$msg}\nNothing was written.\n");
  exit(1);
}

function orph_read_state(mysqli $conn, bool $forUpdate): array {
  $lock = $forUpdate ? " FOR UPDATE" : "";
  $project = $conn->query("SELECT COUNT(*) AS n FROM partner_phase3_projects WHERE id=" . ORPH_PROJECT_ID);
  $team = $conn->query("SELECT * FROM phase3_teams WHERE id=" . ORPH_TEAM_ID . $lock);
  $members = $conn->query("SELECT * FROM phase3_team_members WHERE team_id=" . ORPH_TEAM_ID . " ORDER BY id" . $lock);
  if (!$project || !$team || !$members) return ["error" => $conn->error];
  return [
    "project_rows" => (int)$project->fetch_assoc()["n"],
    "team" => $team->fetch_all(MYSQLI_ASSOC),
    "members" => $members->fetch_all(MYSQLI_ASSOC),
  ];
}

/** Returns null when $s is exactly the expected state with statuses == $teamStatus/$memberStatus, else the reason. */
function orph_check(array $s, string $teamStatus, string $memberStatus): ?string {
  if (isset($s["error"])) return "query failed";
  if ($s["project_rows"] !== 0) return "project " . ORPH_PROJECT_ID . " now exists in partner_phase3_projects";
  if (count($s["team"]) !== 1) return "team " . ORPH_TEAM_ID . " not found";
  $t = $s["team"][0];
  if ((int)$t["project_id"] !== ORPH_PROJECT_ID) return "team " . ORPH_TEAM_ID . " project_id is {$t["project_id"]}, expected " . ORPH_PROJECT_ID;
  if ($t["status"] !== $teamStatus) return "team status is '{$t["status"]}', expected exactly '{$teamStatus}'";
  if (count($s["members"]) !== 1) return "team " . ORPH_TEAM_ID . " has " . count($s["members"]) . " member rows, expected exactly 1";
  $m = $s["members"][0];
  if ((int)$m["id"] !== ORPH_MEMBER_ROW_ID || (int)$m["student_id"] !== ORPH_STUDENT_ID || (int)$m["project_id"] !== ORPH_PROJECT_ID)
    return "member row is id {$m["id"]} / student {$m["student_id"]} / project {$m["project_id"]}, expected "
         . ORPH_MEMBER_ROW_ID . " / " . ORPH_STUDENT_ID . " / " . ORPH_PROJECT_ID;
  if ($m["member_status"] !== $memberStatus) return "member_status is '{$m["member_status"]}', expected exactly '{$memberStatus}'";
  return null;
}

function orph_update(mysqli $conn, string $from, string $to): void {
  $u1 = $conn->prepare("UPDATE phase3_teams SET status=? WHERE id=? AND project_id=? AND BINARY status=?");
  $tid = ORPH_TEAM_ID; $pid = ORPH_PROJECT_ID;
  $u1->bind_param("siis", $to, $tid, $pid, $from);
  if (!$u1->execute() || $u1->affected_rows !== 1) orph_fail($conn, "team UPDATE affected {$u1->affected_rows} rows (expected 1)", true);
  $u2 = $conn->prepare("UPDATE phase3_team_members SET member_status=? WHERE id=? AND team_id=? AND project_id=? AND student_id=? AND BINARY member_status=?");
  $mid = ORPH_MEMBER_ROW_ID; $sid = ORPH_STUDENT_ID;
  $u2->bind_param("siiiis", $to, $mid, $tid, $pid, $sid, $from);
  if (!$u2->execute() || $u2->affected_rows !== 1) orph_fail($conn, "member UPDATE affected {$u2->affected_rows} rows (expected 1)", true);
}

function orph_print(array $s): void {
  $t = $s["team"][0] ?? null; $m = $s["members"][0] ?? null;
  echo "  team   " . ($t ? "id {$t["id"]} project {$t["project_id"]} status '{$t["status"]}'" : "(missing)") . "\n";
  echo "  member " . ($m ? "row {$m["id"]} student {$m["student_id"]} member_status '{$m["member_status"]}'" : "(missing)") . "\n";
}

// ---------------------------------------------------------------- rollback
if ($ROLLBACK !== null) {
  $backup = is_file($ROLLBACK) ? json_decode((string)file_get_contents($ROLLBACK), true) : null;
  if (!is_array($backup) || !isset($backup["before"]["team"][0]["status"], $backup["before"]["members"][0]["member_status"]))
    orph_fail($conn, "backup file missing or unreadable: {$ROLLBACK}");
  $oldTeam = $backup["before"]["team"][0]["status"];
  $oldMember = $backup["before"]["members"][0]["member_status"];
  if ($oldTeam !== ORPH_OLD_STATUS || $oldMember !== ORPH_OLD_STATUS) orph_fail($conn, "backup does not hold the expected original values");
  $s = orph_read_state($conn, false);
  echo "CURRENT:\n"; orph_print($s);
  if ($why = orph_check($s, ORPH_NEW_STATUS, ORPH_NEW_STATUS)) orph_fail($conn, "rollback precondition: {$why}");
  echo "ROLLBACK PLAN: team 34 and member row 73 '" . ORPH_NEW_STATUS . "' -> '" . ORPH_OLD_STATUS . "'\n";
  if (!$APPLY) { echo "(dry run -- not written)\n"; exit(0); }
  $conn->begin_transaction();
  if ($why = orph_check(orph_read_state($conn, true), ORPH_NEW_STATUS, ORPH_NEW_STATUS)) orph_fail($conn, "rollback precondition (locked): {$why}", true);
  orph_update($conn, ORPH_NEW_STATUS, ORPH_OLD_STATUS);
  if ($why = orph_check(orph_read_state($conn, true), ORPH_OLD_STATUS, ORPH_OLD_STATUS)) orph_fail($conn, "post-rollback verification: {$why}", true);
  $conn->commit();
  echo "ROLLED BACK. AFTER:\n"; orph_print(orph_read_state($conn, false));
  exit(0);
}

// ---------------------------------------------------------------- forward
$s = orph_read_state($conn, false);
echo "CURRENT:\n"; orph_print($s);
if (orph_check($s, ORPH_NEW_STATUS, ORPH_NEW_STATUS) === null) { echo "Nothing to do: already '" . ORPH_NEW_STATUS . "'.\n"; exit(0); }
if ($why = orph_check($s, ORPH_OLD_STATUS, ORPH_OLD_STATUS)) orph_fail($conn, "records differ from the expected state: {$why}");
echo "PLAN: team 34 status and member row 73 member_status '" . ORPH_OLD_STATUS . "' -> '" . ORPH_NEW_STATUS . "' (2 fields, 2 rows; no deletes)\n";
if (!$APPLY) { echo "(dry run -- not written)\n"; exit(0); }

$dir = getenv("QOYN_MIGRATION_BACKUP_DIR") ?: (__DIR__ . "/../../cache/migration_backups"); // override: tests only
if (!is_dir($dir) && !mkdir($dir, 0700, true)) orph_fail($conn, "cannot create backup directory");
$backupFile = $dir . "/orphan_team_34_" . date("Ymd_His") . ".json";
$payload = json_encode(["database" => $creds["dbname"], "taken_at" => date("c"), "before" => $s], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
if (file_put_contents($backupFile, $payload) === false || !is_file($backupFile)) orph_fail($conn, "backup write failed");
echo "BACKUP: " . realpath($backupFile) . "\n";

$conn->begin_transaction();
if ($why = orph_check(orph_read_state($conn, true), ORPH_OLD_STATUS, ORPH_OLD_STATUS)) orph_fail($conn, "precondition (locked): {$why}", true);
orph_update($conn, ORPH_OLD_STATUS, ORPH_NEW_STATUS);
if ($why = orph_check(orph_read_state($conn, true), ORPH_NEW_STATUS, ORPH_NEW_STATUS)) orph_fail($conn, "post-update verification: {$why}", true);
$conn->commit();
echo "APPLIED. AFTER:\n"; orph_print(orph_read_state($conn, false));
echo "Rollback: php " . basename(__FILE__) . " --rollback=" . realpath($backupFile) . " --apply\n";
