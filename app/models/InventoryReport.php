<?php
/**
 * InventoryReport - the three Inventory Manager reports. Owner: Inventory Manager.
 *
 * Every number comes from SQL (SUM, COUNT, GROUP BY) on the live tables -
 * nothing is stored, so a report is always up to date. Each method returns
 * ['rows' => [...], 'totals' => [...]] so the screen and the CSV download
 * show exactly the same figures.
 *
 * Sellable stock always uses InventoryBatch::sellableSql(), the same rule as
 * every other stock number in the module.
 */
class InventoryReport extends Model
{
    /**
     * INVENTORY: one row per medicine with its sellable stock, the value of
     * that stock at purchase price, and (separately) its unsellable units.
     * $filters keys: category_id, status.
     */
    public function inventory(array $filters): array
    {
        $sql = 'SELECT m.medicine_id, m.name, c.category_name, m.reorder_level, m.status,
                       COALESCE(SUM(b.quantity), 0)                    AS stock,
                       COALESCE(SUM(b.quantity * b.purchase_price), 0) AS stock_value,
                       COUNT(b.batch_id)                               AS batches,
                       ' . InventoryBatch::medicineUnsellableSql() . ' AS unsellable
                  FROM medicines m
                  JOIN medicine_categories c ON c.category_id = m.category_id
             LEFT JOIN stock_batches b ON b.medicine_id = m.medicine_id
                                      AND ' . InventoryBatch::sellableSql();
        $where  = [];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'm.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        // 'all' (or nothing) = every status.
        if (in_array($filters['status'] ?? '', Status::MEDICINE_STATUSES, true)) {
            $where[] = 'm.status = :status';
            $params['status'] = $filters['status'];
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $rows = $this->fetchAll($sql . ' GROUP BY m.medicine_id ORDER BY m.name', $params);

        return [
            'rows'   => $rows,
            'totals' => [
                'medicines'   => count($rows),
                'stock'       => array_sum(array_column($rows, 'stock')),
                'unsellable'  => array_sum(array_column($rows, 'unsellable')),
                'stock_value' => array_sum(array_column($rows, 'stock_value')),
                'below'       => count(array_filter($rows, fn($r) => $r['stock'] < $r['reorder_level'])),
            ],
        ];
    }

    /**
     * EXPIRY: batches that still hold stock and are expired or expire
     * within $days. value_at_risk = quantity x purchase price.
     */
    public function expiry(int $days): array
    {
        $rows = $this->fetchAll(
            'SELECT b.batch_number, b.expiry_date, b.quantity, b.status,
                    b.quantity * b.purchase_price AS value_at_risk,
                    DATEDIFF(b.expiry_date, CURDATE()) AS days_left,
                    m.name AS medicine_name, s.name AS supplier_name
               FROM stock_batches b
               JOIN medicines m ON m.medicine_id = b.medicine_id
               JOIN suppliers s ON s.supplier_id = b.supplier_id
              WHERE b.quantity > 0
                AND b.expiry_date <= CURDATE() + INTERVAL :days DAY
              ORDER BY b.expiry_date, m.name',
            ['days' => $days]
        );

        return [
            'rows'   => $rows,
            'totals' => [
                'batches'       => count($rows),
                'expired'       => count(array_filter($rows, fn($r) => $r['days_left'] < 0)),
                'quantity'      => array_sum(array_column($rows, 'quantity')),
                'value_at_risk' => array_sum(array_column($rows, 'value_at_risk')),
            ],
        ];
    }

    /**
     * STOCK MOVEMENT: per medicine, units in, units out and the net change
     * between two dates (inclusive). $medicineId 0 = all medicines.
     */
    public function stockMovement(string $dateFrom, string $dateTo, int $medicineId): array
    {
        $sql = 'SELECT m.name AS medicine_name,
                       COUNT(*)                                                 AS movements,
                       SUM(CASE WHEN sc.quantity > 0 THEN sc.quantity ELSE 0 END)  AS units_in,
                       SUM(CASE WHEN sc.quantity < 0 THEN -sc.quantity ELSE 0 END) AS units_out,
                       SUM(sc.quantity)                                         AS net
                  FROM stock_changes sc
                  JOIN stock_batches b ON b.batch_id = sc.batch_id
                  JOIN medicines m     ON m.medicine_id = b.medicine_id
                 WHERE sc.created_at >= :date_from
                   AND sc.created_at <= :date_to';
        $params = ['date_from' => $dateFrom . ' 00:00:00', 'date_to' => $dateTo . ' 23:59:59'];

        if ($medicineId > 0) {
            $sql .= ' AND b.medicine_id = :medicine_id';
            $params['medicine_id'] = $medicineId;
        }

        $rows = $this->fetchAll($sql . ' GROUP BY m.medicine_id ORDER BY m.name', $params);

        return [
            'rows'   => $rows,
            'totals' => [
                'movements' => array_sum(array_column($rows, 'movements')),
                'units_in'  => array_sum(array_column($rows, 'units_in')),
                'units_out' => array_sum(array_column($rows, 'units_out')),
                'net'       => array_sum(array_column($rows, 'net')),
            ],
        ];
    }

    /** The last reports this user generated (from the audit log). */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        return $this->fetchAll(
            'SELECT description, created_at FROM audit_log
              WHERE user_id = :user_id AND action = :action AND module = :module
              ORDER BY created_at DESC, log_id DESC
              LIMIT ' . max(0, $limit),
            ['user_id' => $userId, 'action' => Status::ACTION_GENERATE_REPORT, 'module' => Status::MODULE_REPORT]
        );
    }
}
