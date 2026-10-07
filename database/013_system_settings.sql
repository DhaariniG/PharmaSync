-- ============================================================
-- PharmaSync - migration 013: system settings
-- Owner: Zaidh (Admin module, Step 3B)
--
-- WHY: some business rules must be changeable by the Admin without
-- editing code: how many days ahead a batch counts as "near expiry",
-- and how many hours an approved prescription stays valid. They are
-- stored as key/value rows in system_settings.
--
-- The table already exists (created in 001 with setting_id as the
-- primary key and setting_key UNIQUE). setting_key UNIQUE works
-- exactly like a primary key for lookups, so the table is kept and
-- only two columns are ADDED:
--   updated_by  who changed the value last (FK to users)
--   updated_at  when it was changed
--
-- Seeds two keys:
--   near_expiry_days          30  (read by the Inventory Manager alerts)
--   prescription_valid_hours  24  (stored now; the Pharmacist step uses it)
--
-- Run AFTER 001-012. Safe to run twice: IF NOT EXISTS on every
-- column / key, and INSERT IGNORE never overwrites a value the Admin
-- has already changed.
-- Backup taken first: backups/pharmasync_before_013.sql
-- ============================================================

USE pharmasync;

ALTER TABLE system_settings
    ADD COLUMN IF NOT EXISTS updated_by INT UNSIGNED NULL AFTER description,
    ADD COLUMN IF NOT EXISTS updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP AFTER updated_by;

-- NULL updated_by = set by this migration, not by a person.
-- ON DELETE SET NULL: users are never deleted (soft delete), but if one
-- ever were, the setting must survive.
ALTER TABLE system_settings
    ADD CONSTRAINT fk_settings_updated_by FOREIGN KEY IF NOT EXISTS (updated_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;

INSERT IGNORE INTO system_settings (setting_key, setting_value, description) VALUES
    ('near_expiry_days',         '30', 'A batch that expires within this many days shows on the Expiry Alerts (1-365).'),
    ('prescription_valid_hours', '24', 'How many hours an approved prescription can be ordered against (1-168).');
