<?php
/**
 * utbn-backend/lib/zip_safety.php
 *
 * Security hardening (QOYN Security Audit - Finding C1 / M8): a shared
 * ZIP-entry validator used by every ZipArchive::extractTo() call site in
 * this codebase (api/phase2_submit_project.php, api/phase3/task_submit.php,
 * lib/phase3_grade_pipeline.php).
 *
 * The audit's C1 finding is that student-uploaded ZIPs are extracted with
 * zero validation of entry contents into a directory Apache actually
 * serves. This file adds an application-level check that does NOT depend
 * on ZipArchive::extractTo()'s own internal traversal handling (which is a
 * libzip-version-dependent behavior, not a guaranteed contract) -- every
 * entry name is validated as a plain string pattern, AND the path each
 * entry would land at is independently resolved and re-checked against the
 * destination directory, before extractTo() is ever called. If ANY entry
 * is unsafe, the whole archive is rejected and nothing is extracted --
 * extractTo() is only ever invoked once every single entry has passed.
 */

/**
 * Validates a ZIP archive's entries and extracts it only if every entry is
 * safe. Never partially extracts an unsafe archive.
 *
 * @return array{ok:bool, error:?string, entry?:string}
 *   error is one of: ZIP_EXTENSION_MISSING, ZIP_OPEN_FAILED,
 *   DEST_DIR_INVALID, ZIP_ENTRY_UNREADABLE, UNSAFE_ZIP_ENTRY,
 *   EXTRACT_FAILED. Only UNSAFE_ZIP_ENTRY indicates malicious content --
 *   every other error is the same kind of "couldn't process this archive"
 *   failure the pre-existing code already tolerated.
 */
function qoyne_safe_zip_extract(string $zipPath, string $destDir): array {
  if (!class_exists('ZipArchive')) {
    return ["ok" => false, "error" => "ZIP_EXTENSION_MISSING"];
  }

  $zip = new ZipArchive();
  if ($zip->open($zipPath) !== true) {
    return ["ok" => false, "error" => "ZIP_OPEN_FAILED"];
  }

  if (!is_dir($destDir)) {
    @mkdir($destDir, 0777, true);
  }
  $destReal = realpath($destDir);
  if ($destReal === false) {
    $zip->close();
    return ["ok" => false, "error" => "DEST_DIR_INVALID"];
  }
  // Trailing separator baked in so the prefix check below is a real
  // directory-boundary check, not a plain string-prefix check (otherwise
  // ".../unzipped-evil" would incorrectly "start with" ".../unzipped").
  $destRealNorm = rtrim(str_replace('\\', '/', $destReal), '/') . '/';

  $numFiles = $zip->numFiles;
  for ($i = 0; $i < $numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if ($name === false) {
      $zip->close();
      return ["ok" => false, "error" => "ZIP_ENTRY_UNREADABLE"];
    }

    if (!qoyne_is_safe_zip_entry_name($name)) {
      $zip->close();
      return ["ok" => false, "error" => "UNSAFE_ZIP_ENTRY", "entry" => $name];
    }

    // Belt-and-suspenders: independently resolve where this entry would
    // land and confirm it's still inside destDir, regardless of what the
    // pattern checks above already caught.
    $candidate = $destRealNorm . ltrim(str_replace('\\', '/', $name), '/');
    $resolved = qoyne_resolve_path_segments($candidate);
    if ($resolved === null || strpos($resolved . '/', $destRealNorm) !== 0) {
      $zip->close();
      return ["ok" => false, "error" => "UNSAFE_ZIP_ENTRY", "entry" => $name];
    }
  }

  $ok = $zip->extractTo($destDir);
  $zip->close();

  if (!$ok) {
    return ["ok" => false, "error" => "EXTRACT_FAILED"];
  }
  return ["ok" => true, "error" => null];
}

/**
 * True only for a ZIP entry name that cannot possibly escape the
 * extraction directory or plant a file that overrides this application's
 * own execution-disabling .htaccess for whatever subdirectory it lands in
 * (Apache's AllowOverride All for htdocs -- confirmed live on this
 * deployment -- means a nested .htaccess is fully honored, not merely
 * blocked from direct URL access by the parent .htaccess's own dotfile
 * deny rule). Checked purely as a string pattern, no filesystem access, so
 * it holds regardless of the installed PHP/libzip version's own behavior.
 */
function qoyne_is_safe_zip_entry_name(string $name): bool {
  if ($name === '') return false;

  // Defensive: NUL-byte injection has historically confused PHP path
  // functions into treating a "safe-looking" string differently than the
  // OS call underneath it.
  if (strpos($name, "\0") !== false) return false;

  // A ZIP entry name is "/"-separated per spec, but a maliciously-crafted
  // entry can still contain literal backslashes, which Windows treats as
  // directory separators -- normalize both to reason about one separator.
  $normalized = str_replace('\\', '/', $name);

  // Absolute paths ("/etc/passwd", "\\server\share\...").
  if ($normalized[0] === '/') return false;

  // Windows drive-letter absolute paths ("C:/...", "C:\...").
  if (preg_match('#^[A-Za-z]:#', $normalized)) return false;

  // Any ".." path segment, at any depth, in any position.
  foreach (explode('/', $normalized) as $part) {
    if ($part === '..') return false;
  }

  // Filenames that could override this application's own
  // execution-disabling .htaccess (or the IIS equivalent) for whatever
  // subdirectory they land in.
  $basename = strtolower(basename($normalized));
  if ($basename === '.htaccess' || $basename === '.htpasswd' || $basename === 'web.config') {
    return false;
  }

  return true;
}

/**
 * Resolves "." and ".." segments in a path string purely lexically (no
 * filesystem access, so it works for a destination path that doesn't
 * exist yet). Returns null if resolution would climb above the root the
 * path started from -- a defensive fallback in case a future entry-name
 * shape isn't caught by qoyne_is_safe_zip_entry_name() above.
 */
function qoyne_resolve_path_segments(string $path): ?string {
  $normalized = str_replace('\\', '/', $path);

  $prefix = '';
  if (preg_match('#^([A-Za-z]:)/#', $normalized, $m)) {
    $prefix = $m[1] . '/';
    $normalized = substr($normalized, strlen($m[1]) + 1);
  } elseif ($normalized !== '' && $normalized[0] === '/') {
    $prefix = '/';
    $normalized = substr($normalized, 1);
  }

  $stack = [];
  foreach (explode('/', $normalized) as $part) {
    if ($part === '' || $part === '.') continue;
    if ($part === '..') {
      if (empty($stack)) return null;
      array_pop($stack);
      continue;
    }
    $stack[] = $part;
  }

  return $prefix . implode('/', $stack);
}
