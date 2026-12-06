<?php
/**
 * utbn-backend/lib/company_recruitment.php
 *
 * Integration Phase 2 — Company Recruitment Workflow.
 * No AI involved (this is a deterministic company action, not a pipeline
 * stage), but the persistence shape mirrors Sprint 5's established pattern
 * exactly: an upsert "current state" table (company_recruitment_status,
 * UNIQUE(company_id, student_id) — one active workflow per pair) plus an
 * append-only history table (company_recruitment_history, insert-only,
 * one row per change) for full audit history, same relationship
 * company_ai_analysis has to company_path_matches/company_student_matches.
 *
 * A company may only set a status for a student who is a live Career Fit
 * match — the student's selected path (user_selected_path) is one of this
 * company's own active company_path_offers. Same live relationship
 * api/company_student_profile_get.php and lib/company_student_fit.php
 * already use, reused here rather than re-derived. Deliberately NOT gated
 * on company_student_matches (Sprint 5's deprecated, no-longer-written
 * table) — a company must not lose the ability to act on a real Career
 * Fit match just because that old pipeline never ran for this pair.
 */

const QOYNE_RECRUITMENT_STATUSES = ['saved', 'shortlisted', 'interview', 'accepted', 'rejected', 'hired'];

/**
 * Sets (creates or changes) the recruitment status for one company/student
 * pair. Requires an existing company_student_matches row. Upserts the
 * current-status table and always appends one history row, even if the
 * new status equals the current one (an explicit company action is still
 * a real event worth logging).
 */
function qoyne_set_recruitment_status(mysqli $conn, int $company_id, int $student_id, string $status): array {
  if (!in_array($status, QOYNE_RECRUITMENT_STATUSES, true)) {
    return [400, ["ok" => false, "error" => "INVALID_STATUS", "allowed" => QOYNE_RECRUITMENT_STATUSES]];
  }

  $matchStmt = $conn->prepare("
    SELECT 1
    FROM user_selected_path usp
    JOIN company_path_offers cpo ON cpo.path_id = usp.path_id AND cpo.company_id = ? AND cpo.is_active = 1
    WHERE usp.user_id = ?
    LIMIT 1
  ");
  if (!$matchStmt) { error_log("[company_recruitment.php] PREPARE_FAILED: " . $conn->error); return [500, ["ok" => false, "error" => "PREPARE_FAILED"]]; }
  $matchStmt->bind_param("ii", $company_id, $student_id);
  $matchStmt->execute();
  if (!$matchStmt->get_result()->fetch_assoc()) {
    return [403, ["ok" => false, "error" => "NOT_MATCHED", "message" => "This student has not been matched with your company."]];
  }

  $conn->begin_transaction();
  try {
    $upsertStmt = $conn->prepare("
      INSERT INTO company_recruitment_status (company_id, student_id, status)
      VALUES (?, ?, ?)
      ON DUPLICATE KEY UPDATE status = VALUES(status)
    ");
    if (!$upsertStmt) throw new Exception("PREPARE_FAILED_UPSERT: " . $conn->error);
    $upsertStmt->bind_param("iis", $company_id, $student_id, $status);
    if (!$upsertStmt->execute()) throw new Exception("UPSERT_FAILED: " . $upsertStmt->error);

    $historyStmt = $conn->prepare("
      INSERT INTO company_recruitment_history (company_id, student_id, status)
      VALUES (?, ?, ?)
    ");
    if (!$historyStmt) throw new Exception("PREPARE_FAILED_HISTORY: " . $conn->error);
    $historyStmt->bind_param("iis", $company_id, $student_id, $status);
    if (!$historyStmt->execute()) throw new Exception("HISTORY_INSERT_FAILED: " . $historyStmt->error);

    $conn->commit();
  } catch (Exception $e) {
    $conn->rollback();
    // Security hardening (QOYN Security Audit - Finding M6): raw mysqli
    // error / exception text used to be echoed straight to the client via
    // this "details" key. Log it server-side instead.
    error_log("[company_recruitment.php] qoyne_set_recruitment_status SAVE_FAILED: " . $e->getMessage());
    return [500, ["ok" => false, "error" => "SAVE_FAILED"]];
  }

  $readStmt = $conn->prepare("SELECT status, updated_at FROM company_recruitment_status WHERE company_id = ? AND student_id = ? LIMIT 1");
  $readStmt->bind_param("ii", $company_id, $student_id);
  $readStmt->execute();
  $row = $readStmt->get_result()->fetch_assoc();

  return [200, [
    "ok" => true,
    "company_id" => $company_id,
    "student_id" => $student_id,
    "status" => $row["status"] ?? $status,
    "updated_at" => $row["updated_at"] ?? null
  ]];
}

/**
 * Batched current-status lookup for a list of students, one company. Same
 * shape/intent as qoyne_student_progress_and_skills() — a single query for
 * every student a list view needs, not one query per card. Students with
 * no recruitment row yet are simply absent from the returned map.
 */
function qoyne_get_recruitment_statuses(mysqli $conn, int $company_id, array $studentIds): array {
  $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
  if (!$studentIds) return [];

  $placeholders = implode(",", array_fill(0, count($studentIds), "?"));
  $stmt = $conn->prepare("
    SELECT student_id, status, updated_at
    FROM company_recruitment_status
    WHERE company_id = ? AND student_id IN ($placeholders)
  ");
  if (!$stmt) return [];
  $types = "i" . str_repeat("i", count($studentIds));
  $stmt->bind_param($types, $company_id, ...$studentIds);
  $stmt->execute();
  $res = $stmt->get_result();

  $out = [];
  while ($r = $res->fetch_assoc()) {
    $out[(int)$r["student_id"]] = ["status" => $r["status"], "updated_at" => $r["updated_at"]];
  }
  return $out;
}

/**
 * Full history for one company/student pair, oldest first — used by the
 * single-student profile page's timeline. Not needed by the list view
 * (company_results.php), which only shows the current status pill.
 */
function qoyne_get_recruitment_history(mysqli $conn, int $company_id, int $student_id): array {
  $stmt = $conn->prepare("
    SELECT status, changed_at
    FROM company_recruitment_history
    WHERE company_id = ? AND student_id = ?
    ORDER BY changed_at ASC, id ASC
  ");
  if (!$stmt) return [];
  $stmt->bind_param("ii", $company_id, $student_id);
  $stmt->execute();
  return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
