<?php
/**
 * InventoryPurchaseOrder - `purchase_orders` + `purchase_order_items`.
 * Owner: Inventory Manager.
 *
 * The life of a purchase order (SPEC section 6, rule 4):
 *   Inventory Manager raises it       -> Pending
 *   Admin approves or rejects it      -> Approved / Rejected   (Admin module)
 *   Inventory Manager receives stock  -> Received  (only from Approved)
 *   Inventory Manager cancels it      -> Cancelled (only from Pending)
 *
 * Every write that touches more than one table is one transaction.
 */
class InventoryPurchaseOrder extends Model
{
    protected string $table = 'purchase_orders';

    /** Rows per page on the Purchase Orders list. */
    public const PER_PAGE = 10;

    /** "PO-0005" - how a purchase order number is shown everywhere. */
    public static function number(int $purchaseId): string
    {
        return 'PO-' . str_pad((string) $purchaseId, 4, '0', STR_PAD_LEFT);
    }

    /* ==================================================================
     * Counts and list
     * ================================================================== */

    /** How many purchase orders have this status, e.g. Status::PO_PENDING. */
    public function countByStatus(string $status): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM purchase_orders WHERE status = :status',
            ['status' => $status]
        );
    }

    /** status => count for every PO status (0 when there are none). */
    public function countsByStatus(): array
    {
        $counts = array_fill_keys(Status::PO_STATUSES, 0);

        $rows = $this->fetchAll('SELECT status, COUNT(*) AS n FROM purchase_orders GROUP BY status');
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        return $counts;
    }

    /** $filters keys: status, supplier_id. */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'po.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['supplier_id'])) {
            $where[] = 'po.supplier_id = :supplier_id';
            $params['supplier_id'] = (int) $filters['supplier_id'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /**
     * One page of purchase orders, newest first, with supplier, creator and
     * approver names, and each order's items under 'items'.
     */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        $orders = $this->fetchAll(
            'SELECT po.*, s.name AS supplier_name,
                    creator.full_name  AS created_by_name,
                    approver.full_name AS approved_by_name
               FROM purchase_orders po
               JOIN suppliers s        ON s.supplier_id = po.supplier_id
               JOIN users creator      ON creator.user_id = po.created_by
          LEFT JOIN users approver     ON approver.user_id = po.approved_by'
            . $where .
            ' ORDER BY po.created_at DESC, po.purchase_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );

        // At most 10 orders per page, so one small query each is fine.
        foreach ($orders as $i => $order) {
            $orders[$i]['items'] = $this->items((int) $order['purchase_id']);
        }
        return $orders;
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM purchase_orders po' . $where, $params);
    }

    /** One purchase order with names and items, or null. */
    public function find(int $id): ?array
    {
        $order = $this->fetchOne(
            'SELECT po.*, s.name AS supplier_name,
                    creator.full_name  AS created_by_name,
                    approver.full_name AS approved_by_name
               FROM purchase_orders po
               JOIN suppliers s        ON s.supplier_id = po.supplier_id
               JOIN users creator      ON creator.user_id = po.created_by
          LEFT JOIN users approver     ON approver.user_id = po.approved_by
              WHERE po.purchase_id = :id',
            ['id' => $id]
        );

        if ($order) {
            $order['items'] = $this->items($id);
        }
        return $order;
    }

    /** The medicine lines of one purchase order. */
    public function items(int $purchaseId): array
    {
        return $this->fetchAll(
            'SELECT poi.*, m.name AS medicine_name, m.unit_price AS list_price, c.category_name
               FROM purchase_order_items poi
               JOIN medicines m           ON m.medicine_id = poi.medicine_id
               JOIN medicine_categories c ON c.category_id = m.category_id
              WHERE poi.purchase_id = :id
              ORDER BY poi.item_id',
            ['id' => $purchaseId]
        );
    }

    /* ==================================================================
     * Writes
     * ================================================================== */

    /**
     * Raise a new purchase order (status Pending).
     * $items = list of ['medicine_id', 'quantity', 'unit_price'].
     * Totals are worked out here, never taken from the browser.
     * Returns the new purchase_id. Throws on error; nothing is saved then.
     */
    public function create(int $supplierId, array $items, int $userId): int
    {
        $total = 0.0;
        foreach ($items as $item) {
            $total += $item['quantity'] * $item['unit_price'];
        }

        $db = $this->db();
        $db->beginTransaction();

        try {
            $purchaseId = $this->insertRow([
                'supplier_id'  => $supplierId,
                'created_by'   => $userId,
                'total_amount' => round($total, 2),
                'status'       => Status::PO_PENDING,
            ]);

            foreach ($items as $item) {
                $this->insertRow([
                    'purchase_id'      => $purchaseId,
                    'medicine_id'      => $item['medicine_id'],
                    'quantity_ordered' => $item['quantity'],
                    'unit_price'       => $item['unit_price'],
                    'subtotal'         => round($item['quantity'] * $item['unit_price'], 2),
                ], 'purchase_order_items');
            }

            $db->commit();
            return $purchaseId;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Cancel a Pending purchase order. Returns false if it is not Pending
     * (the WHERE makes this safe even if two people click at once).
     */
    public function cancel(int $id): bool
    {
        return $this->exec(
            'UPDATE purchase_orders SET status = :cancelled
              WHERE purchase_id = :id AND status = :pending',
            ['cancelled' => Status::PO_CANCELLED, 'id' => $id, 'pending' => Status::PO_PENDING]
        ) > 0;
    }

    /**
     * Receive an Approved purchase order in full, in ONE transaction:
     *   - one stock_batches row per item (supplier and purchase price from the PO)
     *   - one stock_changes row per item (Purchase, reference = this PO)
     *   - purchase order status -> Received
     *
     * $lines is keyed by purchase_order_items.item_id, each with:
     *   batch_number, manufacture_date, expiry_date, quantity, selling_price
     * Throws RuntimeException (message for the user) if the PO is no longer
     * Approved; any other error rolls everything back and is re-thrown.
     */
    public function receive(int $id, array $lines, int $userId): void
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            // Lock the order so it cannot be received twice at the same time.
            $order = $this->fetchOne(
                'SELECT purchase_id, supplier_id, status FROM purchase_orders
                  WHERE purchase_id = :id FOR UPDATE',
                ['id' => $id]
            );

            if (!$order || $order['status'] !== Status::PO_APPROVED) {
                throw new RuntimeException('Only an Approved purchase order can be received.');
            }

            foreach ($this->items($id) as $item) {
                $line = $lines[$item['item_id']];

                $batchId = $this->insertRow([
                    'medicine_id'      => $item['medicine_id'],
                    'supplier_id'      => $order['supplier_id'],
                    'batch_number'     => $line['batch_number'],
                    'quantity'         => $line['quantity'],
                    'initial_quantity' => $line['quantity'],
                    'manufacture_date' => $line['manufacture_date'],
                    'expiry_date'      => $line['expiry_date'],
                    'purchase_price'   => $item['unit_price'],
                    'selling_price'    => $line['selling_price'],
                    'received_date'    => date('Y-m-d'),
                    'status'           => Status::BATCH_AVAILABLE,
                ], 'stock_batches');

                $this->insertRow([
                    'batch_id'       => $batchId,
                    'user_id'        => $userId,
                    'change_type'    => Status::CHANGE_PURCHASE,
                    'quantity'       => $line['quantity'],
                    'reference_id'   => $id,
                    'reference_type' => Status::REF_PURCHASE_ORDER,
                    'notes'          => 'Received against ' . self::number($id),
                ], 'stock_changes');
            }

            $this->exec(
                'UPDATE purchase_orders SET status = :received WHERE purchase_id = :id',
                ['received' => Status::PO_RECEIVED, 'id' => $id]
            );

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
