-- ============================================================
-- PharmaSync - migration 011: Step 1B follow-up
-- Owner: Zaidh (integration)
--
-- 1. online_orders.status gets 'Ready_for_dispatch'.
--    WHY: a Delivery order needs a state between "Preparing" and
--    "Dispatched" while it waits for the Admin to assign a Delivery
--    Partner. Flow for Delivery orders:
--      Preparing -> Ready_for_dispatch (a deliveries row, status
--      Pending, is created) -> Admin assigns -> partner accepts ->
--      In_transit (order = Dispatched) -> Delivered (order = Delivered)
--    Pickup orders still go Preparing -> Ready_for_pickup -> Completed.
--
-- 2. online_order_items.batch_id becomes NULL-able (FK kept).
--    WHY: stock is taken when the Pharmacist PREPARES the order
--    (FEFO), not at checkout. At checkout we do not know the batch
--    yet, so the column must allow NULL until then.
--
-- 3. stock_changes.reference_type gets 'Supplier_Return'.
--    WHY: a supplier return reduces stock, and its stock_changes row
--    must point at the supplier_returns row (reference_id) just like
--    sales point at their order.
--
-- Run AFTER 001-010. Safe to run again: MODIFY just restates the
-- full column definition.
-- ============================================================

USE pharmasync;

-- 1. New order status, placed right after 'Preparing'.
ALTER TABLE online_orders
    MODIFY status ENUM('Pending_review','Approved','Preparing','Ready_for_dispatch',
                       'Ready_for_pickup','Dispatched','Delivered','Rejected',
                       'Cancelled','Completed')
           NOT NULL DEFAULT 'Pending_review';

-- 2. Batch is chosen when the order is prepared, so NULL until then.
--    The foreign key fk_ooi_batch is not touched and still applies
--    whenever a batch_id is set.
ALTER TABLE online_order_items
    MODIFY batch_id INT UNSIGNED NULL;

-- 3. Supplier returns can be referenced from the stock log.
ALTER TABLE stock_changes
    MODIFY reference_type ENUM('Online_Order','Physical_Order','Purchase_Order','Supplier_Return') NULL;
