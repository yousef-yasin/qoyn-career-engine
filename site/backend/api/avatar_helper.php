<?php
// utbn-backend/api/avatar_helper.php
//
// Single source of truth for the QOYN profile photo. student_profiles.avatar_path
// is the only place a profile photo is ever stored — every page that shows an
// avatar (Portfolio Hero, dashboard nav, account page, anything added later)
// must read it through this file, not query or cache it independently.

if (!function_exists("qoyn_get_avatar_path")) {
  function qoyn_get_avatar_path(mysqli $conn, int $user_id): ?string {
    if ($user_id <= 0) return null;

    $stmt = $conn->prepare("SELECT avatar_path FROM student_profiles WHERE user_id = ?");
    if (!$stmt) return null;

    $stmt->bind_param("i", $user_id);
    if (!$stmt->execute()) return null;

    $row = $stmt->get_result()->fetch_assoc();
    return ($row && !empty($row["avatar_path"])) ? $row["avatar_path"] : null;
  }
}

if (!function_exists("qoyn_avatar_url")) {
  function qoyn_avatar_url(?string $avatar_path): ?string {
    if (!$avatar_path) return null;
    return "/utbn-backend/" . ltrim($avatar_path, "/");
  }
}
