<?php
/**
 * CustomerMedicine - medicines as the customer shop shows them.
 * Owner: Customer module. Read-only: only the Inventory Manager creates or
 * changes medicines (InventoryMedicine).
 *
 * Tables: medicines, medicine_categories, stock_batches (for stock),
 * online_order_items / physical_order_items (for best sellers).
 *
 * Rules:
 *   - Customers only ever see ACTIVE medicines.
 *   - Stock = sellable stock, using InventoryBatch::SELLABLE, the same
 *     rule as every Inventory Manager screen (not a copy of it).
 *   - The price is medicines.unit_price (SPEC decision 16).
 *
 * Rows come back with the schema's own column names (medicine_id,
 * unit_price, requires_prescription, ...) plus category_name and stock.
 */
class CustomerMedicine extends Model
{
    protected string $table = 'medicines';

    /** Medicines per catalog page. */
    public const PER_PAGE = 12;

    /** Allowed values for the catalog's sort and type filters. */
    public const SORTS = ['name', 'price_asc', 'price_desc'];
    public const TYPES = ['otc', 'rx'];

    /** How far back "top selling" looks. */
    public const TOP_SELLING_DAYS = 90;

    /**
     * Sellable stock of medicine "m", as a column you can SELECT.
     * A subquery (not a JOIN + GROUP BY) so it can also be used in WHERE.
     * Public so CustomerCart can reuse it (the medicine table must be "m").
     */
    public const STOCK_SQL = '(SELECT COALESCE(SUM(b.quantity), 0)
                                  FROM stock_batches b
                                 WHERE b.medicine_id = m.medicine_id
                                   AND ' . InventoryBatch::SELLABLE . ')';

    /** The columns every list on the shop needs. */
    private const SELECT_SQL = 'SELECT m.medicine_id, m.category_id, m.name, m.generic_name,
                                       m.description, m.unit_price, m.requires_prescription,
                                       m.image, m.status, c.category_name,
                                       ' . self::STOCK_SQL . ' AS stock
                                  FROM medicines m
                                  JOIN medicine_categories c ON c.category_id = m.category_id';

    /* ==================================================================
     * Categories
     * ================================================================== */

    /** Every category as [category_id => category_name], by name. */
    public function categories(): array
    {
        $rows = $this->fetchAll(
            'SELECT category_id, category_name FROM medicine_categories ORDER BY category_name'
        );

        $list = [];
        foreach ($rows as $row) {
            $list[(int) $row['category_id']] = $row['category_name'];
        }
        return $list;
    }

    /**
     * How many medicines each category has for the current filters
     * (everything except the category itself), so the numbers beside the
     * category links match what clicking them shows. [category_id => count]
     */
    public function categoryCounts(array $filters): array
    {
        $filters['category'] = null;
        [$where, $params] = $this->listWhere($filters);

        $rows = $this->fetchAll(
            'SELECT m.category_id, COUNT(*) AS total FROM medicines m' . $where . ' GROUP BY m.category_id',
            $params
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['category_id']] = (int) $row['total'];
        }
        return $counts;
    }

    /* ==================================================================
     * Catalog and search (filters + sort + paging)
     * ================================================================== */

    /**
     * WHERE clause + parameters for the catalog filters. Shared by list(),
     * count() and categoryCounts() so they always agree.
     * $filters keys: q, category, type ('otc' / 'rx'), in_stock (bool).
     */
    private function listWhere(array $filters): array
    {
        $where  = ['m.status = :active'];
        $params = ['active' => Status::MEDICINE_ACTIVE];

        if (($filters['q'] ?? '') !== '') {
            // Two placeholders: real prepared statements cannot reuse one name.
            $where[] = '(m.name LIKE :q1 OR m.generic_name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['category'])) {
            $where[] = 'm.category_id = :category';
            $params['category'] = (int) $filters['category'];
        }
        if (($filters['type'] ?? '') === 'otc') {
            $where[] = 'm.requires_prescription = 0';
        }
        if (($filters['type'] ?? '') === 'rx') {
            $where[] = 'm.requires_prescription = 1';
        }
        if (!empty($filters['in_stock'])) {
            $where[] = self::STOCK_SQL . ' > 0';
        }

        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    /** ORDER BY for a sort name. Only fixed strings, never user text. */
    private function orderBy(string $sort): string
    {
        if ($sort === 'price_asc') {
            return ' ORDER BY m.unit_price, m.name';
        }
        if ($sort === 'price_desc') {
            return ' ORDER BY m.unit_price DESC, m.name';
        }
        return ' ORDER BY m.name';
    }

    /** One page of Active medicines matching the filters. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        // LIMIT/OFFSET are cast to int, so gluing them into the SQL is safe.
        return $this->fetchAll(
            self::SELECT_SQL . $where . $this->orderBy($filters['sort'] ?? 'name')
            . ' LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    /** How many medicines match the filters (for the page count). */
    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM medicines m' . $where, $params);
    }

    /* ==================================================================
     * One medicine
     * ================================================================== */

    /** One ACTIVE medicine with its category and stock, or null. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            self::SELECT_SQL . ' WHERE m.medicine_id = :id AND m.status = :active',
            ['id' => $id, 'active' => Status::MEDICINE_ACTIVE]
        );
    }

    /**
     * Alternates: other Active medicines with the SAME generic name (same
     * active ingredient) that are in stock right now.
     */
    public function alternatesFor(int $id): array
    {
        return $this->fetchAll(
            self::SELECT_SQL . '
              WHERE m.status = :active
                AND m.medicine_id <> :id
                AND m.generic_name = (SELECT generic_name FROM medicines WHERE medicine_id = :same_id)
                AND ' . self::STOCK_SQL . ' > 0
              ORDER BY m.unit_price, m.name',
            ['active' => Status::MEDICINE_ACTIVE, 'id' => $id, 'same_id' => $id]
        );
    }

    /** A few other Active medicines from the same category. */
    public function related(int $categoryId, int $excludeId, int $limit = 4): array
    {
        return $this->fetchAll(
            self::SELECT_SQL . '
              WHERE m.status = :active AND m.category_id = :category AND m.medicine_id <> :id
              ORDER BY m.name
              LIMIT ' . max(0, $limit),
            ['active' => Status::MEDICINE_ACTIVE, 'category' => $categoryId, 'id' => $excludeId]
        );
    }

    /* ==================================================================
     * Home page lists
     * ================================================================== */

    /**
     * Top selling: most UNITS sold in the last 90 days.
     *   online sales  = items of orders that were Delivered or Completed
     *   counter sales = POS items, except sales that were refunded/cancelled
     *                   (PhysicalSale marks those with payment Refunded)
     * If nothing was sold in that window (a new shop, or demo data), we
     * fall back to the newest Active medicines so the section is not empty.
     */
    public function topSelling(int $limit = 4): array
    {
        $rows = $this->fetchAll(
            self::SELECT_SQL . '
               JOIN (SELECT sold.medicine_id, SUM(sold.quantity) AS units_sold
                       FROM (SELECT oi.medicine_id, oi.quantity
                               FROM online_order_items oi
                               JOIN online_orders o ON o.order_id = oi.order_id
                              WHERE o.status IN (:delivered, :completed)
                                AND o.created_at >= CURDATE() - INTERVAL ' . self::TOP_SELLING_DAYS . ' DAY
                             UNION ALL
                             SELECT pi.medicine_id, pi.quantity
                               FROM physical_order_items pi
                               JOIN physical_orders po ON po.order_id = pi.order_id
                          LEFT JOIN payments p ON p.physical_order_id = po.order_id
                              WHERE po.sale_date >= CURDATE() - INTERVAL ' . self::TOP_SELLING_DAYS . ' DAY
                                AND (p.payment_status IS NULL OR p.payment_status <> :refunded)
                            ) AS sold
                      GROUP BY sold.medicine_id
                    ) AS t ON t.medicine_id = m.medicine_id
              WHERE m.status = :active
              ORDER BY t.units_sold DESC, m.name
              LIMIT ' . max(0, $limit),
            [
                'delivered' => Status::ORDER_DELIVERED,
                'completed' => Status::ORDER_COMPLETED,
                'refunded'  => Status::PAYMENT_REFUNDED,
                'active'    => Status::MEDICINE_ACTIVE,
            ]
        );

        // Fallback: no sales in the window, so show the newest medicines.
        return $rows ?: $this->newest($limit);
    }

    /**
     * Popular: in the most orders of all time (online orders that were not
     * Cancelled or Rejected, plus counter sales that were not refunded).
     * Counts ORDERS, not units, so one big order does not win on its own.
     * Same fallback as topSelling().
     */
    public function popular(int $limit = 4): array
    {
        $rows = $this->fetchAll(
            self::SELECT_SQL . '
               JOIN (SELECT orders.medicine_id, COUNT(*) AS order_count
                       FROM (SELECT DISTINCT oi.order_id, oi.medicine_id
                               FROM online_order_items oi
                               JOIN online_orders o ON o.order_id = oi.order_id
                              WHERE o.status NOT IN (:cancelled, :rejected)
                             UNION ALL
                             SELECT DISTINCT pi.order_id, pi.medicine_id
                               FROM physical_order_items pi
                          LEFT JOIN payments p ON p.physical_order_id = pi.order_id
                              WHERE p.payment_status IS NULL OR p.payment_status <> :refunded
                            ) AS orders
                      GROUP BY orders.medicine_id
                    ) AS t ON t.medicine_id = m.medicine_id
              WHERE m.status = :active
              ORDER BY t.order_count DESC, m.name
              LIMIT ' . max(0, $limit),
            [
                'cancelled' => Status::ORDER_CANCELLED,
                'rejected'  => Status::ORDER_REJECTED,
                'refunded'  => Status::PAYMENT_REFUNDED,
                'active'    => Status::MEDICINE_ACTIVE,
            ]
        );

        return $rows ?: $this->newest($limit);
    }

    /** Available: Active medicines that are in stock now, by name. */
    public function available(int $limit = 4): array
    {
        return $this->fetchAll(
            self::SELECT_SQL . '
              WHERE m.status = :active AND ' . self::STOCK_SQL . ' > 0
              ORDER BY m.name
              LIMIT ' . max(0, $limit),
            ['active' => Status::MEDICINE_ACTIVE]
        );
    }

    /** The most recently added Active medicines (fallback for the lists above). */
    private function newest(int $limit): array
    {
        return $this->fetchAll(
            self::SELECT_SQL . '
              WHERE m.status = :active
              ORDER BY m.created_at DESC, m.medicine_id DESC
              LIMIT ' . max(0, $limit),
            ['active' => Status::MEDICINE_ACTIVE]
        );
    }

    /* ==================================================================
     * Search suggestions
     * ================================================================== */

    /**
     * Id, name and generic name of every Active medicine. The page embeds
     * this as JSON and search-suggest.js filters it while the customer
     * types (no extra request to the server).
     */
    public function suggestionList(): array
    {
        return $this->fetchAll(
            'SELECT medicine_id, name, generic_name
               FROM medicines
              WHERE status = :active
              ORDER BY name',
            ['active' => Status::MEDICINE_ACTIVE]
        );
    }

    /* ==================================================================
     * Helpers still used by the session-based checkout, order and
     * prescription screens until Steps 4B / 4C rebuild them.
     * ================================================================== */

    /**
     * 'pack' for 1, 'packs' otherwise. The schema has no pack-size columns,
     * so a cart or order quantity simply counts packs.
     */
    public static function unitName(array $row, int $qty = 1): string
    {
        return $qty === 1 ? 'pack' : 'packs';
    }

    /** "2 packs" - how the older screens show a quantity. */
    public static function quantityLabel(array $row, int $qty): string
    {
        return $qty . ' ' . self::unitName($row, $qty);
    }

    /**
     * The patient's allergies that this medicine may trigger: an allergy
     * that names the medicine's generic name (or the other way round), as
     * whole words. A warning only; the pharmacist still reviews the order.
     */
    public static function allergyMatches(array $medicine, array $allergies): array
    {
        $generic = strtolower(trim((string) ($medicine['generic_name'] ?? '')));
        if ($generic === '') {
            return [];
        }

        $matches = [];
        foreach ($allergies as $allergy) {
            $allergy = strtolower(trim((string) $allergy));
            if (mb_strlen($allergy) < 3) {
                continue;
            }
            $allergyHasGeneric = preg_match('/\b' . preg_quote($generic, '/') . '\b/', $allergy);
            $genericHasAllergy = preg_match('/\b' . preg_quote($allergy, '/') . '\b/', $generic);
            if ($allergyHasGeneric || $genericHasAllergy) {
                $matches[] = $allergy;
            }
        }
        return $matches;
    }
}
