<?php
/**
 * InventoryStockRequest - the `stock_requests` table, seen by the Inventory
 * Manager. Owner: Inventory Manager.
 *
 * A customer asks to be told when an out-of-stock medicine is back
 * ("Notify me"). The Inventory Manager marks the request Resolved once
 * sellable stock has arrived; that also notifies the customer through the
 * shared Notification model. (Customers create requests in the Customer module.)
 */
class InventoryStockRequest extends Model
{
    protected string $table = 'stock_requests';

    /** Rows per page. */
    public const PER_PAGE = 10;

    /** $filters keys: status. */
    private function listWhere(array $filters): array
    {
        if (empty($filters['status'])) {
            return ['', []];
        }
        return [' WHERE r.status = :status', ['status' => $filters['status']]];
    }

    /**
     * One page of requests, oldest Pending first. stock = the medicine's
     * sellable stock right now (InventoryBatch::sellableSql()).
     */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);
        $params['pending'] = Status::REQUEST_PENDING;

        return $this->fetchAll(
            'SELECT r.*, m.name AS medicine_name, c.full_name AS customer_name,
                    resolver.full_name AS resolved_by_name,
                    (SELECT COALESCE(SUM(b.quantity), 0)
                       FROM stock_batches b
                      WHERE b.medicine_id = r.medicine_id
                        AND ' . InventoryBatch::sellableSql() . ') AS stock
               FROM stock_requests r
               JOIN medicines m      ON m.medicine_id = r.medicine_id
               JOIN users c          ON c.user_id = r.customer_id
          LEFT JOIN users resolver   ON resolver.user_id = r.resolved_by'
            . $where .
            ' ORDER BY (r.status = :pending) DESC, r.requested_at
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM stock_requests r' . $where, $params);
    }

    /** One request with the medicine name, or null. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT r.*, m.name AS medicine_name
               FROM stock_requests r
               JOIN medicines m ON m.medicine_id = r.medicine_id
              WHERE r.stock_request_id = :id',
            ['id' => $id]
        );
    }

    /**
     * Mark a Pending request Resolved and notify the customer, in ONE
     * transaction. Returns false if it was not Pending any more, so a second
     * click sends no second message. Throws RuntimeException if the medicine
     * has no sellable stock: the customer must not be told to order it yet.
     */
    public function resolve(int $id, int $userId): bool
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $request = $this->fetchOne(
                'SELECT r.stock_request_id, r.customer_id, r.medicine_id, r.status, m.name AS medicine_name
                   FROM stock_requests r
                   JOIN medicines m ON m.medicine_id = r.medicine_id
                  WHERE r.stock_request_id = :id FOR UPDATE',
                ['id' => $id]
            );

            if (!$request || $request['status'] !== Status::REQUEST_PENDING) {
                $db->rollBack();
                return false;
            }

            $stock = (int) $this->fetchValue(
                'SELECT ' . InventoryBatch::medicineStockSql() . ' FROM medicines m WHERE m.medicine_id = :id',
                ['id' => (int) $request['medicine_id']]
            );
            if ($stock < 1) {
                throw new RuntimeException('This medicine has no sellable stock yet, so the customer cannot be notified.');
            }

            $this->exec(
                'UPDATE stock_requests
                    SET status = :resolved, resolved_at = NOW(), resolved_by = :user_id
                  WHERE stock_request_id = :id',
                ['resolved' => Status::REQUEST_RESOLVED, 'user_id' => $userId, 'id' => $id]
            );

            // The medicine id keeps the "View the medicine" link on the customer's page.
            (new Notification())->sendToCustomer(
                (int) $request['customer_id'],
                'notify_orders',
                'Back in stock',
                $request['medicine_name'] . ' is back in stock. You can order it now.',
                (int) $request['medicine_id']
            );

            $db->commit();
            return true;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
