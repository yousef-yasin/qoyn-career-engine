<?php
// Canonical signup UI now lives in signup.html. This file is kept as a
// compatibility redirect for any existing bookmarks/links to /signup.php,
// and preserves the original already-authenticated-user redirect so a
// logged-in visitor who hits this URL is bounced straight to their
// dashboard instead of seeing the signup form again.
require_once __DIR__ . "/includes/auth.php";
if (isset($_SESSION["user_id"])) {
    $role = (string)($_SESSION["role"] ?? "student");
    if ($role === "admin") {
        header("Location: dashboard.php");
    } elseif ($role === "partner") {
        header("Location: company.php");
    } else {
        header("Location: student-dashboard.php#home");
    }
    exit;
}

header("Location: signup.html");
exit;
