<?php
/**
 * Medicine - the `medicines` table (joined to `medicine_categories`).
 *
 * All SQL for medicines lives here. Values always go in as ? or :name
 * parameters, never glued into the SQL string.
 *
 * Every stock number comes from InventoryBatch::SELLABLE, the one rule for
 * which batches count as stock.
 *
 * Medicines are never deleted (other tables point at them): they are set
 * Inactive instead, and can be set Active again.
 */
class InventoryMedicine extends Model
{
    protected string $table = 'medicines';

    /** Rows per page on the Medicines list. */
    public const PER_PAGE = 10;

    /**
     * Sellable stock of medicine "m", as a column you can SELECT.
     * A subquery (not a JOIN + GROUP BY) so it can also be used in WHERE.
     */
    private const STOCK_SQL = '(SELECT COALESCE(SUM(b.quantity), 0)
                                  FROM stock_batches b
                                 WHERE b.medicine_id = m.medicine_id
                                   AND ' . InventoryBatch::SELLABLE . ')';

    /* ==================================================================
     * Medicines list (search + filters + paging)
     * ================================================================== */

    /**
     * WHERE clause + parameters for the list filters, shared by all() and
     * countAll() so the page count always matches the rows shown.
     * $filters keys: q (name or generic name), category_id, status.
     */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['q'] ?? '') !== '') {
            // Two placeholders: real prepared statements cannot reuse one name.
            $where[] = '(m.name LIKE :q1 OR m.generic_name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'm.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'm.status = :status';
            $params['status'] = $filters['status'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of medicines with category name and sellable stock. */
    public function all(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        // LIMIT/OFFSET are cast to int, so gluing them into the SQL is safe.
        return $this->fetchAll(
            'SELECT m.*, c.category_name, ' . self::STOCK_SQL . ' AS stock
               FROM medicines m
               JOIN medicine_categories c ON c.category_id = m.category_id'
            . $where .
            ' ORDER BY m.name
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    /** How many medicines match the filters (for paging). */
    public function countAll(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue(
            'SELECT COUNT(*)
               FROM medicines m
               JOIN medicine_categories c ON c.category_id = m.category_id' . $where,
            $params
        );
    }

    /* ==================================================================
     * Low stock
     * ================================================================== */

    /**
     * Active medicines whose sellable stock is below the reorder level, or
     * zero. shortfall = how many units to get back to the reorder level.
     * $filters keys: q (name), category_id.
     */
    public function lowStock(array $filters = []): array
    {
        $sql = 'SELECT * FROM (
                    SELECT m.medicine_id, m.name, m.reorder_level, m.category_id,
                           c.category_name, ' . self::STOCK_SQL . ' AS stock
                      FROM medicines m
                      JOIN medicine_categories c ON c.category_id = m.category_id
                     WHERE m.status = :status
                ) AS s
                WHERE (s.stock < s.reorder_level OR s.stock = 0)';
        $params = ['status' => Status::MEDICINE_ACTIVE];

        if (($filters['q'] ?? '') !== '') {
            $sql .= ' AND s.name LIKE :q';
            $params['q'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND s.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }

        $rows = $this->fetchAll($sql . ' ORDER BY s.stock, s.name', $params);

        foreach ($rows as $i => $row) {
            $stock = (int) $row['stock'];
            $rows[$i]['shortfall'] = max(0, (int) $row['reorder_level'] - $stock);
            // Critical = nothing left, or less than half the reorder level.
            $rows[$i]['critical'] = $stock === 0 || $stock < $row['reorder_level'] / 2;
        }
        return $rows;
    }

    /** How many Active medicines are low on stock (for the widgets). */
    public function countLowStock(): int
    {
        return count($this->lowStock());
    }

    /**
     * Value of all sellable stock at purchase price (what the pharmacy
     * paid for what is on the shelf).
     */
    public function inventoryValue(): float
    {
        return (float) $this->fetchValue(
            'SELECT COALESCE(SUM(b.quantity * b.purchase_price), 0)
               FROM stock_batches b
              WHERE ' . InventoryBatch::SELLABLE
        );
    }

    /* ==================================================================
     * Single medicine, dropdown lists
     * ================================================================== */

    /** One medicine by id, or null if there is no such row. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM medicines WHERE medicine_id = ?',
            [$id]
        );
    }

    /** id + name of every medicine (any status), for filter dropdowns. */
    public function options(): array
    {
        return $this->fetchAll('SELECT medicine_id, name, status FROM medicines ORDER BY name');
    }

    /** id + name of Active medicines, for the Add Batch dropdown. */
    public function activeOptions(): array
    {
        return $this->fetchAll(
            'SELECT medicine_id, name FROM medicines WHERE status = :status ORDER BY name',
            ['status' => Status::MEDICINE_ACTIVE]
        );
    }

    /** id + name of every category, for the Category dropdown. */
    public function categories(): array
    {
        return $this->fetchAll(
            'SELECT category_id, category_name
               FROM medicine_categories
           ORDER BY category_name'
        );
    }

    /** True if this category id exists (so a forged id is rejected). */
    public function categoryExists(int $categoryId): bool
    {
        return $this->fetchValue(
            'SELECT COUNT(*) FROM medicine_categories WHERE category_id = ?',
            [$categoryId]
        ) > 0;
    }

    /* ==================================================================
     * Writes
     * ================================================================== */

    /** Insert a new medicine. $data keys are real column names. Returns the new id. */
    public function create(array $data): int
    {
        return $this->insertRow($data);
    }

    /** Update one medicine. The primary key column is medicine_id, not id. */
    public function update(int $id, array $data): int
    {
        return $this->updateRow($id, $data, null, 'medicine_id');
    }

    /**
     * Soft delete / undo: set the status to Active or Inactive.
     * The row is never removed, because batches, orders and prescriptions
     * point at it.
     */
    public function setStatus(int $id, string $status): int
    {
        return $this->exec(
            'UPDATE medicines SET status = :status WHERE medicine_id = :id',
            ['status' => $status, 'id' => $id]
        );
    }
}
