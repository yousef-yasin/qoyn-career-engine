<?php
/**
 * CV skills -> profile, catalog de-duplication, real progress score.
 *
 *   php tools/tests/cv_skills_profile_test.php
 *
 * Runs on the disposable test database only (refuses utbn_db) and writes
 * nothing persistent: every table it touches is shadowed by a session-scoped
 * TEMPORARY copy that disappears when the connection closes.
 *
 * Bugs:
 *  1. CV skills were stored only inside the job simulation, never in
 *     user_skills; CV skills outside 22 hardcoded names were discarded.
 *  2. Every spelling variant ("ReactJS", "React.js", "HTML5") created a new
 *     skills row, so the catalog filled with duplicates.
 *  3. progress_score was a fixed 50 for every student.
 */
if (PHP_SAPI !== "cli") exit(1);
$ROOT = realpath(__DIR__ . "/../..");
require_once "$ROOT/lib/db_credentials.php";
require_once "$ROOT/lib/student_profile_intake.php";
require_once "$ROOT/lib/student_progress.php";

$c = qoyne_load_db_credentials();
$db = getenv("CV_TEST_DB") ?: $c["dbname"];
if (!preg_match('/_test$/', $db)) { echo "REFUSED: '$db' is not a *_test database\n"; exit(2); }
$conn = new mysqli($c["host"], $c["user"], $c["pass"], $db, (int)($c["port"] ?? 3306));
$conn->set_charset("utf8mb4");

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

foreach (["skills", "user_skills", "user_selected_path", "partner_playlists", "partner_videos", "student_video_progress",
          "partner_video_quizzes", "partner_video_submissions"] as $t) {
  $exists = $conn->query("SHOW TABLES LIKE '$t'")->num_rows > 0;
  if (!$exists) continue;
  $ddl = $conn->query("SHOW CREATE TABLE `$t`")->fetch_row()[1];
  $ddl = preg_replace('/,\s*CONSTRAINT [^
]*(?=
)/', '', $ddl);          // no FKs on temp copies
  $conn->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
$conn->query("INSERT INTO skills (id, skill_key, skill_name, source, norm_name) VALUES
  (100,'react','React','student_declared','react'), (101,'node_js','Node.js','student_declared','node.js'),
  (102,'express_js','Express.js','student_declared','express.js'), (103,'css','CSS','ESCO','css'),
  (104,'tailwind_css','Tailwind CSS','student_declared','tailwind css'), (105,'react_router','React Router','student_declared','react router'),
  (106,'javascript','JavaScript','ESCO','javascript'), (107,'php','PHP','ESCO','php'), (108,'html','HTML','student_declared','html')");
$count = fn() => (int)$conn->query("SELECT COUNT(*) FROM skills")->fetch_row()[0];
$U = 990001;

echo "1. Catalog lookup: same skill, any spelling, no new rows\n";
$before = $count();
foreach (["React" => 100, "react" => 100, "ReactJS" => 100, "React.js" => 100, "Node" => 101, "NodeJS" => 101,
          "Express" => 102, "HTML5" => 108, "css3" => 103, "Tailwind CSS" => 104] as $name => $want) {
  check("'$name' -> existing id $want", qoyne_resolve_or_create_skill($conn, $name) === $want);
}
check("no rows created for variants", $count() === $before, $count() - $before);
check("'React Router' stays its own skill", qoyne_find_catalog_skill($conn, "React Router") === 105);
check("'React Forms' is NOT folded into React", qoyne_find_catalog_skill($conn, "React Forms") === null);
$new = qoyne_resolve_or_create_skill($conn, "Laravel");
check("a genuinely new skill is created once, then reused", $new !== null && qoyne_resolve_or_create_skill($conn, "laravel") === $new && $count() === $before + 1);

echo "\n2. CV skills reach user_skills without touching other sources\n";
$conn->query("INSERT INTO user_skills (user_id, skill_id, source, confidence, self_reported_level) VALUES ($U, 107, 'profile_wizard', 1, 'advanced')");
$stored = qoyne_persist_cv_skills($conn, $U, ["React", "Node.js", "PHP", "MongoDB", "Tailwind CSS", "", ["x"]]);
$rows = []; foreach ($conn->query("SELECT s.skill_name, us.source, us.confidence, us.self_reported_level FROM user_skills us JOIN skills s ON s.id=us.skill_id WHERE us.user_id=$U ORDER BY s.skill_name")->fetch_all(MYSQLI_ASSOC) as $r) $rows[$r["skill_name"]] = $r;
check("non-legacy CV skills stored (React, Node.js, MongoDB, Tailwind CSS)", isset($rows["React"], $rows["Node.js"], $rows["MongoDB"], $rows["Tailwind CSS"]) && $rows["React"]["source"] === "cv", array_keys($rows));
check("existing profile_wizard PHP row left as it was", $rows["PHP"]["source"] === "profile_wizard" && $rows["PHP"]["self_reported_level"] === "advanced" && (float)$rows["PHP"]["confidence"] === 1.0, $rows["PHP"]);
check("junk entries ignored, returns stored names", count($stored) === 5, $stored);
qoyne_persist_cv_skills($conn, $U, ["React", "PHP"]);
$src = $conn->query("SELECT GROUP_CONCAT(CONCAT(s.skill_name,':',us.source) ORDER BY s.skill_name) FROM user_skills us JOIN skills s ON s.id=us.skill_id WHERE us.user_id=$U")->fetch_row()[0];
check("re-analysis replaces only the previous CV-sourced rows", $src === "PHP:profile_wizard,React:cv", $src);
qoyne_persist_cv_skills($conn, $U, []);
check("CV with no skills removes CV rows only", $conn->query("SELECT GROUP_CONCAT(source) FROM user_skills WHERE user_id=$U")->fetch_row()[0] === "profile_wizard");

echo "\n3. progress_score is real path progress, not 50\n";
check("no selected path -> 0", qoyne_student_path_learning_progress($conn, $U) === 0);
$conn->query("INSERT INTO user_selected_path (user_id, path_id) VALUES ($U, 7)");
check("path without videos -> 0", qoyne_student_path_learning_progress($conn, $U) === 0);
$conn->query("INSERT INTO partner_playlists (id, partner_user_id, name, is_published, path_id) VALUES (500, 1, 'P', 1, 7)");
$conn->query("INSERT INTO partner_videos (id, playlist_id, title) VALUES (600, 500, 'a'), (601, 500, 'b'), (602, 500, 'c'), (603, 500, 'd')");
$conn->query("INSERT INTO student_video_progress (user_id, video_id, completed) VALUES ($U, 600, 1), ($U, 601, 1), ($U, 602, 0)");
$conn->query("INSERT INTO partner_video_quizzes (partner_user_id, partner_video_id, quiz_json) VALUES (1, 601, '[]')");
check("1 of 4 complete (601 watched but quiz not submitted) -> 25", qoyne_student_path_learning_progress($conn, $U) === 25, qoyne_student_path_learning_progress($conn, $U));
$conn->query("INSERT INTO partner_video_submissions (partner_video_id, student_user_id, answers_json) VALUES (601, $U, '[]')");
check("quiz submitted -> 2 of 4 -> 50", qoyne_student_path_learning_progress($conn, $U) === 50);

$src = file_get_contents("$ROOT/api/job_simulator_analyze.php");
check("analyze endpoint no longer sends a fixed progress_score", strpos($src, '"progress_score" => 50') === false && strpos($src, "qoyne_student_path_learning_progress") !== false);
check("analyze endpoint stores extracted CV text and CV skills", strpos($src, '$emptyText') === false && strpos($src, "qoyne_persist_cv_skills") !== false);

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
