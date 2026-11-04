-- ============================================================
-- PharmaSync - migration 017: minimum shelf life setting
-- Data only: no table or column changes.
--
-- WHY: a medicine that expires in a few days is not safe to sell,
-- because the customer may not finish it in time. A batch is sellable
-- only if at least this many days are left before its expiry date. The
-- Admin can change the number without editing code.
--
-- Same pattern as 013: one key/value row in system_settings.
-- Safe to run twice: INSERT IGNORE never overwrites a value the Admin
-- has already changed (setting_key is UNIQUE).
-- Run AFTER 001-016.
-- ============================================================

USE pharmasync;

INSERT IGNORE INTO system_settings (setting_key, setting_value, description) VALUES
    ('min_shelf_life_days', '7', 'A batch can be sold only with at least this many days left before expiry (1-60).');
