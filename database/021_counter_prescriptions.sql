-- ============================================================
-- PharmaSync - migration 021: prescription details of a counter sale
-- (NIC login change, docs/NIC_CHANGE_PLAN.md, D5 and decision C5)
--
-- WHY: a counter (POS) sale with a prescription-only medicine needs,
-- besides the "I have seen the prescription" tick, the patient's
-- name, the doctor's name and the prescription date. These are kept
-- in their OWN small table, not in `prescriptions` (the online upload
-- table), so the pharmacist's prescription queue and the reports are
-- not affected.
--
-- One row per sale at most (UNIQUE physical_order_id).
-- ON DELETE RESTRICT: counter sales are never deleted (a cancel only
-- marks the sale and its payment).
--
-- Safe to run twice (CREATE TABLE IF NOT EXISTS). Run AFTER 020.
-- ============================================================

USE pharmasync;

CREATE TABLE IF NOT EXISTS counter_prescriptions (
    counter_prescription_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    physical_order_id       INT UNSIGNED NOT NULL,
    patient_name            VARCHAR(150) NOT NULL,
    doctor_name             VARCHAR(150) NOT NULL,
    prescription_date       DATE NOT NULL,
    created_at              DATETIME NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (counter_prescription_id),
    UNIQUE KEY uq_counter_prescriptions_order (physical_order_id),
    CONSTRAINT fk_counter_prescriptions_order FOREIGN KEY (physical_order_id)
        REFERENCES physical_orders (order_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
