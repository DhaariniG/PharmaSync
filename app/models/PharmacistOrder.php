<?php
/**
 * PharmacistOrder - online orders, the Pharmacist's side (review,
 * preparing with FEFO, ready, pickup handover). Owner: Pharmacist module.
 *
 * Tables: online_orders, online_order_items, stock_batches, stock_changes,
 * payments, deliveries, delivery_issues, prescriptions, prescription_items,
 * family_members, family_member_health_flags, users, notifications
 * (through the shared Notification model).
 *
 * The flow (SPEC decision 24):
 *   Pending_review -> Approved (or Rejected) -> Preparing (FEFO, stock
 *   goes down here) -> Ready_for_pickup / Ready_for_dispatch -> pickup:
 *   Completed at handover. Delivery continues with the Delivery Partner.
 *
 * Every change is ONE transaction that first locks the order row
 * (SELECT ... FOR UPDATE) and checks its status, so the same step can
 * never run twice, even if two requests arrive at the same moment.
 */
class PharmacistOrder extends Model
{
    protected string $table = 'online_orders';

    /** Orders per page. */
    public const PER_PAGE = 10;

    /** Statuses the pharmacist may still reject from (no stock allocated yet). */
    public const REJECTABLE = [Status::ORDER_PENDING_REVIEW, Status::ORDER_APPROVED];

    /** A line may be reduced/removed only before stock is allocated. */
    public const ADJUSTABLE = [Status::ORDER_PENDING_REVIEW, Status::ORDER_APPROVED];

    /** Packed (stock allocated) but still in the pharmacy: can be re-picked or cancelled. */
    public const RELEASABLE = [Status::ORDER_PREPARING, Status::ORDER_READY_FOR_PICKUP, Status::ORDER_READY_FOR_DISPATCH];

    /** Deliveries that are not yet on the road (the parcel is still in the pharmacy). */
    private const DELIVERY_NOT_STARTED = [Status::DELIVERY_PENDING, Status::DELIVERY_ASSIGNED, Status::DELIVERY_ACCEPTED, Status::DELIVERY_FAILED];

    public const NOTES_MAX = 1000;

    /** How a refund line started in payments.notes before migration 029.
     *  New refunds are payment_issues rows; old notes are still shown. */
    private const REFUND_PREFIX = 'Refund due:';

    /** Shown when an unpaid online order cannot start preparing. */
    public const UNPAID_MESSAGE = 'This online order has not been paid yet. Preparing can start once payment is Successful.';

    /**
     * True for an online (PayHere) payment that is not Successful yet.
     * Cash orders are paid at the door or the counter, so never wait here.
     * $row needs payment_method and payment_status.
     */
    public static function awaitingOnlinePayment(array $row): bool
    {
        return $row['payment_method'] === Status::PAY_ONLINE_GATEWAY
            && $row['payment_status'] !== Status::PAYMENT_SUCCESSFUL;
    }

    /**
     * True when cash must still be taken: method Cash, payment not Successful.
     * The pharmacist's buttons and the ready-for-pickup message use this one check.
     * $row needs payment_method and payment_status.
     */
    public static function collectsCash(array $row): bool
    {
        return $row['payment_method'] === Status::PAY_CASH
            && $row['payment_status'] !== Status::PAYMENT_SUCCESSFUL;
    }


    /* ==================================================================
     * List
     * ================================================================== */

    /** WHERE for the list. $filters: status, method, q (reference or customer name). */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['status'] ?? '') !== '') {
            $where[] = 'o.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['method'] ?? '') !== '') {
            $where[] = 'o.delivery_method = :method';
            $params['method'] = $filters['method'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(o.order_reference LIKE :q1 OR u.full_name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    /** One page. Pending_review first (oldest first), then the rest, newest first. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);
        $params['review']  = Status::ORDER_PENDING_REVIEW;
        $params['review2'] = Status::ORDER_PENDING_REVIEW;

        return $this->fetchAll(
            'SELECT o.order_id, o.order_reference, o.delivery_method, o.status, o.total_amount,
                    o.created_at, o.pickup_date, o.pickup_time, u.full_name AS customer_name, u.nic AS customer_nic, fm.name AS member_name,
                    fm.relationship AS member_relationship,
                    (SELECT COUNT(DISTINCT i.medicine_id) FROM online_order_items i
                      WHERE i.order_id = o.order_id) AS item_count
               FROM online_orders o
               JOIN users u ON u.user_id = o.customer_id
          LEFT JOIN family_members fm ON fm.id = o.family_member_id'
            . $where . '
              ORDER BY (o.status = :review) DESC,
                       CASE WHEN o.status = :review2 THEN o.created_at END ASC,
                       o.created_at DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }


    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM online_orders o JOIN users u ON u.user_id = o.customer_id' . $where,
            $params
        );
    }

    /** Ready-for-pickup orders matching a reference or customer name (handover screen). */
    public function readyPickups(string $q): array
    {
        $params = ['ready' => Status::ORDER_READY_FOR_PICKUP, 'pickup' => Status::METHOD_PICKUP];
        $search = '';
        if ($q !== '') {
            $search = ' AND (o.order_reference LIKE :q1 OR u.full_name LIKE :q2)';
            $params['q1'] = '%' . $q . '%';
            $params['q2'] = '%' . $q . '%';
        }

        return $this->fetchAll(
            'SELECT o.order_id, o.order_reference, o.total_amount, o.updated_at, o.pickup_date, o.pickup_time,
                    u.full_name AS customer_name, u.nic AS customer_nic, u.phone AS customer_phone,
                    fm.name AS member_name, fm.relationship AS member_relationship,
                    p.payment_method, p.payment_status
               FROM online_orders o
               JOIN users u ON u.user_id = o.customer_id
          LEFT JOIN family_members fm ON fm.id = o.family_member_id
          LEFT JOIN payments p ON p.online_order_id = o.order_id
              WHERE o.status = :ready AND o.delivery_method = :pickup' . $search . '
              ORDER BY o.pickup_date IS NULL, o.pickup_date, o.pickup_time, o.updated_at',
            $params
        );
    }

    /* ==================================================================
     * One order (details screen)
     * ================================================================== */

    /** The order with customer, family member, payment and delivery, or null. */
    public function find(int $orderId): ?array
    {
        return $this->fetchOne(
            'SELECT o.*, u.full_name AS customer_name, u.nic AS customer_nic, u.phone AS customer_phone, u.email AS customer_email,
                    fm.name AS member_name, fm.relationship AS member_relationship,
                    p.payment_id, p.payment_method, p.payment_status, p.amount AS payment_amount,
                    p.notes AS payment_notes,
                    p.collected_at, collector.full_name AS collected_by_name,
                    d.delivery_id, d.status AS partner_delivery_status, partner.full_name AS partner_name,
                    rx.status AS prescription_status, rx.valid_until AS prescription_valid_until
               FROM online_orders o
               JOIN users u            ON u.user_id = o.customer_id
          LEFT JOIN family_members fm  ON fm.id = o.family_member_id
          LEFT JOIN payments p         ON p.online_order_id = o.order_id
          LEFT JOIN users collector    ON collector.user_id = p.collected_by
          LEFT JOIN deliveries d       ON d.order_id = o.order_id
          LEFT JOIN users partner      ON partner.user_id = d.delivery_agent_id
          LEFT JOIN prescriptions rx   ON rx.prescription_id = o.prescription_id
              WHERE o.order_id = :id',
            ['id' => $orderId]
        );
    }

    /**
     * The item rows with medicine, batch (once Preparing) and live stock.
     * Before preparing there is one row per medicine (batch_id NULL);
     * after, one row per batch picked (FEFO split).
     */
    public function items(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT i.*, m.name AS medicine_name, m.generic_name, m.status AS medicine_status,
                    m.requires_prescription, b.batch_number, b.expiry_date,
                    ' . InventoryBatch::medicineStockSql() . ' AS stock
               FROM online_order_items i
               JOIN medicines m        ON m.medicine_id = i.medicine_id
          LEFT JOIN stock_batches b    ON b.batch_id = i.batch_id
              WHERE i.order_id = :id
              ORDER BY m.name, b.expiry_date, i.item_id',
            ['id' => $orderId]
        );
    }

    /**
     * Lines whose medicine does not have enough sellable stock right now:
     * [['item_id', 'medicine_name', 'quantity', 'stock', 'short'], ...].
     * Only meaningful before preparing (one row per medicine).
     */
    public function shortages(int $orderId): array
    {
        $short = [];
        foreach ($this->items($orderId) as $item) {
            if ($item['batch_id'] === null && (int) $item['stock'] < (int) $item['quantity']) {
                $short[] = [
                    'item_id'       => (int) $item['item_id'],
                    'medicine_name' => $item['medicine_name'],
                    'quantity'      => (int) $item['quantity'],
                    'stock'         => (int) $item['stock'],
                    'short'         => (int) $item['quantity'] - (int) $item['stock'],
                ];
            }
        }
        return $short;
    }

    /** What the order's prescription allows: rows of medicine name, substitute, quantity. */
    public function prescriptionLines(?int $prescriptionId): array
    {
        if ($prescriptionId === null) {
            return [];
        }
        return $this->fetchAll(
            'SELECT m.name AS medicine_name, s.name AS substitute_name, pi.prescribed_quantity,
                    pi.prescribed_dosage, pi.fulfillment_status
               FROM prescription_items pi
               JOIN medicines m      ON m.medicine_id = pi.medicine_id
          LEFT JOIN medicines s      ON s.medicine_id = pi.substitute_medicine_id
              WHERE pi.prescription_id = :id
              ORDER BY m.name',
            ['id' => $prescriptionId]
        );
    }

    /** Delivery issues the Delivery Partner reported (read only). */
    public function deliveryIssues(?int $deliveryId): array
    {
        if ($deliveryId === null) {
            return [];
        }
        return $this->fetchAll(
            'SELECT di.issue_type, di.description, di.reported_at, u.full_name AS reported_by_name
               FROM delivery_issues di
               JOIN users u ON u.user_id = di.reported_by
              WHERE di.delivery_id = :id
              ORDER BY di.reported_at DESC',
            ['id' => $deliveryId]
        );
    }

    /** "Kamal Wijesinghe (Father of Nadeesha Perera)" or the customer's name. */
    public static function patientLabel(array $order): string
    {
        if ($order['member_name'] === null || $order['member_relationship'] === Status::RELATIONSHIP_SELF) {
            return $order['customer_name'];
        }
        return $order['member_name'] . ' (' . $order['member_relationship'] . ' of ' . $order['customer_name'] . ')';
    }

    /* ==================================================================
     * Shared pieces of every change
     * ================================================================== */

    /**
     * Lock the order row for the rest of the transaction and return it.
     * Another request that wants the same row waits here until we commit.
     */
    private function lockOrder(int $orderId): array
    {
        $order = $this->fetchOne(
            'SELECT order_id, customer_id, prescription_id, order_reference, delivery_method,
                    status, subtotal, delivery_fee, tax, total_amount, notes, discount_pct, pickup_date, pickup_time,
                    pickup_code_nonce, pickup_code_hash, pickup_code_expires_at, pickup_code_attempts, pickup_code_locked_until, pickup_verified_at
               FROM online_orders WHERE order_id = :id FOR UPDATE',
            ['id' => $orderId]
        );
        if ($order === null) {
            throw new RuntimeException('That order does not exist.');
        }
        return $order;
    }

    private function setStatus(int $orderId, string $status): void
    {
        $this->exec(
            'UPDATE online_orders SET status = :status, updated_at = NOW() WHERE order_id = :id',
            ['status' => $status, 'id' => $orderId]
        );
    }

    /** The order's latest payment row (id, method, status, notes), or null if it has none. */
    private function paymentOf(int $orderId): ?array
    {
        return $this->fetchOne(
            'SELECT payment_id, payment_method, payment_status, notes FROM payments
              WHERE online_order_id = :id ORDER BY payment_id DESC LIMIT 1',
            ['id' => $orderId]
        );
    }

    private function tellCustomer(array $order, string $title, string $message): void
    {
        (new Notification())->sendToCustomer((int) $order['customer_id'], 'notify_orders', $title, $message);
    }

    /** Run $work inside one transaction; roll back and rethrow on any error. */
    private function inTransaction(callable $work)
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /* ==================================================================
     * Approve / Reject
     * ================================================================== */

    /**
     * Approve a Pending_review order: every medicine still Active, and for
     * prescription lines the prescription is still Approved and lists the
     * medicine (or its substitute) in at least the ordered quantity.
     */
    public function approve(int $orderId): array
    {
        return $this->inTransaction(function () use ($orderId) {
            $order = $this->lockOrder($orderId);
            if ($order['status'] !== Status::ORDER_PENDING_REVIEW) {
                throw new RuntimeException('Only an order waiting for review can be approved (this one is ' . $order['status'] . ').');
            }

            $items = $this->items($orderId);
            $allowed = [];
            if ($order['prescription_id'] !== null) {
                $rxStatus = $this->fetchValue(
                    'SELECT status FROM prescriptions WHERE prescription_id = :id',
                    ['id' => (int) $order['prescription_id']]
                );
                if ($rxStatus !== Status::RX_APPROVED) {
                    throw new RuntimeException('Prescription #' . $order['prescription_id'] . ' is ' . $rxStatus . ', not Approved.');
                }
                $allowed = (new CustomerPrescription())->allowedQuantities((int) $order['customer_id'], (int) $order['prescription_id']);
            }

            foreach ($items as $item) {
                if ($item['medicine_status'] !== Status::MEDICINE_ACTIVE) {
                    throw new RuntimeException($item['medicine_name'] . ' is no longer sold (' . $item['medicine_status'] . '). Remove the line or reject the order.');
                }
                if ((int) $item['requires_prescription'] === 1) {
                    $medicineId = (int) $item['medicine_id'];
                    if (!isset($allowed[$medicineId])) {
                        throw new RuntimeException($item['medicine_name'] . ' needs a prescription that lists it.');
                    }
                    if ((int) $item['quantity'] > $allowed[$medicineId]) {
                        throw new RuntimeException($item['medicine_name'] . ': the prescription allows ' . $allowed[$medicineId] . ', the order has ' . $item['quantity'] . '.');
                    }
                }
            }

            $this->setStatus($orderId, Status::ORDER_APPROVED);
            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' approved',
                'A pharmacist approved your order. We will start preparing it soon.');
            return $order;
        });
    }

    /**
     * Reject with a reason (before any stock is allocated). The reason goes
     * into notes; the pending payment becomes Failed (nothing will be
     * collected), a PayHere payment already made becomes Refunded (refund
     * handled by hand). A rejected order no longer "uses" its prescription.
     */
    public function reject(int $orderId, string $reason): array
    {
        return $this->inTransaction(function () use ($orderId, $reason) {
            $order = $this->lockOrder($orderId);
            if (!in_array($order['status'], self::REJECTABLE, true)) {
                throw new RuntimeException('An order that is ' . $order['status'] . ' can no longer be rejected (stock is already allocated).');
            }

            $this->exec(
                "UPDATE online_orders SET status = :rejected, notes = :notes, updated_at = NOW() WHERE order_id = :id AND status IN ('Pending_review','Approved')",
                [
                    'rejected' => Status::ORDER_REJECTED,
                    'notes'    => trim(($order['notes'] ?? '') . "\nRejected: " . $reason),
                    'id'       => $orderId,
                ]
            );
            // An Approved order sent back for a re-pick (or after a damaged
            // parcel) may still have a delivery record: close it.
            $this->resetDelivery($orderId, Status::DELIVERY_CANCELLED, 'Order rejected: ' . $reason);
            // Pending payment -> Failed. Paid online -> Refunded, plus a
            // Refund_due issue so the Admin returns the money by hand.
            $refunded = (new PaymentIssue())->settleCancelledOrder($orderId,
                'Order ' . $order['order_reference'] . ' was rejected after the customer paid online.');

            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' was not approved', 'Reason: ' . $reason);
            if ($refunded > 0) {
                $this->tellCustomer($order, 'Refund for order ' . $order['order_reference'],
                    money($refunded) . ' will be refunded. The refund is handled manually by the pharmacy.');
            }
            return $order;
        });
    }

    /* ==================================================================
     * Start preparing: FEFO allocation
     * ================================================================== */

    /**
     * Allocate stock for every line, First Expiry First Out, in ONE
     * transaction. Returns ['ok' => true, 'order' => ...] or, when some
     * medicine is short, ['ok' => false, 'shortages' => [...],
     * 'near_expiry_only' => bool] with NOTHING changed (rolled back).
     *
     * For each line:
     *   1. read its sellable batches, earliest expiry first, and LOCK them
     *   2. take from the first batch; if it is not enough, the rest from
     *      the next one, and so on
     *   3. the line is split into one online_order_items row per batch
     *   4. each batch goes down (Depleted at 0) and gets a stock_changes row
     */
    public function startPreparing(int $orderId, int $pharmacistId): array
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            // The order lock: a second "Start preparing" waits here, then
            // sees Preparing and is refused, so stock is never taken twice.
            $order = $this->lockOrder($orderId);
            if ($order['status'] !== Status::ORDER_APPROVED) {
                throw new RuntimeException('Only an Approved order can start preparing (this one is ' . $order['status'] . ').');
            }

            // An online (PayHere) order must be paid before stock is taken.
            // Read after the order lock, so a payment arriving now is seen.
            $payment = $this->paymentOf($orderId);
            if ($payment !== null && self::awaitingOnlinePayment($payment)) {
                throw new RuntimeException(self::UNPAID_MESSAGE);
            }

            $lines = $this->fetchAll(
                'SELECT i.item_id, i.medicine_id, i.quantity, i.unit_price, m.name AS medicine_name
                   FROM online_order_items i
                   JOIN medicines m ON m.medicine_id = i.medicine_id
                  WHERE i.order_id = :id AND i.batch_id IS NULL
                  ORDER BY i.item_id',
                ['id' => $orderId]
            );
            if (empty($lines)) {
                throw new RuntimeException('This order has no lines to prepare.');
            }

            // 1. Lock every batch we may use and check there is enough.
            $plan      = [];
            $shortages = [];
            $stock = new InventoryBatch();   // the shared FEFO code, also used by the POS
            foreach ($lines as $line) {
                $batches   = $stock->lockSellableBatches((int) $line['medicine_id']);
                $available = array_sum(array_map('intval', array_column($batches, 'quantity')));
                if ($available < (int) $line['quantity']) {
                    $shortages[] = [
                        'item_id'       => (int) $line['item_id'],
                        'medicine_id'   => (int) $line['medicine_id'],
                        'medicine_name' => $line['medicine_name'],
                        'quantity'      => (int) $line['quantity'],
                        'stock'         => $available,
                        'short'         => (int) $line['quantity'] - $available,
                    ];
                }
                $plan[] = ['line' => $line, 'batches' => $batches];
            }

            if ($shortages) {
                // Would the units held back by the minimum shelf life cover
                // every short line? Then the near-expiry rule is the only cause.
                $nearExpiryOnly = true;
                foreach ($shortages as $short) {
                    $tooClose = $stock->tooCloseToExpiryQuantity($short['medicine_id']);
                    if ($short['stock'] + $tooClose < $short['quantity']) {
                        $nearExpiryOnly = false;
                    }
                }
                $db->rollBack();   // change nothing
                return ['ok' => false, 'shortages' => $shortages, 'near_expiry_only' => $nearExpiryOnly];
            }

            // 2. Take the stock, earliest expiry first.
            foreach ($plan as $step) {
                $line  = $step['line'];
                $taken = $stock->takeFefo($step['batches'], (int) $line['quantity'], $pharmacistId,
                    Status::REF_ONLINE_ORDER, $orderId, 'FEFO pick for ' . $order['order_reference']);

                // The order line: the first batch reuses the existing row,
                // every further batch gets a new row (same unit price).
                $firstRow = true;
                foreach ($taken as $part) {
                    $subtotal = round($part['quantity'] * (float) $line['unit_price'], 2);
                    if ($firstRow) {
                        $this->exec(
                            'UPDATE online_order_items SET batch_id = :batch, quantity = :qty, subtotal = :subtotal
                              WHERE item_id = :item',
                            ['batch' => $part['batch_id'], 'qty' => $part['quantity'], 'subtotal' => $subtotal, 'item' => (int) $line['item_id']]
                        );
                        $firstRow = false;
                    } else {
                        $this->insertRow([
                            'order_id'    => $orderId,
                            'medicine_id' => (int) $line['medicine_id'],
                            'batch_id'    => $part['batch_id'],
                            'quantity'    => $part['quantity'],
                            'unit_price'  => $line['unit_price'],
                            'subtotal'    => $subtotal,
                        ], 'online_order_items');
                    }
                }
            }

            $this->setStatus($orderId, Status::ORDER_PREPARING);
            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' is being prepared',
                'The pharmacy is packing your medicines now.');

            $db->commit();
            return ['ok' => true, 'order' => $order];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /* ==================================================================
     * Shortage: reduce or remove a line (before preparing)
     * ================================================================== */

    /** subtotal, tax (TAX_RATE), total and the pending payment, from the lines. Returns the new total. */
    private function recomputeTotals(array $order): float
    {
        $subtotal = (float) $this->fetchValue(
            'SELECT COALESCE(SUM(subtotal), 0) FROM online_order_items WHERE order_id = :id',
            ['id' => (int) $order['order_id']]
        );
        $totals = PromoCode::totals($subtotal, (float) $order['discount_pct'], (float) $order['delivery_fee']);
        $tax = $totals['tax'];
        $total = $totals['total'];

        $this->exec(
            'UPDATE online_orders SET subtotal = :subtotal, discount = :discount, tax = :tax, total_amount = :total, updated_at = NOW()
              WHERE order_id = :id',
            ['subtotal' => $subtotal, 'discount' => $totals['discount'], 'tax' => $tax, 'total' => $total, 'id' => (int) $order['order_id']]
        );
        $this->exec(
            'UPDATE payments SET amount = :total WHERE online_order_id = :id AND payment_status IN (:pending, :failed)',
            ['total' => $total, 'id' => (int) $order['order_id'], 'pending' => Status::PAYMENT_PENDING, 'failed' => Status::PAYMENT_FAILED]
        );
        return $total;
    }

    /**
     * The order was already paid online and has just become cheaper, so the
     * customer is owed the difference. Runs inside the caller's transaction.
     * No money moves and the payment status stays Successful: the project has
     * no refund call, so a person returns the money and this records how much.
     * The refund is old total - new total, which includes the tax on the
     * removed quantity, because the customer paid that tax too.
     */
    private function flagRefundIfPaid(array $order, float $newTotal): void
    {
        $payment = $this->paymentOf((int) $order['order_id']);
        if ($payment === null
            || $payment['payment_status'] !== Status::PAYMENT_SUCCESSFUL
            || $payment['payment_method'] === Status::PAY_CASH) {
            return;
        }

        $amount = number_format((float) $order['total_amount'] - $newTotal, 2, '.', '');

        // One Refund_due issue per reduction (Admin > Payment Issues), instead
        // of a line in payments.notes, which is only 255 characters long.
        (new PaymentIssue())->open((int) $order['order_id'], (int) $payment['payment_id'],
            Status::PAYMENT_ISSUE_REFUND_DUE, (float) $amount,
            'Order ' . $order['order_reference'] . ' was reduced by the pharmacist after the customer paid online.');
        $this->tellCustomer($order, 'Refund for order ' . $order['order_reference'],
            'Part of your order could not be supplied. LKR ' . $amount . ' will be refunded manually.');
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
            'Refund due on order ' . $order['order_reference'] . ': LKR ' . $amount . ', to be returned manually');
    }

    /**
     * The "Refund due" lines from a payment's notes, for the order screens.
     * Other notes (such as the sandbox note) are left out.
     */
    public static function refundDueLines(?string $notes): array
    {
        $lines = [];
        foreach (explode("\n", (string) $notes) as $line) {
            if (strpos($line, self::REFUND_PREFIX) === 0) {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    /** The line, checked to belong to the order and to be unallocated. */
    private function findOpenLine(int $orderId, int $itemId): array
    {
        $line = $this->fetchOne(
            'SELECT i.item_id, i.quantity, i.unit_price, m.name AS medicine_name
               FROM online_order_items i
               JOIN medicines m ON m.medicine_id = i.medicine_id
              WHERE i.item_id = :item AND i.order_id = :order AND i.batch_id IS NULL',
            ['item' => $itemId, 'order' => $orderId]
        );
        if ($line === null) {
            throw new RuntimeException('That line is not on this order (or is already allocated).');
        }
        return $line;
    }

    /** Lower a line to $newQuantity (1 .. current - 1). Returns a description. */
    public function reduceLine(int $orderId, int $itemId, int $newQuantity): string
    {
        return $this->inTransaction(function () use ($orderId, $itemId, $newQuantity) {
            $order = $this->lockOrder($orderId);
            if (!in_array($order['status'], self::ADJUSTABLE, true)) {
                throw new RuntimeException('Lines can only change before preparing starts.');
            }
            $line = $this->findOpenLine($orderId, $itemId);
            if ($newQuantity < 1 || $newQuantity >= (int) $line['quantity']) {
                throw new RuntimeException('The new quantity must be between 1 and ' . ((int) $line['quantity'] - 1) . '. To drop the line, remove it.');
            }

            $this->exec(
                'UPDATE online_order_items SET quantity = :qty, subtotal = :subtotal WHERE item_id = :item',
                ['qty' => $newQuantity, 'subtotal' => round($newQuantity * (float) $line['unit_price'], 2), 'item' => $itemId]
            );
            $this->flagRefundIfPaid($order, $this->recomputeTotals($order));

            $text = $line['medicine_name'] . ' reduced from ' . $line['quantity'] . ' to ' . $newQuantity . ' (not enough stock)';
            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' changed', $text . '. Your total was updated.');
            return $text;
        });
    }

    /** Remove a line. The last line cannot be removed: reject the order instead. */
    public function removeLine(int $orderId, int $itemId): string
    {
        return $this->inTransaction(function () use ($orderId, $itemId) {
            $order = $this->lockOrder($orderId);
            if (!in_array($order['status'], self::ADJUSTABLE, true)) {
                throw new RuntimeException('Lines can only change before preparing starts.');
            }
            $line = $this->findOpenLine($orderId, $itemId);

            $lineCount = (int) $this->fetchValue('SELECT COUNT(*) FROM online_order_items WHERE order_id = :id', ['id' => $orderId]);
            if ($lineCount <= 1) {
                throw new RuntimeException('This is the only line on the order. Reject the order instead, with a reason.');
            }

            $this->exec('DELETE FROM online_order_items WHERE item_id = :item', ['item' => $itemId]);
            $this->flagRefundIfPaid($order, $this->recomputeTotals($order));

            $text = $line['medicine_name'] . ' removed (not enough stock)';
            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' changed', $text . '. Your total was updated.');
            return $text;
        });
    }

    /* ==================================================================
     * Mark ready
     * ================================================================== */

    /**
     * Preparing -> Ready_for_pickup (pickup) or Ready_for_dispatch
     * (delivery, plus a Pending deliveries row for the Admin to assign).
     * The order's prescription becomes Prepared.
     */
    public function markReady(int $orderId): array
    {
        return $this->inTransaction(function () use ($orderId) {
            $order = $this->lockOrder($orderId);
            if ($order['status'] !== Status::ORDER_PREPARING) {
                throw new RuntimeException('Only an order that is being prepared can be marked ready.');
            }

            if ($order['delivery_method'] === Status::METHOD_PICKUP) {
                (new PickupCode())->issue($order);
                $this->setStatus($orderId, Status::ORDER_READY_FOR_PICKUP);
                // Only an unpaid cash order is asked to pay at the counter.
                $payment = $this->paymentOf($orderId);
                $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' is ready for pickup',
                    $payment !== null && self::collectsCash($payment)
                        ? 'Bring your collection code from My Orders and photo ID. Pay in cash at pickup.'
                        : 'Bring your collection code from My Orders and photo ID. It is already paid.');
            } else {
                $this->setStatus($orderId, Status::ORDER_READY_FOR_DISPATCH);

                $exists = (int) $this->fetchValue('SELECT COUNT(*) FROM deliveries WHERE order_id = :id', ['id' => $orderId]);
                if ($exists === 0) {
                    // Partner and assigned_by stay NULL until the Admin assigns one.
                    $phone = (string) $this->fetchValue(
                        'SELECT phone FROM users WHERE user_id = :id',
                        ['id' => (int) $order['customer_id']]
                    );
                    $this->insertRow([
                        'order_id'       => $orderId,
                        'contact_number' => mb_substr($phone, 0, 20),
                        'status'         => Status::DELIVERY_PENDING,
                    ], 'deliveries');
                }
                $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' is packed for delivery',
                    'Your order is ready and waiting for a delivery partner.');
                // The Admin assigns the partner, so every Active Admin is told.
                (new Notification())->sendToRole(Status::ROLE_ADMIN, 'Order ' . $order['order_reference'] . ' ready to assign',
                    'This order is packed. Assign a Delivery Partner on Deliveries > Assign.');
            }

            if ($order['prescription_id'] !== null) {
                $this->exec(
                    'UPDATE prescriptions SET status = :prepared WHERE prescription_id = :id',
                    ['prepared' => Status::RX_PREPARED, 'id' => (int) $order['prescription_id']]
                );
            }
            return $order;
        });
    }

    /* ==================================================================
     * Return packed medicines: re-pick, or cancel the order
     * ================================================================== */

    /**
     * Preparing / Ready_for_pickup / Ready_for_dispatch -> Approved.
     * The packed medicines are released (back on the shelf, or written off
     * when $damaged) and the order waits for "Start preparing" again, which
     * picks fresh batches by FEFO. Used when a packed batch is now too close
     * to expiry (handover or dispatch was blocked) or the pack is damaged.
     * A delivery that has not left goes back to Pending (no partner).
     */
    public function repick(int $orderId, int $pharmacistId, bool $damaged, string $reason): array
    {
        return $this->inTransaction(function () use ($orderId, $pharmacistId, $damaged, $reason) {
            $order = $this->lockPacked($orderId, $reason);
            $units = (new InventoryBatch())->releaseOrderAllocation($orderId, $pharmacistId, $damaged,
                'Re-pick of ' . $order['order_reference'] . ': ' . $reason);

            $this->setStatus($orderId, Status::ORDER_APPROVED);
            $this->clearPickupCode($order);
            $partners = $this->resetDelivery($orderId, Status::DELIVERY_PENDING, 'Re-picked by the pharmacy: ' . $reason);
            $this->reopenPrescription($order);

            foreach ($partners as $partnerId) {
                (new Notification())->send($partnerId, 'Delivery withdrawn: ' . $order['order_reference'],
                    'The pharmacy is re-packing this order. Do not collect it; the Admin will assign it again.');
            }
            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' is being re-packed',
                'The pharmacy is packing your medicines again. You will be told when it is ready.');
            return $order + ['units' => $units];
        });
    }

    /**
     * Preparing / Ready_for_pickup / Ready_for_dispatch -> Cancelled, by the
     * pharmacy (customer no-show, cannot be supplied, ...). The packed
     * medicines are released, the payment is settled (online payment ->
     * Refunded + a Refund_due issue) and an unstarted delivery is Cancelled.
     */
    public function cancelPacked(int $orderId, int $pharmacistId, bool $damaged, string $reason): array
    {
        return $this->inTransaction(function () use ($orderId, $pharmacistId, $damaged, $reason) {
            $order = $this->lockPacked($orderId, $reason);
            $units = (new InventoryBatch())->releaseOrderAllocation($orderId, $pharmacistId, $damaged,
                'Cancelled ' . $order['order_reference'] . ': ' . $reason);

            $this->exec(
                'UPDATE online_orders SET status = :cancelled, notes = :notes, updated_at = NOW() WHERE order_id = :id',
                [
                    'cancelled' => Status::ORDER_CANCELLED,
                    'notes'     => trim(($order['notes'] ?? '') . "\nCancelled by the pharmacy: " . $reason),
                    'id'        => $orderId,
                ]
            );
            $this->clearPickupCode($order);
            $partners = $this->resetDelivery($orderId, Status::DELIVERY_CANCELLED, 'Order cancelled by the pharmacy: ' . $reason);
            $this->reopenPrescription($order);
            $refunded = (new PaymentIssue())->settleCancelledOrder($orderId,
                'Order ' . $order['order_reference'] . ' was cancelled by the pharmacy after the customer paid online.');

            foreach ($partners as $partnerId) {
                (new Notification())->send($partnerId, 'Order cancelled: ' . $order['order_reference'],
                    'The pharmacy cancelled this order. Do not deliver it.');
            }
            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' was cancelled',
                'Reason: ' . $reason . ($refunded > 0 ? ' ' . money($refunded) . ' will be refunded; the refund is handled manually by the pharmacy.' : ''));
            return $order + ['units' => $units, 'refunded' => $refunded];
        });
    }

    /** Lock an order that is packed but still in the pharmacy. */
    private function lockPacked(int $orderId, string $reason): array
    {
        $order = $this->lockOrder($orderId);
        if (!in_array($order['status'], self::RELEASABLE, true)) {
            throw new RuntimeException('Only a packed order that is still in the pharmacy can be returned (this one is '
                . str_replace('_', ' ', $order['status']) . ').');
        }
        if ($reason === '') {
            throw new RuntimeException('Write the reason.');
        }
        if (mb_strlen($reason) > self::NOTES_MAX) {
            throw new RuntimeException('The reason must be at most ' . self::NOTES_MAX . ' characters.');
        }
        // A parcel already with the partner must come back first (the partner reports an issue).
        $onTheRoad = (int) $this->fetchValue(
            'SELECT COUNT(*) FROM deliveries WHERE order_id = :id AND status = :in_transit',
            ['id' => $orderId, 'in_transit' => Status::DELIVERY_IN_TRANSIT]
        );
        if ($onTheRoad > 0) {
            throw new RuntimeException('This parcel is on its way with the Delivery Partner.');
        }
        return $order;
    }

    /** A collection code belongs to one packing; it is cleared when the pack is undone. */
    private function clearPickupCode(array $order): void
    {
        if ($order['delivery_method'] !== Status::METHOD_PICKUP) {
            return;
        }
        $this->exec(
            'UPDATE online_orders
                SET pickup_code_nonce = NULL, pickup_code_hash = NULL, pickup_code_expires_at = NULL,
                    pickup_code_attempts = 0, pickup_code_locked_until = NULL
              WHERE order_id = :id',
            ['id' => (int) $order['order_id']]
        );
    }

    /**
     * Put an unstarted delivery of the order into $status (Pending = waiting
     * to be assigned again, without a partner; Cancelled = keeps the partner
     * so it shows in their history). Returns the partners who held it.
     */
    private function resetDelivery(int $orderId, string $status, string $reason): array
    {
        $partners = array_map('intval', array_column($this->fetchAll(
            'SELECT delivery_agent_id FROM deliveries
              WHERE order_id = :id AND delivery_agent_id IS NOT NULL AND status IN (:assigned, :accepted)',
            ['id' => $orderId, 'assigned' => Status::DELIVERY_ASSIGNED, 'accepted' => Status::DELIVERY_ACCEPTED]
        ), 'delivery_agent_id'));

        $holders = [];
        $params  = ['status' => $status, 'reason' => $reason, 'id' => $orderId];
        foreach (self::DELIVERY_NOT_STARTED as $i => $notStarted) {
            $holders[] = ':s' . $i;
            $params['s' . $i] = $notStarted;
        }
        $clearPartner = $status === Status::DELIVERY_PENDING ? ', delivery_agent_id = NULL, assigned_by = NULL, assigned_at = NULL' : '';
        $this->exec(
            'UPDATE deliveries SET status = :status, issue_description = :reason' . $clearPartner . '
              WHERE order_id = :id AND status IN (' . implode(', ', $holders) . ')',
            $params
        );
        return $partners;
    }

    /** markReady() set the prescription to Prepared; the medicines were not handed over, so undo it. */
    private function reopenPrescription(array $order): void
    {
        if ($order['prescription_id'] === null) {
            return;
        }
        $this->exec(
            'UPDATE prescriptions SET status = :approved WHERE prescription_id = :id AND status = :prepared',
            ['approved' => Status::RX_APPROVED, 'prepared' => Status::RX_PREPARED, 'id' => (int) $order['prescription_id']]
        );
    }

    /* ==================================================================
     * Pickup handover
     * ================================================================== */

    /**
     * Ready_for_pickup -> Completed. A Pending cash payment becomes
     * Successful, collected by this pharmacist now. A payment that is already
     * Successful (paid online) is not touched. A representative's name is
     * added to the order notes. Returns the order plus 'paid_online' (bool).
     */
    public function handover(int $orderId, int $pharmacistId, string $representative, string $code): array
    {
        $result = $this->inTransaction(function () use ($orderId, $pharmacistId, $representative, $code) {
            $order = $this->lockOrder($orderId);
            if ($order['status'] !== Status::ORDER_READY_FOR_PICKUP || $order['delivery_method'] !== Status::METHOD_PICKUP) {
                throw new RuntimeException('Only a pickup order that is ready for pickup can be handed over.');
            }

            // Same safety check as a delivery dispatch: the packed batches must
            // still be in date (minimum shelf life) and match the stock ledger.
            // Checked BEFORE the code, so a refused handover never uses up an attempt.
            (new InventoryBatch())->requireDispatchStock($orderId, 'Handover');

            $error = (new PickupCode())->verify($order, $code);
            if ($error !== null) return ['verification_error' => $error];

            $notes = $order['notes'];
            if ($representative !== '') {
                $notes = trim(($notes ?? '') . "\nCollected by: " . $representative);
            }
            $this->exec(
                'UPDATE online_orders SET status = :completed, notes = :notes, updated_at = NOW() WHERE order_id = :id',
                ['completed' => Status::ORDER_COMPLETED, 'notes' => $notes, 'id' => $orderId]
            );

            // Paid online: the money is already in, so the payment stays as it is.
            $payment    = $this->paymentOf($orderId);
            $paidOnline = $payment !== null && $payment['payment_status'] === Status::PAYMENT_SUCCESSFUL;

            // Cash at the counter: the money is in now.
            if (!$paidOnline) {
                $this->exec(
                    'UPDATE payments
                        SET payment_status = :successful, amount = :amount, collected_by = :pharmacist, collected_at = NOW()
                      WHERE online_order_id = :id AND payment_method = :cash AND payment_status = :pending',
                    [
                        'successful' => Status::PAYMENT_SUCCESSFUL,
                        'amount'     => $order['total_amount'],
                        'pharmacist' => $pharmacistId,
                        'id'         => $orderId,
                        'cash'       => Status::PAY_CASH,
                        'pending'    => Status::PAYMENT_PENDING,
                    ]
                );
            }

            $this->tellCustomer($order, 'Order ' . $order['order_reference'] . ' collected',
                'Thank you. Your order was handed over' . ($representative !== '' ? ' to ' . $representative : '') . '.');
            return $order + ['paid_online' => $paidOnline];
        });
        if (isset($result['verification_error'])) throw new RuntimeException($result['verification_error']);
        return $result;
    }
}
