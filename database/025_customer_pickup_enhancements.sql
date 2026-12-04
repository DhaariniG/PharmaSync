-- Apply after 024. MariaDB/XAMPP; safe to rerun. Existing orders retained.
USE pharmasync;
INSERT IGNORE INTO system_settings (setting_key, setting_value, description) VALUES
 ('pickup_slot_capacity', '5', 'Maximum active store pickup orders per collection slot (1-100).');
ALTER TABLE online_orders
 ADD COLUMN IF NOT EXISTS pickup_code_nonce CHAR(32) NULL,
 ADD COLUMN IF NOT EXISTS pickup_code_hash CHAR(64) NULL,
 ADD COLUMN IF NOT EXISTS pickup_code_expires_at DATETIME NULL,
 ADD COLUMN IF NOT EXISTS pickup_code_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS pickup_code_locked_until DATETIME NULL,
 ADD COLUMN IF NOT EXISTS pickup_verified_at DATETIME NULL,
 ADD INDEX IF NOT EXISTS idx_pickup_capacity (delivery_method, pickup_date, pickup_time, status);
