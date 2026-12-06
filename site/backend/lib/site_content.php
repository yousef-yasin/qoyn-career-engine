<?php
// utbn-backend/lib/site_content.php
//
// Shared read/write helpers for the admin-editable "site_content" CMS
// table (db/migrations/2026_admin_cms_site_content.sql). Public-facing
// pages call qoyn_get_content()/qoyn_get_content_bulk() with the site's
// existing hardcoded copy as the fallback default, so a page's output is
// completely unchanged until an admin actually edits that key. The
// admin_content.php endpoint is the only writer.

if (!function_exists("qoyn_site_content_ensure_table")) {
  function qoyn_site_content_ensure_table($conn) {
    static $ensured = false;
    if ($ensured) return;
    $conn->query("
      CREATE TABLE IF NOT EXISTS site_content (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        content_key VARCHAR(120) NOT NULL,
        content_type ENUM('text','richtext','image') NOT NULL DEFAULT 'text',
        content_value MEDIUMTEXT NOT NULL,
        label VARCHAR(200) NOT NULL DEFAULT '',
        page_scope VARCHAR(60) NOT NULL DEFAULT 'global',
        updated_by INT UNSIGNED NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_content_key (content_key),
        KEY idx_page_scope (page_scope)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ensured = true;
  }
}

// Single key lookup, with the page's existing hardcoded copy as $default.
if (!function_exists("qoyn_get_content")) {
  function qoyn_get_content($conn, string $key, string $default = ""): string {
    qoyn_site_content_ensure_table($conn);
    $stmt = $conn->prepare("SELECT content_value FROM site_content WHERE content_key = ? LIMIT 1");
    if (!$stmt) return $default;
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (string)$row["content_value"] : $default;
  }
}

// Bulk lookup for pages that need several keys in one query. Returns only
// the keys that exist in the DB -- callers apply their own defaults for
// whatever comes back missing (same fallback contract as the single-key
// helper above).
if (!function_exists("qoyn_get_content_bulk")) {
  function qoyn_get_content_bulk($conn, array $keys): array {
    qoyn_site_content_ensure_table($conn);
    if (!$keys) return [];
    $placeholders = implode(",", array_fill(0, count($keys), "?"));
    $types = str_repeat("s", count($keys));
    $stmt = $conn->prepare("SELECT content_key, content_value FROM site_content WHERE content_key IN ($placeholders)");
    if (!$stmt) return [];
    $stmt->bind_param($types, ...$keys);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($row = $res->fetch_assoc()) {
      $out[$row["content_key"]] = $row["content_value"];
    }
    $stmt->close();
    return $out;
  }
}
