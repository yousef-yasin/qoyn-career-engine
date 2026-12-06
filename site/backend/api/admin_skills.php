<?php
// utbn-backend/api/admin_skills.php
// Admin CMS: search/list, add, edit and delete rows in the existing
// 14000+ row `skills` catalog (same table skills_search.php already
// serves to students) -- no parallel catalog, no invented entries.
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
require_once __DIR__ . "/../lib/student_profile_intake.php";
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "GET") {
  $q = trim((string)($_GET["q"] ?? ""));
  $page = max(1, (int)($_GET["page"] ?? 1));
  $perPage = 30;
  $offset = ($page - 1) * $perPage;

  if ($q !== "") {
    $like = "%$q%";
    $stmt = $conn->prepare("SELECT id, skill_key, skill_name, category FROM skills WHERE skill_name LIKE ? OR aliases LIKE ? ORDER BY skill_name ASC LIMIT ? OFFSET ?");
    $stmt->bind_param("ssii", $like, $like, $perPage, $offset);
    $countStmt = $conn->prepare("SELECT COUNT(*) c FROM skills WHERE skill_name LIKE ? OR aliases LIKE ?");
    $countStmt->bind_param("ss", $like, $like);
  } else {
    $stmt = $conn->prepare("SELECT id, skill_key, skill_name, category FROM skills ORDER BY id DESC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $perPage, $offset);
    $countStmt = $conn->prepare("SELECT COUNT(*) c FROM skills");
  }

  $stmt->execute();
  $res = $stmt->get_result();
  $items = [];
  while ($row = $res->fetch_assoc()) {
    $items[] = [
      "id" => (int)$row["id"],
      "skill_key" => (string)$row["skill_key"],
      "skill_name" => (string)$row["skill_name"],
      "category" => (string)($row["category"] ?? ""),
    ];
  }
  $stmt->close();

  $countStmt->execute();
  $total = (int)($countStmt->get_result()->fetch_assoc()["c"] ?? 0);
  $countStmt->close();

  json_out(["ok" => true, "items" => $items, "total" => $total, "page" => $page, "per_page" => $perPage]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$action = (string)($_POST["action"] ?? "");

if ($action === "save") {
  $id = (int)($_POST["id"] ?? 0);
  $skill_name = trim((string)($_POST["skill_name"] ?? ""));
  $category = trim((string)($_POST["category"] ?? ""));

  if ($skill_name === "") {
    json_out(["ok" => false, "error" => "MISSING_SKILL_NAME"], 400);
  }

  if ($id > 0) {
    $normName = strtolower($skill_name);
    $stmt = $conn->prepare("UPDATE skills SET skill_name=?, category=?, norm_name=? WHERE id=?");
    $stmt->bind_param("sssi", $skill_name, $category, $normName, $id);
    if (!$stmt->execute()) {
      error_log("[admin_skills.php] update failed: " . $stmt->error);
      json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
    }
    $stmt->close();
    json_out(["ok" => true, "id" => $id]);
  }

  // New skill: reuse the same dedup/slug/collision-safe creation path the
  // student "+ Add skill" flow already uses -- no separate key scheme.
  $newId = qoyne_resolve_or_create_skill($conn, $skill_name);
  if (!$newId) {
    json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
  }
  if ($category !== "") {
    $stmt = $conn->prepare("UPDATE skills SET category=? WHERE id=?");
    $stmt->bind_param("si", $category, $newId);
    $stmt->execute();
    $stmt->close();
  }
  json_out(["ok" => true, "id" => (int)$newId]);
}

if ($action === "delete") {
  $id = (int)($_POST["id"] ?? 0);
  if ($id <= 0) json_out(["ok" => false, "error" => "MISSING_ID"], 400);

  $stmt = $conn->prepare("DELETE FROM skills WHERE id = ?");
  $stmt->bind_param("i", $id);
  if (!$stmt->execute()) {
    // user_skills_ibfk_1 is ON DELETE RESTRICT -- a student already has this
    // skill on their profile. Surface that as a clear error, not a raw
    // SQL failure.
    $inUse = ($conn->errno === 1451);
    error_log("[admin_skills.php] delete failed: " . $stmt->error);
    json_out(["ok" => false, "error" => $inUse ? "SKILL_IN_USE" : "DELETE_FAILED"], $inUse ? 409 : 500);
  }
  $stmt->close();
  json_out(["ok" => true]);
}

json_out(["ok" => false, "error" => "UNKNOWN_ACTION"], 400);
