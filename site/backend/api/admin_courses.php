<?php
// utbn-backend/api/admin_courses.php
// Admin CMS: CRUD for the existing courses -> trainings -> videos content
// tree (same tables course_detail.php already reads on the live site, so
// any change here shows up immediately for students -- no new catalog).
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "GET") {
  $courses = [];
  $res = $conn->query("SELECT id, title, description FROM courses ORDER BY id DESC");
  while ($row = $res->fetch_assoc()) {
    $courses[(int)$row["id"]] = [
      "id" => (int)$row["id"],
      "title" => (string)$row["title"],
      "description" => (string)$row["description"],
      "trainings" => [],
    ];
  }

  $trainings = [];
  $res = $conn->query("SELECT id, course_id, title, description, coin_reward, sort_order FROM trainings ORDER BY course_id ASC, sort_order ASC, id ASC");
  while ($row = $res->fetch_assoc()) {
    $trainings[(int)$row["id"]] = [
      "id" => (int)$row["id"],
      "course_id" => (int)$row["course_id"],
      "title" => (string)$row["title"],
      "description" => (string)$row["description"],
      "coin_reward" => (int)$row["coin_reward"],
      "sort_order" => (int)$row["sort_order"],
      "videos" => [],
    ];
  }

  $res = $conn->query("SELECT id, training_id, title, youtube_id, sort_order FROM videos ORDER BY training_id ASC, sort_order ASC, id ASC");
  while ($row = $res->fetch_assoc()) {
    $tid = (int)$row["training_id"];
    if (!isset($trainings[$tid])) continue;
    $trainings[$tid]["videos"][] = [
      "id" => (int)$row["id"],
      "training_id" => $tid,
      "title" => (string)$row["title"],
      "youtube_id" => (string)$row["youtube_id"],
      "sort_order" => (int)$row["sort_order"],
    ];
  }

  foreach ($trainings as $training) {
    $cid = $training["course_id"];
    if (isset($courses[$cid])) {
      $courses[$cid]["trainings"][] = $training;
    }
  }

  json_out(["ok" => true, "items" => array_values($courses)]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$action = (string)($_POST["action"] ?? "");

switch ($action) {

  case "save_course": {
    $id = (int)($_POST["id"] ?? 0);
    $title = trim((string)($_POST["title"] ?? ""));
    $description = (string)($_POST["description"] ?? "");
    if ($title === "") json_out(["ok" => false, "error" => "MISSING_TITLE"], 400);

    if ($id > 0) {
      $stmt = $conn->prepare("UPDATE courses SET title=?, description=? WHERE id=?");
      $stmt->bind_param("ssi", $title, $description, $id);
    } else {
      $stmt = $conn->prepare("INSERT INTO courses (title, description) VALUES (?, ?)");
      $stmt->bind_param("ss", $title, $description);
    }
    if (!$stmt->execute()) {
      error_log("[admin_courses.php] save_course failed: " . $stmt->error);
      json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
    }
    $newId = $id > 0 ? $id : $stmt->insert_id;
    $stmt->close();
    json_out(["ok" => true, "id" => (int)$newId]);
  }

  case "delete_course": {
    $id = (int)($_POST["id"] ?? 0);
    if ($id <= 0) json_out(["ok" => false, "error" => "MISSING_ID"], 400);

    $conn->begin_transaction();
    try {
      $stmt = $conn->prepare("DELETE v FROM videos v JOIN trainings t ON t.id = v.training_id WHERE t.course_id = ?");
      $stmt->bind_param("i", $id);
      $stmt->execute();
      $stmt->close();

      $stmt = $conn->prepare("DELETE FROM trainings WHERE course_id = ?");
      $stmt->bind_param("i", $id);
      $stmt->execute();
      $stmt->close();

      $stmt = $conn->prepare("DELETE FROM courses WHERE id = ?");
      $stmt->bind_param("i", $id);
      $stmt->execute();
      $stmt->close();

      $conn->commit();
    } catch (\Throwable $e) {
      $conn->rollback();
      error_log("[admin_courses.php] delete_course failed: " . $e->getMessage());
      json_out(["ok" => false, "error" => "DELETE_FAILED"], 500);
    }
    json_out(["ok" => true]);
  }

  case "save_training": {
    $id = (int)($_POST["id"] ?? 0);
    $course_id = (int)($_POST["course_id"] ?? 0);
    $title = trim((string)($_POST["title"] ?? ""));
    $description = (string)($_POST["description"] ?? "");
    $coin_reward = (int)($_POST["coin_reward"] ?? 0);
    $sort_order = (int)($_POST["sort_order"] ?? 0);
    if ($course_id <= 0) json_out(["ok" => false, "error" => "MISSING_COURSE_ID"], 400);
    if ($title === "") json_out(["ok" => false, "error" => "MISSING_TITLE"], 400);

    if ($id > 0) {
      $stmt = $conn->prepare("UPDATE trainings SET course_id=?, title=?, description=?, coin_reward=?, sort_order=? WHERE id=?");
      $stmt->bind_param("issiii", $course_id, $title, $description, $coin_reward, $sort_order, $id);
    } else {
      $stmt = $conn->prepare("INSERT INTO trainings (course_id, title, description, coin_reward, sort_order) VALUES (?, ?, ?, ?, ?)");
      $stmt->bind_param("issii", $course_id, $title, $description, $coin_reward, $sort_order);
    }
    if (!$stmt->execute()) {
      error_log("[admin_courses.php] save_training failed: " . $stmt->error);
      json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
    }
    $newId = $id > 0 ? $id : $stmt->insert_id;
    $stmt->close();
    json_out(["ok" => true, "id" => (int)$newId]);
  }

  case "delete_training": {
    $id = (int)($_POST["id"] ?? 0);
    if ($id <= 0) json_out(["ok" => false, "error" => "MISSING_ID"], 400);

    $check = $conn->prepare("SELECT COUNT(*) c FROM major_courses WHERE training_id = ?");
    $check->bind_param("i", $id);
    $check->execute();
    $inUse = (int)($check->get_result()->fetch_assoc()["c"] ?? 0);
    $check->close();
    if ($inUse > 0) {
      json_out(["ok" => false, "error" => "TRAINING_IN_USE", "count" => $inUse], 409);
    }

    $stmt = $conn->prepare("DELETE FROM videos WHERE training_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM trainings WHERE id = ?");
    $stmt->bind_param("i", $id);
    if (!$stmt->execute()) {
      error_log("[admin_courses.php] delete_training failed: " . $stmt->error);
      json_out(["ok" => false, "error" => "DELETE_FAILED"], 500);
    }
    $stmt->close();
    json_out(["ok" => true]);
  }

  case "save_video": {
    $id = (int)($_POST["id"] ?? 0);
    $training_id = (int)($_POST["training_id"] ?? 0);
    $title = trim((string)($_POST["title"] ?? ""));
    $youtube_id = trim((string)($_POST["youtube_id"] ?? ""));
    $sort_order = (int)($_POST["sort_order"] ?? 0);
    if ($training_id <= 0) json_out(["ok" => false, "error" => "MISSING_TRAINING_ID"], 400);
    if ($title === "" || $youtube_id === "") json_out(["ok" => false, "error" => "MISSING_FIELDS"], 400);

    if ($id > 0) {
      $stmt = $conn->prepare("UPDATE videos SET training_id=?, title=?, youtube_id=?, sort_order=? WHERE id=?");
      $stmt->bind_param("issii", $training_id, $title, $youtube_id, $sort_order, $id);
    } else {
      $stmt = $conn->prepare("INSERT INTO videos (training_id, title, youtube_id, sort_order) VALUES (?, ?, ?, ?)");
      $stmt->bind_param("issi", $training_id, $title, $youtube_id, $sort_order);
    }
    if (!$stmt->execute()) {
      error_log("[admin_courses.php] save_video failed: " . $stmt->error);
      json_out(["ok" => false, "error" => "SAVE_FAILED"], 500);
    }
    $newId = $id > 0 ? $id : $stmt->insert_id;
    $stmt->close();
    json_out(["ok" => true, "id" => (int)$newId]);
  }

  case "delete_video": {
    $id = (int)($_POST["id"] ?? 0);
    if ($id <= 0) json_out(["ok" => false, "error" => "MISSING_ID"], 400);
    $stmt = $conn->prepare("DELETE FROM videos WHERE id = ?");
    $stmt->bind_param("i", $id);
    if (!$stmt->execute()) {
      error_log("[admin_courses.php] delete_video failed: " . $stmt->error);
      json_out(["ok" => false, "error" => "DELETE_FAILED"], 500);
    }
    $stmt->close();
    json_out(["ok" => true]);
  }

  default:
    json_out(["ok" => false, "error" => "UNKNOWN_ACTION"], 400);
}
