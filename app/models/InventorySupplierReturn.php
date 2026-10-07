<?php
/**
 * InventorySupplierReturn - the `supplier_returns` table. Owner: Inventory Manager.
 *
 * Damaged or expired stock sent back to the supplier who delivered it.
 * Saving a return is ONE transaction that also reduces the batch and writes
 * a stock_changes row (Return, negative quantity, reference = this return),
 * so the stock log always matches the shelf.
 */
class InventorySupplierReturn extends Model
{
    protected string $table = 'supplier_returns';

    /** Rows per page on the returns list. */
    public const PER_PAGE = 10;

    /** $filters keys: supplier_id, reason. */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['supplier_id'])) {
            $where[] = 'r.supplier_id = :supplier_id';
            $params['supplier_id'] = (int) $filters['supplier_id'];
        }
        if (!empty($filters['reason'])) {
            $where[] = 'r.reason = :reason';
            $params['reason'] = $filters['reason'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of past returns, newest first. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            'SELECT r.*, s.name AS supplier_name, b.batch_number, m.name AS medicine_name,
                    u.full_name AS created_by_name
               FROM supplier_returns r
               JOIN suppliers s     ON s.supplier_id = r.supplier_id
               JOIN stock_batches b ON b.batch_id = r.batch_id
               JOIN medicines m     ON m.medicine_id = b.medicine_id
               JOIN users u         ON u.user_id = r.created_by'
            . $where .
            ' ORDER BY r.returned_at DESC, r.supplier_return_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM supplier_returns r' . $where, $params);
    }

    /** Batches that still hold stock (any status), for the return form. */
    public function returnableBatches(): array
    {
        return $this->fetchAll(
            'SELECT b.batch_id, b.batch_number, b.quantity, b.expiry_date, b.status,
                    m.name AS medicine_name, s.name AS supplier_name
               FROM stock_batches b
               JOIN medicines m ON m.medicine_id = b.medicine_id
               JOIN suppliers s ON s.supplier_id = b.supplier_id
              WHERE b.quantity > 0
              ORDER BY m.name, b.expiry_date'
        );
    }

    /**
     * Send $quantity units of a batch back to its supplier.
     * Returns the new supplier_return_id.
     * Throws RuntimeException (message for the user) if the batch does not
     * have that many units; any other error rolls back and is re-thrown.
     */
    public function create(int $batchId, int $quantity, string $reason, string $notes, int $userId): int
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            // Lock the batch row so its quantity cannot change under us.
            $batch = $this->fetchOne(
                'SELECT batch_id, supplier_id, batch_number, quantity FROM stock_batches
                  WHERE batch_id = :id FOR UPDATE',
                ['id' => $batchId]
            );

            if (!$batch) {
                throw new RuntimeException('That batch no longer exists.');
            }
            if ($quantity > (int) $batch['quantity']) {
                throw new RuntimeException('You cannot return ' . $quantity . ' units: batch '
                    . $batch['batch_number'] . ' only has ' . (int) $batch['quantity'] . '.');
            }

            $returnId = $this->insertRow([
                'supplier_id' => $batch['supplier_id'],   // back to whoever delivered it
                'batch_id'    => $batchId,
                'quantity'    => $quantity,
                'reason'      => $reason,
                'notes'       => $notes !== '' ? $notes : null,
                'created_by'  => $userId,
            ]);

            $this->exec(
                'UPDATE stock_batches SET quantity = quantity - :qty WHERE batch_id = :id',
                ['qty' => $quantity, 'id' => $batchId]
            );

            $this->insertRow([
                'batch_id'       => $batchId,
                'user_id'        => $userId,
                'change_type'    => Status::CHANGE_RETURN,
                'quantity'       => -$quantity,
                'reference_id'   => $returnId,
                'reference_type' => Status::REF_SUPPLIER_RETURN,
                'notes'          => 'Returned to supplier (' . $reason . ')' . ($notes !== '' ? ': ' . $notes : ''),
            ], 'stock_changes');

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        // An emptied batch becomes Depleted.
        (new InventoryBatch())->refreshStatuses();

        return $returnId;
    }
}
