-- ============================================================
-- PharmaSync - migration 015: the customer's note on a prescription
-- Owner: Customer module (Step 4B)
--
-- WHY: when a customer uploads a prescription they may add a short
-- note (doctor's name, date written, anything the pharmacist should
-- know). prescriptions only had pharmacist_notes, which belongs to the
-- pharmacist (approval note / rejection reason). Mixing the two would
-- make the pharmacist overwrite the customer's text.
--
-- Adds one NULL-able column; existing rows are not changed.
-- Run AFTER 014. Backup taken first: backups/pharmasync_before_015.sql
-- ============================================================

USE pharmasync;

ALTER TABLE prescriptions
    ADD COLUMN customer_notes VARCHAR(500) NULL AFTER image_path;
