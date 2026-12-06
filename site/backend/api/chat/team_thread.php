<?php
// utbn-backend/api/chat/team_thread.php
//
// Read-only resolver for "which existing chat thread is my Phase 3
// project/team chat?" -- used by my_capstone.php's restored Chat button so
// it can deep-link straight into the existing team thread instead of just
// dropping the student on the thread list.
//
// It creates nothing and changes nothing: it reuses the SAME team-chat
// membership relationship api/chat/threads.php, messages.php and
// mark_read.php already gate access on (phase3_team_members join on
// team_id + student_id). The only difference from threads.php is that it
// does NOT apply the is_archived list-filter -- a completed project's team
// chat is hidden from the sidebar list but its team members can still open
// it directly (messages.php / send.php already permit exactly that).
//
// GET, student session only. Returns the single most-recent Phase 3 team
// chat this student is a member of, or thread_id=0 when there is none.

require_once __DIR__ . "/_chat_bootstrap.php";
require_student();

$user_id = (int)($_SESSION["user_id"] ?? 0);

$st = $conn->prepare("
  SELECT
    t.id AS thread_id,
    t.team_id,
    t.phase3_project_id,
    t.is_archived,
    CONCAT('Team #', COALESCE(pt.team_no, t.team_id)) AS team_label
  FROM chat_threads t
  JOIN phase3_team_members m
    ON m.team_id = t.team_id
   AND m.student_id = ?
  LEFT JOIN phase3_teams pt
    ON pt.id = t.team_id
  WHERE t.is_team_chat = 1
    AND t.phase_source = 'phase3'
    AND t.company_id IS NOT NULL
  ORDER BY COALESCE(t.last_message_at, t.created_at) DESC, t.id DESC
  LIMIT 1
");

if (!$st) {
  chat_json(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}

$st->bind_param("i", $user_id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
  chat_json(["ok" => true, "thread_id" => 0]);
}

chat_json([
  "ok"                => true,
  "thread_id"         => (int)$row["thread_id"],
  "team_id"           => (int)$row["team_id"],
  "phase3_project_id" => (int)$row["phase3_project_id"],
  "is_archived"       => (int)$row["is_archived"],
  "team_label"        => (string)$row["team_label"],
]);
