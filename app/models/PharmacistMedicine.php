<?php
/**
 * PharmacistMedicine - medicines as the Pharmacist sees them. READ ONLY:
 * only the Inventory Manager creates or changes medicines (SPEC 2.4).
 * Owner: Pharmacist module.
 *
 * Tables: medicines, medicine_categories, stock_batches (sellable stock
 * through InventoryBatch::sellableSql()).
 */
class PharmacistMedicine extends Model
{
    protected string $table = 'medicines';

    /** Rows per page on the Medicines screen. */
    public const PER_PAGE = 10;


    /**
     * Names of the in-stock Active alternates of medicine "m" (same generic
     * name), as one comma-separated text, or NULL when there are none.
     */
    private static function alternatesSql(): string
    {
        return '(SELECT GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR \', \')
                   FROM medicines a
                  WHERE a.generic_name = m.generic_name
                    AND a.medicine_id <> m.medicine_id
                    AND a.status = :alt_active
                    AND (SELECT COALESCE(SUM(b.quantity), 0) FROM stock_batches b
                          WHERE b.medicine_id = a.medicine_id AND ' . InventoryBatch::sellableSql() . ') > 0)';
    }

    /** Every category as [category_id => category_name]. */
    public function categories(): array
    {
        $list = [];
        foreach ($this->fetchAll('SELECT category_id, category_name FROM medicine_categories ORDER BY category_name') as $row) {
            $list[(int) $row['category_id']] = $row['category_name'];
        }
        return $list;
    }

    /** WHERE for the list. Active only. $filters: q, category, rx ('', 'rx', 'otc'), stock ('' or 'low'). */
    private function listWhere(array $filters): array
    {
        $where  = ['m.status = :active'];
        $params = ['active' => Status::MEDICINE_ACTIVE];

        if (($filters['q'] ?? '') !== '') {
            $where[] = '(m.name LIKE :q1 OR m.generic_name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['category'])) {
            $where[] = 'm.category_id = :category';
            $params['category'] = (int) $filters['category'];
        }
        if (($filters['rx'] ?? '') === 'rx') {
            $where[] = 'm.requires_prescription = 1';
        }
        if (($filters['rx'] ?? '') === 'otc') {
            $where[] = 'm.requires_prescription = 0';
        }
        if (($filters['stock'] ?? '') === 'low') {
            // Same rule as the dashboard's low-stock number.
            $where[] = InventoryBatch::medicineStockSql() . ' < m.reorder_level';
        }

        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    /** One page of Active medicines with stock, price and alternates. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);
        $params['alt_active'] = Status::MEDICINE_ACTIVE;

        return $this->fetchAll(
            'SELECT m.medicine_id, m.name, m.generic_name, m.unit_price, m.requires_prescription,
                    m.reorder_level, c.category_name,
                    ' . InventoryBatch::medicineStockSql() . ' AS stock,
                    ' . self::alternatesSql() . ' AS alternates
               FROM medicines m
               JOIN medicine_categories c ON c.category_id = m.category_id'
            . $where . '
              ORDER BY m.name
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM medicines m' . $where, $params);
    }

    /**
     * Every Active medicine for the picker on the prescription review page.
     * The strength is part of the name ("Amoxicillin 500mg"): the table has
     * no separate strength column.
     */
    public function pickerList(): array
    {
        return $this->fetchAll(
            'SELECT m.medicine_id, m.name, m.generic_name, m.requires_prescription,
                    ' . InventoryBatch::medicineStockSql() . ' AS stock
               FROM medicines m
              WHERE m.status = :active
              ORDER BY m.name',
            ['active' => Status::MEDICINE_ACTIVE]
        );
    }
}
