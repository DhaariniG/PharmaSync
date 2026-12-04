-- Apply after 025. MariaDB/XAMPP. Existing pickup/online orders retained.
USE pharmasync;
ALTER TABLE online_orders
 ADD COLUMN IF NOT EXISTS delivery_type ENUM('asap','scheduled') NOT NULL DEFAULT 'asap',
 ADD COLUMN IF NOT EXISTS preferred_date DATE NULL,
 ADD COLUMN IF NOT EXISTS preferred_slot ENUM('morning','afternoon','evening') NULL,
 ADD COLUMN IF NOT EXISTS customer_note VARCHAR(255) NULL,
 ADD COLUMN IF NOT EXISTS delivery_status ENUM('pending','confirmed','rescheduled','dispatched','delivered') NOT NULL DEFAULT 'pending',
 ADD COLUMN IF NOT EXISTS pharmacist_note VARCHAR(255) NULL,
 ADD INDEX IF NOT EXISTS idx_delivery_preference (delivery_method, delivery_type, preferred_date, preferred_slot),
 DROP INDEX IF EXISTS idx_pickup_capacity;
DELETE FROM system_settings WHERE setting_key = 'pickup_slot_capacity';
-- Align already completed/in-transit home deliveries with the new status.
UPDATE online_orders SET delivery_status = CASE WHEN status IN ('Delivered','Completed') THEN 'delivered' ELSE 'dispatched' END
 WHERE delivery_method = 'Delivery' AND status IN ('Dispatched','Delivered','Completed') AND delivery_status NOT IN ('dispatched','delivered');
