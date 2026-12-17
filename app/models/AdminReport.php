<?php
/**
 * AdminReport - the Admin's own reports. Owner: Admin.
 *
 *   sales()         Successful payments per day: online vs counter, by method
 *   turnover()      per medicine: units sold in the period / sellable stock now
 *   userActivity()  audit_log rows per user and per module
 *   delivery()      deliveries by status and by partner, success rate, time
 *   salesTotal()    one number for the dashboard cards
 *
 * Stock Movement and Expiry reuse InventoryReport (same SQL as the
 * Inventory Manager, not a copy).
 *
 * Every number comes from SQL (SUM, COUNT, GROUP BY) on the live tables.
 * Each method returns ['rows' => [...], 'totals' => [...]] so the screen
 * and the CSV download always show exactly the same figures.
 * Dates are 'Y-m-d' and both ends are included.
 */
class AdminReport extends Model
{
    /** [':from' => 'Y-m-d 00:00:00', ':to' => 'Y-m-d 23:59:59'] for a date range. */
    private function range(string $dateFrom, string $dateTo): array
    {
        return ['date_from' => $dateFrom . ' 00:00:00', 'date_to' => $dateTo . ' 23:59:59'];
    }

    /* ==================================================================
     * Sales
     * ================================================================== */

    /**
     * Money actually received: SUM of payments with status Successful
     * (Pending COD, Failed and Refunded payments are not sales).
     * One row per day. A payment row belongs to an online order OR a
     * counter sale (never both), which splits online from counter.
     */
    public function sales(string $dateFrom, string $dateTo): array
    {
        $params = $this->range($dateFrom, $dateTo) + [
            'successful' => Status::PAYMENT_SUCCESSFUL,
            'cash'       => Status::PAY_CASH,
            'card'       => Status::PAY_CARD,
            'gateway'    => Status::PAY_ONLINE_GATEWAY,
        ];

        $rows = $this->fetchAll(
            'SELECT DATE(p.payment_date) AS sale_day,
                    COUNT(*) AS payments,
                    SUM(CASE WHEN p.online_order_id   IS NOT NULL THEN p.amount ELSE 0 END) AS online,
                    SUM(CASE WHEN p.physical_order_id IS NOT NULL THEN p.amount ELSE 0 END) AS counter,
                    SUM(CASE WHEN p.payment_method = :cash    THEN p.amount ELSE 0 END) AS cash,
                    SUM(CASE WHEN p.payment_method = :card    THEN p.amount ELSE 0 END) AS card,
                    SUM(CASE WHEN p.payment_method = :gateway THEN p.amount ELSE 0 END) AS gateway,
                    SUM(p.amount) AS total
               FROM payments p
              WHERE p.payment_status = :successful
                AND p.payment_date >= :date_from AND p.payment_date <= :date_to
              GROUP BY DATE(p.payment_date)
              ORDER BY sale_day',
            $params
        );

        $totals = [];
        foreach (['payments', 'online', 'counter', 'cash', 'card', 'gateway', 'total'] as $column) {
            $totals[$column] = array_sum(array_column($rows, $column));
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** Sum of Successful payments between two dates (dashboard cards). */
    public function salesTotal(string $dateFrom, string $dateTo): float
    {
        return (float) $this->fetchValue(
            'SELECT COALESCE(SUM(amount), 0) FROM payments
              WHERE payment_status = :successful
                AND payment_date >= :date_from AND payment_date <= :date_to',
            $this->range($dateFrom, $dateTo) + ['successful' => Status::PAYMENT_SUCCESSFUL]
        );
    }

    /* ==================================================================
     * Inventory turnover
     * ================================================================== */

    /**
     * Per medicine:
     *   units_sold = units that left stock for online and counter orders in
     *                the period, minus units put back when such an order
     *                was cancelled. Read from stock_changes rows that point
     *                at an order (reference_type Online_Order / Physical_Order).
     *   stock      = sellable stock now (InventoryBatch::sellableSql()).
     *   turnover   = units_sold / stock  (NULL when stock is 0).
     * Only medicines with a sale or with stock are listed.
     */
    public function turnover(string $dateFrom, string $dateTo): array
    {
        $params = $this->range($dateFrom, $dateTo) + [
            'online'   => Status::REF_ONLINE_ORDER,
            'physical' => Status::REF_PHYSICAL_ORDER,
        ];

        $rows = $this->fetchAll(
            'SELECT m.medicine_id, m.name, c.category_name, m.status,
                    COALESCE(sold.units_sold, 0) AS units_sold,
                    COALESCE(stock.stock, 0)     AS stock
               FROM medicines m
               JOIN medicine_categories c ON c.category_id = m.category_id
          LEFT JOIN (SELECT b.medicine_id, -SUM(sc.quantity) AS units_sold
                       FROM stock_changes sc
                       JOIN stock_batches b ON b.batch_id = sc.batch_id
                      WHERE sc.reference_type IN (:online, :physical)
                        AND sc.created_at >= :date_from AND sc.created_at <= :date_to
                      GROUP BY b.medicine_id) AS sold ON sold.medicine_id = m.medicine_id
          LEFT JOIN (SELECT b.medicine_id, SUM(b.quantity) AS stock
                       FROM stock_batches b
                      WHERE ' . InventoryBatch::sellableSql() . '
                      GROUP BY b.medicine_id) AS stock ON stock.medicine_id = m.medicine_id
              WHERE COALESCE(sold.units_sold, 0) <> 0 OR COALESCE(stock.stock, 0) > 0
              ORDER BY m.name',
            $params
        );

        // Turnover is worked out here in PHP so the "divide by zero" case is
        // easy to see: no stock left means there is no ratio to show.
        foreach ($rows as $i => $row) {
            $stock = (int) $row['stock'];
            $rows[$i]['turnover'] = $stock > 0 ? round((int) $row['units_sold'] / $stock, 2) : null;
        }

        // Highest turnover first (fast movers on top); no-stock rows last.
        usort($rows, function ($a, $b) {
            return ($b['turnover'] ?? -1) <=> ($a['turnover'] ?? -1);
        });

        $sold  = array_sum(array_column($rows, 'units_sold'));
        $stock = array_sum(array_column($rows, 'stock'));

        return [
            'rows'   => $rows,
            'totals' => [
                'medicines'  => count($rows),
                'units_sold' => $sold,
                'stock'      => $stock,
                'turnover'   => $stock > 0 ? round($sold / $stock, 2) : null,
            ],
        ];
    }

    /* ==================================================================
     * User activity (audit log)
     * ================================================================== */

    /** Audit log rows per user and per module in the period. */
    public function userActivity(string $dateFrom, string $dateTo): array
    {
        $params = $this->range($dateFrom, $dateTo);

        $byUser = $this->fetchAll(
            'SELECT u.full_name, u.role, COUNT(*) AS actions,
                    SUM(a.action = :login) AS logins, MAX(a.created_at) AS last_action
               FROM audit_log a
               JOIN users u ON u.user_id = a.user_id
              WHERE a.created_at >= :date_from AND a.created_at <= :date_to
                AND u.is_walk_in = 0   -- never a person (it has no audit rows; a guard)
              GROUP BY a.user_id
              ORDER BY actions DESC, u.full_name',
            $params + ['login' => Status::ACTION_LOGIN]
        );

        $byModule = $this->fetchAll(
            'SELECT a.module, COUNT(*) AS actions, COUNT(DISTINCT a.user_id) AS users
               FROM audit_log a
              WHERE a.created_at >= :date_from AND a.created_at <= :date_to
              GROUP BY a.module
              ORDER BY actions DESC, a.module',
            $params
        );

        return [
            'rows'      => $byUser,
            'by_module' => $byModule,
            'totals'    => [
                'users'   => count($byUser),
                'actions' => array_sum(array_column($byUser, 'actions')),
                'logins'  => array_sum(array_column($byUser, 'logins')),
            ],
        ];
    }

    /* ==================================================================
     * Delivery
     * ================================================================== */

    /**
     * Deliveries created in the period, by status and by partner.
     *   success rate = Delivered / (Delivered + Failed)  (finished ones only)
     *   avg_minutes  = average time from assigned_at to delivered_at for
     *                  Delivered rows. For a delivery that failed and was
     *                  re-assigned, assigned_at is the LAST assignment.
     */
    public function delivery(string $dateFrom, string $dateTo): array
    {
        $params = $this->range($dateFrom, $dateTo);

        $byStatus = array_fill_keys(Status::DELIVERY_STATUSES, 0);
        $rows = $this->fetchAll(
            'SELECT status, COUNT(*) AS total FROM deliveries
              WHERE created_at >= :date_from AND created_at <= :date_to
              GROUP BY status',
            $params
        );
        foreach ($rows as $row) {
            $byStatus[$row['status']] = (int) $row['total'];
        }

        $byPartner = $this->fetchAll(
            'SELECT u.full_name AS partner_name,
                    COUNT(*) AS total,
                    SUM(d.status = :delivered) AS delivered,
                    SUM(d.status = :failed)    AS failed,
                    SUM(d.status IN (:assigned, :accepted, :in_transit)) AS open_now,
                    AVG(CASE WHEN d.status = :delivered_again AND d.assigned_at IS NOT NULL AND d.delivered_at IS NOT NULL
                             THEN TIMESTAMPDIFF(MINUTE, d.assigned_at, d.delivered_at) END) AS avg_minutes
               FROM deliveries d
               JOIN users u ON u.user_id = d.delivery_agent_id
              WHERE d.created_at >= :date_from AND d.created_at <= :date_to
              GROUP BY d.delivery_agent_id
              ORDER BY u.full_name',
            $params + [
                'delivered'       => Status::DELIVERY_DELIVERED,
                'delivered_again' => Status::DELIVERY_DELIVERED,
                'failed'          => Status::DELIVERY_FAILED,
                'assigned'        => Status::DELIVERY_ASSIGNED,
                'accepted'        => Status::DELIVERY_ACCEPTED,
                'in_transit'      => Status::DELIVERY_IN_TRANSIT,
            ]
        );

        foreach ($byPartner as $i => $row) {
            $byPartner[$i]['success_rate'] = $this->successRate((int) $row['delivered'], (int) $row['failed']);
        }

        // Overall average over every Delivered row (not an average of averages).
        $avgMinutes = $this->fetchValue(
            'SELECT AVG(TIMESTAMPDIFF(MINUTE, assigned_at, delivered_at)) FROM deliveries
              WHERE status = :delivered AND assigned_at IS NOT NULL AND delivered_at IS NOT NULL
                AND created_at >= :date_from AND created_at <= :date_to',
            $params + ['delivered' => Status::DELIVERY_DELIVERED]
        );

        $delivered = $byStatus[Status::DELIVERY_DELIVERED];
        $failed    = $byStatus[Status::DELIVERY_FAILED];

        return [
            'rows'      => $byPartner,
            'by_status' => $byStatus,
            'totals'    => [
                'deliveries'   => array_sum($byStatus),
                'delivered'    => $delivered,
                'failed'       => $failed,
                'success_rate' => $this->successRate($delivered, $failed),
                'avg_minutes'  => $avgMinutes === null ? null : (float) $avgMinutes,
                // Pending rows have no partner, so they are not in the partner table.
                'unassigned'   => $byStatus[Status::DELIVERY_PENDING],
            ],
        ];
    }

    /** Percent of finished deliveries that succeeded, or null if none finished. */
    private function successRate(int $delivered, int $failed): ?float
    {
        $finished = $delivered + $failed;
        return $finished > 0 ? round($delivered * 100 / $finished, 1) : null;
    }
}
