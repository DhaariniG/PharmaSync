<?php
/**
 * InventoryStockMovement - reads the `stock_changes` log for the Stock
 * Movements screen. Owner: Inventory Manager.
 *
 * READ ONLY on purpose: the stock log is append-only. Rows are written
 * only by the code that changes stock (InventoryBatch, PhysicalSale, ...)
 * and are never edited or deleted.
 */
class InventoryStockMovement extends Model
{
    protected string $table = 'stock_changes';

    /** Rows per page. */
    public const PER_PAGE = 10;

    /**
     * WHERE clause + parameters for the filters, shared by list(),
     * count() and totals().
     * $filters keys: date_from, date_to (Y-m-d), medicine_id, type, batch_id.
     */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['date_from'])) {
            $where[] = 'sc.created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'sc.created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (!empty($filters['medicine_id'])) {
            $where[] = 'b.medicine_id = :medicine_id';
            $params['medicine_id'] = (int) $filters['medicine_id'];
        }
        if (!empty($filters['type'])) {
            $where[] = 'sc.change_type = :type';
            $params['type'] = $filters['type'];
        }
        if (!empty($filters['batch_id'])) {
            $where[] = 'sc.batch_id = :batch_id';
            $params['batch_id'] = (int) $filters['batch_id'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of movements, newest first, with medicine, batch and user. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            'SELECT sc.*, b.batch_number, m.name AS medicine_name, u.full_name AS user_name
               FROM stock_changes sc
               JOIN stock_batches b ON b.batch_id = sc.batch_id
               JOIN medicines m     ON m.medicine_id = b.medicine_id
               JOIN users u         ON u.user_id = sc.user_id'
            . $where .
            ' ORDER BY sc.created_at DESC, sc.change_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue(
            'SELECT COUNT(*)
               FROM stock_changes sc
               JOIN stock_batches b ON b.batch_id = sc.batch_id' . $where,
            $params
        );
    }

    /** Units in and units out for the filtered movements (summary cards). */
    public function totals(array $filters): array
    {
        [$where, $params] = $this->listWhere($filters);

        $row = $this->fetchOne(
            'SELECT COALESCE(SUM(CASE WHEN sc.quantity > 0 THEN sc.quantity ELSE 0 END), 0) AS units_in,
                    COALESCE(SUM(CASE WHEN sc.quantity < 0 THEN -sc.quantity ELSE 0 END), 0) AS units_out
               FROM stock_changes sc
               JOIN stock_batches b ON b.batch_id = sc.batch_id' . $where,
            $params
        );

        return ['in' => (int) $row['units_in'], 'out' => (int) $row['units_out']];
    }

    /** The latest expired-stock disposals, for the side widget. */
    public function recentDisposals(int $limit = 3): array
    {
        return $this->fetchAll(
            'SELECT sc.quantity, sc.created_at, b.batch_number, b.expiry_date, m.name AS medicine_name
               FROM stock_changes sc
               JOIN stock_batches b ON b.batch_id = sc.batch_id
               JOIN medicines m     ON m.medicine_id = b.medicine_id
              WHERE sc.change_type = :type
              ORDER BY sc.created_at DESC
              LIMIT ' . max(0, $limit),
            ['type' => Status::CHANGE_EXPIRED]
        );
    }

    /**
     * Short text for the Reference column, e.g. "PO #4", "POS #14".
     * NULL reference = a manual entry by the Inventory Manager.
     */
    public static function referenceLabel(?string $type, $id): string
    {
        $labels = [
            Status::REF_PURCHASE_ORDER  => 'PO #',
            Status::REF_ONLINE_ORDER    => 'Order #',
            Status::REF_PHYSICAL_ORDER  => 'POS #',
            Status::REF_SUPPLIER_RETURN => 'Return #',
        ];

        if ($type === null || !isset($labels[$type])) {
            return 'Manual';
        }
        return $labels[$type] . (int) $id;
    }
}
