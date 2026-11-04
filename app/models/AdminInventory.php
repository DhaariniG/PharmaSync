<?php
/**
 * AdminInventory - the Admin's READ-ONLY view of medicines and stock.
 * Owner: Admin.
 *
 * Stock uses InventoryBatch::sellableSql(), the same rule as the Inventory
 * Manager's screens (it is not copied here). Batch and movement details
 * reuse InventoryBatch and InventoryStockMovement.
 * Nothing in this model writes to the database.
 */
class AdminInventory extends Model
{
    protected string $table = 'medicines';

    /** Rows per page. */
    public const PER_PAGE = 10;

    /** $filters keys: q (name or generic name), status, stock ('low' = below reorder level). */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['q'] ?? '') !== '') {
            $where[] = '(s.name LIKE :q1 OR s.generic_name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['status'])) {
            $where[] = 's.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['stock'] ?? '') === 'low') {
            $where[] = '(s.stock < s.reorder_level OR s.stock = 0)';
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /**
     * Every medicine with its sellable stock and the expiry date of the
     * nearest sellable batch. Wrapped in a sub-select so the filters can
     * use the calculated stock column.
     */
    private function baseSql(): string
    {
        return 'SELECT * FROM (
                    SELECT m.medicine_id, m.name, m.generic_name, m.unit_price, m.reorder_level, m.status,
                           c.category_name,
                           COALESCE(SUM(b.quantity), 0) AS stock,
                           MIN(b.expiry_date)           AS nearest_expiry
                      FROM medicines m
                      JOIN medicine_categories c ON c.category_id = m.category_id
                 LEFT JOIN stock_batches b ON b.medicine_id = m.medicine_id
                                          AND ' . InventoryBatch::sellableSql() . '
                  GROUP BY m.medicine_id
                ) AS s';
    }

    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            $this->baseSql() . $where . ' ORDER BY s.name
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM (' . $this->baseSql() . $where . ') AS counted', $params);
    }

    /** One medicine with its category, sellable stock and nearest expiry, or null. */
    public function find(int $medicineId): ?array
    {
        return $this->fetchOne($this->baseSql() . ' WHERE s.medicine_id = :id', ['id' => $medicineId]);
    }
}
