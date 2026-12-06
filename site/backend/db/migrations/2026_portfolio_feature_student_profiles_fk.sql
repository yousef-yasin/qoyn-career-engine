-- OPTIONAL follow-up to 2026_portfolio_feature.sql — DO NOT run automatically.
--
-- student_profiles.user_id is that table's PRIMARY KEY but has no enforced
-- FOREIGN KEY to users.id anywhere in the base schema. This is a pre-existing
-- gap, not something introduced by the portfolio feature — but since
-- student_profiles is already being altered, this is a natural point to fix it.
--
-- Verified against the live dump: as of this writing, student_profiles
-- contains ONE orphan row — user_id = 62 has no matching row in `users`
-- (users.id jumps 61 -> 63). Adding the constraint below without resolving
-- that row first WILL fail with an "foreign key constraint fails" error.
--
-- Run the check below FIRST. Do not proceed to the ALTER TABLE until it
-- returns zero rows.

SELECT sp.user_id
FROM student_profiles sp
LEFT JOIN users u ON u.id = sp.user_id
WHERE u.id IS NULL;

-- If that returns rows, decide per row before doing anything else:
--   a) the owning user was deleted and the profile row is genuinely dead data
--      -> DELETE FROM student_profiles WHERE user_id = <id>;
--   b) the user_id is wrong / the user needs to be restored
--      -> fix the data, do not delete
-- Neither action is taken automatically by this file — investigate first.

-- Once the check above returns 0 rows, run the block below. It's written as
-- guarded dynamic SQL (MariaDB has no native `ADD CONSTRAINT IF NOT EXISTS`
-- for foreign keys) so this file is still safe to run more than once: the
-- second run is a no-op instead of a "duplicate constraint" error.

SET @fk_exists = (
  SELECT COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'student_profiles'
    AND CONSTRAINT_NAME = 'fk_sp_user'
);

SET @ddl = IF(
  @fk_exists = 0,
  'ALTER TABLE student_profiles ADD CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
  'SELECT "fk_sp_user already exists, skipping" AS status'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
