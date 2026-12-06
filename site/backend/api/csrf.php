<?php

function csrf_get_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify_request() {
    $headers = getallheaders();
    $token = $headers['X-CSRF-Token'] ?? $headers['x-csrf-token'] ?? '';

    // Security hardening (QOYN Security Audit - Finding L6): classic
    // multipart/form-data page submissions (e.g. utbn-web/upload.php)
    // cannot set a custom request header at all -- fall back to a
    // csrf_token POST field carrying the exact same session token, still
    // verified with the same hash_equals() check below. Every existing
    // fetch()-based caller keeps sending it via the header only, so this
    // is purely additive.
    if ($token === '' && isset($_POST['csrf_token'])) {
        $token = (string)$_POST['csrf_token'];
    }

    if (
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(403);
        echo json_encode([
            "ok" => false,
            "error" => "INVALID_CSRF"
        ]);
        exit;
    }
}