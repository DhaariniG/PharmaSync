<?php
/**
 * CustomerOrder - the customer's online orders. Owner: Customer module.
 *
 * Tables: online_orders, online_order_items, payments, deliveries (read),
 *         users (delivery partner name), family_members, prescriptions.
 *
 * SECURITY RULE: every method takes the logged-in customer's id and puts
 * "customer_id = :customer" in the WHERE clause, so changing an id in the
 * URL can never show or change another customer's order.
 *
 * The order life cycle (SPEC section 3 and decision 17):
 *   Pending_review -> Approved -> Preparing -> Ready_for_dispatch ->
 *   Dispatched -> Delivered -> Completed (customer confirms receipt)
 *   Pickup: ... Preparing -> Ready_for_pickup -> Completed
 * The customer may cancel only while it is Pending_review or Approved,
 * because no stock has been allocated yet.
 */
class CustomerOrder extends Model
{
    protected string $table = 'online_orders';

    /** Orders per page on My Orders. */
    public const PER_PAGE = 10;

    /** Statuses the customer may still cancel from. */
    public const CANCELLABLE = [Status::ORDER_PENDING_REVIEW, Status::ORDER_APPROVED];

    /** Orders the pharmacy is still working on (dashboard "active orders"). */
    public const ACTIVE = [
        Status::ORDER_PENDING_REVIEW, Status::ORDER_APPROVED, Status::ORDER_PREPARING,
        Status::ORDER_READY_FOR_DISPATCH, Status::ORDER_READY_FOR_PICKUP, Status::ORDER_DISPATCHED,
    ];

    /** Words the customer sees for each status. */
    public const LABELS = [
        Status::ORDER_PENDING_REVIEW     => 'Waiting for pharmacist review',
        Status::ORDER_APPROVED           => 'Approved',
        Status::ORDER_PREPARING          => 'Being prepared',
        Status::ORDER_READY_FOR_DISPATCH => 'Ready, waiting for delivery',
        Status::ORDER_READY_FOR_PICKUP   => 'Ready for pickup',
        Status::ORDER_DISPATCHED         => 'On the way',
        Status::ORDER_DELIVERED          => 'Delivered',
        Status::ORDER_COMPLETED          => 'Completed',
        Status::ORDER_REJECTED           => 'Rejected by pharmacist',
        Status::ORDER_CANCELLED          => 'Cancelled',
    ];

    /** Colour group per status (CSS classes ps-status-<tone> in style.css). */
    private const TONES = [
        Status::ORDER_PENDING_REVIEW     => 'pending',
        Status::ORDER_APPROVED           => 'processing',
        Status::ORDER_PREPARING          => 'processing',
        Status::ORDER_READY_FOR_DISPATCH => 'processing',
        Status::ORDER_READY_FOR_PICKUP   => 'processing',
        Status::ORDER_DISPATCHED         => 'processing',
        Status::ORDER_DELIVERED          => 'delivered',
        Status::ORDER_COMPLETED          => 'delivered',
        Status::ORDER_REJECTED           => 'rejected',
        Status::ORDER_CANCELLED          => 'cancelled',
    ];

    /** Words for the payment status. */
    public const PAYMENT_LABELS = [
        Status::PAYMENT_PENDING    => 'To be paid in cash',
        Status::PAYMENT_SUCCESSFUL => 'Paid',
        Status::PAYMENT_FAILED     => 'Not charged',
        Status::PAYMENT_REFUNDED   => 'Refunded',
    ];

    /** Order columns + payment + who it is for, used by lists and detail. */
    private const SELECT_SQL = 'SELECT o.order_id, o.customer_id, o.family_member_id, o.prescription_id,
                                       o.order_reference, o.delivery_method, o.delivery_address,
                                       o.status, o.subtotal, o.delivery_fee, o.tax, o.total_amount,
                                       o.notes, o.created_at, o.updated_at,
                                       fm.name AS member_name, fm.relationship AS member_relationship,
                                       p.payment_method, p.payment_status,
                                       (SELECT COUNT(DISTINCT oi.medicine_id) FROM online_order_items oi
                                         WHERE oi.order_id = o.order_id) AS item_count
                                  FROM online_orders o
                             LEFT JOIN family_members fm ON fm.id = o.family_member_id
                             LEFT JOIN payments p        ON p.online_order_id = o.order_id';

    /* ==================================================================
     * Reading (always scoped to the customer)
     * ================================================================== */

    /** WHERE for the list: this customer, optionally one status. */
    private function listWhere(int $customerId, string $status): array
    {
        $sql    = ' WHERE o.customer_id = :customer';
        $params = ['customer' => $customerId];

        if ($status !== '') {
            $sql .= ' AND o.status = :status';
            $params['status'] = $status;
        }
        return [$sql, $params];
    }

    /** One page of the customer's orders, newest first. $status '' = all. */
    public function listForCustomer(int $customerId, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($customerId, $status);

        return $this->fetchAll(
            self::SELECT_SQL . $where . '
              ORDER BY o.created_at DESC, o.order_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function countForCustomer(int $customerId, string $status): int
    {
        [$where, $params] = $this->listWhere($customerId, $status);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM online_orders o' . $where, $params);
    }

    /**
     * One order with its delivery (status, partner name) and prescription,
     * or null if it does not exist OR is not this customer's.
     */
    public function find(int $customerId, int $orderId): ?array
    {
        return $this->fetchOne(
            'SELECT x.*, d.status AS delivery_status, partner.full_name AS partner_name,
                    rx.status AS prescription_status
               FROM (' . self::SELECT_SQL . ' WHERE o.order_id = :id AND o.customer_id = :customer) AS x
          LEFT JOIN deliveries d       ON d.order_id = x.order_id
          LEFT JOIN users partner      ON partner.user_id = d.delivery_agent_id
          LEFT JOIN prescriptions rx   ON rx.prescription_id = x.prescription_id',
            ['id' => $orderId, 'customer' => $customerId]
        );
    }

    /**
     * The medicines of one order. After the Pharmacist prepares it, one
     * medicine can be split over several batch rows (FEFO), so we add the
     * rows of the same medicine back together for the customer.
     */
    public function items(int $customerId, int $orderId): array
    {
        return $this->fetchAll(
            'SELECT oi.medicine_id, m.name, m.requires_prescription, oi.unit_price,
                    SUM(oi.quantity) AS quantity, SUM(oi.subtotal) AS subtotal
               FROM online_order_items oi
               JOIN online_orders o ON o.order_id = oi.order_id
               JOIN medicines m     ON m.medicine_id = oi.medicine_id
              WHERE oi.order_id = :id AND o.customer_id = :customer
              GROUP BY oi.medicine_id, m.name, m.requires_prescription, oi.unit_price
              ORDER BY m.name',
            ['id' => $orderId, 'customer' => $customerId]
        );
    }

    /** The newest few orders, for the dashboard. */
    public function recent(int $customerId, int $limit = 3): array
    {
        return $this->listForCustomer($customerId, '', $limit, 0);
    }

    /** How many orders the pharmacy is still working on. */
    public function countActive(int $customerId): int
    {
        // One placeholder per status: real prepared statements need unique names.
        $holders = [];
        $params  = ['customer' => $customerId];
        foreach (self::ACTIVE as $i => $status) {
            $holders[] = ':s' . $i;
            $params['s' . $i] = $status;
        }

        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM online_orders
              WHERE customer_id = :customer AND status IN (' . implode(', ', $holders) . ')',
            $params
        );
    }

    /* ==================================================================
     * Placing an order (checkout)
     * ================================================================== */

    /**
     * Turn the customer's cart into an order, all in ONE transaction:
     *   1. read the cart again and re-check every line (Active, in stock)
     *   2. Rx items need a usable prescription for the same person
     *   3. insert online_orders (Pending_review)
     *   4. insert online_order_items (batch_id NULL; the Pharmacist's
     *      FEFO fills it when preparing - no stock moves now)
     *   5. insert payments (Cash, Pending, the order total)
     *   6. empty the cart
     * If any step fails, everything is rolled back and nothing is saved.
     *
     * $choice keys: member_id (NULL = account holder), method
     * (Pickup/Delivery), address (text, Delivery only), prescription_id.
     * Returns the new order_id. Throws RuntimeException with a message
     * for the customer when a rule is broken.
     */
    public function place(int $customerId, array $choice): int
    {
        $cart = new CustomerCart();
        $db   = $this->db();

        $db->beginTransaction();
        try {
            // 1. The cart as it is NOW, with today's price and stock.
            $lines = $cart->lines($customerId);
            if (empty($lines)) {
                throw new RuntimeException('Your cart is empty.');
            }
            foreach ($lines as $line) {
                if ($line['problem'] !== null) {
                    throw new RuntimeException($line['medicine']['name'] . ': ' . $line['problem']);
                }
            }

            // 2. Prescription medicines need a usable prescription.
            $prescriptionId = null;
            if ($cart->hasRxItem($customerId)) {
                $chosen = (int) ($choice['prescription_id'] ?? 0);
                $prescription = (new CustomerPrescription())
                    ->findUsableForOrder($customerId, $chosen, $choice['member_id']);
                if ($prescription === null) {
                    throw new RuntimeException('Please choose an approved, still valid prescription for the same person. It cannot be one that another order already uses.');
                }
                $prescriptionId = (int) $prescription['prescription_id'];

                // Every Rx line must be ON this prescription (the prescribed
                // medicine or the pharmacist's substitute), and not more
                // packs than were prescribed.
                $allowed = (new CustomerPrescription())->allowedQuantities($customerId, $prescriptionId);
                foreach ($lines as $line) {
                    if ((int) $line['medicine']['requires_prescription'] !== 1) {
                        continue;
                    }
                    $medicineId = (int) $line['medicine']['medicine_id'];
                    if (!isset($allowed[$medicineId])) {
                        throw new RuntimeException($line['medicine']['name'] . ' is not on prescription #' . $prescriptionId . '.');
                    }
                    if ($line['quantity'] > $allowed[$medicineId]) {
                        throw new RuntimeException($line['medicine']['name'] . ': the prescription allows '
                            . $allowed[$medicineId] . ', your cart has ' . $line['quantity'] . '.');
                    }
                }
            }

            // 3. The order. order_reference must be unique and we want it to
            //    contain the new order_id, which we only know after the
            //    insert, so a temporary unique value goes in first.
            $totals  = $cart->totals($customerId);
            $orderId = $this->insertRow([
                'customer_id'      => $customerId,
                'family_member_id' => $choice['member_id'],
                'prescription_id'  => $prescriptionId,
                'order_reference'  => 'TMP-' . bin2hex(random_bytes(8)),
                'delivery_method'  => $choice['method'],
                'delivery_address' => $choice['method'] === Status::METHOD_DELIVERY ? $choice['address'] : null,
                'status'           => Status::ORDER_PENDING_REVIEW,
                'subtotal'         => $totals['subtotal'],
                'delivery_fee'     => 0,                       // no delivery fee in this version
                'tax'              => $totals['tax'],
                'total_amount'     => $totals['total'],
            ]);

            $this->exec(
                'UPDATE online_orders SET order_reference = :reference WHERE order_id = :id',
                ['reference' => self::reference($orderId), 'id' => $orderId]
            );

            // 4. One item row per cart line, price copied at today's value.
            foreach ($lines as $line) {
                $this->insertRow([
                    'order_id'    => $orderId,
                    'medicine_id' => (int) $line['medicine']['medicine_id'],
                    'batch_id'    => null,
                    'quantity'    => $line['quantity'],
                    'unit_price'  => $line['medicine']['unit_price'],
                    'subtotal'    => $line['line_total'],
                ], 'online_order_items');
            }

            // 5. Cash on delivery / cash at pickup: paid later, so Pending.
            $this->insertRow([
                'online_order_id' => $orderId,
                'payment_method'  => Status::PAY_CASH,
                'amount'          => $totals['total'],
                'payment_status'  => Status::PAYMENT_PENDING,
            ], 'payments');

            // 6. The cart is now the order.
            $cart->clear($customerId);

            // 7. Tell the customer (part of the same transaction).
            //    and every Active pharmacist, who reviews every order.
            $notification = new Notification();
            $notification->sendToCustomer(
                $customerId,
                'notify_orders',
                'Order ' . self::reference($orderId) . ' received',
                'We have received your order. A pharmacist will review it soon.'
            );
            $notification->sendToRole(
                Status::ROLE_PHARMACIST,
                'New order ' . self::reference($orderId),
                'A new online order is waiting for review.'
            );

            $db->commit();
            return $orderId;
        } catch (Throwable $e) {
            $db->rollBack();
            if ($e instanceof RuntimeException) {
                throw $e;                      // a rule message for the customer
            }
            error_log('CustomerOrder::place failed: ' . $e->getMessage());
            throw new RuntimeException('Your order could not be placed. Nothing was charged and your cart is unchanged. Please try again.');
        }
    }

    /** "ORD-2026-215" */
    public static function reference(int $orderId): string
    {
        return 'ORD-' . date('Y') . '-' . $orderId;
    }

    /* ==================================================================
     * Changing an order
     * ================================================================== */

    /**
     * Cancel while still Pending_review or Approved. The status check is
     * part of the UPDATE, so if the Pharmacist started preparing a moment
     * ago, nothing changes. The Pending cash payment is marked Failed:
     * nothing will ever be collected for a cancelled order.
     * Returns false if the order could not be cancelled.
     */
    public function cancel(int $customerId, int $orderId): bool
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $changed = $this->exec(
                'UPDATE online_orders SET status = :cancelled, updated_at = NOW()
                  WHERE order_id = :id AND customer_id = :customer
                    AND status IN (:pending_review, :approved)',
                [
                    'cancelled'      => Status::ORDER_CANCELLED,
                    'id'             => $orderId,
                    'customer'       => $customerId,
                    'pending_review' => Status::ORDER_PENDING_REVIEW,
                    'approved'       => Status::ORDER_APPROVED,
                ]
            );

            if ($changed === 0) {
                $db->rollBack();
                return false;
            }

            $this->exec(
                'UPDATE payments SET payment_status = :failed
                  WHERE online_order_id = :id AND payment_status = :pending',
                ['failed' => Status::PAYMENT_FAILED, 'id' => $orderId, 'pending' => Status::PAYMENT_PENDING]
            );

            $reference = $this->fetchValue(
                'SELECT order_reference FROM online_orders WHERE order_id = :id',
                ['id' => $orderId]
            );
            (new Notification())->sendToCustomer(
                $customerId,
                'notify_orders',
                'Order ' . $reference . ' cancelled',
                'You cancelled this order. Nothing will be charged.'
            );

            $db->commit();
            return true;
        } catch (Throwable $e) {
            $db->rollBack();
            error_log('CustomerOrder::cancel failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Delivered delivery order -> Completed. False if not allowed. */
    public function confirmReceipt(int $customerId, int $orderId): bool
    {
        return $this->exec(
            'UPDATE online_orders SET status = :completed, updated_at = NOW()
              WHERE order_id = :id AND customer_id = :customer
                AND status = :delivered AND delivery_method = :delivery',
            [
                'completed' => Status::ORDER_COMPLETED,
                'id'        => $orderId,
                'customer'  => $customerId,
                'delivered' => Status::ORDER_DELIVERED,
                'delivery'  => Status::METHOD_DELIVERY,
            ]
        ) > 0;
    }

    /* ==================================================================
     * Display helpers
     * ================================================================== */

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function tone(string $status): string
    {
        return self::TONES[$status] ?? 'pending';
    }

    public static function paymentLabel(?string $paymentStatus): string
    {
        return self::PAYMENT_LABELS[$paymentStatus ?? ''] ?? 'No payment recorded';
    }

    /** "Cash on delivery", "Cash at pickup", "Card" or "Online payment". */
    public static function paymentMethodLabel(array $order): string
    {
        if ($order['payment_method'] === Status::PAY_CASH) {
            return $order['delivery_method'] === Status::METHOD_DELIVERY ? 'Cash on delivery' : 'Cash at pickup';
        }
        if ($order['payment_method'] === Status::PAY_CARD) {
            return 'Card';
        }
        if ($order['payment_method'] === Status::PAY_ONLINE_GATEWAY) {
            return 'Online payment';
        }
        return 'No payment recorded';
    }

    public static function canCancel(array $order): bool
    {
        return in_array($order['status'], self::CANCELLABLE, true);
    }

    public static function canConfirmReceipt(array $order): bool
    {
        return $order['status'] === Status::ORDER_DELIVERED
            && $order['delivery_method'] === Status::METHOD_DELIVERY;
    }

    /** A receipt makes sense for every order that was not Cancelled or Rejected. */
    public static function hasReceipt(array $order): bool
    {
        return !in_array($order['status'], [Status::ORDER_CANCELLED, Status::ORDER_REJECTED], true);
    }

    /** "You" or "Kamal Wijesinghe (Father)". */
    public static function whoFor(array $order): string
    {
        if ($order['family_member_id'] === null || $order['member_relationship'] === Status::RELATIONSHIP_SELF) {
            return 'You';
        }
        return $order['member_name'] . ' (' . $order['member_relationship'] . ')';
    }

    /**
     * The progress line on the order page, built from the real status:
     * a list of ['label' => ..., 'done' => bool, 'current' => bool].
     * Cancelled and Rejected orders have no line (the page says why).
     */
    public static function progress(array $order): array
    {
        if (!self::hasReceipt($order)) {
            return [];
        }

        $steps = [
            Status::ORDER_PENDING_REVIEW => 'Placed',
            Status::ORDER_APPROVED       => 'Approved',
            Status::ORDER_PREPARING      => 'Being prepared',
        ];
        if ($order['delivery_method'] === Status::METHOD_DELIVERY) {
            $steps[Status::ORDER_READY_FOR_DISPATCH] = 'Ready';
            $steps[Status::ORDER_DISPATCHED]         = 'On the way';
            $steps[Status::ORDER_DELIVERED]          = 'Delivered';
        } else {
            $steps[Status::ORDER_READY_FOR_PICKUP] = 'Ready for pickup';
        }
        $steps[Status::ORDER_COMPLETED] = 'Completed';

        // Every step up to the current status is done.
        $position = array_search($order['status'], array_keys($steps), true);
        $line = [];
        $i = 0;
        foreach ($steps as $label) {
            $line[] = ['label' => $label, 'done' => $i <= $position, 'current' => $i === $position];
            $i++;
        }
        return $line;
    }
}
