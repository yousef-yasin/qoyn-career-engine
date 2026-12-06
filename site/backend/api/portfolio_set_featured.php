<?php
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$user_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;

if ($user_id <= 0) {
  http_response_code(401);
  echo json_encode([
    "ok" => false,
    "error" => "NOT_LOGGED_IN"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

require_once __DIR__ . '/csrf.php';
csrf_verify_request();

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input) || !isset($input["featured"]) || !is_array($input["featured"])) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "error" => "INVALID_BODY"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

function fail($code, $error) {
  http_response_code($code);
  echo json_encode(["ok" => false, "error" => $error], JSON_UNESCAPED_UNICODE);
  exit;
}

$MAX_FEATURED = 6;

// Only these three sources support portfolio_project_displays — matches
// exactly the ref_type vocabulary used everywhere else in this feature.
// Table each ref_type's ownership check reads from.
$ownerColumnByRefType = [
  "phase2_submission"      => ["table" => "phase2_submissions",       "column" => "user_id"],
  "phase3_task_submission" => ["table" => "phase3_task_submissions",  "column" => "student_id"],
  "phase3_submission"      => ["table" => "phase3_submissions",       "column" => "student_id"]
];

$items = $input["featured"];

if (count($items) > $MAX_FEATURED) {
  fail(400, "TOO_MANY_FEATURED");
}

// Validate shape and de-duplicate (ref_type, ref_id) pairs before touching
// the database at all.
$clean = [];
$seen = [];
foreach ($items as $i => $item) {
  if (!is_array($item) || !isset($item["ref_type"], $item["ref_id"])) {
    fail(400, "INVALID_ITEM");
  }
  $refType = (string)$item["ref_type"];
  $refId = (int)$item["ref_id"];

  if (!isset($ownerColumnByRefType[$refType])) {
    fail(400, "INVALID_REF_TYPE");
  }
  if ($refId <= 0) {
    fail(400, "INVALID_REF_ID");
  }
  $key = $refType . ":" . $refId;
  if (isset($seen[$key])) {
    fail(400, "DUPLICATE_ITEM");
  }
  $seen[$key] = true;
  $clean[] = ["ref_type" => $refType, "ref_id" => $refId, "rank" => count($clean)];
}

// Ownership check — every ref_id must belong to the session user. Fail the
// whole request if any single one doesn't; a partial feature would be worse
// than no feature, and this is the one place a wrong ref could let a
// student feature (or worse, silently attach display data to) someone
// else's submission.
foreach ($clean as $item) {
  $meta = $ownerColumnByRefType[$item["ref_type"]];
  $sql = "SELECT {$meta['column']} AS owner_id FROM {$meta['table']} WHERE id = ?";
  $stmt = $conn->prepare($sql);
  if (!$stmt) {
    fail(500, "OWNERSHIP_CHECK_FAILED");
  }
  $stmt->bind_param("i", $item["ref_id"]);
  if (!$stmt->execute()) {
    fail(500, "OWNERSHIP_CHECK_FAILED");
  }
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row || (int)$row["owner_id"] !== $user_id) {
    fail(403, "NOT_OWNER");
  }
}

$conn->begin_transaction();

try {
  // Clear every currently-featured row for this user first — anything not
  // present in the new list is being unfeatured. Left NULL, not deleted:
  // the row may still hold a real portfolio_summary/cover_image_path.
  $clearStmt = $conn->prepare("
    UPDATE portfolio_project_displays SET feature_rank = NULL WHERE user_id = ?
  ");
  if (!$clearStmt) throw new Exception("PREPARE_CLEAR_FAILED");
  $clearStmt->bind_param("i", $user_id);
  if (!$clearStmt->execute()) throw new Exception("CLEAR_FAILED");

  $upsertStmt = $conn->prepare("
    INSERT INTO portfolio_project_displays (user_id, ref_type, ref_id, feature_rank)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE feature_rank = VALUES(feature_rank)
  ");
  if (!$upsertStmt) throw new Exception("PREPARE_UPSERT_FAILED");

  foreach ($clean as $item) {
    $upsertStmt->bind_param("isii", $user_id, $item["ref_type"], $item["ref_id"], $item["rank"]);
    if (!$upsertStmt->execute()) throw new Exception("UPSERT_FAILED");
  }

  $conn->commit();
} catch (Exception $e) {
  $conn->rollback();
  fail(500, "SAVE_FAILED");
}

echo json_encode([
  "ok" => true,
  "featured" => $clean
], JSON_UNESCAPED_UNICODE);
exit;
