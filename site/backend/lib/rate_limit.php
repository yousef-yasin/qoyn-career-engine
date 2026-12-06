<?php
// utbn-backend/lib/rate_limit.php
//
// Minimal DB-backed rate limiter shared by api/login.php and the
// Forgot Password endpoints to throttle brute-force / abuse. No new
// dependency: reuses the mysqli $conn already created by api/db.php and a
// single generic table (db/migrations/2026_auth_rate_limit.sql), the same
// pattern password_resets already uses for the Forgot Password feature.

if (!function_exists("qoyne_rate_limit_prune")) {
  function qoyne_rate_limit_prune(mysqli $conn, string $bucket): void {
    // Nothing any caller checks needs more than an hour of history; prune
    // generously (1 day) so this never depends on the caller's window.
    $stmt = $conn->prepare("DELETE FROM auth_rate_limit WHERE bucket = ? AND created_at < (NOW() - INTERVAL 1 DAY)");
    if (!$stmt) return;
    $stmt->bind_param("s", $bucket);
    $stmt->execute();
  }
}

if (!function_exists("qoyne_rate_limit_exceeded")) {
  // Returns true if `identifier` already has `maxAttempts` (or more)
  // recorded hits for `bucket` within the last `windowSeconds`. Read-only.
  function qoyne_rate_limit_exceeded(mysqli $conn, string $bucket, string $identifier, int $maxAttempts, int $windowSeconds): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM auth_rate_limit WHERE bucket = ? AND identifier = ? AND created_at > (NOW() - INTERVAL ? SECOND)");
    if (!$stmt) return false;
    $stmt->bind_param("ssi", $bucket, $identifier, $windowSeconds);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return ((int)($row["c"] ?? 0)) >= $maxAttempts;
  }
}

if (!function_exists("qoyne_rate_limit_hit")) {
  // Records one hit for `identifier` under `bucket`.
  function qoyne_rate_limit_hit(mysqli $conn, string $bucket, string $identifier): void {
    qoyne_rate_limit_prune($conn, $bucket);
    $stmt = $conn->prepare("INSERT INTO auth_rate_limit (bucket, identifier) VALUES (?, ?)");
    if (!$stmt) return;
    $stmt->bind_param("ss", $bucket, $identifier);
    $stmt->execute();
  }
}

if (!function_exists("qoyne_rate_limit_clear")) {
  // Clears recorded hits for `identifier` under `bucket` (e.g. after a
  // successful login, so past failures stop counting against the account).
  function qoyne_rate_limit_clear(mysqli $conn, string $bucket, string $identifier): void {
    $stmt = $conn->prepare("DELETE FROM auth_rate_limit WHERE bucket = ? AND identifier = ?");
    if (!$stmt) return;
    $stmt->bind_param("ss", $bucket, $identifier);
    $stmt->execute();
  }
}

if (!function_exists("qoyne_client_ip")) {
  function qoyne_client_ip(): string {
    return (string)($_SERVER["REMOTE_ADDR"] ?? "unknown");
  }
}
