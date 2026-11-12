-- ============================================================
-- PharmaSync - migration 022: the one "Walk-in Customer" row
-- (NIC login change, docs/NIC_CHANGE_PLAN.md, D4 and D5)
--
-- WHY: a counter sale where the customer gives no NIC (or refuses)
-- is linked to this one shared row, so every new sale has a
-- customer_id. The row has no NIC, no email, no phone and NO
-- password, so it can never log in. The application also hides it
-- from the Admin account lists and refuses to edit, deactivate or
-- give it a password (is_walk_in = 1).
--
-- Safe to run twice: the INSERT only runs when no row with
-- is_walk_in = 1 exists yet. Run AFTER 019 (needs the new columns).
-- ============================================================

USE pharmasync;

INSERT INTO users (full_name, nic, email, phone, password_hash, role, status, is_walk_in)
SELECT 'Walk-in Customer', NULL, NULL, NULL, NULL, 'Customer', 'Active', 1
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM users WHERE is_walk_in = 1);
