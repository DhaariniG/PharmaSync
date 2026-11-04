<?php
/**
 * PharmacistReport - the Pharmacist's sales report (SPEC section 7:
 * "Reports - Pharmacist: sales"). Counter (POS) sales only; online orders
 * are in the Admin's sales report.
 *
 * Tables: physical_orders, physical_order_items, payments, medicines.
 *
 * Which sales count (the same rule as PhysicalSale):
 *   - a POS sale has ONE payments row (physical_order_id set)
 *   - Successful = a completed sale  -> counted in the totals
 *   - Refunded   = the sale was cancelled or refunded (cancelSale()) ->
 *                  NOT counted, shown on its own line instead
 * The date used is physical_orders.sale_date.
 */
class PharmacistReport extends Model
{
    /** How many medicines the "top medicines" table shows. */
    public const TOP_LIMIT = 10;

    /**
     * The whole report for one date range (Y-m-d, both days included):
     *   totals     sales (count) and revenue of completed sales
     *   undone     sales (count) and amount of cancelled/refunded sales
     *   by_method  revenue per payment method (every method, 0 if none)
     *   top        top 10 medicines by quantity sold
     */
    public function sales(string $dateFrom, string $dateTo): array
    {
        return [
            'totals'    => $this->totalsFor(Status::PAYMENT_SUCCESSFUL, $dateFrom, $dateTo),
            'undone'    => $this->totalsFor(Status::PAYMENT_REFUNDED, $dateFrom, $dateTo),
            'by_method' => $this->byMethod($dateFrom, $dateTo),
            'top'       => $this->topMedicines($dateFrom, $dateTo),
        ];
    }

    /** Number of POS sales and their amount, for one payment status. */
    private function totalsFor(string $paymentStatus, string $dateFrom, string $dateTo): array
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS sales, COALESCE(SUM(p.amount), 0) AS revenue
               FROM physical_orders po
               JOIN payments p ON p.physical_order_id = po.order_id
              WHERE p.payment_status = :status
                AND po.sale_date >= :date_from AND po.sale_date <= :date_to',
            $this->range($dateFrom, $dateTo) + ['status' => $paymentStatus]
        );

        return ['sales' => (int) $row['sales'], 'revenue' => (float) $row['revenue']];
    }

    /**
     * Revenue per payment method for completed sales. Every method is in
     * the result (0 when unused), so the table always has the same rows.
     */
    private function byMethod(string $dateFrom, string $dateTo): array
    {
        $rows = $this->fetchAll(
            'SELECT p.payment_method, COUNT(*) AS sales, SUM(p.amount) AS revenue
               FROM physical_orders po
               JOIN payments p ON p.physical_order_id = po.order_id
              WHERE p.payment_status = :successful
                AND po.sale_date >= :date_from AND po.sale_date <= :date_to
              GROUP BY p.payment_method',
            $this->range($dateFrom, $dateTo) + ['successful' => Status::PAYMENT_SUCCESSFUL]
        );

        $methods = [];
        foreach (Status::PAYMENT_METHODS as $method) {
            $methods[$method] = ['sales' => 0, 'revenue' => 0.0];
        }
        foreach ($rows as $row) {
            $methods[$row['payment_method']] = ['sales' => (int) $row['sales'], 'revenue' => (float) $row['revenue']];
        }
        return $methods;
    }

    /** The top medicines by quantity sold in completed sales. */
    private function topMedicines(string $dateFrom, string $dateTo): array
    {
        // TOP_LIMIT is a class constant (an int), so gluing it into the SQL is safe.
        return $this->fetchAll(
            'SELECT m.medicine_id, m.name,
                    SUM(poi.quantity) AS quantity,
                    SUM(poi.subtotal) AS revenue
               FROM physical_order_items poi
               JOIN physical_orders po ON po.order_id = poi.order_id
               JOIN payments p         ON p.physical_order_id = po.order_id
               JOIN medicines m        ON m.medicine_id = poi.medicine_id
              WHERE p.payment_status = :successful
                AND po.sale_date >= :date_from AND po.sale_date <= :date_to
              GROUP BY m.medicine_id, m.name
              ORDER BY quantity DESC, m.name
              LIMIT ' . self::TOP_LIMIT,
            $this->range($dateFrom, $dateTo) + ['successful' => Status::PAYMENT_SUCCESSFUL]
        );
    }

    /** The two date parameters: the whole first day to the end of the last day. */
    private function range(string $dateFrom, string $dateTo): array
    {
        return ['date_from' => $dateFrom . ' 00:00:00', 'date_to' => $dateTo . ' 23:59:59'];
    }
}
