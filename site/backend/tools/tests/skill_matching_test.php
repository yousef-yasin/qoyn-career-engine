<?php
/**
 * Skill matching (no DB, no network).
 *
 *   php tools/tests/skill_matching_test.php
 *
 * Bugs:
 *  1. api/phase3/match.php read task skills only from legacy keys and never
 *     from phase3_tasks.skills_json, so every Auto Assign role slot had no
 *     skills and skill_overlap_score was always 0.
 *  2. Student<->project fit used the company<->ESCO fuzzy matcher, so
 *     "React" satisfied "React Forms"/"React Router" and "CSS" satisfied
 *     "Tailwind CSS".
 */
if (PHP_SAPI !== "cli") exit(1);
$ROOT = realpath(__DIR__ . "/../..");
require_once "$ROOT/lib/skill_fit.php";

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

// match.php is an endpoint; load only its two pure helpers.
$src = file_get_contents("$ROOT/api/phase3/match.php");
foreach (["phase3_split_skills", "phase3_extract_task_skills"] as $fn) {
  if (!preg_match('/function ' . $fn . '\(.*?\R\}\R/s', $src, $m)) { echo "cannot load $fn\n"; exit(2); }
  eval($m[0]);
}

echo "1. Task skills come from skills_json\n";
$t = ["skills_json" => json_encode([["name" => "React", "level" => "beginner", "weight" => 1], ["name" => "Tailwind CSS", "level" => "beginner", "weight" => 1]])];
check("QOYN-converted {name,level,weight} objects", phase3_extract_task_skills($t) === ["react", "tailwind css"], phase3_extract_task_skills($t));
check("legacy JSON array of strings", phase3_extract_task_skills(["skills_json" => '["PHP","MySQL"]']) === ["php", "mysql"]);
check("legacy required_skills text still read when skills_json is empty", phase3_extract_task_skills(["skills_json" => "", "required_skills" => "Git, Docker"]) === ["git", "docker"]);
check("invalid JSON / no skills -> []", phase3_extract_task_skills(["skills_json" => "{bad"]) === [] && phase3_extract_task_skills([]) === []);
check("non-scalar junk inside the array is skipped", phase3_extract_task_skills(["skills_json" => '[{"level":"x"},["a"],"Git"]']) === ["git"]);

echo "\n2. Student skill vs required skill: same skill only\n";
$same = [["React", "React"], ["React", "react.js"], ["ReactJS", "React"], ["Node.js", "Node"], ["NodeJS", "node.js"],
         ["Express.js", "Express"], ["JS", "JavaScript"], ["MySQL", "mysql"], ["Vue 3", "Vue"]];
foreach ($same as [$req, $stu]) check("'$stu' satisfies '$req'", qoyne_student_skill_matches($req, $stu));
$diff = [["React Forms", "React"], ["React Router", "React"], ["Tailwind CSS", "CSS"], ["JavaScript Algorithms", "JavaScript"],
         ["JavaScript", "Java"], ["Java", "JavaScript"], ["PostgreSQL", "SQL"], ["Penetration Testing", "Testing"], ["CRUD API Integration", "API"]];
foreach ($diff as [$req, $stu]) check("'$stu' does NOT satisfy '$req'", !qoyne_student_skill_matches($req, $stu));
check("empty never matches", !qoyne_student_skill_matches("", "React") && !qoyne_student_skill_matches("React", ""));

echo "\n3. Company<->ESCO path coverage keeps its fuzzy rule (unchanged)\n";
check("'penetration testing' still covers 'penetration testing tool'", qoyne_skill_names_similar("penetration testing tool", "Penetration Testing"));

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
