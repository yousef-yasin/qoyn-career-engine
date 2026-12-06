<?php
/**
 * PHP clock = MySQL clock (lib/db_credentials.php::qoyne_align_php_timezone_to_db).
 *
 *   php tools/tests/timezone_alignment_test.php
 *
 * Read-only: runs SELECTs only; the MySQL time zone is never changed.
 * Bug: php.ini Europe/Berlin vs MySQL system zone Asia/Amman, so PHP-written
 * timestamps were off by hours from NOW() values in the same tables.
 */
if (PHP_SAPI !== "cli") exit(1);
require_once __DIR__ . "/../../lib/db_credentials.php";

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

$c = qoyne_load_db_credentials();
$conn = new mysqli($c["host"], $c["user"], $c["pass"], $c["dbname"], $c["port"]);
$dbOff = (int)$conn->query("SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW())")->fetch_row()[0];
$dbZoneBefore = $conn->query("SELECT @@session.time_zone")->fetch_row()[0];
$sameClock = function () use ($conn) {
  $db = strtotime((string)$conn->query("SELECT NOW()")->fetch_row()[0]);
  return abs(strtotime(date("Y-m-d H:i:s")) - $db) <= 2;
};
echo "MySQL offset: {$dbOff} min\n";

// Pick a php.ini-like zone that is guaranteed to differ from MySQL.
$wrong = ((int)((new DateTimeImmutable("now", new DateTimeZone("Europe/Berlin")))->getOffset() / 60) !== $dbOff) ? "Europe/Berlin" : "Asia/Tokyo";

echo "1. Misaligned PHP zone is corrected\n";
date_default_timezone_set($wrong);
check("precondition: PHP ($wrong) and MySQL clocks differ", !$sameClock());
putenv("APP_TIMEZONE=");
$z = qoyne_align_php_timezone_to_db($conn);
check("aligned without APP_TIMEZONE (fixed-offset zone '$z')", $z !== null && $sameClock(), $z);

echo "\n2. APP_TIMEZONE is used when it matches MySQL\n";
$named = null;
foreach (["Asia/Amman", "UTC", "Europe/Berlin", "Asia/Tokyo", "America/New_York"] as $cand) {
  if ((int)((new DateTimeImmutable("now", new DateTimeZone($cand)))->getOffset() / 60) === $dbOff) { $named = $cand; break; }
}
if ($named) {
  date_default_timezone_set($wrong); putenv("APP_TIMEZONE=$named");
  check("APP_TIMEZONE=$named honoured", qoyne_align_php_timezone_to_db($conn) === $named && $sameClock());
}
date_default_timezone_set($wrong); putenv("APP_TIMEZONE=" . ($wrong === "Asia/Tokyo" ? "Europe/Berlin" : "Asia/Tokyo"));
$z = qoyne_align_php_timezone_to_db($conn);
check("APP_TIMEZONE with a different offset is ignored (MySQL wins)", $sameClock(), $z);
date_default_timezone_set($wrong); putenv("APP_TIMEZONE=Not/AZone");
check("invalid APP_TIMEZONE ignored", qoyne_align_php_timezone_to_db($conn) !== null && $sameClock());

echo "\n3. Already aligned: no change; MySQL untouched\n";
$before = date_default_timezone_get();
check("aligned zone kept as-is", qoyne_align_php_timezone_to_db($conn) === $before);
check("MySQL session time_zone unchanged", $conn->query("SELECT @@session.time_zone")->fetch_row()[0] === $dbZoneBefore);
foreach (["config/db.php", "api/db.php"] as $f) {
  check("$f aligns after connecting", strpos(file_get_contents(__DIR__ . "/../../$f"), "qoyne_align_php_timezone_to_db(\$conn)") !== false);
}

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
