<?php
// utbn-web/logout.php
require_once __DIR__ . "/includes/auth.php";

// call backend logout (اختياري) - بس الأفضل نمسح session هون كمان
$_SESSION = [];
if (ini_get("session.use_cookies")) {
  $params = session_get_cookie_params();
  setcookie(session_name(), "", time() - 42000,
    $params["path"], $params["domain"],
    $params["secure"], $params["httponly"]
  );
}
session_destroy();

header("Location: login.html");
exit;
?>
