-- Company profile feature — extended fields (My Company dashboard v2)
-- Run this once if needed:
-- USE your_database_name;
--
-- Safety review (same discipline as 2026_company_profile_feature.sql):
--  - No DROP, MODIFY, CHANGE, or TRUNCATE anywhere below — purely additive.
--  - Every ADD COLUMN uses IF NOT EXISTS — safe to re-run after a partial
--    failure or on a second environment.
--  - All nullable. No existing row is touched; every company simply reads
--    NULL for these until it fills them in.
--  - Free-text (not ENUM/JSON) for company_type/services/departments/
--    technologies/skills/hiring_requirements/languages/certifications —
--    same reasoning as company_size in the prior migration: there is no
--    existing taxonomy anywhere in this schema for any of these, so
--    inventing one now would be a fabricated category system, not a real
--    one. A company can write these however makes sense to them.

ALTER TABLE partners
  ADD COLUMN IF NOT EXISTS founded_year        YEAR         NULL AFTER status,
  ADD COLUMN IF NOT EXISTS company_type        VARCHAR(100) NULL AFTER founded_year,
  ADD COLUMN IF NOT EXISTS services            TEXT         NULL AFTER company_type,
  ADD COLUMN IF NOT EXISTS departments         TEXT         NULL AFTER services,
  ADD COLUMN IF NOT EXISTS technologies        TEXT         NULL AFTER departments,
  ADD COLUMN IF NOT EXISTS skills              TEXT         NULL AFTER technologies,
  ADD COLUMN IF NOT EXISTS hiring_requirements TEXT         NULL AFTER skills,
  ADD COLUMN IF NOT EXISTS languages           TEXT         NULL AFTER hiring_requirements,
  ADD COLUMN IF NOT EXISTS certifications      TEXT         NULL AFTER languages;
