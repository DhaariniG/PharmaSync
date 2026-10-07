<?php
/**
 * InventoryStockRequest - the `stock_requests` table, seen by the Inventory
 * Manager. Owner: Inventory Manager.
 *
 * A customer asks to be told when an out-of-stock medicine is back
 * ("Notify me"). The Inventory Manager marks the request Resolved once
 * stock has arrived; that also puts a message in the customer's
 * notifications. (Customers create requests in the Customer module.)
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
     * sellable stock right now (InventoryBatch::SELLABLE).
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
                        AND ' . InventoryBatch::SELLABLE . ') AS stock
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
     * transaction. Returns false if it was not Pending any more.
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

            $this->exec(
                'UPDATE stock_requests
                    SET status = :resolved, resolved_at = NOW(), resolved_by = :user_id
                  WHERE stock_request_id = :id',
                ['resolved' => Status::REQUEST_RESOLVED, 'user_id' => $userId, 'id' => $id]
            );

            $this->insertRow([
                'user_id'     => $request['customer_id'],
                'medicine_id' => $request['medicine_id'],
                'title'       => 'Back in stock',
                'message'     => $request['medicine_name'] . ' is back in stock.',
            ], 'notifications');

            $db->commit();
            return true;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
