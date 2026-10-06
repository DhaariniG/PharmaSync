-- ============================================================
-- PharmaSync - seed 010: demo data for Step 1A
-- Owner: Zaidh (integration)
--
-- Run AFTER 009_step1a_schema_additions.sql.
--
-- Adds only what the existing demo data (001a, 005, 008) is missing,
-- so every screen has something real to show and every status can be
-- tested:
--   - a medicine with zero stock
--   - a near-expiry batch and an expired batch
--   - purchase orders in Pending / Approved / Rejected / Received
--   - drug interaction pairs
--   - a Rejected prescription and a fresh, still-valid Approved one
--   - online orders in every status that was missing
--   - deliveries for the delivery orders
--
-- Already present, so NOT added again: one Active user per role
-- (password Demo@1234), the delivery_partner_profiles row for user 5,
-- 3 suppliers, Rx and OTC medicines, a low-stock medicine
-- (Amoxicillin 500mg), Pending and Prepared prescriptions, and orders
-- in Ready_for_pickup and Dispatched.
--
-- No duplicates: every row has a fixed primary key, and
-- "ON DUPLICATE KEY UPDATE <key> = <key>" means "if this id already
-- exists, leave it alone". Safe to run again.
--
-- Dates use CURDATE() / NOW() so "near expiry" and "valid for 24 h"
-- are still true on the day the file is run.
-- ============================================================

USE pharmasync;

-- ------------------------------------------------------------
-- 1. MEDICINES - one Active OTC medicine with NO batches = zero stock.
--    Used to test "out of stock" and the "Notify me" request.
-- ------------------------------------------------------------
INSERT INTO medicines
    (medicine_id, category_id, name, generic_name, description, unit_price,
     requires_prescription, reorder_level, status)
VALUES
    (21, 4, 'Loratadine 10mg', 'Loratadine', 'Non-drowsy allergy relief tablets.',
     22.00, 0, 30, 'Active')
ON DUPLICATE KEY UPDATE medicine_id = medicine_id;

-- ------------------------------------------------------------
-- 2. PURCHASE ORDERS - one in each status.
--    created_by 4 = Inventory Manager, approved_by 3 = Admin.
-- ------------------------------------------------------------
INSERT INTO purchase_orders
    (purchase_id, supplier_id, created_by, total_amount, status,
     approved_by, approved_at, rejection_note, created_at)
VALUES
    (1, 1, 4,  3000.00, 'Pending',  NULL, NULL, NULL,
        NOW() - INTERVAL 1 DAY),
    (2, 2, 4,  2800.00, 'Approved', 3, NOW() - INTERVAL 2 DAY, NULL,
        NOW() - INTERVAL 3 DAY),
    (3, 1, 4, 17500.00, 'Rejected', 3, NOW() - INTERVAL 4 DAY,
        'Unit price is higher than our current supplier. Please re-quote.',
        NOW() - INTERVAL 5 DAY),
    (4, 3, 4,  8000.00, 'Received', 3, NOW() - INTERVAL 9 DAY, NULL,
        NOW() - INTERVAL 10 DAY)
ON DUPLICATE KEY UPDATE purchase_id = purchase_id;

-- subtotal = quantity_ordered * unit_price; totals above match these lines.
INSERT INTO purchase_order_items
    (item_id, purchase_id, medicine_id, quantity_ordered, unit_price, subtotal)
VALUES
    (1, 1, 1, 200,  15.00,  3000.00),   -- Paracetamol
    (2, 2, 3, 100,  28.00,  2800.00),   -- Amoxicillin (the low-stock medicine)
    (3, 3, 7,  50, 350.00, 17500.00),   -- Salbutamol Inhaler
    (4, 4, 4, 100,  80.00,  8000.00)    -- Azithromycin
ON DUPLICATE KEY UPDATE item_id = item_id;

-- ------------------------------------------------------------
-- 3. STOCK BATCHES (all with selling_price)
--    11 = near expiry (20 days left)
--    12 = expired (status Expired)
--    13 = the stock received against purchase order 4
-- ------------------------------------------------------------
INSERT INTO stock_batches
    (batch_id, medicine_id, supplier_id, batch_number, quantity, initial_quantity,
     manufacture_date, expiry_date, purchase_price, selling_price, received_date, status)
VALUES
    (11, 2, 2, 'IBU-2025-07',  30,  30, CURDATE() - INTERVAL 700 DAY,
         CURDATE() + INTERVAL 20 DAY, 20.00, 35.00, CURDATE() - INTERVAL 300 DAY, 'Available'),
    (12, 8, 2, 'VTC-2024-11',  40,  40, CURDATE() - INTERVAL 800 DAY,
         CURDATE() - INTERVAL 10 DAY,  8.00, 12.00, CURDATE() - INTERVAL 400 DAY, 'Expired'),
    (13, 4, 3, 'AZI-2026-02', 100, 100, CURDATE() - INTERVAL 60 DAY,
         CURDATE() + INTERVAL 600 DAY, 80.00, 120.00, CURDATE() - INTERVAL 9 DAY, 'Available')
ON DUPLICATE KEY UPDATE batch_id = batch_id;

-- Receiving PO 4 added batch 13, so the stock log records it
-- (positive quantity = stock in).
INSERT INTO stock_changes
    (change_id, batch_id, user_id, change_type, quantity, reference_id, reference_type, notes, created_at)
VALUES
    (100, 13, 4, 'Purchase', 100, 4, 'Purchase_Order', 'Received against PO #4',
     NOW() - INTERVAL 9 DAY)
ON DUPLICATE KEY UPDATE change_id = change_id;

-- ------------------------------------------------------------
-- 4. DRUG INTERACTIONS
--    The unique key is (medicine1_id, medicine2_id), so the smaller
--    id is always stored first. Demo data, not clinical advice.
-- ------------------------------------------------------------
INSERT INTO drug_interactions
    (interaction_id, medicine1_id, medicine2_id, severity, description)
VALUES
    (1, 1, 2, 'Low',
        'Paracetamol with Ibuprofen: usually safe together; check the total daily dose of each.'),
    (2, 2, 6, 'Moderate',
        'Ibuprofen with Metformin: NSAIDs can reduce kidney function and raise the risk of metformin side effects.'),
    (3, 3, 4, 'Moderate',
        'Amoxicillin with Azithromycin: two antibiotics together; confirm with the prescriber before dispensing.')
ON DUPLICATE KEY UPDATE interaction_id = interaction_id;

-- ------------------------------------------------------------
-- 5. PRESCRIPTIONS
--    Pending (101-104), Approved (105) and Prepared (106) already exist.
--    107 = Rejected (a rejection always has a note).
--    108 = Approved now and valid for 24 hours, so checkout can be
--          tested (105 was approved weeks ago and has expired).
--    image_path is the file name inside storage/prescriptions/.
-- ------------------------------------------------------------
INSERT INTO prescriptions
    (prescription_id, customer_id, family_member_id, pharmacist_id, image_path,
     pharmacist_notes, status, uploaded_at, reviewed_at, approved_at, valid_until)
VALUES
    (107, 12, NULL, 2, 'rx_107.jpg',
        'Rejected: the image is blurred and the doctor''s signature cannot be read. Please upload a clearer photo.',
        'Rejected', NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY, NULL, NULL),
    (108, 1, 2, 2, 'rx_108.jpg',
        'Approved. Amoxicillin course for Kamal Wijesinghe.',
        'Approved', NOW() - INTERVAL 3 HOUR, NOW() - INTERVAL 1 HOUR,
        NOW() - INTERVAL 1 HOUR, NOW() + INTERVAL 23 HOUR)
ON DUPLICATE KEY UPDATE prescription_id = prescription_id;

INSERT INTO prescription_items
    (prescription_item_id, prescription_id, medicine_id, prescribed_quantity,
     prescribed_dosage, instructions, fulfillment_status)
VALUES
    (1, 108, 3, 2, '500mg', 'One capsule three times a day for 7 days.', 'Available')
ON DUPLICATE KEY UPDATE prescription_item_id = prescription_item_id;

-- ------------------------------------------------------------
-- 6. ONLINE ORDERS - every status that was missing.
--    Ready_for_pickup (202) and Dispatched (201) already exist.
--    Totals: subtotal + delivery_fee (150 for Delivery) + tax (2%).
--    209 is a proxy order: placed by customer 1 for her father
--    (family_members.id = 2).
-- ------------------------------------------------------------
INSERT INTO online_orders
    (order_id, customer_id, family_member_id, prescription_id, order_reference,
     delivery_method, delivery_address, status, subtotal, delivery_fee, tax,
     total_amount, notes, created_at)
VALUES
    (203, 1,  NULL, NULL, 'ORD-2026-203', 'Delivery', '12 Galle Road, Colombo 03',
        'Pending_review',   250.00, 150.00,  5.00,  405.00, NULL, NOW() - INTERVAL 1 HOUR),
    (204, 10, NULL, NULL, 'ORD-2026-204', 'Pickup',   NULL,
        'Approved',         120.00,   0.00,  2.40,  122.40, NULL, NOW() - INTERVAL 5 HOUR),
    (205, 12, NULL, NULL, 'ORD-2026-205', 'Delivery', '45 Temple Road, Nugegoda',
        'Preparing',        350.00, 150.00,  7.00,  507.00, NULL, NOW() - INTERVAL 1 DAY),
    (206, 11, NULL, NULL, 'ORD-2026-206', 'Delivery', '8 Lake Drive, Kandy',
        'Rejected',         175.00, 150.00,  3.50,  328.50,
        'Rejected: Ibuprofen is not suitable with the customer''s recorded condition.',
        NOW() - INTERVAL 2 DAY),
    (207, 12, NULL, NULL, 'ORD-2026-207', 'Pickup',   NULL,
        'Cancelled',        125.00,   0.00,  2.50,  127.50,
        'Cancelled by the customer before processing.', NOW() - INTERVAL 3 DAY),
    (208, 10, NULL, NULL, 'ORD-2026-208', 'Pickup',   NULL,
        'Completed',        240.00,   0.00,  4.80,  244.80, NULL, NOW() - INTERVAL 4 DAY),
    (209, 1,  2,    NULL, 'ORD-2026-209', 'Delivery', '12 Galle Road, Colombo 03',
        'Delivered',        370.00, 150.00,  7.40,  527.40, NULL, NOW() - INTERVAL 6 DAY)
ON DUPLICATE KEY UPDATE order_id = order_id;

-- unit_price is the price snapshot; batch_id is the earliest-expiry
-- Available batch of that medicine (FEFO).
INSERT INTO online_order_items
    (item_id, order_id, medicine_id, batch_id, quantity, unit_price, subtotal)
VALUES
    (1, 203, 1,  2, 10,  25.00, 250.00),   -- Paracetamol
    (2, 204, 8, 10, 10,  12.00, 120.00),   -- Vitamin C
    (3, 205, 2, 11, 10,  35.00, 350.00),   -- Ibuprofen
    (4, 206, 2, 11,  5,  35.00, 175.00),   -- Ibuprofen
    (5, 207, 1,  2,  5,  25.00, 125.00),   -- Paracetamol
    (6, 208, 8, 10, 20,  12.00, 240.00),   -- Vitamin C
    (7, 209, 1,  2, 10,  25.00, 250.00),   -- Paracetamol
    (8, 209, 8, 10, 10,  12.00, 120.00)    -- Vitamin C
ON DUPLICATE KEY UPDATE item_id = item_id;

-- ------------------------------------------------------------
-- 7. PAYMENTS for the new orders
--    COD = payment_method 'Cash', Pending until collected.
--    207 (cancelled before payment) has no payment row.
--    209: Cash on Delivery collected by the Delivery Partner (user 5).
--    208: paid in cash at the counter on pickup (Pharmacist, user 2).
-- ------------------------------------------------------------
INSERT INTO payments
    (payment_id, online_order_id, physical_order_id, payment_method, transaction_reference,
     collected_by, collected_at, amount, payment_status, payment_date)
VALUES
    (420, 203, NULL, 'Cash',           NULL,              NULL, NULL,
        405.00, 'Pending',    NOW() - INTERVAL 1 HOUR),
    (421, 204, NULL, 'Online_Gateway', 'PH-SANDBOX-0204', NULL, NULL,
        122.40, 'Successful', NOW() - INTERVAL 5 HOUR),
    (422, 205, NULL, 'Cash',           NULL,              NULL, NULL,
        507.00, 'Pending',    NOW() - INTERVAL 1 DAY),
    (423, 206, NULL, 'Online_Gateway', 'PH-SANDBOX-0206', NULL, NULL,
        328.50, 'Refunded',   NOW() - INTERVAL 2 DAY),
    (424, 208, NULL, 'Cash',           NULL,              2, NOW() - INTERVAL 3 DAY,
        244.80, 'Successful', NOW() - INTERVAL 4 DAY),
    (425, 209, NULL, 'Cash',           NULL,              5, NOW() - INTERVAL 5 DAY,
        527.40, 'Successful', NOW() - INTERVAL 6 DAY)
ON DUPLICATE KEY UPDATE payment_id = payment_id;

-- ------------------------------------------------------------
-- 8. DELIVERIES (Admin 3 assigns, Delivery Partner 5 delivers)
--    1 = existing Dispatched order 201, on the road now.
--    2 = order 209, delivered and cash collected.
-- ------------------------------------------------------------
INSERT INTO deliveries
    (delivery_id, order_id, delivery_agent_id, assigned_by, contact_number, status,
     notes, is_payment_collected, payment_amount, assigned_at, delivered_at, created_at)
VALUES
    (1, 201, 5, 3, '0771234567', 'In_transit', NULL, 0, NULL,
        NOW() - INTERVAL 3 HOUR, NULL, NOW() - INTERVAL 4 HOUR),
    (2, 209, 5, 3, '0771234567', 'Delivered', 'Handed to Kamal Wijesinghe.', 1, 527.40,
        NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 6 DAY)
ON DUPLICATE KEY UPDATE delivery_id = delivery_id;
