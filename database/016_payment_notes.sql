-- ============================================================
-- PharmaSync - migration 016: a short note on a payment
-- Owner: Customer module (Step 7A, PayHere sandbox)
--
-- WHY: PayHere cannot call our notify_url on localhost, so in the
-- sandbox demo a payment can be confirmed when the customer returns
-- from PayHere. That payment must be marked clearly
-- ("Sandbox: confirmed on return") so nobody mistakes it for a payment
-- PayHere confirmed. payments had no column for a note.
--
-- Adds one NULL-able column; existing rows are not changed.
-- Run AFTER 015. Back up the database first.
-- ============================================================

USE pharmasync;

ALTER TABLE payments
    ADD COLUMN notes VARCHAR(255) NULL AFTER payment_status;
