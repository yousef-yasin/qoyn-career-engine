<?php
// utbn-backend/api/admin_career_roles.php
// Admin CMS: CRUD for career_roles -- the same table the student Career
// Interests UI (index.php) and the AI recommendation pipeline already
// read dynamically, so a change here is live immediately, no other code
// to touch.
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "GET") {
  $sql = "
    SELECT r.id, r.role_key, r.role_name, r.role_desc,
           COALESCE(sir.cnt, 0) AS students_selected
    FROM career_roles r
    LEFT JOIN (
      SELECT role_id, COUNT(*) cnt FROM student_interest_roles GROUP BY role_id
    ) sir ON sir.role_id = r.id
    ORDER BY r.id ASC
  ";
  $res = $conn->query($sql);
  $items = [];
  while ($row = $res->fetch_assoc()) {
    $items[] = [
      "id" => (int)$row["id"],
      "role_key" => (string)$row["role_key"],
      "role_name" => (string)$row["role_name"],
      "role_desc" => (string)$row["role_desc"],
      "students_selected" => (int)$row["students_selected"],
    ];
  }
  json_out(["ok" => true, "items" => $items]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$action = (string)($_POST["action"] ?? "");

if ($action === "save") {
  $id = (int)($_POST["id"] ?? 0);
  $role_key = trim((string)($_POST["role_key"] ?? ""));
  $role_name = trim((string)($_POST["role_name"] ?? ""));
  $role_desc = (string)($_POST["role_desc"] ?? "");

  if ($role_key === "" || $role_name === "") {
    json_out(["ok" => false, "error" => "MISSING_FIELDS"], 400);
  }

  if ($id > 0) {
    $stmt = $conn->prepare("UPDATE career_roles SET role_key=?, role_name=?, role_desc=? WHERE id=?");
    $stmt->bind_param("sssi", $role_key, $role_name, $role_desc, $id);
  } else {
    $stmt = $conn->prepare("INSERT INTO career_roles (role_key, role_name, role_desc) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $role_key, $role_name, $role_desc);
  }
  if (!$stmt->execute()) {
    $dup = ($conn->errno === 1062);
    error_log("[admin_career_roles.php] save failed: " . $stmt->error);
    json_out(["ok" => false, "error" => $dup ? "ROLE_KEY_TAKEN" : "SAVE_FAILED"], $dup ? 409 : 500);
  }
  $newId = $id > 0 ? $id : $stmt->insert_id;
  $stmt->close();
  json_out(["ok" => true, "id" => (int)$newId]);
}

if ($action === "delete") {
  $id = (int)($_POST["id"] ?? 0);
  if ($id <= 0) json_out(["ok" => false, "error" => "MISSING_ID"], 400);

  $check = $conn->prepare("SELECT COUNT(*) c FROM student_interest_roles WHERE role_id = ?");
  $check->bind_param("i", $id);
  $check->execute();
  $inUse = (int)($check->get_result()->fetch_assoc()["c"] ?? 0);
  $check->close();
  if ($inUse > 0) {
    json_out(["ok" => false, "error" => "ROLE_IN_USE", "count" => $inUse], 409);
  }

  $stmt = $conn->prepare("DELETE FROM career_roles WHERE id = ?");
  $stmt->bind_param("i", $id);
  if (!$stmt->execute()) {
    error_log("[admin_career_roles.php] delete failed: " . $stmt->error);
    json_out(["ok" => false, "error" => "DELETE_FAILED"], 500);
  }
  $stmt->close();
  json_out(["ok" => true]);
}

json_out(["ok" => false, "error" => "UNKNOWN_ACTION"], 400);
