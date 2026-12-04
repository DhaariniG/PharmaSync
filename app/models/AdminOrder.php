<?php
/**
 * AdminOrder - READ-ONLY view of orders for the Admin's Orders screen.
 * Owner: Admin.
 *
 * Two tables hold orders:
 *   online_orders    website orders (Pickup or Delivery)
 *   physical_orders  counter (POS) sales made by a Pharmacist
 * The Admin only monitors them, so this model has no write method at all.
 * Orders are changed by the Pharmacist, the Customer and the Delivery
 * Partner in their own modules.
 */
class AdminOrder extends Model
{
    protected string $table = 'online_orders';

    /** Rows per page on both tabs. */
    public const PER_PAGE = 10;

    /*
     * The customer of a counter sale (NIC change, D11): the linked record,
     * or "Walk-in Customer" for the Walk-in row and for old sales with no
     * customer_id. Only the NIC is selected here; the view shows it MASKED.
     * (The SELECT needs the :walk_in_label parameter.)
     */
    private const COUNTER_CUSTOMER_JOIN = ' LEFT JOIN users c ON c.user_id = po.customer_id';
    private const COUNTER_CUSTOMER_COLUMNS =
        'CASE WHEN c.user_id IS NULL OR c.is_walk_in = 1 THEN :walk_in_label ELSE c.full_name END AS customer_label,
         CASE WHEN c.is_walk_in = 1 THEN NULL ELSE c.nic END AS customer_nic';

    /*
     * The latest payment row of an online order (an order can have more
     * than one, e.g. a failed card payment and then a successful one).
     * Pasted into SELECTs where the online order is aliased "o".
     */
    private const LATEST_PAYMENT_STATUS =
        '(SELECT p.payment_status FROM payments p
           WHERE p.online_order_id = o.order_id
           ORDER BY p.payment_id DESC LIMIT 1)';

    /* ==================================================================
     * Online orders list
     * ================================================================== */

    /**
     * WHERE clause + parameters for the list filters. Shared by list() and
     * count() so the page count always matches the rows shown.
     * $filters keys: status, method, date_from, date_to (Y-m-d), q.
     */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'o.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['method'])) {
            $where[] = 'o.delivery_method = :method';
            $params['method'] = $filters['method'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'o.created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'o.created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (($filters['q'] ?? '') !== '') {
            // Search the order reference, the customer and the family member.
            $where[] = '(o.order_reference LIKE :q1 OR u.full_name LIKE :q2 OR fm.name LIKE :q3)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
            $params['q3'] = '%' . $filters['q'] . '%';
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** The joins every list query needs (customer and family member names). */
    private const LIST_FROM =
        ' FROM online_orders o
          JOIN users u ON u.user_id = o.customer_id
     LEFT JOIN family_members fm ON fm.id = o.family_member_id';

    /** One page of online orders, newest first. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        // LIMIT/OFFSET are cast to int, so gluing them into the SQL is safe.
        return $this->fetchAll(
            'SELECT o.order_id, o.order_reference, o.delivery_method, o.status, o.total_amount, o.created_at, o.pickup_date, o.pickup_time,
                    u.full_name AS customer_name, u.nic AS customer_nic, fm.name AS family_member_name,
                    ' . self::LATEST_PAYMENT_STATUS . ' AS payment_status'
            . self::LIST_FROM . $where .
            ' ORDER BY o.created_at DESC, o.order_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*)' . self::LIST_FROM . $where, $params);
    }

    /** How many online orders are in each status (every status, 0 if none). */
    public function countsByStatus(): array
    {
        $counts = array_fill_keys(Status::ORDER_STATUSES, 0);

        $rows = $this->fetchAll('SELECT status, COUNT(*) AS total FROM online_orders GROUP BY status');
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    /** The newest online orders (dashboard). */
    public function recent(int $limit = 5): array
    {
        return $this->list([], $limit, 0);
    }

    /* ==================================================================
     * One online order
     * ================================================================== */

    /** The order with its customer and family member, or null. */
    public function find(int $orderId): ?array
    {
        return $this->fetchOne(
            'SELECT o.*, u.full_name AS customer_name, u.nic AS customer_nic, u.email AS customer_email, u.phone AS customer_phone,
                    fm.name AS family_member_name, fm.relationship AS family_member_relationship
               FROM online_orders o
               JOIN users u ON u.user_id = o.customer_id
          LEFT JOIN family_members fm ON fm.id = o.family_member_id
              WHERE o.order_id = :id',
            ['id' => $orderId]
        );
    }

    /**
     * The order's lines. batch_number is NULL until the Pharmacist prepares
     * the order and stock is allocated (FEFO).
     */
    public function items(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT i.quantity, i.unit_price, i.subtotal, m.name AS medicine_name,
                    m.requires_prescription, b.batch_number, b.expiry_date
               FROM online_order_items i
               JOIN medicines m ON m.medicine_id = i.medicine_id
          LEFT JOIN stock_batches b ON b.batch_id = i.batch_id
              WHERE i.order_id = :id
              ORDER BY i.item_id',
            ['id' => $orderId]
        );
    }

    /** Every payment row of an online order, oldest first. */
    public function payments(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT p.*, u.full_name AS collected_by_name
               FROM payments p
          LEFT JOIN users u ON u.user_id = p.collected_by
              WHERE p.online_order_id = :id
              ORDER BY p.payment_date, p.payment_id',
            ['id' => $orderId]
        );
    }

    /* ==================================================================
     * Counter sales (physical_orders) - read only
     * ================================================================== */

    /** $filters keys: date_from, date_to, q (customer name). */
    private function counterWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['date_from'])) {
            $where[] = 'po.sale_date >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'po.sale_date <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (($filters['q'] ?? '') !== '') {
            // The typed name on the sale, or the linked customer record's name.
            $where[] = '(po.customer_name LIKE :q OR c.full_name LIKE :q2)';
            $params['q']  = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of counter sales, newest first, with the pharmacist and payment. */
    public function counterSales(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->counterWhere($filters);

        return $this->fetchAll(
            'SELECT po.order_id, po.customer_name, po.total_amount, po.notes, po.sale_date,
                    ' . self::COUNTER_CUSTOMER_COLUMNS . ',
                    ph.full_name AS pharmacist_name,
                    (SELECT COUNT(*) FROM physical_order_items i WHERE i.order_id = po.order_id) AS item_count,
                    (SELECT p.payment_method FROM payments p WHERE p.physical_order_id = po.order_id
                      ORDER BY p.payment_id DESC LIMIT 1) AS payment_method,
                    (SELECT p.payment_status FROM payments p WHERE p.physical_order_id = po.order_id
                      ORDER BY p.payment_id DESC LIMIT 1) AS payment_status
               FROM physical_orders po
               JOIN users ph ON ph.user_id = po.pharmacist_id' . self::COUNTER_CUSTOMER_JOIN . $where . '
              ORDER BY po.sale_date DESC, po.order_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params + ['walk_in_label' => PhysicalSale::WALK_IN_LABEL]
        );
    }

    public function countCounterSales(array $filters): int
    {
        [$where, $params] = $this->counterWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM physical_orders po' . self::COUNTER_CUSTOMER_JOIN . $where, $params);
    }
}
