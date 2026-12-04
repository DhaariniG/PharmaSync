<?php
/**
 * DeliveryPartnerDelivery - the Delivery Partner's own deliveries.
 * Owner: Delivery Partner module.
 *
 * Tables: deliveries, delivery_issues, online_orders, online_order_items,
 * medicines, payments, users, notifications (through the shared
 * Notification model), audit_log (through AuditLog).
 *
 * The flow (SPEC section 6, rule 5):
 *   Admin assigns (Assigned) -> partner accepts (Accepted)
 *   -> In_transit (order Dispatched) -> Delivered (order Delivered),
 *   or Failed with an issue report (order back to Ready_for_dispatch,
 *   so the Admin can re-assign it).
 *
 * EVERY query has "delivery_agent_id = :partner" with the id from the
 * session, so a partner never sees or changes another partner's delivery.
 *
 * Every change is ONE transaction that first locks the delivery row
 * (SELECT ... FOR UPDATE) and checks its status, so the same step can
 * never run twice, even if two requests arrive at the same moment.
 */
class DeliveryPartnerDelivery extends Model
{
    protected string $table = 'deliveries';

    /** Rows per page (Deliveries and History). */
    public const PER_PAGE = 10;

    /** Deliveries the partner is still working on. */
    public const ACTIVE_STATUSES = [
        Status::DELIVERY_ASSIGNED, Status::DELIVERY_ACCEPTED, Status::DELIVERY_IN_TRANSIT,
    ];

    /** Finished deliveries (History). */
    public const DONE_STATUSES = [Status::DELIVERY_DELIVERED, Status::DELIVERY_FAILED, Status::DELIVERY_CANCELLED];

    /** Longest receiver name and longest note / description we accept. */
    public const RECEIVER_MAX = 100;
    public const NOTES_MAX    = 1000;

    /** CSS class of the status badge for each delivery status (pages.css). */
    public const BADGE = [
        Status::DELIVERY_PENDING    => 'pending',
        Status::DELIVERY_ASSIGNED   => 'pending',
        Status::DELIVERY_ACCEPTED   => 'accepted',
        Status::DELIVERY_IN_TRANSIT => 'transit',
        Status::DELIVERY_DELIVERED  => 'delivered',
        Status::DELIVERY_FAILED     => 'issue',
        Status::DELIVERY_CANCELLED  => 'issue',
    ];

    /** What the partner should do next, shown when a step is refused. */
    private const NEXT_STEP = [
        Status::DELIVERY_PENDING    => 'It is waiting for the Admin to assign it.',
        Status::DELIVERY_ASSIGNED   => 'Accept it first.',
        Status::DELIVERY_ACCEPTED   => 'Start the delivery (In transit) first.',
        Status::DELIVERY_IN_TRANSIT => 'Confirm completion or report an issue.',
        Status::DELIVERY_DELIVERED  => 'It is already delivered.',
        Status::DELIVERY_FAILED     => 'It was reported as failed; the Admin will re-assign it.',
        Status::DELIVERY_CANCELLED  => 'The pharmacy cancelled this order. Do not deliver it.',
    ];

    /* ==================================================================
     * Dashboard
     * ================================================================== */

    /** How many of MY deliveries are in each status (every status, 0 if none). */
    public function countsByStatus(int $partnerId): array
    {
        $counts = array_fill_keys(Status::DELIVERY_STATUSES, 0);

        $rows = $this->fetchAll(
            'SELECT status, COUNT(*) AS total FROM deliveries
              WHERE delivery_agent_id = :partner GROUP BY status',
            ['partner' => $partnerId]
        );
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    /** My deliveries marked Delivered today. */
    public function deliveredToday(int $partnerId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM deliveries
              WHERE delivery_agent_id = :partner AND status = :delivered
                AND DATE(delivered_at) = CURDATE()',
            ['partner' => $partnerId, 'delivered' => Status::DELIVERY_DELIVERED]
        );
    }

    /** My next active deliveries, oldest assignment first. */
    public function nextActive(int $partnerId, int $limit): array
    {
        return $this->fetchAll(
            'SELECT d.delivery_id, d.status, d.assigned_at, o.order_reference, o.delivery_address,
                    c.full_name AS customer_name
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id
              WHERE d.delivery_agent_id = :partner
                AND d.status IN (:assigned, :accepted, :in_transit)
              ORDER BY d.assigned_at, d.delivery_id
              LIMIT ' . max(0, $limit),
            [
                'partner'    => $partnerId,
                'assigned'   => Status::DELIVERY_ASSIGNED,
                'accepted'   => Status::DELIVERY_ACCEPTED,
                'in_transit' => Status::DELIVERY_IN_TRANSIT,
            ]
        );
    }

    /* ==================================================================
     * Deliveries list (active) and History (done)
     * ================================================================== */

    /** WHERE for the active list. $filters: status, q (order reference or customer name). */
    private function activeWhere(int $partnerId, array $filters): array
    {
        $where  = ['d.delivery_agent_id = :partner', 'd.status NOT IN (:delivered, :failed)'];
        $params = [
            'partner'   => $partnerId,
            'delivered' => Status::DELIVERY_DELIVERED,
            'failed'    => Status::DELIVERY_FAILED,
        ];

        if (($filters['status'] ?? '') !== '') {
            $where[] = 'd.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(o.order_reference LIKE :q1 OR c.full_name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }

        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    /** One page of my active deliveries, oldest assignment first. */
    public function listActive(int $partnerId, array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->activeWhere($partnerId, $filters);

        return $this->fetchAll(
            'SELECT d.delivery_id, d.status, d.assigned_at, o.order_reference, o.delivery_address,
                    c.full_name AS customer_name
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id'
            . $where . '
              ORDER BY d.assigned_at, d.delivery_id
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function countActive(int $partnerId, array $filters): int
    {
        [$where, $params] = $this->activeWhere($partnerId, $filters);

        return (int) $this->fetchValue(
            'SELECT COUNT(*)
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id' . $where,
            $params
        );
    }

    /**
     * One page of my Delivered and Failed deliveries, newest first, with
     * the cash collected. A Failed delivery has no delivered_at, so it is
     * dated by its latest issue report.
     */
    public function history(int $partnerId, int $limit, int $offset): array
    {
        return $this->fetchAll(
            'SELECT d.delivery_id, d.status, d.delivered_at, d.is_payment_collected, d.payment_amount,
                    o.order_reference, o.delivery_address, c.full_name AS customer_name,
                    COALESCE(d.delivered_at,
                             (SELECT MAX(i.reported_at) FROM delivery_issues i WHERE i.delivery_id = d.delivery_id),
                             d.assigned_at) AS finished_at
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id
              WHERE d.delivery_agent_id = :partner AND d.status IN (:delivered, :failed, :cancelled)
              ORDER BY finished_at DESC, d.delivery_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            ['partner' => $partnerId, 'delivered' => Status::DELIVERY_DELIVERED, 'failed' => Status::DELIVERY_FAILED, 'cancelled' => Status::DELIVERY_CANCELLED]
        );
    }

    public function countHistory(int $partnerId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM deliveries
              WHERE delivery_agent_id = :partner AND status IN (:delivered, :failed, :cancelled)',
            ['partner' => $partnerId, 'delivered' => Status::DELIVERY_DELIVERED, 'failed' => Status::DELIVERY_FAILED, 'cancelled' => Status::DELIVERY_CANCELLED]
        );
    }

    /* ==================================================================
     * One delivery (details screen)
     * ================================================================== */

    /**
     * My delivery with its order, customer and payment, or null if it does
     * not exist OR belongs to another partner (the controller shows 404).
     */
    public function findForPartner(int $deliveryId, int $partnerId): ?array
    {
        return $this->fetchOne(
            'SELECT d.delivery_id, d.order_id, d.status, d.contact_number, d.notes, d.issue_description,
                    d.is_payment_collected, d.payment_amount, d.assigned_at, d.delivered_at,
                    o.order_reference, o.delivery_address, o.total_amount, o.status AS order_status,
                    c.full_name AS customer_name,
                    p.payment_method, p.payment_status, p.amount AS payment_record_amount, p.collected_at
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id
          LEFT JOIN payments p ON p.online_order_id = o.order_id
              WHERE d.delivery_id = :id AND d.delivery_agent_id = :partner',
            ['id' => $deliveryId, 'partner' => $partnerId]
        );
    }

    /**
     * What is in the parcel: medicine and quantity. After preparing, one
     * medicine can be split over several batch rows, so they are added up.
     */
    public function orderLines(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT m.name AS medicine_name, SUM(i.quantity) AS quantity
               FROM online_order_items i
               JOIN medicines m ON m.medicine_id = i.medicine_id
              WHERE i.order_id = :id
              GROUP BY i.medicine_id, m.name
              ORDER BY m.name',
            ['id' => $orderId]
        );
    }

    /** Issues reported for this delivery, newest first. */
    public function issues(int $deliveryId): array
    {
        return $this->fetchAll(
            'SELECT i.issue_type, i.description, i.reported_at, u.full_name AS reported_by_name
               FROM delivery_issues i
               JOIN users u ON u.user_id = i.reported_by
              WHERE i.delivery_id = :id
              ORDER BY i.reported_at DESC, i.delivery_issue_id DESC',
            ['id' => $deliveryId]
        );
    }

    /** True when the customer pays this delivery in cash at the door (COD). */
    public static function isCashOnDelivery(array $delivery): bool
    {
        return $delivery['payment_method'] === Status::PAY_CASH;
    }

    /* ==================================================================
     * Shared pieces of every change
     * ================================================================== */

    /**
     * Lock the delivery row (and its order row) for the rest of the
     * transaction and return it. It must be assigned to this partner.
     */
    private function lockDelivery(int $deliveryId, int $partnerId): array
    {
        $delivery = $this->fetchOne(
            'SELECT d.delivery_id, d.order_id, d.status, d.delivery_agent_id, d.notes,
                    o.order_reference, o.customer_id, o.total_amount, o.status AS order_status
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
              WHERE d.delivery_id = :id
                FOR UPDATE',
            ['id' => $deliveryId]
        );
        if ($delivery === null || (int) $delivery['delivery_agent_id'] !== $partnerId) {
            throw new RuntimeException('That delivery is not assigned to you.');
        }
        return $delivery;
    }

    /** Refuse unless the delivery is in $expected, with a clear "do this next" message. */
    private function requireStatus(array $delivery, string $expected, string $action): void
    {
        if ($delivery['status'] !== $expected) {
            throw new RuntimeException('You cannot ' . $action . ': this delivery is '
                . str_replace('_', ' ', $delivery['status']) . '. ' . self::NEXT_STEP[$delivery['status']]);
        }
    }

    private function tellCustomer(array $delivery, string $title, string $message): void
    {
        (new Notification())->sendToCustomer((int) $delivery['customer_id'], 'notify_orders', $title, $message);
    }

    private function audit(string $description): void
    {
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_DELIVERY, $description);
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
     * Accept and start the delivery
     * ================================================================== */

    /** Assigned -> Accepted. Returns the order reference. */
    public function accept(int $deliveryId, int $partnerId): string
    {
        return $this->inTransaction(function () use ($deliveryId, $partnerId) {
            $delivery = $this->lockDelivery($deliveryId, $partnerId);
            $this->requireStatus($delivery, Status::DELIVERY_ASSIGNED, 'accept it');

            $this->exec(
                'UPDATE deliveries SET status = :accepted WHERE delivery_id = :id',
                ['accepted' => Status::DELIVERY_ACCEPTED, 'id' => $deliveryId]
            );

            $this->audit('Accepted delivery #' . $deliveryId . ' (order ' . $delivery['order_reference'] . ')');
            return $delivery['order_reference'];
        });
    }

    /** Accepted -> In_transit; the order becomes Dispatched. Returns the order reference. */
    public function startTransit(int $deliveryId, int $partnerId): string
    {
        return $this->inTransaction(function () use ($deliveryId, $partnerId) {
            $delivery = $this->lockDelivery($deliveryId, $partnerId);
            $this->requireStatus($delivery, Status::DELIVERY_ACCEPTED, 'start the delivery');

            if ($delivery['order_status'] !== Status::ORDER_READY_FOR_DISPATCH) {
                throw new RuntimeException('Order ' . $delivery['order_reference'] . ' is '
                    . str_replace('_', ' ', $delivery['order_status']) . ', not Ready for dispatch. Ask the pharmacy.');
            }

            (new InventoryBatch())->requireDispatchStock((int) $delivery['order_id']);

            $this->exec(
                'UPDATE deliveries SET status = :in_transit WHERE delivery_id = :id',
                ['in_transit' => Status::DELIVERY_IN_TRANSIT, 'id' => $deliveryId]
            );
            $this->exec(
                "UPDATE online_orders SET status = :dispatched, updated_at = NOW() WHERE order_id = :id AND status = 'Ready_for_dispatch'",
                ['dispatched' => Status::ORDER_DISPATCHED, 'id' => (int) $delivery['order_id']]
            );

            $this->tellCustomer($delivery, 'Order ' . $delivery['order_reference'] . ' is out for delivery',
                'Your order is on its way. Please keep your phone close.');
            $this->audit('Delivery #' . $deliveryId . ' in transit (order ' . $delivery['order_reference'] . ' dispatched)');
            return $delivery['order_reference'];
        });
    }

    /* ==================================================================
     * Confirm completion (with Cash on Delivery)
     * ================================================================== */

    /**
     * In_transit -> Delivered; the order becomes Delivered.
     *
     * $cod = ['collected' => bool, 'amount' => float|null, 'discrepancy' => string]
     * is used only when the payment is Cash (COD):
     *   - "collected" must be ticked, otherwise nothing is saved;
     *   - the amount must be more than 0 (no cash = do not hand over the
     *     parcel; report an issue instead);
     *   - if the amount differs from the order total, a discrepancy note
     *     is required, and the difference becomes a payment issue for the
     *     Admin: less cash = Cod_shortfall, more cash = Refund_due;
     *   - the payment becomes Successful with the cash really collected,
     *     the partner as collector and the time.
     * The receiver's name, the note and any discrepancy go in deliveries.notes.
     * Returns the order reference.
     */
    public function complete(int $deliveryId, int $partnerId, string $receiver, string $note, array $cod): string
    {
        return $this->inTransaction(function () use ($deliveryId, $partnerId, $receiver, $note, $cod) {
            $delivery = $this->lockDelivery($deliveryId, $partnerId);
            $this->requireStatus($delivery, Status::DELIVERY_IN_TRANSIT, 'confirm completion');
            if ($delivery['order_status'] !== Status::ORDER_DISPATCHED) {
                throw new RuntimeException('This order is not dispatched.');
            }

            if ($receiver === '') {
                throw new RuntimeException('Enter the name of the person who received the parcel.');
            }

            // The order's payment row, locked too: it may change below.
            $payment = $this->fetchOne(
                'SELECT payment_id, payment_method, payment_status FROM payments
                  WHERE online_order_id = :id ORDER BY payment_id DESC LIMIT 1 FOR UPDATE',
                ['id' => (int) $delivery['order_id']]
            );
            $isCod = $payment !== null
                && $payment['payment_method'] === Status::PAY_CASH
                && $payment['payment_status'] === Status::PAYMENT_PENDING;

            $lines = $delivery['notes'] === null || $delivery['notes'] === '' ? [] : [$delivery['notes']];
            $lines[] = 'Received by: ' . $receiver;
            if ($note !== '') {
                $lines[] = 'Note: ' . $note;
            }

            if ($isCod) {
                $amount = $cod['amount'] ?? null;
                if (empty($cod['collected'])) {
                    throw new RuntimeException('This is Cash on Delivery. Tick "COD collected" once you have the cash.');
                }
                if ($amount === null || $amount <= 0) {
                    throw new RuntimeException('Enter the cash amount you collected. If the customer could not pay, do not hand over the parcel: report an issue instead.');
                }
                $total = (float) $delivery['total_amount'];
                // Compare in cents, so 527.4 and 527.40 count as the same amount.
                if ((int) round($amount * 100) !== (int) round($total * 100)) {
                    if (($cod['discrepancy'] ?? '') === '') {
                        throw new RuntimeException('You collected ' . money($amount) . ' but the order total is '
                            . money($total) . '. Write a discrepancy note.');
                    }
                    $lines[] = 'COD discrepancy: collected ' . money($amount) . ', order total ' . money($total)
                        . '. ' . $cod['discrepancy'];
                }

                $this->exec(
                    'UPDATE payments
                        SET payment_status = :successful, amount = :amount, collected_by = :partner, collected_at = NOW()
                      WHERE payment_id = :id',
                    [
                        'successful' => Status::PAYMENT_SUCCESSFUL,
                        'amount'     => $amount,
                        'partner'    => $partnerId,
                        'id'         => (int) $payment['payment_id'],
                    ]
                );
                $this->exec(
                    'UPDATE deliveries SET is_payment_collected = 1, payment_amount = :amount WHERE delivery_id = :id',
                    ['amount' => $amount, 'id' => $deliveryId]
                );

                // A difference is never just a note: the Admin must settle it.
                $difference = round($total - $amount, 2);
                if ($difference > 0) {
                    (new PaymentIssue())->open((int) $delivery['order_id'], (int) $payment['payment_id'],
                        Status::PAYMENT_ISSUE_COD_SHORTFALL, $difference,
                        'COD for ' . $delivery['order_reference'] . ': collected ' . money($amount) . ' of ' . money($total) . '. ' . $cod['discrepancy']);
                } elseif ($difference < 0) {
                    (new PaymentIssue())->open((int) $delivery['order_id'], (int) $payment['payment_id'],
                        Status::PAYMENT_ISSUE_REFUND_DUE, -$difference,
                        'COD for ' . $delivery['order_reference'] . ': collected ' . money($amount) . ', more than ' . money($total) . '. ' . $cod['discrepancy']);
                }
            }

            $this->exec(
                'UPDATE deliveries SET status = :delivered, delivered_at = NOW(), notes = :notes WHERE delivery_id = :id',
                ['delivered' => Status::DELIVERY_DELIVERED, 'notes' => implode("\n", $lines), 'id' => $deliveryId]
            );
            $this->exec(
                "UPDATE online_orders SET status = :delivered, updated_at = NOW() WHERE order_id = :id AND status = 'Dispatched'",
                ['delivered' => Status::ORDER_DELIVERED, 'id' => (int) $delivery['order_id']]
            );

            $this->tellCustomer($delivery, 'Order ' . $delivery['order_reference'] . ' delivered',
                'Your order was delivered. Please press "Confirm receipt" on the order page.');
            $this->audit('Delivered order ' . $delivery['order_reference'] . ' (delivery #' . $deliveryId . ')'
                . ($isCod ? ', COD collected ' . money($cod['amount']) : ''));
            return $delivery['order_reference'];
        });
    }

    /* ==================================================================
     * Report an issue (delivery Failed)
     * ================================================================== */

    /**
     * Any active delivery -> Failed, with a delivery_issues row. The order
     * goes back to Ready_for_dispatch (the parcel returns to the pharmacy)
     * so the Admin can re-assign it. A damaged parcel is different: its
     * medicines are written off and the order goes back to Approved, so a
     * fresh pack is made (damaged medicines are never re-sent). The customer, every Pharmacist and
     * every Admin are notified. Returns the order reference.
     */
    public function reportIssue(int $deliveryId, int $partnerId, string $type, string $description): string
    {
        return $this->inTransaction(function () use ($deliveryId, $partnerId, $type, $description) {
            $delivery = $this->lockDelivery($deliveryId, $partnerId);
            if (!in_array($delivery['status'], self::ACTIVE_STATUSES, true)) {
                throw new RuntimeException('You cannot report an issue: this delivery is '
                    . str_replace('_', ' ', $delivery['status']) . '. ' . self::NEXT_STEP[$delivery['status']]);
            }
            if (!in_array($type, Status::ISSUE_TYPES, true)) {
                throw new RuntimeException('Choose the type of issue.');
            }
            if ($description === '') {
                throw new RuntimeException('Describe what went wrong.');
            }

            $this->insertRow([
                'delivery_id' => $deliveryId,
                'issue_type'  => $type,
                'description' => $description,
                'reported_by' => $partnerId,
            ], 'delivery_issues');

            $this->exec(
                'UPDATE deliveries SET status = :failed, issue_description = :description WHERE delivery_id = :id',
                ['failed' => Status::DELIVERY_FAILED, 'description' => $description, 'id' => $deliveryId]
            );
            $orderId = (int) $delivery['order_id'];
            $damaged = $type === Status::ISSUE_PACKAGE_DAMAGED;
            if ($damaged) {
                // Damaged medicines are never sent out again: the pack is
                // written off and the order goes back to Approved, so the
                // pharmacist picks fresh stock (FEFO) with "Start preparing".
                (new InventoryBatch())->releaseOrderAllocation($orderId, $partnerId, true,
                    'Damaged during delivery #' . $deliveryId . ': ' . $description);
                $this->exec(
                    'UPDATE online_orders SET status = :approved, updated_at = NOW()
                      WHERE order_id = :id AND status IN (:dispatched, :ready)',
                    ['approved' => Status::ORDER_APPROVED, 'id' => $orderId,
                     'dispatched' => Status::ORDER_DISPATCHED, 'ready' => Status::ORDER_READY_FOR_DISPATCH]
                );
                // markReady() set the prescription to Prepared; it will be prepared again.
                $this->exec(
                    'UPDATE prescriptions p JOIN online_orders o ON o.prescription_id = p.prescription_id
                        SET p.status = :approved
                      WHERE o.order_id = :id AND p.status = :prepared',
                    ['approved' => Status::RX_APPROVED, 'id' => $orderId, 'prepared' => Status::RX_PREPARED]
                );
            } else {
                // Only a Dispatched order goes back; a Ready_for_dispatch one already is.
                $this->exec(
                    'UPDATE online_orders SET status = :ready, updated_at = NOW() WHERE order_id = :id AND status = :dispatched',
                    ['ready' => Status::ORDER_READY_FOR_DISPATCH, 'id' => $orderId, 'dispatched' => Status::ORDER_DISPATCHED]
                );
            }

            $typeLabel = str_replace('_', ' ', $type);
            $this->tellCustomer($delivery, 'Delivery problem: order ' . $delivery['order_reference'],
                'We could not deliver your order (' . $typeLabel . '). '
                . ($damaged ? 'The pharmacy will pack it again with fresh medicines and arrange a new delivery.'
                            : 'The pharmacy will contact you and arrange a new delivery.'));

            $staffTitle   = 'Delivery failed: ' . $delivery['order_reference'];
            $staffMessage = $typeLabel . ': ' . $description
                . ($damaged ? ' The damaged pack was written off; the order is back to Approved. Start preparing it again.' : '');
            $notification = new Notification();
            $notification->sendToRole(Status::ROLE_PHARMACIST, $staffTitle, $staffMessage);
            $notification->sendToRole(Status::ROLE_ADMIN, $staffTitle, $staffMessage . ' Re-assign it on Deliveries > Assign.');

            $this->audit('Reported issue (' . $typeLabel . ') on delivery #' . $deliveryId
                . ' (order ' . $delivery['order_reference'] . '), delivery Failed');
            return $delivery['order_reference'];
        });
    }
}
