-- Career Fit — additive, informational-only location fields.
--
-- Location is display-only in Career Fit (never a filter, never used to
-- decide whether a company/student appears anywhere). This migration adds
-- a small, controlled structured taxonomy (governorate + area) shared by
-- students and companies, so location can be shown as real, structured
-- data instead of parsed from free text. The existing partners.location
-- free-text column is untouched and keeps its current purpose (display +
-- AI profile analysis input).
--
-- No geocoding, no coordinates, no distance calculation -- per explicit
-- instruction. The controlling taxonomy itself lives in
-- lib/jordan_locations.php (PHP constant, not a DB table) -- deliberately
-- not a new relational table for a small, effectively-static reference
-- list.
--
-- Additive only, same conventions as every other 2026_*.sql migration in
-- this project (no DROP, no FK constraints, ENGINE=InnoDB, CHARSET=utf8mb4).
-- Safe to re-run (checked for existence first by the applying script).

ALTER TABLE users
  ADD COLUMN location_governorate VARCHAR(60) NULL AFTER major_text,
  ADD COLUMN location_area VARCHAR(80) NULL AFTER location_governorate;

ALTER TABLE partners
  ADD COLUMN location_governorate VARCHAR(60) NULL AFTER location,
  ADD COLUMN location_area VARCHAR(80) NULL AFTER location_governorate;
