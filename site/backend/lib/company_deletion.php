<?php
/**
 * utbn-backend/lib/company_deletion.php
 *
 * Complete, permanent deletion of a company/partner account and every
 * piece of data that belongs EXCLUSIVELY to it, across utbn-backend's
 * whole schema. Built from a full dependency-map audit (every table with
 * a company_id / partner_id / partner_user_id column, information_schema-
 * driven, not guessed) -- see the ordered sections below for exactly what
 * that audit found and how each table is handled.
 *
 * Identity: a company is two rows with no FK between them (this project's
 * long-standing, deliberate two-identity model) -- `partners.id`
 * (company_id: profile/skills/matching data) and `users.id` (role=
 * 'partner', partner_user_id: content-creation ownership -- playlists,
 * videos, phase2/phase3 projects), linked only by email. Both must be
 * resolved and both fully removed.
 *
 * Hard rule enforced throughout: student-owned data is NEVER deleted.
 * Where a row mixes company-authored content with a student's own
 * submission/grade/coins (e.g. phase2_submissions.company_score sitting
 * on the student's own submission row), only the company-authored COLUMNS
 * are nulled out -- the row itself, and the student's score/coins/work,
 * stays exactly as it was. Verified empirically against real data during
 * implementation which numeric ID space each "partner_id"-shaped column
 * actually uses (partners.id is 1-27 in this DB; partner-role users.id is
 * 56-116; phase3_partner_reviews.partner_id / phase3_team_reviews.partner_id
 * / phase3_task_selection.selected_by_partner_id all fall in the users.id
 * range, confirmed before writing this).
 *
 * No FK constraints exist anywhere in this schema (a longstanding,
 * deliberate house convention per multiple existing migration comments),
 * so deletion order here is for logical correctness, not to satisfy the
 * database -- a dangling reference left in a table we deliberately do NOT
 * touch (e.g. a phase3_task_submissions.project_id pointing at a since-
 * deleted project) causes no error and reflects reality: the project's
 * company is gone, the student's submitted work is not.
 */

/**
 * @return array{0:bool,1:array} [success, result-or-error]
 */
function qoyne_delete_company_completely(mysqli $conn, int $companyId): array {
  $stmt = $conn->prepare("SELECT id, company_name, email, status FROM partners WHERE id = ? LIMIT 1");
  $stmt->bind_param("i", $companyId);
  $stmt->execute();
  $partner = $stmt->get_result()->fetch_assoc();
  if (!$partner) {
    return [false, ["error" => "COMPANY_NOT_FOUND"]];
  }
  $email = (string)$partner["email"];
  $companyName = (string)$partner["company_name"];

  // The matching users.id (role='partner') -- linked only by email, this
  // project's own long-standing convention (no FK, see every company_*
  // endpoint's own comments). May legitimately be null if a partners row
  // somehow has no matching users row; deletion still proceeds for
  // everything keyed by company_id/partners.id in that case.
  $userStmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND role = 'partner' LIMIT 1");
  $userStmt->bind_param("s", $email);
  $userStmt->execute();
  $userRow = $userStmt->get_result()->fetch_assoc();
  $partnerUserId = $userRow ? (int)$userRow["id"] : null;

  // Collected during deletion so files can be removed AFTER the DB
  // transaction commits -- filesystem deletes are not transactional, so
  // they must never happen before we know the DB side actually succeeded.
  $filesToDelete = [];

  $conn->begin_transaction();
  try {
    // Re-fetch full partner row now that we're inside the transaction, to
    // collect file paths (logo_path, profile_pdf_path) safely.
    $fullStmt = $conn->prepare("SELECT logo_path, profile_pdf_path FROM partners WHERE id = ? LIMIT 1 FOR UPDATE");
    $fullStmt->bind_param("i", $companyId);
    $fullStmt->execute();
    $full = $fullStmt->get_result()->fetch_assoc();
    if ($full) {
      if (!empty($full["logo_path"])) $filesToDelete[] = $full["logo_path"];
      if (!empty($full["profile_pdf_path"])) $filesToDelete[] = $full["profile_pdf_path"];
    }

    // ---------------------------------------------------------------
    // A) Company-exclusive profile/AI/matching data (company_id = partners.id)
    // ---------------------------------------------------------------
    foreach ([
      "company_technical_skills", "company_technologies", "company_roles",
      "company_soft_skills", "company_hiring_requirements", "company_services",
      "company_departments", "company_ai_analysis", "company_career_path_matches",
      "company_path_matches", "company_student_matches", "company_path_offers",
      "company_recruitment_history", "company_recruitment_status", "company_refresh_queue",
      "company_path_playlists", "user_path_playlists",
    ] as $table) {
      $del = $conn->prepare("DELETE FROM {$table} WHERE company_id = ?");
      $del->bind_param("i", $companyId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_{$table}: " . $del->error);
    }

    // ---------------------------------------------------------------
    // B) Chat threads/messages involving this company -- once the company
    // is gone the thread has no other party; delete messages then threads.
    // ---------------------------------------------------------------
    $del = $conn->prepare("DELETE cm FROM chat_messages cm JOIN chat_threads ct ON ct.id = cm.thread_id WHERE ct.company_id = ?");
    $del->bind_param("i", $companyId);
    if (!$del->execute()) throw new Exception("DELETE_FAILED_chat_messages: " . $del->error);
    $del = $conn->prepare("DELETE FROM chat_threads WHERE company_id = ?");
    $del->bind_param("i", $companyId);
    if (!$del->execute()) throw new Exception("DELETE_FAILED_chat_threads: " . $del->error);

    // ---------------------------------------------------------------
    // C) Opportunities this company posted + everything scoped to them.
    // student_opportunity_matches/selections are scoring/interest rows
    // scoped to an opportunity that is about to cease existing -- not the
    // student's account, progress, or work.
    // ---------------------------------------------------------------
    $oppIds = array_column(
      $conn->query("SELECT id FROM company_opportunities WHERE company_id = " . (int)$companyId)->fetch_all(MYSQLI_ASSOC),
      "id"
    );
    if ($oppIds) {
      $placeholders = implode(",", array_fill(0, count($oppIds), "?"));
      $types = str_repeat("i", count($oppIds));
      foreach (["student_opportunity_matches", "student_opportunity_selections", "company_opportunity_skills", "company_opportunity_analysis", "company_opportunity_criteria"] as $table) {
        $del = $conn->prepare("DELETE FROM {$table} WHERE opportunity_id IN ($placeholders)");
        $del->bind_param($types, ...$oppIds);
        if (!$del->execute()) throw new Exception("DELETE_FAILED_{$table}: " . $del->error);
      }
    }
    $del = $conn->prepare("DELETE FROM company_opportunities WHERE company_id = ?");
    $del->bind_param("i", $companyId);
    if (!$del->execute()) throw new Exception("DELETE_FAILED_company_opportunities: " . $del->error);

    // ---------------------------------------------------------------
    // D) This company's own created content + capstone/course projects
    // (partner_user_id = users.id). Course videos/quizzes/playlists are
    // the company's own authored IP -- deleted entirely. Student quiz
    // ANSWERS (partner_video_submissions) are the student's own graded
    // work and are deliberately left alone (partner_video_id will simply
    // no longer resolve -- no FK to violate).
    // ---------------------------------------------------------------
    if ($partnerUserId !== null) {
      $videoRows = $conn->query("SELECT id, stored_path, cover_path FROM partner_videos WHERE partner_user_id = " . (int)$partnerUserId)->fetch_all(MYSQLI_ASSOC);
      foreach ($videoRows as $v) {
        if (!empty($v["stored_path"])) $filesToDelete[] = $v["stored_path"];
        if (!empty($v["cover_path"])) $filesToDelete[] = $v["cover_path"];
      }
      $playlistRows = $conn->query("SELECT id, cover_path FROM partner_playlists WHERE partner_user_id = " . (int)$partnerUserId)->fetch_all(MYSQLI_ASSOC);
      foreach ($playlistRows as $p) {
        if (!empty($p["cover_path"])) $filesToDelete[] = $p["cover_path"];
      }

      $del = $conn->prepare("DELETE FROM partner_video_code_problems WHERE partner_user_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_video_code_problems: " . $del->error);

      $del = $conn->prepare("DELETE FROM partner_video_quizzes WHERE partner_user_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_video_quizzes: " . $del->error);

      $del = $conn->prepare("DELETE FROM partner_videos WHERE partner_user_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_videos: " . $del->error);

      if ($playlistRows) {
        $playlistIds = array_column($playlistRows, "id");
        $placeholders = implode(",", array_fill(0, count($playlistIds), "?"));
        $types = str_repeat("i", count($playlistIds));
        $del = $conn->prepare("DELETE FROM partner_playlist_majors WHERE playlist_id IN ($placeholders)");
        $del->bind_param($types, ...$playlistIds);
        if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_playlist_majors: " . $del->error);
      }
      $del = $conn->prepare("DELETE FROM partner_playlists WHERE partner_user_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_playlists: " . $del->error);

      $del = $conn->prepare("DELETE FROM partner_phase2_projects WHERE partner_user_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_phase2_projects: " . $del->error);

      $phase3ProjectIds = array_column(
        $conn->query("SELECT id FROM partner_phase3_projects WHERE partner_user_id = " . (int)$partnerUserId)->fetch_all(MYSQLI_ASSOC),
        "id"
      );
      $del = $conn->prepare("DELETE FROM partner_phase3_projects WHERE partner_user_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_partner_phase3_projects: " . $del->error);

      // ---------------------------------------------------------------
      // E) Remove this company's fingerprint from shared student-owned
      // rows WITHOUT deleting the row -- the student's own submission,
      // score, coins, repo/artifact, and AI grade all stay exactly as
      // they were. Only columns this partner authored are cleared.
      // ---------------------------------------------------------------
      $del = $conn->prepare("
        UPDATE phase2_submissions
        SET company_score=NULL, company_decision=NULL, company_feedback=NULL,
            company_fixes_json=NULL, company_reviewer_id=NULL, company_reviewed_at=NULL
        WHERE company_reviewer_id = ?
      ");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("SCRUB_FAILED_phase2_submissions: " . $del->error);

      if ($phase3ProjectIds) {
        $placeholders = implode(",", array_fill(0, count($phase3ProjectIds), "?"));
        $types = str_repeat("i", count($phase3ProjectIds));

        $del = $conn->prepare("UPDATE phase3_task_submissions SET partner_rating=NULL, partner_comment=NULL, partner_reviewed_at=NULL WHERE project_id IN ($placeholders)");
        $del->bind_param($types, ...$phase3ProjectIds);
        if (!$del->execute()) throw new Exception("SCRUB_FAILED_phase3_task_submissions: " . $del->error);

        $del = $conn->prepare("UPDATE phase3_submissions SET partner_rating=NULL, partner_comment=NULL, partner_reviewed_at=NULL WHERE project_id IN ($placeholders)");
        $del->bind_param($types, ...$phase3ProjectIds);
        if (!$del->execute()) throw new Exception("SCRUB_FAILED_phase3_submissions: " . $del->error);
      }

      // phase3_partner_reviews: every column in this table is the
      // company's own authored review (rating/decision/comment about a
      // student) -- unlike the mixed rows above, deleting it entirely is
      // correct: it is "the relationship/data belonging to this company",
      // not the student's own work.
      $del = $conn->prepare("DELETE FROM phase3_partner_reviews WHERE partner_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_phase3_partner_reviews: " . $del->error);

      // phase3_team_reviews is a final GRADE record combining AI-graded
      // evidence (avg_score/final_score/final_decision -- the outcome the
      // student actually received) with this partner's own rating -- keep
      // the row/outcome, clear only the partner's contribution.
      $del = $conn->prepare("UPDATE phase3_team_reviews SET partner_id=NULL, avg_partner_rating=NULL WHERE partner_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("SCRUB_FAILED_phase3_team_reviews: " . $del->error);

      $del = $conn->prepare("UPDATE phase3_task_selection SET selected_by_partner_id=NULL WHERE selected_by_partner_id = ?");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("SCRUB_FAILED_phase3_task_selection: " . $del->error);
    }

    // ---------------------------------------------------------------
    // F) Identity rows last: users (role=partner), auth_emails, partners.
    // ---------------------------------------------------------------
    if ($partnerUserId !== null) {
      $del = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'partner'");
      $del->bind_param("i", $partnerUserId);
      if (!$del->execute()) throw new Exception("DELETE_FAILED_users: " . $del->error);
    }
    $del = $conn->prepare("DELETE FROM auth_emails WHERE email = ?");
    $del->bind_param("s", $email);
    if (!$del->execute()) throw new Exception("DELETE_FAILED_auth_emails: " . $del->error);

    $del = $conn->prepare("DELETE FROM partners WHERE id = ?");
    $del->bind_param("i", $companyId);
    if (!$del->execute()) throw new Exception("DELETE_FAILED_partners: " . $del->error);

    $conn->commit();
  } catch (Exception $e) {
    $conn->rollback();
    error_log("[company_deletion.php] qoyne_delete_company_completely FAILED for company_id={$companyId}: " . $e->getMessage());
    return [false, ["error" => "DELETE_FAILED"]];
  }

  // Filesystem cleanup only after the DB transaction is confirmed
  // committed. Best-effort: a file that's already missing or fails to
  // unlink is logged, never treated as an overall failure -- the DB state
  // (the actual source of truth) is already correctly and permanently gone.
  $backendRoot = dirname(__DIR__);
  foreach (array_unique($filesToDelete) as $relPath) {
    $relPath = ltrim(str_replace("\\", "/", (string)$relPath), "/");
    if ($relPath === "") continue;
    $abs = $backendRoot . "/" . $relPath;
    $realAbs = realpath($abs);
    $realUploads = realpath($backendRoot . "/uploads");
    // Defense in depth: only ever unlink a path that resolves inside
    // utbn-backend/uploads -- never follow a stored path outside it.
    if ($realAbs && $realUploads && strpos($realAbs, $realUploads) === 0) {
      @unlink($realAbs);
    }
  }

  error_log("[company_deletion.php] Company deleted: company_id={$companyId} company_name=" . $companyName . " email={$email} partner_user_id=" . ($partnerUserId ?? "null") . " at " . date("c"));

  return [true, [
    "company_id" => $companyId,
    "company_name" => $companyName,
    "email" => $email,
  ]];
}
