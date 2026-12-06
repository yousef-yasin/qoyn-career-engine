<?php
// utbn-backend/api/qpe_analyze.php
// QOYN Potential Engine (QPE) - Adaptive Intelligence v4
// Real student data -> feature engineering -> explainable custom algorithm -> statistical future prediction.

require_once __DIR__ . "/db.php";
require_login();

header("Content-Type: application/json; charset=utf-8");
$user_id = (int)($_SESSION["user_id"] ?? 0);

function qpe_table_exists(mysqli $conn, string $table): bool {
  $table = $conn->real_escape_string($table);
  $res = @$conn->query("SHOW TABLES LIKE '$table'");
  return $res && $res->num_rows > 0;
}
function qpe_col_exists(mysqli $conn, string $table, string $col): bool {
  $table = $conn->real_escape_string($table);
  $col = $conn->real_escape_string($col);
  $res = @$conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
  return $res && $res->num_rows > 0;
}
function qpe_scalar(mysqli $conn, string $sql, string $types = "", array $params = [], $default = 0) {
  $stmt = @$conn->prepare($sql);
  if (!$stmt) return $default;
  if ($types !== "" && $params) $stmt->bind_param($types, ...$params);
  if (!@$stmt->execute()) { $stmt->close(); return $default; }
  $res = $stmt->get_result();
  $row = $res ? $res->fetch_row() : null;
  $stmt->close();
  if (!$row) return $default;
  $v = $row[0] ?? $default;
  return is_numeric($v) ? (float)$v : $v;
}
function qpe_rows(mysqli $conn, string $sql, string $types = "", array $params = []): array {
  $stmt = @$conn->prepare($sql);
  if (!$stmt) return [];
  if ($types !== "" && $params) $stmt->bind_param($types, ...$params);
  if (!@$stmt->execute()) { $stmt->close(); return []; }
  $res = $stmt->get_result();
  $rows = [];
  while ($res && ($r = $res->fetch_assoc())) $rows[] = $r;
  $stmt->close();
  return $rows;
}
function qpe_clamp(float $v, float $min = 0, float $max = 100): float { return max($min, min($max, $v)); }
function qpe_round(float $v): int { return (int)round(qpe_clamp($v)); }
function qpe_sigmoid(float $x): float { return 1.0 / (1.0 + exp(-$x)); }
function qpe_relu(float $x): float { return max(0, $x); }
function qpe_tanh(float $x): float { return tanh($x); }
function qpe_norm_score(float $v): float { return ($v > 0 && $v <= 1.0) ? $v * 100.0 : qpe_clamp($v); }
function qpe_avg(array $values, array $weights = []): float {
  $sum = 0; $wSum = 0;
  foreach ($values as $i => $v) {
    if ($v === null || $v === false || !is_numeric($v)) continue;
    $v = (float)$v;
    if ($v <= 0) continue;
    $w = isset($weights[$i]) ? (float)$weights[$i] : 1.0;
    if ($w <= 0) continue;
    $sum += $v * $w; $wSum += $w;
  }
  return $wSum > 0 ? ($sum / $wSum) : 0;
}
function qpe_slope_score(array $scores): float {
  $n = count($scores);
  if ($n < 2) return 50;
  $xMean = ($n - 1) / 2.0;
  $yMean = array_sum($scores) / $n;
  $num = 0; $den = 0;
  for ($i=0; $i<$n; $i++) { $num += ($i-$xMean) * ($scores[$i]-$yMean); $den += ($i-$xMean)*($i-$xMean); }
  $slope = $den > 0 ? $num/$den : 0;
  return qpe_clamp(50 + ($slope * 4.5));
}
function qpe_days_since_score($lastDate): float {
  if (!$lastDate) return 0;
  $ts = strtotime((string)$lastDate);
  if (!$ts) return 0;
  $days = max(0, floor((time() - $ts) / 86400));
  return qpe_clamp(100 - ($days * 5));
}
function qpe_create_tables(mysqli $conn): void {
  @$conn->query("CREATE TABLE IF NOT EXISTS qpe_user_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    meta_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_qpe_events_user_created (user_id, created_at),
    INDEX idx_qpe_events_type (event_type)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  @$conn->query("CREATE TABLE IF NOT EXISTS qpe_snapshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    qpe_score INT NOT NULL,
    rule_score INT NOT NULL DEFAULT 0,
    deep_score INT NOT NULL DEFAULT 0,
    neural_score INT NOT NULL DEFAULT 0,
    confidence_score INT NOT NULL,
    potential_label VARCHAR(80) NOT NULL,
    features_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_qpe_user_created (user_id, created_at),
    INDEX idx_qpe_created (created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
qpe_create_tables($conn);

$eventMeta = json_encode(["page"=>"qpe", "source"=>"analyze"], JSON_UNESCAPED_UNICODE);
$ev = @$conn->prepare("INSERT INTO qpe_user_events (user_id, event_type, meta_json) VALUES (?, 'qpe_analysis', ?)");
if ($ev) { $ev->bind_param("is", $user_id, $eventMeta); @$ev->execute(); $ev->close(); }

// -------------------- Collect real signals from DB for CURRENT STUDENT ONLY --------------------
$perf_scores = [];
$perf_count = 0; $avg_performance = 0; $last_performance_at = null;
if (qpe_table_exists($conn, "student_performance")) {
  $perf_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM student_performance WHERE user_id=?", "i", [$user_id], 0);
  $avg_performance = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(CASE WHEN score_percent>0 THEN score_percent WHEN total>0 THEN (score/total)*100 ELSE 0 END),0) FROM student_performance WHERE user_id=?", "i", [$user_id], 0);
  $last_performance_at = qpe_scalar($conn, "SELECT MAX(created_at) FROM student_performance WHERE user_id=?", "i", [$user_id], null);
  $rows = qpe_rows($conn, "SELECT CASE WHEN score_percent>0 THEN score_percent WHEN total>0 THEN (score/total)*100 ELSE 0 END AS pct FROM student_performance WHERE user_id=? ORDER BY created_at ASC LIMIT 40", "i", [$user_id]);
  foreach ($rows as $r) if ((float)$r['pct'] > 0) $perf_scores[] = qpe_clamp((float)$r['pct']);
}

$video_quiz_avg = 0; $video_quiz_count = 0; $video_quiz_scores = []; $last_quiz_at = null;
if (qpe_table_exists($conn, "video_quiz_attempts")) {
  $video_quiz_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM video_quiz_attempts WHERE user_id=?", "i", [$user_id], 0);
  $video_quiz_avg = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(CASE WHEN total>0 THEN (score/total)*100 ELSE score END),0) FROM video_quiz_attempts WHERE user_id=?", "i", [$user_id], 0);
  $last_quiz_at = qpe_scalar($conn, "SELECT MAX(updated_at) FROM video_quiz_attempts WHERE user_id=?", "i", [$user_id], null);
  $rows = qpe_rows($conn, "SELECT CASE WHEN total>0 THEN (score/total)*100 ELSE score END AS pct FROM video_quiz_attempts WHERE user_id=? ORDER BY updated_at ASC LIMIT 40", "i", [$user_id]);
  foreach ($rows as $r) if ((float)$r['pct'] > 0) $video_quiz_scores[] = qpe_clamp((float)$r['pct']);
}

$watched_videos = 0; $completed_videos = 0; $video_completion_pct = 0; $last_video_at = null;
if (qpe_table_exists($conn, "student_video_progress")) {
  $watched_videos = (int)qpe_scalar($conn, "SELECT COUNT(DISTINCT video_id) FROM student_video_progress WHERE user_id=?", "i", [$user_id], 0);
  $completed_videos = (int)qpe_scalar($conn, "SELECT COALESCE(SUM(completed),0) FROM student_video_progress WHERE user_id=?", "i", [$user_id], 0);
  if (qpe_col_exists($conn, "student_video_progress", "updated_at")) {
    $last_video_at = qpe_scalar($conn, "SELECT MAX(updated_at) FROM student_video_progress WHERE user_id=?", "i", [$user_id], null);
  }
  $video_completion_pct = $watched_videos > 0 ? qpe_clamp(($completed_videos / max(1,$watched_videos)) * 100) : 0;
}

$phase2_avg = 0; $phase2_count = 0; $last_phase2_at = null;
if (qpe_table_exists($conn, "phase2_submissions")) {
  $phase2_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM phase2_submissions WHERE user_id=?", "i", [$user_id], 0);
  $phase2_avg = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(COALESCE(final_score, company_score, score)),0) FROM phase2_submissions WHERE user_id=?", "i", [$user_id], 0);
  if (qpe_col_exists($conn, "phase2_submissions", "created_at")) $last_phase2_at = qpe_scalar($conn, "SELECT MAX(created_at) FROM phase2_submissions WHERE user_id=?", "i", [$user_id], null);
}

$phase3_avg = 0; $phase3_count = 0; $last_phase3_at = null;
if (qpe_table_exists($conn, "phase3_submissions")) {
  $phase3_count += (int)qpe_scalar($conn, "SELECT COUNT(*) FROM phase3_submissions WHERE student_id=?", "i", [$user_id], 0);
  $phase3_avg = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(COALESCE(ai_score, partner_rating)),0) FROM phase3_submissions WHERE student_id=?", "i", [$user_id], 0);
  if (qpe_col_exists($conn, "phase3_submissions", "created_at")) $last_phase3_at = qpe_scalar($conn, "SELECT MAX(created_at) FROM phase3_submissions WHERE student_id=?", "i", [$user_id], null);
}
$phase3_task_avg = 0; $phase3_task_count = 0;
if (qpe_table_exists($conn, "phase3_task_submissions")) {
  $phase3_task_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM phase3_task_submissions WHERE student_id=?", "i", [$user_id], 0);
  $phase3_task_avg = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(COALESCE(score, partner_rating)),0) FROM phase3_task_submissions WHERE student_id=?", "i", [$user_id], 0);
  if (qpe_col_exists($conn, "phase3_task_submissions", "submitted_at")) $last_phase3_task = qpe_scalar($conn, "SELECT MAX(submitted_at) FROM phase3_task_submissions WHERE student_id=?", "i", [$user_id], null); else $last_phase3_task = null;
  if (!$last_phase3_at || ($last_phase3_task && strtotime($last_phase3_task) > strtotime($last_phase3_at))) $last_phase3_at = $last_phase3_task;
}
$phase3_count += $phase3_task_count;
if ($phase3_avg <= 0) $phase3_avg = $phase3_task_avg; else if ($phase3_task_avg > 0) $phase3_avg = ($phase3_avg + $phase3_task_avg)/2;

$code_avg = 0; $code_count = 0; $last_code_at = null;
if (qpe_table_exists($conn, "code_rewards")) {
  $code_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM code_rewards WHERE user_id=?", "i", [$user_id], 0);
  $raw_code_avg = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(score),0) FROM code_rewards WHERE user_id=?", "i", [$user_id], 0);
  $code_avg = qpe_norm_score($raw_code_avg);
  if (qpe_col_exists($conn, "code_rewards", "created_at")) $last_code_at = qpe_scalar($conn, "SELECT MAX(created_at) FROM code_rewards WHERE user_id=?", "i", [$user_id], null);
}

$job_final = 0; $cv_score = 0; $job_project_score = 0; $job_skill_match = 0; $job_progress = 0; $job_count = 0; $last_job_at = null;
if (qpe_table_exists($conn, "job_simulations")) {
  $job_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM job_simulations WHERE user_id=?", "i", [$user_id], 0);
  $job_final = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(final_score),0) FROM job_simulations WHERE user_id=? AND final_score IS NOT NULL", "i", [$user_id], 0);
  if (qpe_col_exists($conn, "job_simulations", "created_at")) $last_job_at = qpe_scalar($conn, "SELECT MAX(created_at) FROM job_simulations WHERE user_id=?", "i", [$user_id], null);
}
if (qpe_table_exists($conn, "job_simulations") && qpe_table_exists($conn, "job_simulation_scores")) {
  $cv_score = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(s.cv_score),0) FROM job_simulation_scores s JOIN job_simulations js ON js.id=s.simulation_id WHERE js.user_id=?", "i", [$user_id], 0);
  $job_project_score = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(s.project_score),0) FROM job_simulation_scores s JOIN job_simulations js ON js.id=s.simulation_id WHERE js.user_id=?", "i", [$user_id], 0);
  $job_skill_match = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(s.skill_match_score),0) FROM job_simulation_scores s JOIN job_simulations js ON js.id=s.simulation_id WHERE js.user_id=?", "i", [$user_id], 0);
  $job_progress = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(s.progress_score),0) FROM job_simulation_scores s JOIN job_simulations js ON js.id=s.simulation_id WHERE js.user_id=?", "i", [$user_id], 0);
  $scores_final = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(s.final_score),0) FROM job_simulation_scores s JOIN job_simulations js ON js.id=s.simulation_id WHERE js.user_id=?", "i", [$user_id], 0);
  if ($job_final <= 0) $job_final = $scores_final;
}

$user_skill_count = 0; $user_skill_conf = 0; $market_skill_hits = 0;
$market_keywords = ['python','sql','mysql','javascript','fastapi','api','machine learning','deep learning','llm','ai','docker','git','github','data','nlp','pytorch','tensorflow','rag','vector','cloud'];
$market_skill_total = count($market_keywords);
if (qpe_table_exists($conn, "user_skills")) {
  $user_skill_count = (int)qpe_scalar($conn, "SELECT COUNT(DISTINCT skill_id) FROM user_skills WHERE user_id=?", "i", [$user_id], 0);
  $user_skill_conf = (float)qpe_scalar($conn, "SELECT COALESCE(AVG(confidence),0) FROM user_skills WHERE user_id=?", "i", [$user_id], 0);
  if (qpe_table_exists($conn, "skills")) {
    $rows = qpe_rows($conn, "SELECT LOWER(CONCAT(COALESCE(s.skill_key,''),' ',COALESCE(s.skill_name,''),' ',COALESCE(s.norm_name,''))) AS skill_text FROM user_skills us JOIN skills s ON s.id=us.skill_id WHERE us.user_id=?", "i", [$user_id]);
    $skillText = implode(' ', array_column($rows, 'skill_text'));
    foreach ($market_keywords as $kw) if (strpos($skillText, $kw) !== false) $market_skill_hits++;
  }
}

$certificates_count = 0;
if (qpe_table_exists($conn, "certificates")) $certificates_count = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM certificates WHERE user_id=?", "i", [$user_id], 0);

$coins = 0;
if (qpe_table_exists($conn, "coins_ledger")) $coins = (int)qpe_scalar($conn, "SELECT COALESCE(SUM(amount),0) FROM coins_ledger WHERE user_id=?", "i", [$user_id], 0);
elseif (qpe_table_exists($conn, "users") && qpe_col_exists($conn, "users", "coins")) $coins = (int)qpe_scalar($conn, "SELECT COALESCE(coins,0) FROM users WHERE id=?", "i", [$user_id], 0);

$active_days = 0; $events_30 = 0;
if (qpe_table_exists($conn, "user_behavior")) {
  $active_days = max($active_days, (int)qpe_scalar($conn, "SELECT COUNT(DISTINCT DATE(ts)) FROM user_behavior WHERE user_id=? AND ts >= DATE_SUB(NOW(), INTERVAL 30 DAY)", "i", [$user_id], 0));
  $events_30 += (int)qpe_scalar($conn, "SELECT COUNT(*) FROM user_behavior WHERE user_id=? AND ts >= DATE_SUB(NOW(), INTERVAL 30 DAY)", "i", [$user_id], 0);
}
$active_days = max($active_days, (int)qpe_scalar($conn, "SELECT COUNT(DISTINCT DATE(created_at)) FROM qpe_user_events WHERE user_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", "i", [$user_id], 0));
$events_30 += (int)qpe_scalar($conn, "SELECT COUNT(*) FROM qpe_user_events WHERE user_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", "i", [$user_id], 0);
if ($active_days <= 0 && qpe_table_exists($conn, "student_performance")) {
  $active_days = (int)qpe_scalar($conn, "SELECT COUNT(DISTINCT DATE(created_at)) FROM student_performance WHERE user_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", "i", [$user_id], 0);
}

// -------------------- Feature Engineering --------------------
$quiz_score = qpe_avg([$avg_performance, $video_quiz_avg], [$perf_count > 0 ? 2 : 0, $video_quiz_count > 0 ? 1.2 : 0]);
$video_engagement_score = qpe_clamp(($video_completion_pct * 0.70) + min(30, $watched_videos * 3));
$knowledge_score = qpe_clamp(($quiz_score * 0.70) + ($video_engagement_score * 0.30));

$projects_score = qpe_avg([$phase2_avg, $phase3_avg, $job_project_score, $code_avg], [1.2, 1.5, 1.0, 0.9]);
if ($projects_score <= 0) $projects_score = qpe_clamp(($phase2_count * 18) + ($phase3_count * 20) + ($code_count * 8));

$skill_inventory_score = qpe_clamp(min(60, $user_skill_count * 7) + min(25, $certificates_count * 8) + min(15, $user_skill_conf * 15));
$skills_score = qpe_avg([$job_skill_match, $knowledge_score, $skill_inventory_score], [$job_skill_match > 0 ? 1.5 : 0, 1.0, 1.0]);

$all_scores_for_velocity = array_merge($perf_scores, $video_quiz_scores);
$velocity_score = qpe_slope_score($all_scores_for_velocity);
if (count($all_scores_for_velocity) < 2) $velocity_score = qpe_clamp(45 + min(25, $completed_videos * 4) + min(20, $certificates_count * 8) + min(10, $phase2_count + $phase3_count));

$recency_score = qpe_avg([
  qpe_days_since_score($last_performance_at), qpe_days_since_score($last_quiz_at), qpe_days_since_score($last_video_at),
  qpe_days_since_score($last_phase2_at), qpe_days_since_score($last_phase3_at), qpe_days_since_score($last_code_at), qpe_days_since_score($last_job_at)
]);
$consistency_score = qpe_clamp(($active_days / 30) * 55 + min(22, $events_30 / 4) + min(13, $completed_videos) + ($recency_score * 0.10));

$problem_solving_score = qpe_avg([$code_avg, $phase2_avg, $phase3_avg, $quiz_score], [$code_avg > 0 ? 1.5 : 0, $phase2_avg > 0 ? 0.8 : 0, $phase3_avg > 0 ? 1.0 : 0, $quiz_score > 0 ? 0.7 : 0]);
if ($problem_solving_score <= 0) $problem_solving_score = qpe_clamp($code_count * 12 + $perf_count * 3);
$readiness_score = qpe_avg([$job_final, $cv_score, $job_progress, $projects_score, $skills_score], [$job_final > 0 ? 1.8 : 0, $cv_score > 0 ? 1.3 : 0, $job_progress > 0 ? 1.0 : 0, 0.6, 0.6]);
$market_score = qpe_clamp(qpe_avg([$job_skill_match, ($market_skill_hits / max(1,$market_skill_total))*100, $skills_score], [$job_skill_match > 0 ? 1.3 : 0, 1.0, 0.8]));

$factors = [
  "projects" => ["label"=>"Projects Quality", "score"=>qpe_round($projects_score), "weight"=>24, "source"=>"Phase 2/3 submissions + code rewards + job simulator project score"],
  "skills" => ["label"=>"Skills & Knowledge", "score"=>qpe_round($skills_score), "weight"=>20, "source"=>"Quizzes + user skills + certificates + skill match"],
  "velocity" => ["label"=>"Learning Velocity", "score"=>qpe_round($velocity_score), "weight"=>15, "source"=>"Improvement slope across quizzes and performance records"],
  "consistency" => ["label"=>"Consistency", "score"=>qpe_round($consistency_score), "weight"=>13, "source"=>"Active days, QPE events, platform behavior, completed videos, recency"],
  "problem_solving" => ["label"=>"Problem Solving", "score"=>qpe_round($problem_solving_score), "weight"=>12, "source"=>"Code rewards + practical submissions + quiz performance"],
  "interview" => ["label"=>"Interview / CV Readiness", "score"=>qpe_round($readiness_score), "weight"=>11, "source"=>"Job simulator, CV score, project profile"],
  "market" => ["label"=>"Market Match", "score"=>qpe_round($market_score), "weight"=>5, "source"=>"Market keywords + job simulator skill match"],
];

// -------------------- Rule Engine --------------------
$rule_score = 0;
foreach ($factors as $f) $rule_score += ($f['score'] * $f['weight'] / 100);
$rule_score = qpe_round($rule_score);

// -------------------- Adaptive Intelligence Engine --------------------
// This is not a fake deep-learning number. It is an explainable QOYN algorithm.
// It uses current readiness + learning trend + evidence volume + consistency.
$data_points = $perf_count + $video_quiz_count + $watched_videos + $phase2_count + $phase3_count + $code_count + $job_count + $user_skill_count + $certificates_count + $active_days;
$evidence_score = qpe_round(min(100, ($data_points * 2.2) + (($phase2_count+$phase3_count+$code_count+$job_count) * 3.5) + ($market_skill_hits * 2)));
$trend_bonus = qpe_clamp(($velocity_score - 50) * 0.18, -8, 10);
$consistency_bonus = qpe_clamp(($consistency_score - 45) * 0.10, -7, 8);
$market_bonus = qpe_clamp(($market_score - 50) * 0.08, -5, 5);
$evidence_bonus = qpe_clamp(($evidence_score - 50) * 0.07, -4, 6);
$adaptive_score = qpe_round($rule_score + $trend_bonus + $consistency_bonus + $market_bonus + $evidence_bonus);

// Final QPE stays close to the explainable rule score, with small adaptive adjustment only.
$qpe = qpe_round(($rule_score * 0.78) + ($adaptive_score * 0.22));
$deep_score = 0;
$neural_score = 0;
$confidence = qpe_round(25 + min(35, $data_points * 1.8) + min(18, ($phase2_count+$phase3_count+$code_count+$job_count) * 3.8) + min(12, $active_days * 1.2) + min(10, $market_skill_hits));
$expected_30 = qpe_round($qpe + (100-$qpe) * (0.12 + ($velocity_score/100)*0.15) + ($consistency_score > 55 ? 3 : 0));
$expected_90 = qpe_round($qpe + (100-$qpe) * (0.28 + ($velocity_score/100)*0.22) + ($consistency_score > 55 ? 5 : 0));

$career_paths = [
  ["name"=>"AI Engineer", "match"=>qpe_round(($skills_score*0.28)+($projects_score*0.24)+($problem_solving_score*0.18)+($knowledge_score*0.15)+($market_score*0.15))],
  ["name"=>"Backend AI Developer", "match"=>qpe_round(($projects_score*0.32)+($problem_solving_score*0.23)+($skills_score*0.20)+($readiness_score*0.15)+($market_score*0.10))],
  ["name"=>"Data Scientist", "match"=>qpe_round(($knowledge_score*0.30)+($skills_score*0.25)+($problem_solving_score*0.20)+($velocity_score*0.15)+($market_score*0.10))],
  ["name"=>"LLM App Developer", "match"=>qpe_round(($skills_score*0.26)+($projects_score*0.26)+($market_score*0.20)+($problem_solving_score*0.15)+($readiness_score*0.13))],
];
usort($career_paths, fn($a,$b) => $b['match'] <=> $a['match']);
$career_paths = array_slice($career_paths, 0, 3);

$sortedAsc = $factors; uasort($sortedAsc, fn($a,$b) => $a['score'] <=> $b['score']);
$weakest = array_slice(array_values($sortedAsc), 0, 3);
$sortedDesc = $factors; uasort($sortedDesc, fn($a,$b) => $b['score'] <=> $a['score']);
$strengths = array_slice(array_values($sortedDesc), 0, 3);
$weakKey = array_key_first($sortedAsc);
$actions = [
  "projects" => "اعمل مشروع واحد حقيقي وارفعه Phase 2/3. الأفضل يكون FastAPI + AI + GitHub واضح.",
  "skills" => "اختار Skill ناقصة وخذ عليها كورس + Quiz، مثل Docker أو LLM أو System Design.",
  "velocity" => "ارجع للدروس اللي نتيجتك فيها ضعيفة وحاول ترفع آخر نتيجة 10% هذا الأسبوع.",
  "consistency" => "ادخل 3 أيام هذا الأسبوع وكمل فيديوهين على الأقل حتى يرتفع الاستمرار.",
  "problem_solving" => "حل 3 Coding Challenges أو ارفع Code Submission عشان يبان تفكيرك العملي.",
  "interview" => "شغل AI Job Simulator وارفع CV أو GitHub حتى يزيد Interview/CV Readiness.",
  "market" => "ضيف مهارة مطلوبة بالسوق مثل Docker / FastAPI / LLM / GitHub Deployment."
];
$next_action = $actions[$weakKey] ?? "كمل مهمة عملية واحدة هذا الأسبوع.";
$potential_label = $qpe >= 85 ? "Very High Potential" : ($qpe >= 70 ? "High Potential" : ($qpe >= 50 ? "Medium Potential" : "Needs More Real Data"));
$growth_speed = $velocity_score >= 75 ? "Fast" : ($velocity_score >= 55 ? "Normal" : "Slow");

$adaptive_explanation = "QPE used an explainable adaptive algorithm: it starts from the weighted rule score, then applies small adjustments based on learning velocity, consistency, market match, and evidence volume. No fake deep-learning score is used.";
$explanation = "النتيجة محسوبة من بيانات الطالب الحالي فقط داخل QOYN، مش أرقام عشوائية. ";
$explanation .= "النظام أخذ الكويزات، الفيديوهات، المشاريع، الكود، المهارات، الشهادات، الـ Job Simulator، ونشاط آخر 30 يوم. ";
$explanation .= "بعدها شغّل Algorithm واضح وقابل للشرح مع Adaptive Prediction خفيف مبني على اتجاه تطورك وحجم الأدلة عندك. ";
$explanation .= "أقوى نقطة عندك: " . ($strengths[0]['label'] ?? 'N/A') . ". أضعف نقطة: " . ($weakest[0]['label'] ?? 'N/A') . ". الخطوة الجاية: " . $next_action;

$raw = [
  "student_performance_count"=>$perf_count,
  "avg_performance"=>round($avg_performance,2),
  "video_quiz_count"=>$video_quiz_count,
  "video_quiz_avg"=>round($video_quiz_avg,2),
  "watched_videos"=>$watched_videos,
  "completed_videos"=>$completed_videos,
  "video_completion_pct"=>round($video_completion_pct,2),
  "phase2_count"=>$phase2_count,
  "phase2_avg"=>round($phase2_avg,2),
  "phase3_count"=>$phase3_count,
  "phase3_avg"=>round($phase3_avg,2),
  "code_count"=>$code_count,
  "code_avg"=>round($code_avg,2),
  "job_count"=>$job_count,
  "job_final"=>round($job_final,2),
  "cv_score"=>round($cv_score,2),
  "job_skill_match"=>round($job_skill_match,2),
  "user_skill_count"=>$user_skill_count,
  "certificates_count"=>$certificates_count,
  "coins"=>$coins,
  "active_days_30"=>$active_days,
  "events_30"=>$events_30,
  "market_skill_hits"=>$market_skill_hits,
  "market_skill_total"=>$market_skill_total,
];

$features_json = json_encode([
  "factors"=>$factors,
  "adaptive_score"=>$adaptive_score,
  "evidence_score"=>$evidence_score,
  "trend_bonus"=>$trend_bonus,
  "consistency_bonus"=>$consistency_bonus,
  "market_bonus"=>$market_bonus,
  "evidence_bonus"=>$evidence_bonus,
  "raw"=>$raw
], JSON_UNESCAPED_UNICODE);
$ins = @$conn->prepare("INSERT INTO qpe_snapshots (user_id, qpe_score, rule_score, deep_score, neural_score, confidence_score, potential_label, features_json) VALUES (?,?,?,?,?,?,?,?)");
if ($ins) {
  $ins->bind_param("iiiiiiss", $user_id, $qpe, $rule_score, $deep_score, $neural_score, $confidence, $potential_label, $features_json);
  @$ins->execute();
  $ins->close();
}

// -------------------- Peer benchmark from all students, anonymized --------------------
$peer_total = (int)qpe_scalar($conn, "SELECT COUNT(DISTINCT user_id) FROM qpe_snapshots", "", [], 0);
$peer_below = (int)qpe_scalar($conn, "SELECT COUNT(*) FROM (SELECT user_id, MAX(id) AS latest_id FROM qpe_snapshots GROUP BY user_id) t JOIN qpe_snapshots s ON s.id=t.latest_id WHERE s.qpe_score <= ?", "i", [$qpe], 0);
$peer_percentile = $peer_total > 1 ? qpe_round(($peer_below / $peer_total) * 100) : null;
$peer_avg = $peer_total > 1 ? qpe_round((float)qpe_scalar($conn, "SELECT AVG(s.qpe_score) FROM (SELECT user_id, MAX(id) AS latest_id FROM qpe_snapshots GROUP BY user_id) t JOIN qpe_snapshots s ON s.id=t.latest_id", "", [], 0)) : null;

$history = [];
$rows = qpe_rows($conn, "SELECT qpe_score, DATE_FORMAT(created_at, '%b %d') AS day_label FROM qpe_snapshots WHERE user_id=? ORDER BY created_at DESC LIMIT 7", "i", [$user_id]);
foreach (array_reverse($rows) as $r) $history[] = ["score"=>(int)$r['qpe_score'], "label"=>$r['day_label']];

// Integration Phase 3 — "QPE updated" trigger. Every run inserts a new
// qpe_snapshots row (a real new signal), so this is unconditionally
// queued. Queue-driven and non-blocking — never delays this response.
require_once __DIR__ . '/../lib/student_ai_pipeline.php';
qoyne_enqueue_student_refresh($conn, $user_id, "qpe_updated");
qoyne_trigger_student_async_worker();

json_out([
  "ok"=>true,
  "engine"=>"QOYN Potential Engine",
  "model_version"=>"QPE-Adaptive-Intelligence-v4",
  "qpe_score"=>$qpe,
  "rule_score"=>$rule_score,
  "adaptive_score"=>$adaptive_score,
  "evidence_score"=>$evidence_score,
  "deep_score"=>0,
  "neural_score"=>0,
  "confidence_score"=>$confidence,
  "potential_label"=>$potential_label,
  "growth_speed"=>$growth_speed,
  "expected"=>["after_30_days"=>$expected_30, "after_90_days"=>$expected_90],
  "career_paths"=>$career_paths,
  "factors"=>$factors,
  "strengths"=>$strengths,
  "weakest"=>$weakest,
  "next_action"=>$next_action,
  "explanation"=>$explanation,
  "adaptive_explanation"=>$adaptive_explanation,
  "peer"=>["total_students"=>$peer_total, "percentile"=>$peer_percentile, "average_qpe"=>$peer_avg],
  "raw"=>$raw,
  "history"=>$history
]);
