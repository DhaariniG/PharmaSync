-- Apply after 026; MariaDB/XAMPP. Preserve all existing order rows.
USE pharmasync;
ALTER TABLE online_orders
 MODIFY COLUMN delivery_status ENUM('pending','confirmed','rescheduled','dispatched','delivered','reschedule_proposed','cancelled') NOT NULL DEFAULT 'pending',
 ADD COLUMN IF NOT EXISTS proposed_date DATE NULL,
 ADD COLUMN IF NOT EXISTS proposed_slot ENUM('morning','afternoon','evening') NULL,
 ADD COLUMN IF NOT EXISTS proposal_expires_at DATETIME NULL,
 ADD COLUMN IF NOT EXISTS reschedule_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
 ADD INDEX IF NOT EXISTS idx_delivery_proposal_expiry (delivery_status, proposal_expires_at);
-- Legacy reschedules had no customer acceptance. Require a fresh confirmation before dispatch.
UPDATE online_orders SET delivery_status = 'pending' WHERE delivery_status = 'rescheduled' AND status IN ('Pending_review','Approved','Preparing','Ready_for_dispatch');
UPDATE online_orders SET delivery_status = 'cancelled', proposed_date = NULL, proposed_slot = NULL, proposal_expires_at = NULL
 WHERE delivery_method = 'Delivery' AND status IN ('Cancelled','Rejected');
