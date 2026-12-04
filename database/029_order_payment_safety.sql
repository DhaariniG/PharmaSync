-- =====================================================================
-- 029_order_payment_safety.sql
-- Safety fixes from the December 2026 audit. Apply after 028.
-- Adds tables and one ENUM value; no existing row is changed or deleted.
-- Safe to run twice. MariaDB/XAMPP. Back up the database first.
--
--   1. payment_issues  - money the pharmacy must sort out by hand:
--        Refund_due     the customer is owed money (cancelled or rejected
--                       after paying, a reduced order, a PayHere payment
--                       for a closed order, a second PayHere charge, or a
--                       cash overpayment)
--        Cod_shortfall  a Delivery Partner collected less cash than the
--                       order total
--      The Admin marks each one Resolved on Admin > Payment Issues.
--   2. login_attempts  - failed logins, so repeated guessing is slowed down
--                        (5 per account / 20 per IP address in 15 minutes).
--   3. deliveries.status gets 'Cancelled', used when the pharmacy cancels
--      an order that was already packed for delivery (it is not a failed
--      delivery, so it must not count against the Delivery Partner).
-- =====================================================================
USE pharmasync;

CREATE TABLE IF NOT EXISTS payment_issues (
    issue_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    online_order_id   INT UNSIGNED NOT NULL,
    payment_id        INT UNSIGNED NULL,
    issue_type        ENUM('Refund_due','Cod_shortfall') NOT NULL,
    amount            DECIMAL(12,2) NOT NULL,
    details           VARCHAR(255) NOT NULL,
    -- PayHere payment id when the issue came from PayHere. UNIQUE, so the
    -- same PayHere message arriving twice never records the money twice.
    gateway_reference VARCHAR(100) NULL,
    status            ENUM('Open','Resolved') NOT NULL DEFAULT 'Open',
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_by       INT UNSIGNED NULL,
    resolved_at       DATETIME NULL,
    resolution_note   VARCHAR(255) NULL,
    PRIMARY KEY (issue_id),
    UNIQUE KEY uq_payment_issue_gateway (gateway_reference),
    KEY idx_payment_issue_status (status, created_at),
    KEY idx_payment_issue_order (online_order_id),
    CONSTRAINT fk_payment_issue_order   FOREIGN KEY (online_order_id) REFERENCES online_orders (order_id),
    CONSTRAINT fk_payment_issue_payment FOREIGN KEY (payment_id)      REFERENCES payments (payment_id),
    CONSTRAINT fk_payment_issue_admin   FOREIGN KEY (resolved_by)     REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    attempt_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NULL,          -- NULL when the NIC matched no account
    ip_address   VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attempt_id),
    KEY idx_login_attempts_user (user_id, attempted_at),
    KEY idx_login_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE deliveries
    MODIFY COLUMN status ENUM('Pending','Assigned','Accepted','In_transit','Delivered','Failed','Cancelled')
    NOT NULL DEFAULT 'Pending';
