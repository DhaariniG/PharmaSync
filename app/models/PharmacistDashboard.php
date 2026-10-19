<?php
/**
 * PharmacistDashboard - the numbers on the Pharmacist dashboard and the
 * "needs attention" counts on the Notifications screen. Read only.
 * Owner: Pharmacist module.
 *
 * Tables: prescriptions, online_orders, physical_orders, payments,
 * medicines, stock_batches (sellable rule: InventoryBatch::SELLABLE).
 */
class PharmacistDashboard extends Model
{
    /** Prescriptions waiting for a pharmacist. */
    public function pendingPrescriptions(): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM prescriptions WHERE status = :pending',
            ['pending' => Status::RX_PENDING]
        );
    }

    /** How many online orders are in each status: [status => count]. */
    public function ordersByStatus(): array
    {
        $counts = array_fill_keys(Status::ORDER_STATUSES, 0);
        foreach ($this->fetchAll('SELECT status, COUNT(*) AS total FROM online_orders GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    /**
     * Counter (POS) sales since $from (a date): number and money. Sales that
     * were cancelled or refunded (payment Refunded) are left out.
     */
    public function counterSalesSince(string $from): array
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS sales, COALESCE(SUM(po.total_amount), 0) AS total
               FROM physical_orders po
          LEFT JOIN payments p ON p.physical_order_id = po.order_id
              WHERE po.sale_date >= :from
                AND (p.payment_status IS NULL OR p.payment_status <> :refunded)',
            ['from' => $from, 'refunded' => Status::PAYMENT_REFUNDED]
        );
        return ['sales' => (int) $row['sales'], 'total' => (float) $row['total']];
    }

    /** Active medicines whose sellable stock is below their reorder level. */
    public function lowStockMedicines(): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM medicines m
              WHERE m.status = :active
                AND (SELECT COALESCE(SUM(b.quantity), 0) FROM stock_batches b
                      WHERE b.medicine_id = m.medicine_id AND ' . InventoryBatch::SELLABLE . ') < m.reorder_level',
            ['active' => Status::MEDICINE_ACTIVE]
        );
    }

    /** The newest online orders. */
    public function recentOrders(int $limit = 5): array
    {
        return $this->fetchAll(
            'SELECT o.order_id, o.order_reference, o.delivery_method, o.status, o.total_amount, o.created_at,
                    u.full_name AS customer_name
               FROM online_orders o
               JOIN users u ON u.user_id = o.customer_id
              ORDER BY o.created_at DESC, o.order_id DESC
              LIMIT ' . max(0, $limit)
        );
    }
}
