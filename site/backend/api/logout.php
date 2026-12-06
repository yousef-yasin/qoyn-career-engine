<?php
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . "/csrf.php";

header("Content-Type: application/json; charset=utf-8");

csrf_verify_request();

session_unset();
session_destroy();

// Also expire the session cookie itself in the browser. Destroying the
// server-side session alone leaves the (now-meaningless) cookie behind;
// clearing it removes any residual session identifier from the client.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

echo json_encode([
    "ok" => true
]);
exit;