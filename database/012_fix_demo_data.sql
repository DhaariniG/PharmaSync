-- ============================================================
-- PharmaSync - data fix 012: clean up the demo data
-- Owner: Zaidh (integration)
--
-- Fixes demo rows that broke the rules in docs/SCHEMA.md.
-- Run AFTER 011 (part 5 needs online_order_items.batch_id to allow
-- NULL). Safe to run again: every UPDATE only changes rows that are
-- still wrong, and every INSERT skips ids that already exist.
-- ============================================================

USE pharmasync;

-- ------------------------------------------------------------
-- 1. Prescription 105 is Approved but has no approval time.
--    WHY: checkout checks valid_until. 105 was approved on
--    2026-09-25, so it becomes expired - useful for testing the
--    "prescription expired" message.
-- ------------------------------------------------------------
UPDATE prescriptions
   SET approved_at = reviewed_at,
       valid_until = reviewed_at + INTERVAL 24 HOUR
 WHERE prescription_id = 105
   AND approved_at IS NULL;

-- ------------------------------------------------------------
-- 2. Batch 7 (Metformin, MET-2026-01) is past its expiry date but
--    still says Available.
--    WHY: expired stock must never be sold or allocated.
-- ------------------------------------------------------------
UPDATE stock_batches
   SET status = 'Expired'
 WHERE batch_id = 7
   AND expiry_date < CURDATE()
   AND status = 'Available';

-- ------------------------------------------------------------
-- 3. image_path stores only the file name, e.g. 'rx_101.jpg'.
--    WHY: files live in storage/prescriptions/ (outside public/) and
--    the controller builds the full path. A '/uploads/...' path
--    pointed at the old public folder.
--    SUBSTRING_INDEX(path, '/', -1) = the text after the last '/'.
-- ------------------------------------------------------------
UPDATE prescriptions
   SET image_path = SUBSTRING_INDEX(image_path, '/', -1)
 WHERE image_path LIKE '%/%';

-- ------------------------------------------------------------
-- 4. Orders 201 and 202 had no items. The items below add up to
--    the subtotals already stored on the orders (1200.00 and 850.00).
--    Both orders are past "Preparing", so each item has the FEFO
--    batch it would have used. Stock is NOT deducted here (demo
--    history only, as agreed).
-- ------------------------------------------------------------
INSERT INTO online_order_items
    (item_id, order_id, medicine_id, batch_id, quantity, unit_price, subtotal)
VALUES
    -- Order 201 (prescription 105, Delivery): 600 + 450 + 150 = 1200
    (9,  201, 6, 8, 40,  15.00, 600.00),   -- Metformin, batch MET-2026-02 (batch 7 is expired)
    (10, 201, 7, 9,  1, 450.00, 450.00),   -- Salbutamol Inhaler
    (11, 201, 1, 2,  6,  25.00, 150.00),   -- Paracetamol
    -- Order 202 (prescription 106, Pickup): 600 + 250 = 850
    (12, 202, 4, 5,  5, 120.00, 600.00),   -- Azithromycin, batch AZI-2026-01
    (13, 202, 1, 2, 10,  25.00, 250.00)    -- Paracetamol
ON DUPLICATE KEY UPDATE item_id = item_id;

-- ------------------------------------------------------------
-- 5. Orders that were never prepared must not hold a batch.
--    WHY: under the new rule the batch is chosen when the
--    Pharmacist prepares the order. Seed 010 gave every order a
--    batch before that rule existed. Orders that reached Preparing
--    or later keep their batch; these four statuses never did.
-- ------------------------------------------------------------
UPDATE online_order_items oi
  JOIN online_orders o ON o.order_id = oi.order_id
   SET oi.batch_id = NULL
 WHERE o.status IN ('Pending_review', 'Approved', 'Rejected', 'Cancelled')
   AND oi.batch_id IS NOT NULL;

-- ------------------------------------------------------------
-- 6. "pandol" (medicine 19) is a leftover test row.
--    WHY delete and not Inactive: on 2026-10-06 no batch, order,
--    prescription, PO, cart, interaction, notification, request or
--    forecast pointed at it. The NOT EXISTS checks repeat that test,
--    so if anything references it by the time this runs, the DELETE
--    does nothing and the UPDATE below sets it Inactive instead.
-- ------------------------------------------------------------
UPDATE medicines
   SET status = 'Inactive'
 WHERE medicine_id = 19
   AND (   EXISTS (SELECT 1 FROM stock_batches        WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM online_order_items   WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM physical_order_items WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM prescription_items   WHERE medicine_id = 19 OR substitute_medicine_id = 19)
        OR EXISTS (SELECT 1 FROM purchase_order_items WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM cart_items           WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM drug_interactions    WHERE medicine1_id = 19 OR medicine2_id = 19)
        OR EXISTS (SELECT 1 FROM notifications        WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM stock_requests       WHERE medicine_id = 19)
        OR EXISTS (SELECT 1 FROM demand_forecasts     WHERE medicine_id = 19));

-- Delete only if it is still Active, i.e. the UPDATE above found no
-- references. ON DELETE CASCADE on drug_interactions / demand_forecasts
-- cannot remove anything because there are none.
DELETE FROM medicines
 WHERE medicine_id = 19
   AND name = 'pandol'
   AND status = 'Active';
