<?php

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/team_lib.php";

require_once __DIR__ . "/../../lib/service_urls.php";
require_once __DIR__ . "/../../lib/student_progress.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());

require_partner();

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
| phase3_ensure_team_chat() moved to team_lib.php (Phase 3.9) so the new
| student-facing GitHub workspace endpoint can reuse it too, without pulling
| in this file's own require_partner() gate. Same identical body, only the
| location changed.
|--------------------------------------------------------------------------
*/

function phase3_normalize_role_key(string $v): string {
    return strtolower(trim($v));
}

function phase3_split_skills($value): array {
    if (is_array($value)) {
        $out = [];
        foreach ($value as $x) {
            // QOYN-converted tasks store {name, level, weight} objects.
            if (is_array($x)) $x = $x["name"] ?? "";
            if (!is_scalar($x)) continue;
            $x = strtolower(trim((string)$x));
            if ($x !== "") $out[] = $x;
        }
        return array_values(array_unique($out));
    }

    $text = trim((string)$value);
    if ($text === "") return [];

    $text = str_replace(["،", ";", "|", "\n", "\r"], ",", $text);
    $parts = array_map("trim", explode(",", $text));

    $out = [];
    foreach ($parts as $p) {
        $p = strtolower(trim((string)$p));
        if ($p !== "") $out[] = $p;
    }
    return array_values(array_unique($out));
}

function phase3_extract_task_skills(array $task): array {
    // phase3_tasks stores skills in skills_json (JSON array of strings or
    // {name, level, weight}); the other keys are legacy payload shapes. Reading
    // only the legacy keys made every role slot skill-less, so skill overlap
    // was always 0 and Auto Assign ranked on role + coins alone.
    $fromJson = json_decode((string)($task["skills_json"] ?? ""), true);
    $candidates = [
        is_array($fromJson) ? $fromJson : null,
        $task["required_skills"] ?? null,
        $task["skills_required"] ?? null,
        $task["skills_text"] ?? null,
        $task["task_skills"] ?? null,
    ];

    foreach ($candidates as $c) {
        $skills = phase3_split_skills($c);
        if ($skills) return $skills;
    }

    return [];
}

function phase3_find_student_map(array $students): array {
    $map = [];
    foreach ($students as $s) {
        $sid = (int)($s["id"] ?? 0);
        if ($sid > 0) {
            $map[$sid] = $s;
        }
    }
    return $map;
}

function phase3_find_task_map(array $tasks): array {
    $map = [];
    foreach ($tasks as $t) {
        $tid = (int)($t["id"] ?? 0);
        if ($tid > 0) {
            $map[$tid] = $t;
        }
    }
    return $map;
}

// Support JSON body
$raw = file_get_contents("php://input");
if ($raw) {
    $j = json_decode($raw, true);
    if (is_array($j)) {
        foreach ($j as $k => $v) {
            if (!isset($_POST[$k])) $_POST[$k] = $v;
        }
    }
}

$partner_id = (int)($_SESSION["user_id"] ?? 0);
// Phase 3.3 (D1, APPROVED): company_id gates project ownership below;
// $partner_id (raw users.id) is unchanged and still passed into
// phase3_ensure_team_chat()/chat_threads further down — untouched, out of
// this phase's scope.
$company_id_auth = require_partner_company_id();

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend caller is
// company_phase3.php's postJson() -- already sends X-CSRF-Token (fixed in
// an earlier pass), so this is a backend-only change.
require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) {
    json_out(["ok" => false, "error" => "project_id required"], 400);
}

/*
|--------------------------------------------------------------------------
| 0) تأكد المشروع للـ partner
|--------------------------------------------------------------------------
*/
$p = $conn->prepare("
    SELECT id, capstone_title, capstone_description, opportunity_id, approved_at
    FROM partner_phase3_projects
    WHERE id=? AND company_id=?
    LIMIT 1
");
if (!$p) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}

$p->bind_param("ii", $project_id, $company_id_auth);
$p->execute();
$project = $p->get_result()->fetch_assoc();
$p->close();

if (!$project) {
    json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

// M0 (Company Approval Gate, spec §28): "Only after approval should the
// specification become PROJECT_READY_FOR_STUDENTS" -- students (via Auto
// Assign) must never be distributed onto a specification the company
// hasn't explicitly approved yet. Enforced here server-side regardless of
// what the UI does or doesn't check; approved_at is a durable flag (not
// the transient `status` column), so this keeps passing on every
// subsequent Auto Assign re-run after the first approval.
if ($project["approved_at"] === null) {
    json_out([
        "ok" => false,
        "error" => "APPROVAL_REQUIRED",
        "message" => "This project's specification has not been approved yet. Review and approve it before assigning students."
    ], 409);
}

// Next product-flow link: when this project was committed from a company
// Opportunity, eligibility below is restricted to students who actually
// selected THIS Opportunity (student_opportunity_selections) -- a student
// who selected Opportunity A must never be distributed onto Opportunity
// B's project. A project with no opportunity_id (legacy/direct projects)
// falls through to the exact pre-existing system-wide eligible pool,
// completely unchanged.
$opportunity_id = (int)($project["opportunity_id"] ?? 0);


/*
|--------------------------------------------------------------------------
| 1) جلب المهام
|--------------------------------------------------------------------------
*/
$tq = $conn->prepare("
    SELECT *
    FROM phase3_tasks
    WHERE project_id=?
    ORDER BY task_order ASC, id ASC
");
if (!$tq) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}

$tq->bind_param("i", $project_id);
$tq->execute();
$tasks = $tq->get_result()->fetch_all(MYSQLI_ASSOC);
$tq->close();

if (!$tasks) {
    json_out(["ok" => false, "error" => "NO_TASKS"], 400);
}

// Stage 1 (D1/D5, APPROVED): never delete/reassign/reset submitted, reviewed
// or selected work. Checked here -- before the AI call and before ANY write --
// and re-checked immediately before the deletes below (section 4).
$protectedWork = phase3_find_protected_work($conn, $project_id);
if ($protectedWork["protected"]) {
    [$pwCode, $pwBody] = phase3_protected_work_refusal($protectedWork, "Auto Assign");
    json_out($pwBody, $pwCode);
}

/*
|--------------------------------------------------------------------------
| 1b) Phase 3.6 (D6, APPROVED) — per-role student capacity.
|     phase3_task_assignments is (and has always been) a 1-student-per-task
|     model, so a role can host at most as many DISTINCT students as it has
|     real tasks. The D6 team target is still 2 students per role, so a
|     role's capacity is min(2, its task count):
|       - >=2 tasks  -> 2 (the unchanged legacy case; the AI-Architect
|         pipeline guarantees this via architect.php::
|         phase3_ensure_role_task_floor(), so legacy projects are
|         completely unaffected by this block).
|       - exactly 1 task -> 1 (a QOYN/Luma-converted project may
|         legitimately have a single-task role; luma_convert.php does not
|         apply the architect's role-task floor). That role gets its one
|         best student and its single slot is reported as filled — it is
|         NOT an error and no longer halts the whole assignment.
|     Only a project with literally no assignable role (no tasks carry a
|     role) is a genuine dead end, and that returns a clear, actionable
|     message rather than an exception. Computed BEFORE anything
|     destructive (no deletes, no team creation) and before student
|     eligibility is queried, so a project never silently loses its
|     existing team/assignments here.
|--------------------------------------------------------------------------
*/
$tasksByRole = [];
foreach ($tasks as $t) {
    $tasksByRole[$t["role_key"]][] = $t;
}

// role_key => how many distinct students this role can structurally take
// (never more than its task count, never more than the D6 target of 2).
$roleCapacity = [];
foreach ($tasksByRole as $roleKey => $roleTasks) {
    $roleCapacity[$roleKey] = min(2, count($roleTasks));
}

if (array_sum($roleCapacity) <= 0) {
    json_out([
        "ok"      => false,
        "error"   => "NO_ASSIGNABLE_ROLE",
        "message" => "This project has no task that is tied to a role, so students cannot be distributed. Re-run the architect (or the QOYN blueprint conversion) so every task carries a role, then try Auto Assign again. No team or assignments were created."
    ], 409);
}

// Dependency levels — shared (not duplicated) with architect.php's module
// grouping via team_lib.php's phase3_compute_dependency_levels(). Used
// below to decide which of a role's 2 assigned students gets the more
// foundational tasks (§2.5's own instruction).
$levelInput = [];
foreach ($tasks as $t) {
    $deps = json_decode($t["dependencies_json"] ?? "[]", true);
    $levelInput[] = [
        "task_code"    => (string)($t["task_code"] ?? ""),
        "dependencies" => is_array($deps) ? $deps : [],
    ];
}
$levelByTaskCode = phase3_compute_dependency_levels($levelInput);

/*
|--------------------------------------------------------------------------
| 2) جلب الطلاب المؤهلين فقط (coins > 20000 OR a passed Phase 2 project -- lib/student_progress.php)
|--------------------------------------------------------------------------
| Phase 3.5 (D4, APPROVED): student-signal source reconciled onto Phase 1's
| evidence-based tables, per PHASE3_MASTER_BLUEPRINT.md §2.4/§12 D4.
| matching_engine.py itself is unchanged — it already takes flat
| selected_role_key/role_score/selected_path_role_key/skills_text/coins
| fields; only which real tables compute those same field names changes:
|
|   - selected_role_key: was user_selected_role.role_key (written by
|     api/set_user_role.php from a raw, client-supplied $_POST["score"] —
|     not server-computed). Now student_interest_roles (rank_position=1),
|     the student's own declared top career interest — real evidence-tier
|     data, same table qoyne_run_career_recommendation() reads.
|   - role_score: was user_selected_role.score (the same client-settable
|     number above, feeding 20% of every real task assignment). Now
|     student_skill_gaps.coverage_score for the student's current path's
|     role — the same deterministic, role_skills-weighted percentage
|     lib/opportunity_matching.php already uses for Student Career Path.
|   - selected_path_role_key: unchanged (user_selected_path -> learning_paths
|     was already real, already Phase-1-adjacent, already reused elsewhere).
|   - skills_text: unchanged (user_skills/skills was already the same real
|     table Phase 1's own qoyne_run_skill_gap_analysis() reads).
|   - coins: unchanged (not an identity/evidence signal, out of D4 scope).
|
| Both new joins (career_roles by role_key, student_skill_gaps by
| student_id+role_id) are verified 1:1 (student_skill_gaps has a real
| UNIQUE(student_id, role_id); no student has two rank_position=1 rows) —
| safe against the existing GROUP BY u.id + GROUP_CONCAT pattern, no new
| row-multiplication risk.
*/
$students = [];

$studentsSql = "
    SELECT
        u.id AS student_id,
        u.full_name,
        u.coins,
        cr_interest.role_key AS selected_role_key,
        COALESCE(sg.coverage_score, 0) AS role_score,
        lp.role_key AS selected_path_role_key,
        COALESCE(GROUP_CONCAT(DISTINCT s.skill_name SEPARATOR ', '), '') AS skills_text
    FROM users u
    LEFT JOIN user_selected_path usp
        ON usp.user_id = u.id
    LEFT JOIN learning_paths lp
        ON lp.id = usp.path_id
    LEFT JOIN career_roles cr_path
        ON cr_path.role_key = lp.role_key
    LEFT JOIN student_skill_gaps sg
        ON sg.student_id = u.id AND sg.role_id = cr_path.id
    LEFT JOIN student_interest_roles sir
        ON sir.student_id = u.id AND sir.rank_position = 1
    LEFT JOIN career_roles cr_interest
        ON cr_interest.id = sir.role_id
    LEFT JOIN user_skills us
        ON us.user_id = u.id
    LEFT JOIN skills s
        ON s.id = us.skill_id
    WHERE u.role='student'
      AND " . qoyne_phase3_eligible_sql("u") . "
      AND NOT EXISTS (
          SELECT 1
          FROM phase3_team_members m2
          JOIN phase3_teams t2 ON t2.id = m2.team_id
          WHERE m2.student_id = u.id
            AND m2.project_id <> ?
            AND m2.member_status = 'ACTIVE'
            AND t2.status = 'ACTIVE'
      )
";
if ($opportunity_id > 0) {
    $studentsSql .= "
      AND EXISTS (
          SELECT 1 FROM student_opportunity_selections sos
          WHERE sos.student_id = u.id AND sos.opportunity_id = ?
      )
    ";
}
$studentsSql .= "
    GROUP BY u.id
    ORDER BY u.id ASC
    LIMIT 2000
";

$stStudents = $conn->prepare($studentsSql);
if (!$stStudents) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}

if ($opportunity_id > 0) {
    $stStudents->bind_param("ii", $project_id, $opportunity_id);
} else {
    $stStudents->bind_param("i", $project_id);
}
$stStudents->execute();
$rs = $stStudents->get_result();
$stStudents->close();

if ($rs) {
    while ($row = $rs->fetch_assoc()) {
        $students[] = [
            "id"                     => (int)$row["student_id"],
            "full_name"              => (string)($row["full_name"] ?? ""),
            "coins"                  => (int)($row["coins"] ?? 0),
            "selected_role_key"      => phase3_normalize_role_key((string)($row["selected_role_key"] ?? "")),
            "selected_path_role_key" => phase3_normalize_role_key((string)($row["selected_path_role_key"] ?? "")),
            "role_score"             => (float)($row["role_score"] ?? 0),
            "skills_text"            => (string)($row["skills_text"] ?? "")
        ];
    }
}

if (!$students) {
    json_out(["ok" => false, "error" => "NO_STUDENTS_FOUND"], 400);
}

/*
|--------------------------------------------------------------------------
| 3) Phase 3.6 (D6) — ابنِ payload للـ AI service: 2 "slots" per role, not
|    1 per task. matching_engine.py is completely unchanged (D4's own
|    reconciled formula is reused as-is) — sending the SAME aggregate
|    per-role pseudo-task twice lets its existing greedy exclusion
|    (assign_students_to_tasks' used_students set) naturally produce
|    "1st best" then "2nd best" DISTINCT student per role, with zero
|    engine changes. Skills are the union of that role's real tasks'
|    skills (via the same phase3_extract_task_skills() every task already
|    used) — never invented. These synthetic entries (task id=0) are used
|    ONLY to rank candidates; they never appear in $bulkAssignments or the
|    response — the frontend's own hasZeroTaskIds guard expects every
|    assignment entry to carry a real task_id, preserved below.
|--------------------------------------------------------------------------
*/
$roleOrder = [];
foreach ($tasks as $t) {
    if (!in_array($t["role_key"], $roleOrder, true)) $roleOrder[] = $t["role_key"];
}

$aiTasks = [];
foreach ($roleOrder as $roleKey) {
    $roleTasks = $tasksByRole[$roleKey];
    $aggSkills = [];
    foreach ($roleTasks as $rt) {
        $aggSkills = array_merge($aggSkills, phase3_extract_task_skills($rt));
    }
    $aggSkills = array_values(array_unique($aggSkills));
    $roleName = (string)($roleTasks[0]["role_name"] ?? $roleKey);

    // One ranking slot per student this role can structurally take
    // (min(2, task count)) — a single-task role asks the engine for its
    // 1 best candidate, not 2. Legacy roles (>=2 tasks) still get 2.
    $roleSlots = $roleCapacity[$roleKey] ?? min(2, count($roleTasks));
    for ($slot = 1; $slot <= $roleSlots; $slot++) {
        $aiTasks[] = [
            "id"        => 0,
            "task_code" => $roleKey . "_SLOT_" . $slot,
            "role_key"  => phase3_normalize_role_key($roleKey),
            "role_name" => $roleName,
            "skills"    => $aggSkills,
        ];
    }
}

$aiPayload = [
    "students" => $students,
    "tasks"    => $aiTasks
];

$ai = ai_post_json(AI_BASE . "/phase3/match", $aiPayload, 300);

if (!$ai["ok"]) {
    json_out([
        "ok"       => false,
        "error"    => "AI_MATCH_FAILED",
        "status"   => $ai["status"] ?? 0,
        "ai_reply" => $ai
    ], 500);
}

$aiJson = $ai["json"] ?? [];
if (empty($aiJson["ok"])) {
    json_out([
        "ok"       => false,
        "error"    => "AI_MATCH_NOT_OK",
        "ai_reply" => $aiJson
    ], 500);
}

$aiAssignments = $aiJson["assignments"] ?? [];
if (!is_array($aiAssignments) || !$aiAssignments) {
    json_out([
        "ok"       => false,
        "error"    => "EMPTY_AI_ASSIGNMENTS",
        "ai_reply" => $aiJson
    ], 500);
}

$studentsMap = phase3_find_student_map($students);

// Map each role's up-to-2 slot results back: role_key => [ {student_id,score,top_candidates}, ... ]
$roleSlotResults = [];
foreach ($aiAssignments as $row) {
    $slotTaskCode = (string)($row["task_code"] ?? "");
    if (!preg_match('/^(.*)_SLOT_[12]$/', $slotTaskCode, $m)) continue; // defensive: ignore anything unexpected
    $roleKey = $m[1];
    $roleSlotResults[$roleKey][] = [
        "student_id"     => (int)($row["assigned_student_id"] ?? 0),
        "score"          => (float)($row["assigned_score"] ?? 0),
        "top_candidates" => is_array($row["top_candidates"] ?? null) ? $row["top_candidates"] : [],
    ];
}

/*
|--------------------------------------------------------------------------
| 4) حذف البيانات القديمة لهذا المشروع
|--------------------------------------------------------------------------
*/
// Stage 1 (R1/R4 fix): from here to the end of this request (released at
// shutdown, or by the server when the connection closes) hold the per-project
// lock that submissions, reviews, selections, Task Architect and Convert to
// QOYN also take -- so the check below and the rebuild that follows can never
// interleave with any of them, nor with a second Auto Assign.
if (phase3_project_lock($conn, $project_id) === false) {
    [$pwCode, $pwBody] = phase3_project_busy_refusal("Auto Assign");
    json_out($pwBody, $pwCode);
}

// Under the lock: the approval and the task list this run was computed from
// (section 1, before the AI call) must still be current -- a Task Architect
// regeneration or a Convert to QOYN may have replaced them meanwhile.
$freshP = $conn->prepare("SELECT approved_at FROM partner_phase3_projects WHERE id=? LIMIT 1");
$freshT = $conn->prepare("SELECT id FROM phase3_tasks WHERE project_id=? ORDER BY id");
if (!$freshP || !$freshT) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$freshP->bind_param("i", $project_id);
$freshP->execute();
$fresh = $freshP->get_result()->fetch_assoc();
$freshP->close();
$freshT->bind_param("i", $project_id);
$freshT->execute();
$currentTaskIds = array_map("intval", array_column($freshT->get_result()->fetch_all(MYSQLI_ASSOC), "id"));
$freshT->close();
$loadedTaskIds = array_map("intval", array_column($tasks, "id"));
sort($loadedTaskIds);
if (!$fresh || $fresh["approved_at"] === null || $currentTaskIds !== $loadedTaskIds) {
    json_out([
        "ok" => false,
        "error" => "PROJECT_CHANGED",
        "message" => "Auto Assign was not run because this project's tasks or approval changed while it was running. Nothing was changed. Please try again.",
    ], 409);
}

// Stage 1 (D1/D5): re-check right before the first DELETE, in case work was
// submitted/reviewed while the AI call above was running.
$protectedWork = phase3_find_protected_work($conn, $project_id);
if ($protectedWork["protected"]) {
    [$pwCode, $pwBody] = phase3_protected_work_refusal($protectedWork, "Auto Assign");
    json_out($pwBody, $pwCode);
}
$delMsgs = $conn->prepare("
    DELETE cm
    FROM chat_messages cm
    INNER JOIN chat_threads ct ON ct.id = cm.thread_id
    WHERE ct.phase_source='phase3'
      AND ct.phase3_project_id=?
");
if (!$delMsgs) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$delMsgs->bind_param("i", $project_id);
$delMsgs->execute();
$delMsgs->close();

$delThreads = $conn->prepare("
    DELETE FROM chat_threads
    WHERE phase_source='phase3'
      AND phase3_project_id=?
");
if (!$delThreads) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$delThreads->bind_param("i", $project_id);
$delThreads->execute();
$delThreads->close();

$delAssign = $conn->prepare("DELETE FROM phase3_task_assignments WHERE project_id=?");
if (!$delAssign) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$delAssign->bind_param("i", $project_id);
$delAssign->execute();
$delAssign->close();

$delMembers = $conn->prepare("DELETE FROM phase3_team_members WHERE project_id=?");
if (!$delMembers) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$delMembers->bind_param("i", $project_id);
$delMembers->execute();
$delMembers->close();

$delTeams = $conn->prepare("DELETE FROM phase3_teams WHERE project_id=?");
if (!$delTeams) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$delTeams->bind_param("i", $project_id);
$delTeams->execute();
$delTeams->close();

/*
|--------------------------------------------------------------------------
| 5) أنشئ Team واحد للمشروع
|--------------------------------------------------------------------------
*/
$team_no = 1;
// Phase 3.6 (D6): 2 members per distinct role present in this project's
// tasks — not 1 per task. A project spanning all 4 QOYN roles yields the
// "8-student" team the blueprint describes; fewer roles yield fewer. A
// role that only has 1 task counts once (its real capacity), so the team
// target never exceeds what the task structure can actually hold.
$required_members = array_sum($roleCapacity);
if ($required_members <= 0) $required_members = 1;

$team_id = phase3_create_team(
    $conn,
    $project_id,
    $team_no,
    "Project Team #".$team_no,
    $required_members
);

/*
|--------------------------------------------------------------------------
| 6) جهز insert assignment
|--------------------------------------------------------------------------
*/
$insAssign = $conn->prepare("
    INSERT INTO phase3_task_assignments
    (project_id, task_id, task_code, student_id, match_score, reason, status)
    VALUES (?, ?, ?, ?, ?, ?, 'ASSIGNED')
");
if (!$insAssign) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}


$bulkAssignments = [];
$teamMembersAdded = [];
$attempted = 0;
$done = 0;
$unfilledRoles = [];
$roleTeamsSummary = [];

/*
|--------------------------------------------------------------------------
| 7) Phase 3.6 (D6) — وزّع كل مهام الرول الحقيقية على أفضل 1-2 طلاب
|--------------------------------------------------------------------------
| For each role: take the (up to 2) distinct students the AI ranked for
| that role's 2 slots. Sort the role's REAL tasks by (dependency_level,
| task_order) so the more foundational ones sort first, then give the
| first half to the higher scorer (slot 1) and the rest to the second
| (slot 2) — "assign the higher scorer to whichever module the dependency
| graph marks more foundational" (§2.5). If only 1 candidate is available,
| that student gets every task in the role (never force-assign an
| ineligible second student) and the missing slot is recorded as
| UNFILLED. If 0 are available, the role's tasks stay unassigned and both
| slots are recorded as UNFILLED — the team is still created for whatever
| roles DID fill.
|--------------------------------------------------------------------------
*/
foreach ($roleOrder as $roleKey) {
    $roleTasks = $tasksByRole[$roleKey];
    $roleName = (string)($roleTasks[0]["role_name"] ?? $roleKey);
    $normRoleKey = phase3_normalize_role_key($roleKey);
    $slots = $roleSlotResults[$roleKey] ?? [];

    // How many students this role can structurally take (min(2, task
    // count)). For legacy projects every role has >=2 tasks so this is
    // always 2 and every expression below is identical to the old
    // hard-coded 2.
    $roleCap = $roleCapacity[$roleKey] ?? min(2, count($roleTasks));

    // Distinct, real (>0) student ids in ranked order (slot 1 = best).
    $slotStudentIds = [];
    $slotByStudentId = [];
    foreach ($slots as $s) {
        if ($s["student_id"] > 0 && !isset($slotByStudentId[$s["student_id"]])) {
            $slotStudentIds[] = $s["student_id"];
            $slotByStudentId[$s["student_id"]] = $s;
        }
    }
    $filledCount = count($slotStudentIds);

    // "Unfilled" is measured against this role's real capacity, not a flat
    // 2 — a single-task role with its 1 student assigned is fully staffed,
    // never reported as short.
    if ($filledCount < $roleCap) {
        $unfilledRoles[] = [
            "role_key"     => $normRoleKey,
            "role_name"    => $roleName,
            "filled_count" => $filledCount,
            "needed_count" => $roleCap,
            "reason"       => $filledCount === 0
                ? "No eligible students available for this role."
                : "Only " . $filledCount . " eligible student(s) available for this role (needs " . $roleCap . ").",
        ];
    }

    if ($filledCount === 0) {
        foreach ($roleTasks as $task) {
            $bulkAssignments[] = [
                "team_id" => $team_id, "team_no" => $team_no,
                "task_id" => (int)$task["id"], "task_code" => (string)$task["task_code"],
                "role_key" => $normRoleKey, "role_name" => $roleName,
                "student_id" => 0, "student_name" => "",
                "score" => 0, "reason" => "No student assigned by AI — role UNFILLED (0 eligible candidates)",
                "dependency_level" => $levelByTaskCode[$task["task_code"]] ?? 0,
                "top_candidates" => [],
            ];
        }
        $roleTeamsSummary[] = [
            "role_key" => $normRoleKey, "role_name" => $roleName,
            "assigned_student_ids" => [], "unfilled_slots" => $roleCap,
        ];
        continue;
    }

    // Sort this role's real tasks: more foundational (lower dependency
    // level) first, ties broken by the project-wide topo task_order.
    usort($roleTasks, function ($a, $b) use ($levelByTaskCode) {
        $la = $levelByTaskCode[$a["task_code"]] ?? 0;
        $lb = $levelByTaskCode[$b["task_code"]] ?? 0;
        if ($la !== $lb) return $la <=> $lb;
        return ((int)$a["task_order"]) <=> ((int)$b["task_order"]);
    });

    if ($filledCount === 1) {
        $taskToStudent = array_fill(0, count($roleTasks), $slotStudentIds[0]);
    } else {
        $half = (int)ceil(count($roleTasks) / 2);
        $taskToStudent = array_merge(
            array_fill(0, $half, $slotStudentIds[0]),
            array_fill(0, count($roleTasks) - $half, $slotStudentIds[1])
        );
    }

    foreach ($roleTasks as $i => $task) {
        $assigned_student_id = $taskToStudent[$i];
        $task_id = (int)$task["id"];
        $task_code = (string)$task["task_code"];

        $slotInfo = $slotByStudentId[$assigned_student_id] ?? ["score" => 0, "top_candidates" => []];
        $assigned_score = (float)$slotInfo["score"];
        $top_candidates = $slotInfo["top_candidates"];

        $student = $studentsMap[$assigned_student_id] ?? null;
        $student_name = $student ? (string)($student["full_name"] ?? "") : "";

        $attempted++;

        if (!isset($teamMembersAdded[$assigned_student_id])) {
            phase3_add_team_member($conn, $team_id, $project_id, $assigned_student_id, $normRoleKey, $roleName);
            $teamMembersAdded[$assigned_student_id] = true;
        }

        $reasonParts = [];
        $reasonParts[] = "Assigned by AI matching engine (role-based, D6 team distribution)";
        $reasonParts[] = "score=" . round($assigned_score, 4);
        $reasonParts[] = "dependency_level=" . ($levelByTaskCode[$task_code] ?? 0);

        if (is_array($top_candidates) && !empty($top_candidates)) {
            $candTexts = [];
            foreach (array_slice($top_candidates, 0, 3) as $cand) {
                $candSid = (int)($cand["student_id"] ?? 0);
                $candScore = (float)($cand["score"] ?? 0);
                $candName = ($candSid > 0 && isset($studentsMap[$candSid])) ? (string)($studentsMap[$candSid]["full_name"] ?? "") : "";
                if ($candSid > 0) {
                    $candTexts[] = $candSid . ($candName !== "" ? ":" . $candName : "") . "@" . round($candScore, 4);
                }
            }
            if ($candTexts) {
                $reasonParts[] = "top_candidates=" . implode(" | ", $candTexts);
            }
        }

        $reason = implode(" ; ", $reasonParts);

        $insAssign->bind_param(
            "iisids",
            $project_id,
            $task_id,
            $task_code,
            $assigned_student_id,
            $assigned_score,
            $reason
        );
        $ok = $insAssign->execute();

        if ($ok) {
            $done++;
        }

        $bulkAssignments[] = [
            "team_id"           => $team_id,
            "team_no"           => $team_no,
            "task_id"           => $task_id,
            "task_code"         => $task_code,
            "role_key"          => $normRoleKey,
            "role_name"         => $roleName,
            "student_id"        => $assigned_student_id,
            "student_name"      => $student_name,
            "score"             => round($assigned_score, 4),
            "reason"            => $reason,
            "dependency_level"  => $levelByTaskCode[$task_code] ?? 0,
            "top_candidates"    => is_array($top_candidates) ? array_slice($top_candidates, 0, 5) : []
        ];
    }

    $roleTeamsSummary[] = [
        "role_key" => $normRoleKey, "role_name" => $roleName,
        "assigned_student_ids" => $slotStudentIds, "unfilled_slots" => max(0, $roleCap - $filledCount),
    ];
}

$insAssign->close();

// UNFILLED (D6, APPROVED): visible on the team itself the moment any role
// came up short, per §2.6's own acceptance criterion — never discovered
// only at final report time.
if ($unfilledRoles) {
    $upUnfilled = $conn->prepare("UPDATE phase3_teams SET status='UNFILLED' WHERE id=?");
    if ($upUnfilled) {
        $upUnfilled->bind_param("i", $team_id);
        $upUnfilled->execute();
        $upUnfilled->close();
    }
}

/*
|--------------------------------------------------------------------------
| 8) حدّث عدد أعضاء التيم الفعلي
|--------------------------------------------------------------------------
*/
phase3_refresh_team_actual_members($conn, $team_id);

/*
|--------------------------------------------------------------------------
| 9) أنشئ شات الفريق
|--------------------------------------------------------------------------
*/
$chat = phase3_ensure_team_chat($conn, $partner_id, $project_id, $team_id);
$thread_id = (int)($chat["thread_id"] ?? 0);

if ($thread_id > 0 && !empty($chat["created"])) {
    $welcome = $conn->prepare("
        INSERT INTO chat_messages (thread_id, sender_id, sender_role, message, is_read, created_at)
        VALUES (?, ?, 'company', ?, 0, NOW())
    ");
    if ($welcome) {
        $welcomeMsg = "تم إنشاء شات الفريق لهذا المشروع. أي استفسار أو تنسيق بينكم وبين الشركة يكون هون.";
        $welcome->bind_param("iis", $thread_id, $partner_id, $welcomeMsg);
        $welcome->execute();
        $welcome->close();
    }
}

/*
|--------------------------------------------------------------------------
| 10) اربط كل التاسكات بهذا التيم
|--------------------------------------------------------------------------
*/
$upTaskTeam = $conn->prepare("
    UPDATE phase3_tasks
    SET team_id=?, assigned_user_id=NULL, status='ASSIGNED'
    WHERE project_id=?
      AND (status IS NULL OR UPPER(TRIM(status)) NOT IN ('SUBMITTED','REVIEWED','GRADED','SELECTED','NOT_SELECTED'))
");
// Stage 1: the extra condition above never matches when the guard passed (no
// protected task exists then); it is a last line of defence so a protected
// task's status/team can never be reset here.
if (!$upTaskTeam) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$upTaskTeam->bind_param("ii", $team_id, $project_id);
$upTaskTeam->execute();
$upTaskTeam->close();

/*
|--------------------------------------------------------------------------
| 11) جهز match_json
|--------------------------------------------------------------------------
*/
$match = [
    "ok"               => true,
    "mode"             => "ai_team_based",
    "project_id"       => $project_id,
    "project_title"    => (string)($project["capstone_title"] ?? ""),
    "team_id"          => $team_id,
    "team_no"          => $team_no,
    "thread_id"        => $thread_id,
    "ai_endpoint"      => AI_BASE . "/phase3/match",
    "ai_payload_meta"  => [
        "students_count" => count($students),
        "tasks_count"    => count($aiTasks)
    ],
    "assignments"      => $bulkAssignments,
    // Phase 3.6 (D6, APPROVED) — additive fields, existing keys untouched.
    "role_teams"       => $roleTeamsSummary,
    "unfilled_roles"   => $unfilledRoles,
];

$match_json = json_encode($match, JSON_UNESCAPED_UNICODE);

/*
|--------------------------------------------------------------------------
| 12) خزّن match_json + status
|--------------------------------------------------------------------------
*/
$up = $conn->prepare("
    UPDATE partner_phase3_projects
    SET match_json=?, status='MATCHED'
    WHERE id=?
");
if (!$up) {
    json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$up->bind_param("si", $match_json, $project_id);
$up->execute();
$up->close();

/*
|--------------------------------------------------------------------------
| 13) Response
|--------------------------------------------------------------------------
*/
json_out([
    "ok"               => true,
    "project_id"       => $project_id,
    "mode"             => "ai_team_based",
    "team_id"          => $team_id,
    "team_no"          => $team_no,
    "thread_id"        => $thread_id,
    "attempted"        => $attempted,
    "assigned"         => $done,
    "students_count"   => count($students),
    "tasks_count"      => count($tasks),
    "assignments"      => $bulkAssignments,
    "role_teams"       => $roleTeamsSummary,
    "unfilled_roles"   => $unfilledRoles,
    "ai_response"      => $aiJson,
    "match"            => $match
]);