<?php
/**
 * InventoryBatch - the `stock_batches` table. Owner: Inventory Manager.
 *
 * THE RULE FOR SELLABLE STOCK lives here, once:
 *   a batch counts only if  status = 'Available'
 *                      AND  quantity > 0
 *                      AND  expiry_date >= today + N days
 * N is the Admin setting min_shelf_life_days. Every query that shows a stock
 * number pastes InventoryBatch::sellableSql() into its WHERE / JOIN clause
 * (with the batch table aliased as "b"), so the rule can never differ
 * between two screens.
 *
 * Every change to a batch quantity also writes one stock_changes row, in
 * the same database transaction, so the stock log always matches.
 */
class InventoryBatch extends Model
{
    protected string $table = 'stock_batches';

    /** Used if the setting is missing or holds something invalid. */
    public const DEFAULT_MIN_SHELF_LIFE_DAYS = 7;

    /** The setting, kept for this one request: a page may use the rule many times. */
    private static ?int $minShelfLifeDays = null;

    /** Rows per page on the Stock & Batches list. */
    public const PER_PAGE = 10;

    /* ==================================================================
     * The sellable rule
     * ================================================================== */

    /** How many days must be left before expiry for a batch to be sold. */
    public static function minShelfLifeDays(): int
    {
        if (self::$minShelfLifeDays === null) {
            self::$minShelfLifeDays = (new SystemSetting())->getInt(
                SystemSetting::MIN_SHELF_LIFE_DAYS,
                self::DEFAULT_MIN_SHELF_LIFE_DAYS
            );
        }
        return self::$minShelfLifeDays;
    }

    /**
     * SQL condition for a sellable batch. The batch table must be aliased b.
     * The number of days comes from minShelfLifeDays(), which always returns
     * an int, never raw input, so it is safe to paste into a query.
     */
    public static function sellableSql(): string
    {
        return "b.status = '" . Status::BATCH_AVAILABLE . "'"
             . ' AND b.quantity > 0'
             . ' AND b.expiry_date >= CURDATE() + INTERVAL ' . self::minShelfLifeDays() . ' DAY';
    }

    /**
     * Sellable stock of the medicine aliased "m", as one SQL sub-select:
     *   SELECT ..., InventoryBatch::medicineStockSql() . ' AS stock FROM medicines m ...
     * Used by every screen that shows "how many can we sell", so they all
     * count stock the same way (the sellableSql() rule above).
     */
    public static function medicineStockSql(): string
    {
        return '(SELECT COALESCE(SUM(b.quantity), 0)
                   FROM stock_batches b
                  WHERE b.medicine_id = m.medicine_id
                    AND ' . self::sellableSql() . ')';
    }

    /**
     * SQL condition for stock that needs action: units on the shelf that
     * are past expiry or have fewer than N days left. Batch table aliased b.
     */
    public static function unsellableSql(): string
    {
        return 'b.quantity > 0'
             . ' AND b.expiry_date < CURDATE() + INTERVAL ' . self::minShelfLifeDays() . ' DAY';
    }

    /** Unsellable units of the medicine aliased "m", as one SQL sub-select. */
    public static function medicineUnsellableSql(): string
    {
        return '(SELECT COALESCE(SUM(b.quantity), 0)
                   FROM stock_batches b
                  WHERE b.medicine_id = m.medicine_id
                    AND ' . self::unsellableSql() . ')';
    }

    /* ==================================================================
     * Keeping statuses honest
     * ================================================================== */

    /**
     * Fix batch statuses that time has made wrong. Called at the start of
     * every Inventory Manager stock page.
     *   - quantity 0                     -> Depleted
     *   - Available but past its expiry  -> Expired
     * (Depleted first: an empty expired batch has nothing left at risk.)
     * Expired follows the real date only. A batch inside the minimum shelf
     * life is not sellable but has not expired, so its status stays Available.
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

    /**
     * In-date batches that expire within the near-expiry window (Admin
     * setting). This is a warning about real dates, so it does not use the
     * sellable rule: a batch with 3 days left must still be counted here.
     */
    public function countExpiringSoon(): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM stock_batches b
              WHERE b.status = :available
                AND b.quantity > 0
                AND b.expiry_date >= CURDATE()
                AND b.expiry_date <= CURDATE() + INTERVAL :days DAY',
            ['available' => Status::BATCH_AVAILABLE, 'days' => (new SystemSetting())->nearExpiryDays()]
        );
    }

    /** Total units of all sellable batches (dashboard). */
    public function sellableQuantity(): int
    {
        return (int) $this->fetchValue(
            'SELECT COALESCE(SUM(b.quantity), 0) FROM stock_batches b WHERE ' . self::sellableSql()
        );
    }

    /** Total units that are past expiry or too close to it (dashboard). */
    public function unsellableQuantity(): int
    {
        return (int) $this->fetchValue(
            'SELECT COALESCE(SUM(b.quantity), 0) FROM stock_batches b WHERE ' . self::unsellableSql()
        );
    }

    /** How many batches hold unsellable units (dashboard). */
    public function countUnsellable(): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM stock_batches b WHERE ' . self::unsellableSql()
        );
    }

    /** The batches behind those numbers, for the "Unsellable, action needed" section. */
    public function unsellableBatches(): array
    {
        return $this->fetchAll(
            'SELECT b.batch_id, b.batch_number, b.expiry_date, b.quantity, m.name AS medicine_name,
                    DATEDIFF(b.expiry_date, CURDATE()) AS days_left
               FROM stock_batches b
               JOIN medicines m ON m.medicine_id = b.medicine_id
              WHERE ' . self::unsellableSql() . '
              ORDER BY b.expiry_date, m.name'
        );
    }

    /**
     * Units of a medicine that are in date but inside the minimum shelf
     * life. It tells a real shortage apart from "stock too close to expiry".
     */
    public function tooCloseToExpiryQuantity(int $medicineId): int
    {
        return (int) $this->fetchValue(
            'SELECT COALESCE(SUM(b.quantity), 0) FROM stock_batches b
              WHERE b.medicine_id = :medicine
                AND b.status = :available
                AND b.expiry_date >= CURDATE()
                AND ' . self::unsellableSql(),
            ['medicine' => $medicineId, 'available' => Status::BATCH_AVAILABLE]
        );
    }

    /* ==================================================================
     * FEFO: First Expiry, First Out (online preparing and the POS)
     * ================================================================== */

    /**
     * The sellable batches of a medicine, earliest expiry first, LOCKED until
     * the caller's transaction ends, so nobody else can take the same units
     * between our check and our update. Must run inside a transaction.
     */
    public function lockSellableBatches(int $medicineId): array
    {
        return $this->fetchAll(
            'SELECT b.batch_id, b.quantity, b.status
               FROM stock_batches b
              WHERE b.medicine_id = :medicine AND ' . self::sellableSql() . '
              ORDER BY b.expiry_date ASC, b.batch_id ASC
              FOR UPDATE',
            ['medicine' => $medicineId]
        );
    }

    /** Recheck the FEFO allocation when the medicines leave the pharmacy
     *  (delivery dispatch or pickup handover), in that transaction.
     *  Quantity was already deducted at preparation, so a depleted batch is valid
     *  if the order owns the allocated units and its expiry is still acceptable.
     *  $step names the step in the messages ('Dispatch' or 'Handover').
     */
    public function requireDispatchStock(int $orderId, string $step = 'Dispatch'): void
    {
        if (!$this->db()->inTransaction()) throw new LogicException($step . ' transaction required.');
        $lines = $this->fetchAll('SELECT item_id, medicine_id, batch_id, quantity FROM online_order_items WHERE order_id = :id ORDER BY batch_id, item_id FOR UPDATE', ['id' => $orderId]);
        if (!$lines) throw new RuntimeException($step . ' blocked: no allocated medicines. Ask the pharmacist to review the order.');
        $required = [];
        foreach ($lines as $line) {
            if (!$line['batch_id'] || (int) $line['quantity'] <= 0) throw new RuntimeException($step . ' blocked: medicine stock was not allocated.');
            $batchId = (int) $line['batch_id'];
            $batch = $this->fetchOne('SELECT batch_id, medicine_id, quantity, expiry_date, status FROM stock_batches WHERE batch_id = :id FOR UPDATE', ['id' => $batchId]);
            if (!$batch || (int) $batch['medicine_id'] !== (int) $line['medicine_id'] || !self::dispatchBatchValid($batch, date('Y-m-d', strtotime('+' . self::minShelfLifeDays() . ' days')))) {
                throw new RuntimeException($step . ' blocked: an allocated batch no longer meets the shelf-life or stock requirements. The pharmacist must return the packed medicines and pick them again.');
            }
            $required[$batchId] = ($required[$batchId] ?? 0) + (int) $line['quantity'];
        }
        foreach ($required as $batchId => $quantity) {
            // Net stock issued to this order (negative quantity = stock out).
            $changes = $this->fetchAll('SELECT quantity FROM stock_changes WHERE reference_type = :type AND reference_id = :id AND batch_id = :batch FOR UPDATE', ['type' => Status::REF_ONLINE_ORDER, 'id' => $orderId, 'batch' => $batchId]);
            if (!self::dispatchAllocationValid($quantity, $changes)) throw new RuntimeException($step . ' blocked: allocated stock does not match the stock ledger. Ask the pharmacist to review the order.');
        }
    }

    public static function dispatchBatchValid(array $batch, string $minimumExpiry): bool
    {
        return in_array($batch['status'], [Status::BATCH_AVAILABLE, Status::BATCH_DEPLETED], true)
            && $batch['expiry_date'] >= $minimumExpiry;
    }

    public static function dispatchAllocationValid(int $quantity, array $changes): bool
    {
        return $quantity > 0 && -array_sum(array_map('intval', array_column($changes, 'quantity'))) === $quantity;
    }

    /**
     * Take $quantity units from locked batches, in the order given (from
     * lockSellableBatches). Each batch goes down, becomes Depleted at 0 and
     * gets one stock_changes row. The caller has already checked there is
     * enough. Returns [['batch_id' => ..., 'quantity' => ...], ...], so the
     * caller can write its own order rows, one per batch.
     */
    public function takeFefo(array $batches, int $quantity, int $userId, string $referenceType, int $referenceId, string $note): array
    {
        $taken     = [];
        $remaining = $quantity;

        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }
            $take   = min($remaining, (int) $batch['quantity']);
            $newQty = (int) $batch['quantity'] - $take;

            $this->exec(
                'UPDATE stock_batches SET quantity = :qty, status = :status WHERE batch_id = :id',
                [
                    'qty'    => $newQty,
                    'status' => $newQty === 0 ? Status::BATCH_DEPLETED : $batch['status'],
                    'id'     => (int) $batch['batch_id'],
                ]
            );

            // The stock log: one row per batch, negative = out.
            $this->insertRow([
                'batch_id'       => (int) $batch['batch_id'],
                'user_id'        => $userId,
                'change_type'    => Status::CHANGE_SALE,
                'quantity'       => -$take,
                'reference_id'   => $referenceId,
                'reference_type' => $referenceType,
                'notes'          => $note,
            ], 'stock_changes');

            $taken[]    = ['batch_id' => (int) $batch['batch_id'], 'quantity' => $take];
            $remaining -= $take;
        }

        return $taken;
    }

    /**
     * Undo the FEFO allocation of an online order, inside the caller's
     * transaction (used when the pharmacy re-picks or cancels a packed
     * order, and when a parcel is damaged on the way). Every allocated line
     * loses its batch, and each unit gets a Return row for the order, so the
     * order's own ledger adds up to zero and it can be picked again later.
     *
     *   $damaged = false  the medicines go back on the shelf: the batch goes
     *                     up again (a Depleted batch becomes Available, or
     *                     Expired if its date has passed).
     *   $damaged = true   the medicines are destroyed: the Return row is
     *                     matched by an Adjustment row of the same size, so
     *                     the batch quantity does not change.
     * Returns how many units were released.
     */
    public function releaseOrderAllocation(int $orderId, int $userId, bool $damaged, string $note): int
    {
        if (!$this->db()->inTransaction()) {
            throw new LogicException('releaseOrderAllocation() needs an open transaction.');
        }
        $lines = $this->fetchAll(
            'SELECT item_id, batch_id, quantity FROM online_order_items
              WHERE order_id = :id AND batch_id IS NOT NULL
              ORDER BY item_id FOR UPDATE',
            ['id' => $orderId]
        );

        $units = 0;
        foreach ($lines as $line) {
            $batchId  = (int) $line['batch_id'];
            $quantity = (int) $line['quantity'];
            $this->fetchOne('SELECT batch_id FROM stock_batches WHERE batch_id = :id FOR UPDATE', ['id' => $batchId]);

            $this->insertRow([
                'batch_id'       => $batchId,
                'user_id'        => $userId,
                'change_type'    => Status::CHANGE_RETURN,
                'quantity'       => $quantity,
                'reference_id'   => $orderId,
                'reference_type' => Status::REF_ONLINE_ORDER,
                'notes'          => $note,
            ], 'stock_changes');

            if ($damaged) {
                $this->insertRow([
                    'batch_id'    => $batchId,
                    'user_id'     => $userId,
                    'change_type' => Status::CHANGE_ADJUSTMENT,
                    'quantity'    => -$quantity,
                    'notes'       => 'Written off (damaged): ' . $note,
                ], 'stock_changes');
            } else {
                $this->exec(
                    'UPDATE stock_batches
                        SET quantity = quantity + :qty,
                            status = IF(status = :depleted, IF(expiry_date < CURDATE(), :expired, :available), status)
                      WHERE batch_id = :id',
                    [
                        'qty'       => $quantity,
                        'depleted'  => Status::BATCH_DEPLETED,
                        'expired'   => Status::BATCH_EXPIRED,
                        'available' => Status::BATCH_AVAILABLE,
                        'id'        => $batchId,
                    ]
                );
            }

            $this->exec('UPDATE online_order_items SET batch_id = NULL WHERE item_id = :item', ['item' => (int) $line['item_id']]);
            $units += $quantity;
        }

        $this->mergeUnallocatedLines($orderId);
        return $units;
    }

    /**
     * Preparing split a line into one row per batch. Once released, join the
     * rows of each medicine back into ONE row, because "Start preparing"
     * plans each row on its own: two rows of the same medicine would both
     * plan on the same batch units (the POS refuses this for the same reason).
     */
    private function mergeUnallocatedLines(int $orderId): void
    {
        $rows = $this->fetchAll(
            'SELECT item_id, medicine_id, quantity, unit_price FROM online_order_items
              WHERE order_id = :id AND batch_id IS NULL
              ORDER BY medicine_id, item_id',
            ['id' => $orderId]
        );

        $keep = [];   // medicine_id => the first row, with the running total
        foreach ($rows as $row) {
            $medicineId = (int) $row['medicine_id'];
            if (!isset($keep[$medicineId])) {
                $keep[$medicineId] = ['item_id' => (int) $row['item_id'], 'quantity' => (int) $row['quantity'], 'unit_price' => (float) $row['unit_price']];
                continue;
            }
            $keep[$medicineId]['quantity'] += (int) $row['quantity'];
            $this->exec('DELETE FROM online_order_items WHERE item_id = :item', ['item' => (int) $row['item_id']]);
        }

        foreach ($keep as $line) {
            $this->exec(
                'UPDATE online_order_items SET quantity = :qty, subtotal = :subtotal WHERE item_id = :item',
                ['qty' => $line['quantity'], 'subtotal' => round($line['quantity'] * $line['unit_price'], 2), 'item' => $line['item_id']]
            );
        }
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
