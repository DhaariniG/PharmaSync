-- =====================================================================
-- 028_remove_delivery_scheduling.sql
-- Removes the scheduled home delivery feature added by migrations 026
-- (preferred delivery window) and 027 (pharmacist rescheduling proposals).
--
-- After this migration every home delivery is "as soon as possible":
-- the order status alone (Ready_for_dispatch -> Dispatched -> Delivered)
-- controls the delivery, exactly as before migration 026.
--
-- BACK UP THE DATABASE FIRST. The preferred dates, time windows,
-- customer/pharmacist delivery notes and proposals are dropped.
-- No order, payment or delivery row is deleted.
--
-- Apply after 027. Safe to run twice (IF EXISTS everywhere). MariaDB/XAMPP.
-- =====================================================================
USE pharmasync;

ALTER TABLE online_orders
    DROP INDEX  IF EXISTS idx_delivery_proposal_expiry,
    DROP INDEX  IF EXISTS idx_delivery_preference,
    DROP COLUMN IF EXISTS proposal_expires_at,
    DROP COLUMN IF EXISTS reschedule_count,
    DROP COLUMN IF EXISTS proposed_slot,
    DROP COLUMN IF EXISTS proposed_date,
    DROP COLUMN IF EXISTS pharmacist_note,
    DROP COLUMN IF EXISTS delivery_status,
    DROP COLUMN IF EXISTS customer_note,
    DROP COLUMN IF EXISTS preferred_slot,
    DROP COLUMN IF EXISTS preferred_date,
    DROP COLUMN IF EXISTS delivery_type;

-- Pickup slots have no capacity limit (removed in 026). Rerunning 025
-- would bring the old setting and index back, so clear them again here.
ALTER TABLE online_orders DROP INDEX IF EXISTS idx_pickup_capacity;
DELETE FROM system_settings WHERE setting_key = 'pickup_slot_capacity';
