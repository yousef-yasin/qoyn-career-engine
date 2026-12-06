-- Company profile feature migration (My Company dashboard)
-- Run this once if needed:
-- USE your_database_name;
--
-- Safety review (against a live snapshot of this database):
--  - No DROP, MODIFY, CHANGE, or TRUNCATE anywhere below — purely additive.
--  - Every ADD COLUMN uses IF NOT EXISTS (MariaDB 10.4, confirmed against
--    this project's live server) — safe to re-run after a partial failure
--    or on a second environment.
--  - Verified against the real dump: `partners` currently has only
--    id, company_name, email, partner_type, password_hash, phone, created_at.
--    None of the columns below exist anywhere else in the schema.
--  - `status` gets a NOT NULL DEFAULT 'active' rather than NULL: every
--    existing partner row is a real, currently-usable account (there is no
--    suspension/approval flow in this codebase today), so 'active' is an
--    honest default, not a fabricated one.

ALTER TABLE partners
  ADD COLUMN IF NOT EXISTS logo_path    VARCHAR(255) NULL AFTER phone,
  ADD COLUMN IF NOT EXISTS industry     VARCHAR(100) NULL AFTER logo_path,
  ADD COLUMN IF NOT EXISTS location     VARCHAR(150) NULL AFTER industry,
  ADD COLUMN IF NOT EXISTS company_size VARCHAR(50)  NULL AFTER location,
  ADD COLUMN IF NOT EXISTS website_url  VARCHAR(255) NULL AFTER company_size,
  ADD COLUMN IF NOT EXISTS description  TEXT         NULL AFTER website_url,
  ADD COLUMN IF NOT EXISTS status       VARCHAR(20)  NOT NULL DEFAULT 'active' AFTER description;
