-- ============================================================
-- PharmaSync - migration 014: a delivery can wait for a partner
-- Owner: Zaidh (Admin module, Step 3B)
--
-- WHY: the delivery flow (SPEC 6.5) is
--   Pharmacist prepares the order -> a deliveries row with status
--   Pending is created -> the Admin assigns a Delivery Partner.
-- While the row is Pending nobody is assigned yet, but
-- delivery_agent_id and assigned_by were NOT NULL, so that row could
-- not be saved. Both become NULL-able. They are filled in when the
-- Admin assigns the delivery (status Assigned, assigned_at = NOW()).
--
-- The foreign keys (fk_deliveries_agent, fk_deliveries_assigned_by)
-- are not touched and still apply whenever a value is set.
--
-- Run AFTER 013. Safe to run twice: MODIFY just restates the column.
-- Backup taken first: backups/pharmasync_before_013.sql
-- ============================================================

USE pharmasync;

ALTER TABLE deliveries
    MODIFY delivery_agent_id INT UNSIGNED NULL,
    MODIFY assigned_by       INT UNSIGNED NULL;
