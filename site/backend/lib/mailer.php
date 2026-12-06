<?php
// utbn-backend/lib/mailer.php
//
// Single choke point for outbound email. Every caller goes through
// qoyne_send_mail() only, so this is the only file that needed to change to
// wire up real delivery — api/forgot_password_request.php and friends are
// untouched.
//
// Sends over real SMTP (Gmail by default) using a small hand-rolled client
// built on PHP streams. No PHPMailer/Composer dependency is introduced:
// there is no composer.json or vendor/ in this project (vendor/ is
// git-ignored but never populated), and PHP's openssl extension is already
// enabled, so a raw SMTP+STARTTLS conversation is sufficient and keeps this
// a plain, dependency-free PHP file like the rest of lib/.
//
// Config comes only from utbn-backend/.env (SMTP_HOST, SMTP_PORT,
// SMTP_ENCRYPTION, SMTP_USERNAME, SMTP_PASSWORD, SMTP_FROM_EMAIL,
// SMTP_FROM_NAME). If SMTP_HOST/SMTP_USERNAME/SMTP_PASSWORD aren't filled
// in, this falls back to logging the message (same as before) so local dev
// without a mailbox configured still works.

// Tolerant KEY=VALUE .env parser -- deliberately not parse_ini_file(), which
// fails on this project's real .env file (comment lines containing
// parentheses trip PHP's INI scanner even in RAW mode). Mirrors the parser
// in lib/gemini_client.php; kept as its own copy here (rather than requiring
// gemini_client.php from mailer.php) since email delivery and the Gemini
// client are unrelated features that happen to both read .env.
if (!function_exists("qoyne_mailer_parsed_env")) {
  function qoyne_mailer_parsed_env(): array {
    static $parsed = null;
    if ($parsed !== null) return $parsed;
    $parsed = [];

    $envPath = __DIR__ . "/../.env";
    if (!is_file($envPath)) return $parsed;

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) return $parsed;

    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === "" || $line[0] === "#" || $line[0] === ";") continue;
      if (strpos($line, "=") === false) continue;

      [$key, $value] = explode("=", $line, 2);
      $key = trim($key);
      $value = trim($value);

      if (strlen($value) >= 2) {
        $first = $value[0];
        $last = $value[strlen($value) - 1];
        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
          $value = substr($value, 1, -1);
        }
      }

      if ($key !== "") $parsed[$key] = $value;
    }

    return $parsed;
  }
}

if (!function_exists("qoyne_mailer_smtp_config")) {
  function qoyne_mailer_smtp_config(): array {
    $env = qoyne_mailer_parsed_env();
    $username = trim((string)($env["SMTP_USERNAME"] ?? ""));
    $fromEmail = trim((string)($env["SMTP_FROM_EMAIL"] ?? ""));

    return [
      "host" => trim((string)($env["SMTP_HOST"] ?? "")),
      "port" => (int)($env["SMTP_PORT"] ?? 587),
      "encryption" => strtolower(trim((string)($env["SMTP_ENCRYPTION"] ?? "tls"))),
      "username" => $username,
      // Gmail displays App Passwords as "xxxx xxxx xxxx xxxx" for
      // readability, but the real secret has no spaces — strip any that got
      // pasted in along with it.
      "password" => str_replace(" ", "", (string)($env["SMTP_PASSWORD"] ?? "")),
      // Gmail rejects a From that isn't the authenticated mailbox (or a
      // verified alias of it), so default From to the login username.
      "from_email" => $fromEmail !== "" ? $fromEmail : $username,
      "from_name" => trim((string)($env["SMTP_FROM_NAME"] ?? "QOYN")),
    ];
  }
}

// Reads one SMTP reply, following multi-line "250-..." continuations until
// the final "250 " line. Returns [code, full text].
if (!function_exists("qoyne_smtp_read_reply")) {
  function qoyne_smtp_read_reply($stream): array {
    $code = 0;
    $text = "";
    while (!feof($stream)) {
      $line = fgets($stream, 515);
      if ($line === false) break;
      $text .= $line;
      $code = (int)substr($line, 0, 3);
      // "250-" continues, "250 " (or "250\r\n") is the final line.
      if (strlen($line) < 4 || $line[3] !== "-") break;
    }
    return [$code, $text];
  }
}

if (!function_exists("qoyne_smtp_command")) {
  function qoyne_smtp_command($stream, string $command, array $expectedCodes): array {
    fwrite($stream, $command . "\r\n");
    [$code, $text] = qoyne_smtp_read_reply($stream);
    if (!in_array($code, $expectedCodes, true)) {
      throw new Exception("SMTP command failed (" . trim($command) . "): [$code] $text");
    }
    return [$code, $text];
  }
}

// Sends one plain-text email over SMTP with STARTTLS + AUTH LOGIN.
// Throws on any failure; caller decides how to log/report it.
if (!function_exists("qoyne_smtp_send")) {
  function qoyne_smtp_send(array $config, string $to, string $subject, string $bodyText): void {
    if ($config["host"] === "") throw new Exception("SMTP_HOST not configured");
    if ($config["username"] === "" || $config["password"] === "") throw new Exception("SMTP_USERNAME/SMTP_PASSWORD not configured");

    // Security hardening (QOYN Security Audit - Finding L1): $to is
    // interpolated raw into both the RCPT TO SMTP command and the To:
    // header below. The current caller (forgot_password_request.php)
    // already validates $to with FILTER_VALIDATE_EMAIL, which rejects
    // embedded CR/LF, so this isn't reachable today - but this is the
    // single shared choke point for outbound email, so strip CR/LF here
    // too as defense in depth against any future, less-careful caller.
    $to = str_replace(["\r", "\n"], "", $to);

    // "ssl" = implicit TLS from the first byte (typically port 465).
    // "tls" (or anything else) = plaintext connect, then STARTTLS upgrade
    // (typically port 587).
    $scheme = $config["encryption"] === "ssl" ? "ssl" : "tcp";
    $stream = @stream_socket_client(
      "{$scheme}://{$config['host']}:{$config['port']}",
      $errno,
      $errstr,
      15
    );
    if (!$stream) throw new Exception("Could not connect to SMTP host: $errstr ($errno)");

    try {
      stream_set_timeout($stream, 15);

      [$code] = qoyne_smtp_read_reply($stream); // server greeting
      if ($code !== 220) throw new Exception("Unexpected SMTP greeting code: $code");

      $ehloHost = $_SERVER["SERVER_NAME"] ?? "localhost";
      qoyne_smtp_command($stream, "EHLO {$ehloHost}", [250]);

      if ($config["encryption"] === "tls") {
        qoyne_smtp_command($stream, "STARTTLS", [220]);
        if (!stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
          throw new Exception("STARTTLS negotiation failed");
        }
        // Must re-EHLO on the now-encrypted connection.
        qoyne_smtp_command($stream, "EHLO {$ehloHost}", [250]);
      }

      qoyne_smtp_command($stream, "AUTH LOGIN", [334]);
      qoyne_smtp_command($stream, base64_encode($config["username"]), [334]);
      qoyne_smtp_command($stream, base64_encode($config["password"]), [235]);

      qoyne_smtp_command($stream, "MAIL FROM:<{$config['from_email']}>", [250]);
      qoyne_smtp_command($stream, "RCPT TO:<{$to}>", [250, 251]);

      qoyne_smtp_command($stream, "DATA", [354]);

      $fromHeader = $config["from_name"] !== ""
        ? "{$config['from_name']} <{$config['from_email']}>"
        : $config["from_email"];

      $encodedSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";
      $normalizedBody = str_replace(["\r\n", "\r"], "\n", $bodyText);
      // Dot-stuff lines starting with "." per RFC 5321, and use CRLF.
      $dataLines = explode("\n", $normalizedBody);
      foreach ($dataLines as &$dataLine) {
        if (isset($dataLine[0]) && $dataLine[0] === ".") $dataLine = "." . $dataLine;
      }
      unset($dataLine);
      $encodedBody = implode("\r\n", $dataLines);

      $headers = [
        "From: {$fromHeader}",
        "To: <{$to}>",
        "Subject: {$encodedSubject}",
        "Date: " . date("r"),
        "Message-ID: <" . bin2hex(random_bytes(16)) . "@" . $ehloHost . ">",
        "MIME-Version: 1.0",
        "Content-Type: text/plain; charset=UTF-8",
        "Content-Transfer-Encoding: 8bit",
      ];

      $message = implode("\r\n", $headers) . "\r\n\r\n" . $encodedBody . "\r\n.";
      qoyne_smtp_command($stream, $message, [250]);

      qoyne_smtp_command($stream, "QUIT", [221]);
    } finally {
      fclose($stream);
    }
  }
}

if (!function_exists("qoyne_send_mail")) {
  function qoyne_send_mail(string $to, string $subject, string $bodyText): bool {
    $config = qoyne_mailer_smtp_config();

    if ($config["host"] === "" || $config["username"] === "" || $config["password"] === "") {
      // No SMTP configured yet — keep the previous dev-safe behavior.
      // Deliberately does NOT log $bodyText: callers (e.g. Forgot Password)
      // put the raw, single-use reset link/token in the body, and this log
      // file isn't a secret store.
      error_log(sprintf("[qoyne_send_mail] SMTP not configured, logging instead. to=%s subject=%s", $to, $subject));
      return true;
    }

    try {
      qoyne_smtp_send($config, $to, $subject, $bodyText);
      error_log(sprintf("[qoyne_send_mail] sent via SMTP to=%s subject=%s", $to, $subject));
      return true;
    } catch (Throwable $e) {
      error_log(sprintf("[qoyne_send_mail] SMTP send FAILED to=%s subject=%s error=%s", $to, $subject, $e->getMessage()));
      return false;
    }
  }
}
