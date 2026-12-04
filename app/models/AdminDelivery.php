<?php
/**
 * AdminDelivery - the Admin's Deliveries screens. Owner: Admin.
 *
 * Reads `deliveries` (with its order, customer, partner and issues) and
 * does the two writes the Admin is allowed to do:
 *   assign()         Pending, Failed, Assigned or Accepted  ->  Assigned to an
 *                    Active Delivery Partner (the last two take it from the
 *                    current partner, who may never respond or may have left)
 *   createPending()  add the missing Pending row for a Ready_for_dispatch order
 * The other status changes (Accepted, In_transit, Delivered, Failed) are
 * done by the Delivery Partner in their own module.
 *
 * Each write is ONE transaction with its audit row (and, for assign(), the
 * notifications), so they are saved together or not at all.
 */
class AdminDelivery extends Model
{
    protected string $table = 'deliveries';

    public const PER_PAGE = 10;

    /** Deliveries a partner is still working on ("open"). */
    public const OPEN_STATUSES = [
        Status::DELIVERY_PENDING, Status::DELIVERY_ASSIGNED, Status::DELIVERY_ACCEPTED, Status::DELIVERY_IN_TRANSIT,
    ];

    /** A partner holds these right now, so that partner's account must stay active. */
    public const ACTIVE_STATUSES = [
        Status::DELIVERY_ASSIGNED, Status::DELIVERY_ACCEPTED, Status::DELIVERY_IN_TRANSIT,
    ];

    /** The value of the list's "Active" filter (it is not a database status). */
    public const FILTER_ACTIVE = 'active';

    /** Nobody is working on these, so they are waiting for a partner. */
    public const WAITING_STATUSES = [Status::DELIVERY_PENDING, Status::DELIVERY_FAILED];

    /** A partner holds these but has not left with the parcel, so the Admin may move them. */
    public const MOVABLE_STATUSES = [Status::DELIVERY_ASSIGNED, Status::DELIVERY_ACCEPTED];

    /** Only these can be (re-)assigned. In_transit (on the road) and Delivered never can. */
    public const ASSIGNABLE_STATUSES = [
        Status::DELIVERY_PENDING, Status::DELIVERY_FAILED, Status::DELIVERY_ASSIGNED, Status::DELIVERY_ACCEPTED,
    ];

    /** If the order itself is finished or stopped, its delivery is not assigned. */
    private const CLOSED_ORDER_STATUSES = [
        Status::ORDER_DELIVERED, Status::ORDER_CANCELLED, Status::ORDER_REJECTED, Status::ORDER_COMPLETED,
    ];

    /* ==================================================================
     * List
     * ================================================================== */

    /** $filters keys: status, partner_id, date_from, date_to (Y-m-d, on created_at). */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['status'] ?? '') === self::FILTER_ACTIVE) {
            $where[] = 'd.status IN (:assigned, :accepted, :in_transit)';
            $params['assigned']   = Status::DELIVERY_ASSIGNED;
            $params['accepted']   = Status::DELIVERY_ACCEPTED;
            $params['in_transit'] = Status::DELIVERY_IN_TRANSIT;
        } elseif (!empty($filters['status'])) {
            $where[] = 'd.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['partner_id'])) {
            $where[] = 'd.delivery_agent_id = :partner_id';
            $params['partner_id'] = (int) $filters['partner_id'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'd.created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'd.created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of deliveries, newest first. partner_name is NULL while Pending. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            'SELECT d.delivery_id, d.status, d.assigned_at, d.delivered_at, d.created_at,
                    o.order_id, o.order_reference, o.delivery_address,
                    c.full_name AS customer_name, c.nic AS customer_nic, p.full_name AS partner_name
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id
          LEFT JOIN users p ON p.user_id = d.delivery_agent_id' . $where . '
              ORDER BY d.created_at DESC, d.delivery_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM deliveries d' . $where, $params);
    }

    /** How many deliveries are in each status (every status, 0 if none). */
    public function countsByStatus(): array
    {
        $counts = array_fill_keys(Status::DELIVERY_STATUSES, 0);

        foreach ($this->fetchAll('SELECT status, COUNT(*) AS total FROM deliveries GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    /** How many deliveries this partner holds right now (Assigned, Accepted or In_transit). */
    public function countActiveForPartner(int $partnerId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM deliveries
              WHERE delivery_agent_id = :partner
                AND status IN (:assigned, :accepted, :in_transit)',
            [
                'partner'    => $partnerId,
                'assigned'   => Status::DELIVERY_ASSIGNED,
                'accepted'   => Status::DELIVERY_ACCEPTED,
                'in_transit' => Status::DELIVERY_IN_TRANSIT,
            ]
        );
    }

    /** Every Delivery Partner account (also Inactive ones, for the list filter). */
    public function partnerOptions(): array
    {
        return $this->fetchAll(
            'SELECT user_id, full_name, status FROM users WHERE role = :role ORDER BY full_name',
            ['role' => Status::ROLE_DELIVERY_PARTNER]
        );
    }

    /* ==================================================================
     * One delivery
     * ================================================================== */

    /** The delivery with its order, customer and partner, or null. */
    public function find(int $deliveryId): ?array
    {
        return $this->fetchOne(
            'SELECT d.*, o.order_reference, o.delivery_address, o.status AS order_status,
                    o.total_amount, o.created_at AS order_created_at,
                    c.full_name AS customer_name, c.nic AS customer_nic, c.phone AS customer_phone, c.email AS customer_email,
                    p.full_name AS partner_name, p.phone AS partner_phone,
                    dp.vehicle_type, dp.vehicle_number,
                    a.full_name AS assigned_by_name
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id
          LEFT JOIN users p ON p.user_id = d.delivery_agent_id
          LEFT JOIN delivery_partner_profiles dp ON dp.user_id = d.delivery_agent_id
          LEFT JOIN users a ON a.user_id = d.assigned_by
              WHERE d.delivery_id = :id',
            ['id' => $deliveryId]
        );
    }

    /** The delivery of an online order (newest if ever more than one), or null. */
    public function findByOrder(int $orderId): ?array
    {
        $deliveryId = $this->fetchValue(
            'SELECT delivery_id FROM deliveries WHERE order_id = :id ORDER BY delivery_id DESC LIMIT 1',
            ['id' => $orderId]
        );
        return $deliveryId === null ? null : $this->find((int) $deliveryId);
    }

    /**
     * The Cash on Delivery payment of the order, or null if the order was
     * paid another way. COD = payment_method Cash (see docs/SCHEMA.md).
     */
    public function codPayment(int $orderId): ?array
    {
        return $this->fetchOne(
            'SELECT p.*, u.full_name AS collected_by_name
               FROM payments p
          LEFT JOIN users u ON u.user_id = p.collected_by
              WHERE p.online_order_id = :id AND p.payment_method = :cash
              ORDER BY p.payment_id DESC LIMIT 1',
            ['id' => $orderId, 'cash' => Status::PAY_CASH]
        );
    }

    /** Problems the Delivery Partner reported for this delivery, newest first. */
    public function issues(int $deliveryId): array
    {
        return $this->fetchAll(
            'SELECT i.*, u.full_name AS reported_by_name
               FROM delivery_issues i
               JOIN users u ON u.user_id = i.reported_by
              WHERE i.delivery_id = :id
              ORDER BY i.reported_at DESC, i.delivery_issue_id DESC',
            ['id' => $deliveryId]
        );
    }

    /* ==================================================================
     * Assign screen
     * ================================================================== */

    /**
     * Deliveries the Admin can give to a partner: the ones waiting (Pending,
     * Failed) come first, then the ones a partner holds (Assigned, Accepted).
     */
    public function assignable(): array
    {
        return $this->fetchAll(
            'SELECT d.delivery_id, d.status, d.created_at, o.order_reference, o.delivery_address,
                    c.full_name AS customer_name, c.nic AS customer_nic, p.full_name AS partner_name
               FROM deliveries d
               JOIN online_orders o ON o.order_id = d.order_id
               JOIN users c ON c.user_id = o.customer_id
          LEFT JOIN users p ON p.user_id = d.delivery_agent_id
              WHERE d.status IN (:pending, :failed, :assigned, :accepted)
                AND o.status = \'Ready_for_dispatch\'
              ORDER BY d.status IN (:assigned2, :accepted2), d.created_at, d.delivery_id',
            [
                'pending'   => Status::DELIVERY_PENDING,
                'failed'    => Status::DELIVERY_FAILED,
                'assigned'  => Status::DELIVERY_ASSIGNED,
                'accepted'  => Status::DELIVERY_ACCEPTED,
                // Real prepared statements need a new name for each use.
                'assigned2' => Status::DELIVERY_ASSIGNED,
                'accepted2' => Status::DELIVERY_ACCEPTED,
            ]
        );
    }

    /**
     * Active Delivery Partners with how many open deliveries each one has
     * (Assigned, Accepted or In_transit), so the Admin can share the work.
     */
    public function activePartnersWithLoad(): array
    {
        return $this->fetchAll(
            'SELECT u.user_id, u.full_name, u.phone, dp.vehicle_type, dp.availability_status,
                    (SELECT COUNT(*) FROM deliveries d
                      WHERE d.delivery_agent_id = u.user_id
                        AND d.status IN (:assigned, :accepted, :in_transit)) AS open_deliveries
               FROM users u
          LEFT JOIN delivery_partner_profiles dp ON dp.user_id = u.user_id
              WHERE u.role = :role AND u.status = :active
              ORDER BY open_deliveries, u.full_name',
            [
                'assigned'   => Status::DELIVERY_ASSIGNED,
                'accepted'   => Status::DELIVERY_ACCEPTED,
                'in_transit' => Status::DELIVERY_IN_TRANSIT,
                'role'       => Status::ROLE_DELIVERY_PARTNER,
                'active'     => Status::USER_ACTIVE,
            ]
        );
    }

    /**
     * Delivery orders that are Ready_for_dispatch but have no deliveries row.
     * Normally the Pharmacist creates that row when preparing the order
     * (Step 5); this list lets the Admin create it if it is missing.
     */
    public function ordersWithoutDelivery(): array
    {
        return $this->fetchAll(
            'SELECT o.order_id, o.order_reference, o.delivery_address, o.updated_at,
                    c.full_name AS customer_name, c.nic AS customer_nic, c.phone AS customer_phone
               FROM online_orders o
               JOIN users c ON c.user_id = o.customer_id
              WHERE o.status = :ready AND o.delivery_method = :delivery
                AND NOT EXISTS (SELECT 1 FROM deliveries d WHERE d.order_id = o.order_id)
              ORDER BY o.updated_at, o.order_id',
            ['ready' => Status::ORDER_READY_FOR_DISPATCH, 'delivery' => Status::METHOD_DELIVERY]
        );
    }

    /** Pending + Assigned + Accepted + In_transit (dashboard card). */
    public function countOpen(): int
    {
        $counts = $this->countsByStatus();
        $open   = 0;
        foreach (self::OPEN_STATUSES as $status) {
            $open += $counts[$status];
        }
        return $open;
    }

    /* ==================================================================
     * Writes
     * ================================================================== */

    /**
     * Assign a delivery to an Active Delivery Partner: a waiting one (Pending,
     * Failed), or one a partner holds but has not started (Assigned, Accepted).
     * ONE transaction: the delivery row, notifications for the new partner, the
     * customer and any partner losing it, and the audit row. Returns the order reference.
     * Throws RuntimeException (message for the user) if not allowed.
     */
    public function assign(int $deliveryId, int $partnerId, int $adminId): string
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            // Lock the delivery row: two Admins assigning at once cannot both win.
            $delivery = $this->fetchOne(
                'SELECT d.delivery_id, d.status, d.delivery_agent_id, o.order_reference, o.status AS order_status,
                        o.customer_id
                   FROM deliveries d
                   JOIN online_orders o ON o.order_id = d.order_id
                  WHERE d.delivery_id = :id FOR UPDATE',
                ['id' => $deliveryId]
            );

            if (!$delivery) {
                throw new RuntimeException('That delivery does not exist.');
            }
            $reference = $delivery['order_reference'];

            if (!in_array($delivery['status'], self::ASSIGNABLE_STATUSES, true)) {
                throw new RuntimeException('The delivery for ' . $reference . ' is ' . $delivery['status']
                    . '. Only a Pending, Failed, Assigned or Accepted delivery can be assigned.');
            }
            // Moving a delivery to the partner who already holds it changes nothing.
            $isMove = in_array($delivery['status'], self::MOVABLE_STATUSES, true);
            if ($isMove && (int) $delivery['delivery_agent_id'] === $partnerId) {
                throw new RuntimeException('The delivery for ' . $reference . ' is already with that partner. Choose a different one.');
            }
            if (in_array($delivery['order_status'], self::CLOSED_ORDER_STATUSES, true)) {
                throw new RuntimeException('Order ' . $reference . ' is ' . $delivery['order_status']
                    . ', so its delivery cannot be assigned.');
            }

            // Only a packed order waiting for dispatch can get a partner.
            if ($delivery['order_status'] !== Status::ORDER_READY_FOR_DISPATCH) {
                throw new RuntimeException('Order ' . $reference . ' is not Ready for dispatch, so its delivery cannot be assigned.');
            }

            $partner = $this->fetchOne(
                'SELECT user_id, full_name FROM users WHERE user_id = :id AND role = :role AND status = :active',
                ['id' => $partnerId, 'role' => Status::ROLE_DELIVERY_PARTNER, 'active' => Status::USER_ACTIVE]
            );
            if (!$partner) {
                throw new RuntimeException('Choose an Active Delivery Partner.');
            }

            $this->exec(
                'UPDATE deliveries
                    SET delivery_agent_id = :partner, assigned_by = :admin,
                        status = :assigned, assigned_at = NOW()
                  WHERE delivery_id = :id',
                ['partner' => $partnerId, 'admin' => $adminId, 'assigned' => Status::DELIVERY_ASSIGNED, 'id' => $deliveryId]
            );

            $this->insertRow([
                'user_id' => $partnerId,
                'title'   => 'New delivery assigned',
                'message' => 'New delivery assigned: ' . $reference,
            ], 'notifications');

            // The customer is told too (unless they switched order messages off).
            (new Notification())->sendToCustomer((int) $delivery['customer_id'], 'notify_orders',
                'Order ' . $reference . ': delivery partner assigned',
                $partner['full_name'] . ' will deliver your order.');

            // The partner losing it must know not to set out with this parcel.
            if ($isMove) {
                (new Notification())->send((int) $delivery['delivery_agent_id'], 'Delivery re-assigned',
                    'Order ' . $reference . ' was given to another partner. You no longer need to deliver it.');
            }

            $verb = $delivery['status'] === Status::DELIVERY_PENDING ? 'Assigned' : 'Re-assigned';
            (new AuditLog())->record(Status::ACTION_ASSIGN, Status::MODULE_DELIVERY,
                $verb . ' delivery #' . $deliveryId . ' (order ' . $reference . ', was ' . $delivery['status'] . ') to ' . $partner['full_name']);

            $db->commit();
            return $reference;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Create the missing Pending deliveries row for a Ready_for_dispatch
     * Delivery order. The contact number is the customer's phone.
     * Returns the order reference. Throws RuntimeException if not allowed.
     */
    public function createPending(int $orderId): string
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            // Lock the order so the row cannot be created twice at once.
            $order = $this->fetchOne(
                'SELECT o.order_id, o.order_reference, o.status, o.delivery_method, c.phone
                   FROM online_orders o
                   JOIN users c ON c.user_id = o.customer_id
                  WHERE o.order_id = :id FOR UPDATE',
                ['id' => $orderId]
            );

            if (!$order) {
                throw new RuntimeException('That order does not exist.');
            }
            $reference = $order['order_reference'];

            if ($order['delivery_method'] !== Status::METHOD_DELIVERY || $order['status'] !== Status::ORDER_READY_FOR_DISPATCH) {
                throw new RuntimeException('Only a Delivery order that is Ready for dispatch needs a delivery record.');
            }
            $exists = (int) $this->fetchValue('SELECT COUNT(*) FROM deliveries WHERE order_id = :id', ['id' => $orderId]);
            if ($exists > 0) {
                throw new RuntimeException('Order ' . $reference . ' already has a delivery record.');
            }

            // Partner and assigned_by stay NULL until the Admin assigns it.
            $deliveryId = $this->insertRow([
                'order_id'       => $orderId,
                'contact_number' => mb_substr((string) $order['phone'], 0, 20),
                'status'         => Status::DELIVERY_PENDING,
            ]);

            (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_DELIVERY,
                'Created Pending delivery #' . $deliveryId . ' for order ' . $reference);

            $db->commit();
            return $reference;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
