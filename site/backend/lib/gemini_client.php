<?php
/**
 * utbn-backend/lib/gemini_client.php
 *
 * Shared Gemini REST client. The HTTP-calling, model auto-resolution, and
 * caching logic here is adapted from the already-working implementation in
 * api/assistant_chat.php (a separate, pre-existing feature on index.php) --
 * reused rather than re-implemented, per this project's own rule against
 * duplicate implementations. assistant_chat.php itself is NOT modified.
 *
 * Config comes only from utbn-backend/.env (GEMINI_API_KEY, GEMINI_MODEL).
 * There is no hardcoded fallback key anywhere in this file.
 */

/**
 * Tolerant KEY=VALUE .env parser -- deliberately not parse_ini_file(),
 * which fails on this project's real .env file (comment lines containing
 * parentheses, e.g. "# OpenAI (for AI plan analysis)", trip PHP's INI
 * scanner even in RAW mode). Skips blank lines and lines starting with
 * # or ;, strips optional surrounding quotes from the value.
 *
 * Deliberately does NOT use putenv(). putenv() mutates the OS-level
 * process environment, which under Apache/mod_php is shared by every
 * request a long-lived worker process/thread ever handles -- a value set
 * by one request stays set for every later request on that same worker,
 * even after .env changes on disk. A PHP `static` array is scoped to a
 * single request under normal PHP-per-request execution (Apache resets it
 * via the Zend request-shutdown cycle even though the process itself is
 * reused), so this always reflects the *current* file on every request.
 */
function qoyne_gemini_parsed_env(): array {
    static $parsed = null;
    if ($parsed !== null) return $parsed;
    $parsed = [];

    $envPath = __DIR__ . '/../.env';
    if (!is_file($envPath)) return $parsed;

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) return $parsed;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
        if (strpos($line, '=') === false) continue;

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        if (strlen($value) >= 2) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        if ($key !== '') $parsed[$key] = $value;
    }

    // Tests only (CLI): override individual keys without touching .env.
    if (PHP_SAPI === 'cli' && is_array($GLOBALS['QOYNE_GEMINI_TEST_ENV'] ?? null)) {
        $parsed = array_merge($parsed, $GLOBALS['QOYNE_GEMINI_TEST_ENV']);
    }
    return $parsed;
}

// Kept for backward compatibility with any external caller expecting this
// name to exist; no longer uses putenv().
function qoyne_gemini_load_env(): void {
    qoyne_gemini_parsed_env();
}

function qoyne_gemini_api_key(): string {
    $env = qoyne_gemini_parsed_env();
    return trim((string)($env['GEMINI_API_KEY'] ?? ''));
}

function qoyne_gemini_configured_model(): string {
    $env = qoyne_gemini_parsed_env();
    return trim((string)($env['GEMINI_MODEL'] ?? ''));
}

function qoyne_http_post_json(string $url, array $payload, int $timeoutSeconds = 30): array {
    $retryAfter = null;
    $ch = qoyne_http_post_json_handle($url, $payload, $timeoutSeconds, $retryAfter);
    $res = curl_exec($ch);
    return qoyne_http_post_json_result($ch, $res, $retryAfter);
}

/**
 * The curl handle qoyne_http_post_json() executes -- split out so
 * qoyne_gemini_ask_many() can run several of the exact same requests
 * concurrently via curl_multi. Retry-After (seconds form) is captured into
 * $retryAfter so callers that schedule retries can honor it.
 */
function qoyne_http_post_json_handle(string $url, array $payload, int $timeoutSeconds, ?int &$retryAfter) {
    $retryAfter = null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSeconds,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$retryAfter) {
            if (preg_match('/^Retry-After:\s*(\d+)\s*$/i', $line, $m)) $retryAfter = (int)$m[1];
            return strlen($line);
        },
    ]);
    return $ch;
}

/**
 * Decodes a finished qoyne_http_post_json_handle() request; exposes
 * Retry-After as '__retry_after' (int|null). $err overrides curl_error()
 * (curl_multi reports transfer errors through curl_multi_info_read).
 */
function qoyne_http_post_json_result($ch, $res, ?int $retryAfter, ?string $err = null): array {
    if ($err === null) $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) return ['__ok' => false, '__err' => $err, '__code' => $code, '__raw' => $res, '__retry_after' => $retryAfter];
    $json = json_decode($res ?: '{}', true);
    if (!is_array($json)) $json = ['raw' => $res];
    $json['__ok'] = ($code >= 200 && $code < 300);
    $json['__code'] = $code;
    $json['__retry_after'] = $retryAfter;
    return $json;
}

/**
 * Structured view of a failed generateContent response, so callers can tell
 * a transient overload from a per-minute rate limit from a hard daily quota
 * without string-matching the message:
 *   retry_after_seconds -- Retry-After header, else google.rpc.RetryInfo
 *                          retryDelay ("33s"/"1.5s"), else the message's own
 *                          "Please retry in Xs" hint; null if none given.
 *   quota_ids           -- google.rpc.QuotaFailure violations[].quotaId,
 *                          e.g. "GenerateRequestsPerDayPerProjectPerModel-FreeTier".
 */
function qoyne_gemini_error_details(array $out): array {
    $retryAfter = isset($out['__retry_after']) ? (int)$out['__retry_after'] : null;
    $quotaIds = [];
    $details = $out['error']['details'] ?? [];
    if (is_array($details)) {
        foreach ($details as $d) {
            if (!is_array($d)) continue;
            $type = (string)($d['@type'] ?? '');
            if ($retryAfter === null && substr($type, -9) === 'RetryInfo' && isset($d['retryDelay'])
                && preg_match('/^([0-9.]+)s$/', (string)$d['retryDelay'], $m)) {
                $retryAfter = (int)ceil((float)$m[1]);
            }
            if (substr($type, -12) === 'QuotaFailure' && is_array($d['violations'] ?? null)) {
                foreach ($d['violations'] as $v) {
                    if (is_array($v) && !empty($v['quotaId'])) $quotaIds[] = (string)$v['quotaId'];
                }
            }
        }
    }
    $msg = (string)($out['error']['message'] ?? '');
    if ($retryAfter === null && preg_match('/retry in ([0-9.]+)s/i', $msg, $m)) {
        $retryAfter = (int)ceil((float)$m[1]);
    }
    return ['retry_after_seconds' => $retryAfter, 'quota_ids' => $quotaIds];
}

/**
 * Classifies a failed qoyne_gemini_ask() result (shared by every caller that
 * decides whether to retry -- Luma's scheduled retry and the student
 * analysis stage's short in-request retry):
 *   transient       -- 500/502/503/504, INTERNAL/UNAVAILABLE/DEADLINE_EXCEEDED,
 *                      transport errors (timeout/reset), empty response
 *   rate_limited    -- 429/RESOURCE_EXHAUSTED on a per-minute style quota
 *   quota_exhausted -- 429 on a per-day quota, "limit: 0" (no quota on this
 *                      tier), or a Retry-After beyond $maxRateLimitWaitSeconds
 *   permanent       -- 400/401/403/404 and any other 4xx, missing API key
 * Returns ["kind" => string, "retry_after" => ?int].
 */
function qoyne_gemini_classify_failure(array $result, int $maxRateLimitWaitSeconds = 300): array {
    $code = (int)($result["http_code"] ?? 0);
    $status = strtoupper((string)($result["error_status"] ?? ""));
    $error = (string)($result["error"] ?? "");
    $retryAfter = isset($result["retry_after_seconds"]) ? (int)$result["retry_after_seconds"] : null;
    $quotaIds = is_array($result["quota_ids"] ?? null) ? $result["quota_ids"] : [];

    if ($error === "GEMINI_API_KEY_MISSING") return ["kind" => "permanent", "retry_after" => null];

    if ($code === 429 || $status === "RESOURCE_EXHAUSTED") {
        $hardQuota = false;
        foreach ($quotaIds as $q) {
            if (stripos((string)$q, "PerDay") !== false) $hardQuota = true;
        }
        if (preg_match('/\blimit:\s*0\b/i', $error)) $hardQuota = true;
        if ($retryAfter !== null && $retryAfter > $maxRateLimitWaitSeconds) $hardQuota = true;
        return ["kind" => $hardQuota ? "quota_exhausted" : "rate_limited", "retry_after" => $retryAfter];
    }

    if (in_array($code, [500, 502, 503, 504], true)
        || in_array($status, ["INTERNAL", "UNAVAILABLE", "DEADLINE_EXCEEDED", "BAD_GATEWAY"], true)) {
        return ["kind" => "transient", "retry_after" => $retryAfter];
    }
    if ($code >= 400 && $code < 500) return ["kind" => "permanent", "retry_after" => null];

    // Other 5xx, transport errors (http_code 0) and GEMINI_EMPTY_RESPONSE.
    return ["kind" => "transient", "retry_after" => $retryAfter];
}

function qoyne_http_get_json(string $url, int $timeoutSeconds = 20): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSeconds,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) return ['__ok' => false, '__err' => $err, '__code' => $code, '__raw' => $res];
    $json = json_decode($res ?: '{}', true);
    if (!is_array($json)) $json = ['raw' => $res];
    $json['__ok'] = ($code >= 200 && $code < 300);
    $json['__code'] = $code;
    return $json;
}

function qoyne_gemini_model_cache_path(): string {
    $dir = __DIR__ . '/../cache';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    return $dir . '/gemini_model.json';
}

function qoyne_gemini_load_cached_model(): ?array {
    $p = qoyne_gemini_model_cache_path();
    if (!file_exists($p)) return null;
    $data = json_decode((string)file_get_contents($p), true);
    if (!is_array($data)) return null;
    $ts = (int)($data['ts'] ?? 0);
    if ($ts && (time() - $ts) > 3600) return null;
    if (empty($data['model'])) return null;
    return $data;
}

function qoyne_gemini_save_cached_model(string $apiVersion, string $model): void {
    $p = qoyne_gemini_model_cache_path();
    @file_put_contents($p, json_encode([
        'ts' => time(),
        'apiVersion' => $apiVersion,
        'model' => $model,
    ], JSON_UNESCAPED_UNICODE));
}

function qoyne_gemini_pick_best_model(array $models): ?string {
    $candidates = [];
    foreach ($models as $m) {
        $name = (string)($m['name'] ?? '');
        $methods = $m['supportedGenerationMethods'] ?? [];
        if (!$name || strpos($name, 'models/') !== 0) continue;
        if (!is_array($methods)) $methods = [];
        if (!in_array('generateContent', $methods, true)) continue;
        $candidates[] = $name;
    }
    if (!$candidates) return null;

    $prefer = ['gemini-3', 'gemini-2.5', 'gemini-2', 'gemini-1.5', 'gemini-1', 'flash', 'pro'];
    usort($candidates, function ($a, $b) use ($prefer) {
        $sa = 0; $sb = 0;
        foreach ($prefer as $i => $p) {
            if (stripos($a, $p) !== false) $sa += (100 - $i);
            if (stripos($b, $p) !== false) $sb += (100 - $i);
        }
        if ($sa === $sb) return strcmp($a, $b);
        return ($sa > $sb) ? -1 : 1;
    });

    return $candidates[0];
}

/**
 * Optional GEMINI_FALLBACK_MODEL (.env). Used only when the configured
 * GEMINI_MODEL is unresponsive at the transport level (connection accepted,
 * no HTTP response before the timeout) -- seen with a listed model that
 * never answered while other models on the same key answered in seconds.
 * Without it, behaviour is unchanged.
 */
function qoyne_gemini_fallback_model(): string {
    $m = trim((string)(qoyne_gemini_parsed_env()['GEMINI_FALLBACK_MODEL'] ?? ''));
    if ($m === '') return '';
    return (strpos($m, 'models/') === 0) ? $m : ('models/' . $m);
}

const QOYNE_GEMINI_UNRESPONSIVE_TTL = 600; // seconds a hanging model is skipped

function qoyne_gemini_unresponsive_path(): string {
    return dirname(qoyne_gemini_model_cache_path()) . '/gemini_unresponsive.json';
}

/** True for a transport failure with no HTTP response at all (timeout / connection reset). */
function qoyne_gemini_is_transport_failure(array $out): bool {
    return !($out['__ok'] ?? false) && (int)($out['__code'] ?? 0) === 0 && !empty($out['__err']);
}

function qoyne_gemini_mark_unresponsive(string $model): void {
    $p = qoyne_gemini_unresponsive_path();
    $data = json_decode((string)@file_get_contents($p), true);
    if (!is_array($data)) $data = [];
    $data[$model] = time();
    @file_put_contents($p, json_encode($data), LOCK_EX);
    error_log("[gemini_client] model {$model} unresponsive; using GEMINI_FALLBACK_MODEL for " . QOYNE_GEMINI_UNRESPONSIVE_TTL . "s");
}

function qoyne_gemini_model_unresponsive(string $model): bool {
    $data = json_decode((string)@file_get_contents(qoyne_gemini_unresponsive_path()), true);
    $ts = is_array($data) ? (int)($data[$model] ?? 0) : 0;
    return $ts > 0 && (time() - $ts) < QOYNE_GEMINI_UNRESPONSIVE_TTL;
}

/**
 * The configured model, or GEMINI_FALLBACK_MODEL while the configured one is
 * marked unresponsive. Same shape as qoyne_gemini_resolve_model().
 */
function qoyne_gemini_effective_model(string $apiKey): array {
    $resolved = qoyne_gemini_resolve_model($apiKey, qoyne_gemini_configured_model());
    $fallback = qoyne_gemini_fallback_model();
    if ($resolved['forced'] && $fallback !== '' && $fallback !== $resolved['model']
        && qoyne_gemini_model_unresponsive($resolved['model'])) {
        return ['apiVersion' => $resolved['apiVersion'], 'model' => $fallback, 'forced' => true, 'fallback' => true];
    }
    return $resolved;
}

function qoyne_gemini_resolve_model(string $apiKey, string $forcedModel = ''): array {
    $forced = trim($forcedModel);
    if ($forced !== '') {
        $name = (strpos($forced, 'models/') === 0) ? $forced : ('models/' . $forced);
        return ['apiVersion' => 'v1', 'model' => $name, 'forced' => true];
    }

    $cached = qoyne_gemini_load_cached_model();
    if ($cached) {
        return ['apiVersion' => (string)$cached['apiVersion'], 'model' => (string)$cached['model'], 'forced' => false];
    }

    foreach (['v1', 'v1beta'] as $ver) {
        $base = "https://generativelanguage.googleapis.com/{$ver}";
        $resp = qoyne_http_get_json($base . '/models?key=' . urlencode($apiKey));
        if (!($resp['__ok'] ?? false)) continue;
        $models = $resp['models'] ?? [];
        if (!is_array($models)) $models = [];
        $best = qoyne_gemini_pick_best_model($models);
        if ($best) {
            qoyne_gemini_save_cached_model($ver, $best);
            return ['apiVersion' => $ver, 'model' => $best, 'forced' => false];
        }
    }

    return ['apiVersion' => 'v1', 'model' => 'models/gemini-2.5-flash', 'forced' => false];
}

function qoyne_gemini_extract_text(array $data): ?string {
    return $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
}

/**
 * Runs a single generateContent call with automatic model resolution,
 * cache-aware retry on NOT_FOUND/unsupported-model errors (same logic as
 * assistant_chat.php), and low temperature for grounded, non-creative
 * answers. Returns ['ok'=>bool, 'text'=>?string, 'error'=>?string, 'model'=>?string].
 *
 * $priorTurns (optional): real multi-turn conversation history, oldest
 * first, each entry ['role' => 'user'|'model', 'text' => '...']. When
 * provided, these are sent as genuine prior turns in the Gemini `contents`
 * array (not flattened into the prompt text), with $prompt as the final
 * user turn. Backward compatible: omitting it keeps the original
 * single-turn behavior exactly as before.
 */
function qoyne_gemini_ask(string $prompt, array $priorTurns = [], int $timeoutSeconds = 30): array {
    $apiKey = qoyne_gemini_api_key();
    if ($apiKey === '') {
        return ['ok' => false, 'text' => null, 'error' => 'GEMINI_API_KEY_MISSING', 'model' => null];
    }

    $resolved = qoyne_gemini_effective_model($apiKey);
    $apiVersion = $resolved['apiVersion'];
    $model = $resolved['model'];

    $contents = qoyne_gemini_contents($prompt, $priorTurns);

    $call = function (string $apiVersion, string $model) use ($apiKey, $contents, $timeoutSeconds) {
        $seam = $GLOBALS['QOYNE_GEMINI_TEST_HTTP'] ?? null;   // tests only: fake transport
        if (is_callable($seam)) return $seam($model);
        [$url, $payload] = qoyne_gemini_request($apiVersion, $model, $apiKey, $contents);
        return qoyne_http_post_json($url, $payload, $timeoutSeconds);
    };

    $out = $call($apiVersion, $model);

    // Configured model accepted the connection but never answered: mark it
    // and fail over once to GEMINI_FALLBACK_MODEL (if configured).
    $fallback = qoyne_gemini_fallback_model();
    if (qoyne_gemini_is_transport_failure($out) && !empty($resolved['forced']) && empty($resolved['fallback'])
        && $fallback !== '' && $fallback !== $model) {
        qoyne_gemini_mark_unresponsive($model);
        $model = $fallback;
        $out = $call($apiVersion, $model);
    }

    if (qoyne_gemini_needs_model_retry($out)) {
        @unlink(qoyne_gemini_model_cache_path());
        $resolved = qoyne_gemini_resolve_model($apiKey, '');
        $apiVersion = $resolved['apiVersion'];
        $model = $resolved['model'];
        $out = $call($apiVersion, $model);
    }

    return qoyne_gemini_result_from_response($out, $model);
}

function qoyne_gemini_contents(string $prompt, array $priorTurns = []): array {
    $contents = [];
    foreach ($priorTurns as $turn) {
        $role = (($turn['role'] ?? '') === 'model') ? 'model' : 'user';
        $text = trim((string)($turn['text'] ?? ''));
        if ($text === '') continue;
        $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $prompt]]];
    return $contents;
}

/** [url, payload] for one generateContent request. */
function qoyne_gemini_request(string $apiVersion, string $model, string $apiKey, array $contents): array {
    $url = "https://generativelanguage.googleapis.com/{$apiVersion}/{$model}:generateContent?key=" . urlencode($apiKey);
    $payload = [
        'contents' => $contents,
        'generationConfig' => [ 'temperature' => 0.2 ],
    ];
    return [$url, $payload];
}

/** NOT_FOUND / unsupported-model response: re-resolve the model and call once more. */
function qoyne_gemini_needs_model_retry(array $out): bool {
    if ($out['__ok'] ?? false) return false;
    $httpCode = (int)($out['__code'] ?? 0);
    $errStatus = $out['error']['status'] ?? null;
    $errMsg = $out['error']['message'] ?? null;
    if ($httpCode === 404 || (is_string($errStatus) && $errStatus === 'NOT_FOUND')) return true;
    if (is_string($errMsg) && stripos($errMsg, 'not supported') !== false) return true;
    return false;
}

/** Turns a decoded generateContent response into qoyne_gemini_ask()'s result shape. */
function qoyne_gemini_result_from_response(array $out, string $model): array {
    if (!($out['__ok'] ?? false)) {
        // Surface the real upstream reason (e.g. daily free-tier quota
        // exhausted) instead of just the bare HTTP status -- the status
        // alone ("GEMINI_HTTP_429") looks identical whether the cause is
        // rate limiting, quota exhaustion, or a bad request, and hides the
        // actual diagnosis from anyone reading the API response or logs.
        $finalStatus = $out['error']['status'] ?? null;
        $finalMsg = $out['error']['message'] ?? null;
        $detail = trim((is_string($finalStatus) ? "$finalStatus: " : '') . (is_string($finalMsg) ? $finalMsg : ''));
        $code = 'GEMINI_HTTP_' . ($out['__code'] ?? 0);
        if ($detail === '' && !empty($out['__err'])) $detail = 'TRANSPORT: ' . $out['__err'];
        error_log('[gemini_client] Gemini call failed: ' . $code . ($detail !== '' ? " — $detail" : ''));
        $structured = qoyne_gemini_error_details($out);
        return [
            'ok' => false,
            'text' => null,
            'error' => $detail !== '' ? "$code: $detail" : $code,
            'model' => $model,
            // Additive structured fields (existing callers ignore them).
            'http_code' => (int)($out['__code'] ?? 0),
            'error_status' => is_string($finalStatus) ? $finalStatus : null,
            'retry_after_seconds' => $structured['retry_after_seconds'],
            'quota_ids' => $structured['quota_ids'],
        ];
    }

    $text = qoyne_gemini_extract_text($out);
    if (!$text) {
        return ['ok' => false, 'text' => null, 'error' => 'GEMINI_EMPTY_RESPONSE', 'model' => $model] + qoyne_gemini_usage($out);
    }

    return ['ok' => true, 'text' => $text, 'error' => null, 'model' => $model] + qoyne_gemini_usage($out);
}

/**
 * Token counts Gemini reports in usageMetadata (null when absent). Additive
 * fields on qoyne_gemini_ask()'s result -- existing callers ignore them.
 */
function qoyne_gemini_usage(array $out): array {
    $u = is_array($out['usageMetadata'] ?? null) ? $out['usageMetadata'] : [];
    $n = fn(string $k) => isset($u[$k]) && is_numeric($u[$k]) ? (int)$u[$k] : null;
    return [
        'prompt_tokens' => $n('promptTokenCount'),
        'output_tokens' => $n('candidatesTokenCount'),
        'thoughts_tokens' => $n('thoughtsTokenCount'),
        'total_tokens' => $n('totalTokenCount'),
    ];
}

/**
 * Several independent single-turn calls run CONCURRENTLY (curl_multi), each
 * built, sent and decoded exactly like qoyne_gemini_ask() -- every result
 * has qoyne_gemini_ask()'s shape. $onResult($key, $result) fires as each
 * call finishes, so callers can persist it immediately. A NOT_FOUND /
 * unsupported-model response falls back to qoyne_gemini_ask() for that
 * prompt (its model re-resolution). No retries here: callers own retry
 * policy. Returns results keyed like $prompts.
 */
function qoyne_gemini_ask_many(array $prompts, int $timeoutSeconds = 30, ?callable $onResult = null): array {
    $results = [];
    $emit = function ($k, array $r) use (&$results, $onResult) {
        $results[$k] = $r;
        if ($onResult) $onResult($k, $r);
    };
    if (!$prompts) return [];

    $apiKey = qoyne_gemini_api_key();
    if ($apiKey === '') {
        foreach ($prompts as $k => $_) $emit($k, ['ok' => false, 'text' => null, 'error' => 'GEMINI_API_KEY_MISSING', 'model' => null]);
        return $results;
    }
    $resolved = qoyne_gemini_effective_model($apiKey);
    $markedUnresponsive = false;

    $mh = curl_multi_init();
    $keyOf = [];
    $retryAfter = [];
    foreach ($prompts as $k => $prompt) {
        [$url, $payload] = qoyne_gemini_request($resolved['apiVersion'], $resolved['model'], $apiKey, qoyne_gemini_contents($prompt));
        $retryAfter[$k] = null;
        $ch = qoyne_http_post_json_handle($url, $payload, $timeoutSeconds, $retryAfter[$k]);
        $keyOf[spl_object_id($ch)] = $k;
        curl_multi_add_handle($mh, $ch);
    }

    do {
        $mstatus = curl_multi_exec($mh, $running);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $k = $keyOf[spl_object_id($ch)];
            $err = ($info['result'] !== CURLE_OK) ? (curl_error($ch) ?: curl_strerror($info['result'])) : '';
            $res = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
            $out = qoyne_http_post_json_result($ch, $res, $retryAfter[$k], $err);
            // No in-call retry here (callers own retry policy), but remember a
            // hanging configured model so the caller's next attempt uses the fallback.
            if (!$markedUnresponsive && qoyne_gemini_is_transport_failure($out) && !empty($resolved['forced'])
                && empty($resolved['fallback']) && qoyne_gemini_fallback_model() !== '' && qoyne_gemini_fallback_model() !== $resolved['model']) {
                qoyne_gemini_mark_unresponsive($resolved['model']);
                $markedUnresponsive = true;
            }
            $emit($k, qoyne_gemini_needs_model_retry($out)
                ? qoyne_gemini_ask($prompts[$k], [], $timeoutSeconds)
                : qoyne_gemini_result_from_response($out, $resolved['model']));
        }
        if ($running && $mstatus === CURLM_OK && curl_multi_select($mh, 1.0) === -1) usleep(10000);
    } while ($running && $mstatus === CURLM_OK);
    curl_multi_close($mh);

    foreach ($prompts as $k => $_) {
        if (!array_key_exists($k, $results)) {
            $emit($k, ['ok' => false, 'text' => null, 'error' => 'GEMINI_HTTP_0: TRANSPORT: curl_multi error ' . $mstatus,
                       'model' => $resolved['model'], 'http_code' => 0, 'error_status' => null, 'retry_after_seconds' => null, 'quota_ids' => []]);
        }
    }
    return $results;
}
