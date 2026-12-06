-- QOYN stabilization (item 11): canonical HTML and Git catalog skills.
--
-- PREPARED, NOT EXECUTED. Run only after review/approval, on a backup.
-- Data-only: no schema change. Idempotent (each INSERT is skipped when a row
-- with that name or key already exists), so re-running is harmless.
--
-- Why: the live `skills` catalog (ESCO/ONET imports) has no "HTML" or "Git"
-- row, although both are core fullstack skills, CV extraction reports them
-- and fullstack tasks require them. Today the first student who types or
-- uploads them creates an ad-hoc 'student_declared' row. With canonical rows
-- in place, lib/student_profile_intake.php::qoyne_find_catalog_skill()
-- resolves "HTML", "html5", "Git" etc. to these ids instead.
--
-- Existing student_declared duplicates (if any were created before this runs)
-- are NOT merged here: merging would rewrite user_skills history and needs
-- its own reviewed step.

INSERT INTO skills (skill_key, skill_name, category, source, norm_name)
SELECT 'html', 'HTML', 'web', 'qoyn_canonical', 'html'
WHERE NOT EXISTS (SELECT 1 FROM skills WHERE skill_key = 'html' OR LOWER(skill_name) = 'html');

INSERT INTO skills (skill_key, skill_name, category, source, norm_name)
SELECT 'git', 'Git', 'tools', 'qoyn_canonical', 'git'
WHERE NOT EXISTS (SELECT 1 FROM skills WHERE skill_key = 'git' OR LOWER(skill_name) = 'git');

-- Verify:
-- SELECT id, skill_key, skill_name, source FROM skills WHERE skill_key IN ('html','git');
