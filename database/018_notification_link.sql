-- ============================================================
-- PharmaSync - migration 018: a link on a notification
-- Adds ONE nullable column: notifications.link
--
-- WHY: when a prescription is approved or rejected the customer
-- should be able to open that prescription straight from the
-- message. notifications.medicine_id can only point at a medicine,
-- so a prescription had no way to be linked.
--
-- What is stored: a path inside the site, e.g.
-- '/customer/prescription/status/109'. The page builds the full
-- address with url(). The value is always written by our own code,
-- never typed by a user. NULL = no link (every older row).
--
-- Safe to run twice (ADD COLUMN IF NOT EXISTS, MariaDB 10.0.2+).
-- Run AFTER 001-017.
-- ============================================================

USE pharmasync;

ALTER TABLE notifications
    ADD COLUMN IF NOT EXISTS link VARCHAR(255) NULL DEFAULT NULL AFTER medicine_id;
