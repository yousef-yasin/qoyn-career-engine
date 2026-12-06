<?php
/**
 * utbn-backend/lib/evidence_redaction.php
 *
 * Security hardening (QOYN Security Audit - Finding C2): the AI grading
 * pipeline's evidence/grade/gate structures (built server-side by
 * ai-service/grader_v2.py and app.py, stored verbatim in the
 * evidence_json/ai_grade_json columns for later re-display) can contain
 * absolute server filesystem paths -- historically artifact_dir_abs/
 * app_root at the top level, and any "file" field nested inside
 * static_issues/issues/vision.screenshots. This walks an arbitrary
 * decoded-JSON value (whatever json_decode(..., true) produces: array,
 * scalar, or nested combination) and relativizes every absolute-looking
 * path string it finds, or reduces it to a bare filename if it can't be
 * related to a known root -- mirroring grader_v2.py's own
 * sanitize_evidence_for_client() so both layers agree on the same
 * behavior.
 *
 * Used at the HTTP response boundary only. The real, unredacted value
 * stored in the database (evidence_json/ai_grade_json columns) and used
 * for grading itself is never touched -- this only ever sanitizes a copy
 * being handed back to a client.
 */

/**
 * @param mixed $data Anything json_decode(..., true) can produce.
 * @param string $root Absolute path considered "the submission's own
 *   directory" -- a path found to be under this is relativized to it;
 *   found outside path (or when $root is "") returns just the filename.
 * @return mixed A new value of the same shape, never mutates $data.
 */
function qoyne_redact_evidence_for_client($data, string $root = "") {
  if (is_array($data)) {
    $out = [];
    foreach ($data as $k => $v) {
      // These two keys ARE the disclosure -- their bare presence names the
      // exact server directory a submission was graded in, independent of
      // whatever value they hold, so they are dropped outright rather than
      // just having their value sanitized.
      if ($k === "artifact_dir_abs" || $k === "app_root") continue;
      $out[$k] = qoyne_redact_evidence_for_client($v, $root);
    }
    return $out;
  }
  if (!is_string($data) || $data === "") {
    return $data;
  }
  return qoyne_relativize_path_for_client($data, $root);
}

/**
 * True only for a string that looks like an absolute filesystem path
 * (Windows drive-letter, or POSIX/UNC-style leading slash) -- never for
 * ordinary evidence values like scores, feedback text, relative
 * filenames, or URLs (e.g. "https://github.com/user/repo" does not start
 * with "/" and has no drive letter, so it is left untouched).
 */
function qoyne_looks_like_absolute_path(string $s): bool {
  if ($s === "") return false;
  if (preg_match('#^[A-Za-z]:[\\\\/]#', $s)) return true; // C:\... or C:/...
  if (strpos($s, "\\\\") === 0) return true;              // \\server\share (UNC)
  if ($s[0] === "/" && (!isset($s[1]) || $s[1] !== "/")) return true; // /abs/posix, not //protocol-relative
  return false;
}

function qoyne_relativize_path_for_client(string $path, string $root): string {
  if (!qoyne_looks_like_absolute_path($path)) {
    return $path;
  }

  if ($root !== "") {
    $normPath = rtrim(str_replace("\\", "/", $path), "/");
    $normRoot = rtrim(str_replace("\\", "/", $root), "/") . "/";
    if (strpos($normPath . "/", $normRoot) === 0) {
      $rel = ltrim(substr($normPath, strlen($normRoot) - 1), "/");
      return $rel === "" ? "." : $rel; // path IS root itself
    }
  }

  return basename($path);
}
