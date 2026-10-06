-- ============================================================
-- PharmaSync - migration 009: Step 1A schema additions
-- Owner: Zaidh (integration)
--
-- Adds what SPEC.md needs and the schema was missing:
--   1. online_orders    - Cancelled / Completed statuses, proxy order
--   2. purchase_orders  - Admin approval (Approved / Rejected)
--   3. stock_batches    - selling_price per batch
--   4. prescriptions    - approved_at, valid_until (24 h rule)
--   5. payments         - collected_at (Cash on Delivery)
--   6. new tables: stock_requests, supplier_returns, feedback,
--      delivery_issues
--
-- Not changed: drug_interactions already exists (from 001) with
-- medicine1_id / medicine2_id, so it is left as it is.
--
-- Run AFTER 001-008. Safe to run again: columns and tables are only
-- added if they are not there yet, and the ENUM changes just restate
-- the full list of values.
-- ============================================================

USE pharmasync;

-- ------------------------------------------------------------
-- 1. ONLINE_ORDERS
-- Cancelled = customer cancelled before the pharmacist started.
-- Completed = a Pickup order was handed over at the counter.
-- family_member_id = the order is for a family member (proxy order).
-- NULL means it is for the account holder, the same meaning as
-- prescriptions.family_member_id (migration 004).
-- ------------------------------------------------------------
ALTER TABLE online_orders
    MODIFY status ENUM('Pending_review','Approved','Preparing','Ready_for_pickup',
                       'Dispatched','Delivered','Rejected','Cancelled','Completed')
           NOT NULL DEFAULT 'Pending_review';

ALTER TABLE online_orders
    ADD COLUMN IF NOT EXISTS family_member_id INT UNSIGNED NULL AFTER customer_id;

-- MariaDB allows IF NOT EXISTS on a foreign key (checked by its name).
-- ON DELETE SET NULL: removing a family member keeps the order.
ALTER TABLE online_orders
    ADD CONSTRAINT fk_online_orders_family_member
        FOREIGN KEY IF NOT EXISTS (family_member_id) REFERENCES family_members(id)
        ON DELETE SET NULL ON UPDATE CASCADE;

-- ------------------------------------------------------------
-- 2. PURCHASE_ORDERS
-- Flow: Inventory Manager raises (Pending) -> Admin Approves or
-- Rejects -> Inventory Manager receives stock (Received).
-- approved_by / approved_at record the Admin's decision, for both
-- approve and reject. rejection_note says why it was rejected.
-- ------------------------------------------------------------
ALTER TABLE purchase_orders
    MODIFY status ENUM('Pending','Approved','Rejected','Received','Cancelled')
           NOT NULL DEFAULT 'Pending';

ALTER TABLE purchase_orders
    ADD COLUMN IF NOT EXISTS approved_by    INT UNSIGNED NULL AFTER status,
    ADD COLUMN IF NOT EXISTS approved_at    DATETIME     NULL AFTER approved_by,
    ADD COLUMN IF NOT EXISTS rejection_note TEXT         NULL AFTER approved_at;

ALTER TABLE purchase_orders
    ADD CONSTRAINT fk_purchase_orders_approved_by
        FOREIGN KEY IF NOT EXISTS (approved_by) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

-- ------------------------------------------------------------
-- 3. STOCK_BATCHES
-- Each batch has its own selling price (SPEC 4.2). Existing batches
-- get the medicine's current unit_price so nothing shows 0.00.
-- ------------------------------------------------------------
ALTER TABLE stock_batches
    ADD COLUMN IF NOT EXISTS selling_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER purchase_price;

UPDATE stock_batches b
  JOIN medicines m ON m.medicine_id = b.medicine_id
   SET b.selling_price = m.unit_price
 WHERE b.selling_price = 0.00;

-- ------------------------------------------------------------
-- 4. PRESCRIPTIONS
-- approved_at = when the pharmacist approved it.
-- valid_until = approved_at + 24 hours. Stored (not calculated) so
-- the checkout query is a simple "valid_until > NOW()".
-- ------------------------------------------------------------
ALTER TABLE prescriptions
    ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL AFTER reviewed_at,
    ADD COLUMN IF NOT EXISTS valid_until DATETIME NULL AFTER approved_at;

-- ------------------------------------------------------------
-- 5. PAYMENTS
-- amount and collected_by already exist. payment_date is set when
-- the payment row is created at checkout, so it cannot say WHEN the
-- Delivery Partner collected the cash. collected_at does.
-- ------------------------------------------------------------
ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS collected_at DATETIME NULL AFTER collected_by;

-- ------------------------------------------------------------
-- 6a. STOCK_REQUESTS
-- "Notify me when available": a customer asks for an out-of-stock
-- medicine. The Inventory Manager marks it Resolved when stock
-- arrives. One Pending request per customer per medicine is checked
-- in the model before inserting.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS stock_requests (
    stock_request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id      INT UNSIGNED NOT NULL,
    medicine_id      INT UNSIGNED NOT NULL,
    status           ENUM('Pending','Resolved') NOT NULL DEFAULT 'Pending',
    requested_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at      DATETIME     NULL,
    resolved_by      INT UNSIGNED NULL,     -- the Inventory Manager who resolved it
    CONSTRAINT fk_stock_requests_customer
        FOREIGN KEY (customer_id) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_stock_requests_medicine
        FOREIGN KEY (medicine_id) REFERENCES medicines(medicine_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_stock_requests_resolved_by
        FOREIGN KEY (resolved_by) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_stock_requests_status (status)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6b. SUPPLIER_RETURNS
-- Damaged or expired stock sent back to the supplier. Saving a
-- return also reduces stock_batches.quantity and writes a
-- stock_changes row with change_type 'Return'.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS supplier_returns (
    supplier_return_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_id        INT UNSIGNED NOT NULL,
    batch_id           INT UNSIGNED NOT NULL,
    quantity           INT UNSIGNED NOT NULL,
    reason             ENUM('Damaged','Expired','Other') NOT NULL,
    notes              TEXT         NULL,
    returned_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by         INT UNSIGNED NOT NULL,   -- the Inventory Manager
    CONSTRAINT fk_supplier_returns_supplier
        FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_supplier_returns_batch
        FOREIGN KEY (batch_id) REFERENCES stock_batches(batch_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_supplier_returns_created_by
        FOREIGN KEY (created_by) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_supplier_returns_quantity
        CHECK (quantity > 0)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6c. FEEDBACK
-- Customer feedback or complaints, optionally about one order.
-- The Admin reads them and marks them Resolved.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS feedback (
    feedback_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    order_id    INT UNSIGNED NULL,          -- online_orders.order_id, NULL = general feedback
    type        ENUM('Feedback','Complaint') NOT NULL,
    message     TEXT         NOT NULL,
    status      ENUM('Pending','Resolved') NOT NULL DEFAULT 'Pending',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_customer
        FOREIGN KEY (customer_id) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_feedback_order
        FOREIGN KEY (order_id) REFERENCES online_orders(order_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_feedback_status (status)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6d. DELIVERY_ISSUES
-- A Delivery Partner reports why a delivery could not be completed.
-- Reporting one also sets deliveries.status to 'Failed'.
-- Admin and Pharmacist read these.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS delivery_issues (
    delivery_issue_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    delivery_id       INT UNSIGNED NOT NULL,
    issue_type        ENUM('Wrong_address','Customer_unavailable','Package_damaged','Other') NOT NULL,
    description       TEXT         NULL,
    reported_by       INT UNSIGNED NOT NULL,   -- the Delivery Partner
    reported_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_delivery_issues_delivery
        FOREIGN KEY (delivery_id) REFERENCES deliveries(delivery_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_delivery_issues_reported_by
        FOREIGN KEY (reported_by) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
