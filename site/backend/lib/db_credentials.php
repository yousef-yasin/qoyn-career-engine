<?php
// utbn-backend/lib/db_credentials.php
//
// Security hardening (QOYN Security Audit - Finding C4/M4): single source
// of truth for DB connection parameters. Previously config/db.php,
// db/config.php, db/connection.php and api/db.php each independently
// hardcoded user=root/pass="" as a "fallback" that was only ever
// overridden by .env, never actually removed -- if .env were ever
// unreadable or missing DB_USER/DB_PASSWORD, every one of them would have
// silently reconnected as unrestricted root with no password. This helper
// has no such fallback for user/pass: they must come from .env, or null is
// returned and the caller must fail closed (DB_CONNECTION_FAILED) rather
// than trying a hardcoded default. host/port/dbname are not credentials,
// so a sane local-dev default is kept for those only, matching the values
// already in .env today.
//
// db/config.php and db/connection.php were deleted outright (Finding M4)
// after confirming zero live callers anywhere in utbn-backend or
// utbn-web (grep across both trees, every require/include style). Only
// config/db.php and api/db.php remain as DB bootstraps -- both now call
// this same function instead of duplicating the .env-parsing logic.

if (!function_exists("qoyne_load_db_credentials")) {
  function qoyne_load_db_credentials(): ?array {
    $envPath = __DIR__ . "/../.env";
    if (!is_file($envPath)) return null;

    $env = [];
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines) {
      foreach ($lines as $line) {
        $line = trim($line);
        if ($line === "" || $line[0] === "#" || $line[0] === ";") continue;
        if (strpos($line, "=") === false) continue;
        [$k, $v] = explode("=", $line, 2);
        $k = trim($k);
        $v = trim($v);
        $env[$k] = $v;
      }
    }

    $user = $env["DB_USER"] ?? "";
    $pass = $env["DB_PASSWORD"] ?? "";
    // No hardcoded fallback here on purpose -- if .env doesn't name a real
    // DB_USER, refuse to connect at all rather than trying root/blank.
    if ($user === "") return null;

    return [
      "host"   => ($env["DB_HOST"] ?? "") !== "" ? $env["DB_HOST"] : "localhost",
      "port"   => (int)(($env["DB_PORT"] ?? "") !== "" ? $env["DB_PORT"] : 3306),
      "dbname" => ($env["DB_NAME"] ?? "") !== "" ? $env["DB_NAME"] : "utbn_db",
      "user"   => $user,
      "pass"   => $pass,
    ];
  }
}

/**
 * Keep PHP's clock in the same zone as MySQL's.
 *
 * php.ini sets date.timezone=Europe/Berlin while MySQL runs on the system
 * zone (Asia/Amman), so every value PHP wrote with date(...) (submission and
 * review times, subscription start/end) was 1-2 h off the NOW()/CURRENT_TIMESTAMP
 * values next to it, and PHP-side comparisons against DB times (subscription
 * still active? cache stale?) were wrong by the same amount.
 *
 * MySQL is the reference (its stored data and NOW() are not touched). PHP is
 * set to APP_TIMEZONE from .env when that zone currently has the same UTC
 * offset as MySQL; otherwise to a fixed zone with MySQL's current offset.
 * Called once per connection by the DB bootstraps; failures leave PHP as-is.
 */
if (!function_exists("qoyne_align_php_timezone_to_db")) {
  function qoyne_align_php_timezone_to_db(mysqli $conn): ?string {
    try {
      $res = @$conn->query("SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW())");
      if (!$res) return null;
      $dbOffsetMin = (int)$res->fetch_row()[0];
    } catch (Throwable $e) {
      return null;
    }
    $now = new DateTimeImmutable("now");
    if ((int)($now->getOffset() / 60) === $dbOffsetMin) return date_default_timezone_get();

    require_once __DIR__ . "/service_urls.php";
    $env = qoyne_service_urls_parsed_env();
    $want = trim((string)(getenv("APP_TIMEZONE") ?: ($env["APP_TIMEZONE"] ?? "")));
    if ($want !== "" && in_array($want, timezone_identifiers_list(), true)) {
      $off = (new DateTimeImmutable("now", new DateTimeZone($want)))->getOffset() / 60;
      if ((int)$off === $dbOffsetMin) { date_default_timezone_set($want); return $want; }
    }
    if ($dbOffsetMin % 60 === 0 && abs($dbOffsetMin) <= 14 * 60) {
      // Etc/GMT signs are inverted: UTC+3 is "Etc/GMT-3".
      $h = intdiv($dbOffsetMin, 60);
      $zone = $h === 0 ? "UTC" : "Etc/GMT" . ($h > 0 ? "-" : "+") . abs($h);
      date_default_timezone_set($zone);
      return $zone;
    }
    return null;   // half-hour zones without APP_TIMEZONE: leave PHP unchanged
  }
}
