-- ============================================================
-- PharmaSync - migration 019: NIC login columns on users
-- (NIC login change, docs/NIC_CHANGE_PLAN.md, D1-D4)
--
-- WHY: the National Identity Card number becomes the login ID for
-- all five roles, and one person is one row in users, with or
-- without a password (a counter customer may have no account).
--
-- Adds three columns:
--   nic                  CHAR(12), the 12-digit NIC, UNIQUE.
--                        NULL until the backfill or the user sets it
--                        (and always NULL for the Walk-in row).
--   must_change_password 1 = the password is temporary; every page
--                        sends the user to "Change password" first.
--   is_walk_in           1 only on the single "Walk-in Customer" row
--                        (migration 022), used for anonymous counter
--                        sales.
-- Makes three columns nullable (existing values are NOT changed):
--   email          optional now, never used to log in
--   phone          this IS the "mobile" of the design (no new column);
--                  the Walk-in row has none
--   password_hash  NULL = a record that can never log in
--
-- A UNIQUE index allows many NULLs in MariaDB, so rows without a NIC
-- (or without an email) do not clash.
--
-- Safe to run twice: ADD COLUMN IF NOT EXISTS and
-- CREATE ... INDEX IF NOT EXISTS (MariaDB 10.0.2+ / 10.1.4+), and
-- MODIFY to the same definition changes nothing the second time.
-- Run AFTER 001-018. Back up the database first.
-- ============================================================

USE pharmasync;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS nic CHAR(12) NULL DEFAULT NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash,
    ADD COLUMN IF NOT EXISTS is_walk_in TINYINT(1) NOT NULL DEFAULT 0 AFTER status;

CREATE UNIQUE INDEX IF NOT EXISTS uq_users_nic ON users (nic);

ALTER TABLE users
    MODIFY email         VARCHAR(150) NULL DEFAULT NULL,
    MODIFY phone         VARCHAR(20)  NULL DEFAULT NULL,
    MODIFY password_hash VARCHAR(255) NULL DEFAULT NULL;
