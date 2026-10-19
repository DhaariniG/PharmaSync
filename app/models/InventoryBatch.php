<?php
/**
 * InventoryBatch - the `stock_batches` table. Owner: Inventory Manager.
 *
 * THE RULE FOR SELLABLE STOCK lives here, once:
 *   a batch counts only if  status = 'Available'
 *                      AND  expiry_date >= today
 *                      AND  quantity > 0
 * Every query that shows a stock number pastes InventoryBatch::SELLABLE
 * into its WHERE / JOIN clause (with the batch table aliased as "b"), so
 * the rule can never differ between two screens.
 *
 * Every change to a batch quantity also writes one stock_changes row, in
 * the same database transaction, so the stock log always matches.
 */
class InventoryBatch extends Model
{
    protected string $table = 'stock_batches';

    /**
     * SQL condition for a sellable batch. The batch table must be aliased b.
     * It holds no user input (only a fixed status word), so it is safe to
     * paste into a query.
     */
    public const SELLABLE = "b.status = '" . Status::BATCH_AVAILABLE . "'"
                          . " AND b.expiry_date >= CURDATE()"
                          . " AND b.quantity > 0";

    /**
     * Sellable stock of the medicine aliased "m", as one SQL sub-select:
     *   SELECT ..., InventoryBatch::MEDICINE_STOCK_SQL . ' AS stock FROM medicines m ...
     * Used by every screen that shows "how many can we sell", so they all
     * count stock the same way (the SELLABLE rule above).
     */
    public const MEDICINE_STOCK_SQL = '(SELECT COALESCE(SUM(b.quantity), 0)
                                  FROM stock_batches b
                                 WHERE b.medicine_id = m.medicine_id
                                   AND ' . self::SELLABLE . ')';

    /** Rows per page on the Stock & Batches list. */
    public const PER_PAGE = 10;

    /* ==================================================================
     * Keeping statuses honest
     * ================================================================== */

    /**
     * Fix batch statuses that time has made wrong. Called at the start of
     * every Inventory Manager stock page.
     *   - quantity 0                     -> Depleted
     *   - Available but past its expiry  -> Expired
     * (Depleted first: an empty expired batch has nothing left at risk.)
     */
    public function refreshStatuses(): void
    {
        $this->exec(
            'UPDATE stock_batches SET status = :depleted
              WHERE quantity = 0 AND status <> :depleted_again',
            ['depleted' => Status::BATCH_DEPLETED, 'depleted_again' => Status::BATCH_DEPLETED]
        );

        $this->exec(
            'UPDATE stock_batches SET status = :expired
              WHERE status = :available AND expiry_date < CURDATE()',
            ['expired' => Status::BATCH_EXPIRED, 'available' => Status::BATCH_AVAILABLE]
        );
    }

    /* ==================================================================
     * Stock & Batches list
     * ================================================================== */

    /**
     * WHERE clause + parameters for the list filters. Shared by list() and
     * count() so the page count always matches the rows shown.
     * $filters keys: medicine_id, status, expiring_days.
     */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['medicine_id'])) {
            $where[] = 'b.medicine_id = :medicine_id';
            $params['medicine_id'] = (int) $filters['medicine_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'b.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['expiring_days'])) {
            // Still in date, but expiring within N days.
            $where[] = 'b.expiry_date BETWEEN CURDATE() AND CURDATE() + INTERVAL :days DAY';
            $params['days'] = (int) $filters['expiring_days'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of batches, soonest expiry first. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        // LIMIT/OFFSET are cast to int, so gluing them into the SQL is safe.
        // days_left is negative once a batch has expired.
        return $this->fetchAll(
            'SELECT b.*, m.name AS medicine_name, s.name AS supplier_name,
                    DATEDIFF(b.expiry_date, CURDATE()) AS days_left
               FROM stock_batches b
               JOIN medicines m ON m.medicine_id = b.medicine_id
               JOIN suppliers s ON s.supplier_id = b.supplier_id'
            . $where .
            ' ORDER BY b.expiry_date, b.batch_id
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM stock_batches b' . $where, $params);
    }

    /** The three numbers at the top of Stock & Batches. */
    public function summary(): array
    {
        return [
            'total'    => (int) $this->fetchValue('SELECT COUNT(*) FROM stock_batches'),
            'expiring' => $this->countExpiringSoon(),
            'expired'  => (int) $this->fetchValue(
                'SELECT COUNT(*) FROM stock_batches b
                  WHERE b.expiry_date < CURDATE() AND b.quantity > 0'
            ),
        ];
    }

    /** Sellable batches that expire within the near-expiry window (Admin setting). */
    public function countExpiringSoon(): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM stock_batches b
              WHERE ' . self::SELLABLE . '
                AND b.expiry_date <= CURDATE() + INTERVAL :days DAY',
            ['days' => (new SystemSetting())->nearExpiryDays()]
        );
    }

    /** One batch with its medicine and supplier names, or null. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT b.*, m.name AS medicine_name, s.name AS supplier_name
               FROM stock_batches b
               JOIN medicines m ON m.medicine_id = b.medicine_id
               JOIN suppliers s ON s.supplier_id = b.supplier_id
              WHERE b.batch_id = :id',
            ['id' => $id]
        );
    }

    /** True if this medicine already has a batch with this number. */
    public function batchNumberExists(int $medicineId, string $batchNumber): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM stock_batches
              WHERE medicine_id = :medicine_id AND batch_number = :batch_number',
            ['medicine_id' => $medicineId, 'batch_number' => $batchNumber]
        ) > 0;
    }

    /* ==================================================================
     * Expiry alerts
     * ================================================================== */

    /**
     * Batches with stock still on the shelf that are expired or expire
     * within $days. days_left is negative for expired ones.
     * $filters keys: q (medicine name or batch number), state ('expired' or 'soon').
     */
    public function expiryAlerts(int $days, array $filters = []): array
    {
        $sql = 'SELECT b.batch_id, b.batch_number, b.expiry_date, b.quantity, b.status,
                       b.purchase_price, m.name AS medicine_name,
                       DATEDIFF(b.expiry_date, CURDATE()) AS days_left
                  FROM stock_batches b
                  JOIN medicines m ON m.medicine_id = b.medicine_id
                 WHERE b.quantity > 0
                   AND b.expiry_date <= CURDATE() + INTERVAL :days DAY';
        $params = ['days' => $days];

        if (($filters['state'] ?? '') === 'expired') {
            $sql .= ' AND b.expiry_date < CURDATE()';
        } elseif (($filters['state'] ?? '') === 'soon') {
            $sql .= ' AND b.expiry_date >= CURDATE()';
        }

        if (($filters['q'] ?? '') !== '') {
            $sql .= ' AND (m.name LIKE :q1 OR b.batch_number LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }

        return $this->fetchAll($sql . ' ORDER BY b.expiry_date, m.name', $params);
    }

    /* ==================================================================
     * Writes - each one is a single transaction
     * ================================================================== */

    /**
     * Add a new batch (stock received by hand, not through a purchase
     * order) and log it in stock_changes. Returns the new batch_id.
     * Throws on any database error; nothing is saved in that case.
     *
     * $data keys: medicine_id, supplier_id, batch_number, quantity,
     *             manufacture_date, expiry_date, purchase_price, selling_price
     */
    public function create(array $data, int $userId, string $notes): int
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $batchId = $this->insertRow([
                'medicine_id'      => $data['medicine_id'],
                'supplier_id'      => $data['supplier_id'],
                'batch_number'     => $data['batch_number'],
                'quantity'         => $data['quantity'],
                'initial_quantity' => $data['quantity'],
                'manufacture_date' => $data['manufacture_date'],
                'expiry_date'      => $data['expiry_date'],
                'purchase_price'   => $data['purchase_price'],
                'selling_price'    => $data['selling_price'],
                'received_date'    => date('Y-m-d'),
                'status'           => Status::BATCH_AVAILABLE,
            ]);

            // reference_type is NULL: this stock did not come from a PO,
            // an order or a return, so the reason text says what it was.
            $reason = 'Manual stock entry: new batch ' . $data['batch_number'] . ' received';
            if ($notes !== '') {
                $reason .= '. ' . $notes;
            }

            $this->insertRow([
                'batch_id'       => $batchId,
                'user_id'        => $userId,
                'change_type'    => Status::CHANGE_PURCHASE,
                'quantity'       => $data['quantity'],
                'reference_id'   => null,
                'reference_type' => null,
                'notes'          => $reason,
            ], 'stock_changes');

            $db->commit();
            return $batchId;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Correct a batch's quantity by $change units (+ adds, - removes).
     * Append-only: the batch is never deleted, the old number is never
     * lost - a stock_changes row with the reason records every correction.
     *
     * $type is a stock_changes.change_type: Adjustment (count correction)
     * or Expired (expired stock thrown away).
     * Returns the new quantity. Throws RuntimeException with a message for
     * the user if the change is not possible.
     */
    public function adjust(int $batchId, int $change, string $type, string $reason, int $userId): int
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            // FOR UPDATE locks the row until commit, so two people correcting
            // the same batch at once cannot both read the old quantity.
            $batch = $this->fetchOne(
                'SELECT batch_id, quantity, expiry_date FROM stock_batches
                  WHERE batch_id = :id FOR UPDATE',
                ['id' => $batchId]
            );

            if (!$batch) {
                throw new RuntimeException('That batch no longer exists.');
            }

            $newQuantity = (int) $batch['quantity'] + $change;
            if ($newQuantity < 0) {
                throw new RuntimeException('This would leave ' . $newQuantity
                    . ' units. The batch only has ' . (int) $batch['quantity'] . '.');
            }

            // The status follows the new quantity and the expiry date.
            if ($newQuantity === 0) {
                $status = Status::BATCH_DEPLETED;
            } elseif ($batch['expiry_date'] < date('Y-m-d')) {
                $status = Status::BATCH_EXPIRED;
            } else {
                $status = Status::BATCH_AVAILABLE;
            }

            $this->exec(
                'UPDATE stock_batches SET quantity = :quantity, status = :status WHERE batch_id = :id',
                ['quantity' => $newQuantity, 'status' => $status, 'id' => $batchId]
            );

            $this->insertRow([
                'batch_id'       => $batchId,
                'user_id'        => $userId,
                'change_type'    => $type,
                'quantity'       => $change,
                'reference_id'   => null,
                'reference_type' => null,
                'notes'          => $reason,
            ], 'stock_changes');

            $db->commit();
            return $newQuantity;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
