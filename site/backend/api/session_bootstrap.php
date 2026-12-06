<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);

    // Same HTTPS detection already used by utbn-web/includes/auth.php and
    // api/db.php — Secure only actually protects anything once the site is
    // served over HTTPS, but it needs to follow that automatically instead
    // of being hardcoded off, or a production HTTPS deployment would keep
    // shipping the session cookie without the Secure flag.
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    ini_set('session.cookie_secure', $secure ? 1 : 0);

    session_set_cookie_params([
        'httponly' => true,
        'secure'   => $secure,
        'samesite' => 'Lax'
    ]);

    session_start();
}