<?php
/**
 * CustomerCounterPurchase - a customer's OWN counter (POS) purchases,
 * read only (NIC change, D11). Owner: Customer.
 *
 * A counter sale belongs to a customer when physical_orders.customer_id is
 * that customer's user_id (the pharmacist linked it by NIC at the counter).
 *
 * Ownership is in EVERY query: "WHERE po.customer_id = :customer". So
 * another customer's sale, a Walk-in sale (its customer_id is the Walk-in
 * row, never a logged-in person), an old sale with no customer and a wrong
 * id all give null: the controller turns that into a 404.
 *
 * Only what the customer needs is selected: no prescription patient or
 * doctor, no pharmacist notes, no batch numbers, no other person's data.
 */
class CustomerCounterPurchase extends Model
{
    protected string $table = 'physical_orders';

    /** Status colour on the customer screens (the same CSS as online orders). */
    private const TONES = [
        PhysicalSale::LABEL_COMPLETED => 'delivered',
        PhysicalSale::LABEL_CANCELLED => 'cancelled',
        PhysicalSale::LABEL_REFUNDED  => 'cancelled',
    ];

    /** The customer's counter purchases, newest first, cancelled ones included. */
    public function listForCustomer(int $customerId): array
    {
        return $this->fetchAll(
            'SELECT po.order_id, po.sale_date, po.total_amount, p.payment_method,
                    ' . PhysicalSale::STATUS_SQL . ' AS status
               FROM physical_orders po
          LEFT JOIN payments p ON p.physical_order_id = po.order_id
              WHERE po.customer_id = :customer
              ORDER BY po.sale_date DESC, po.order_id DESC',
            ['customer' => $customerId, 'refunded_status' => Status::PAYMENT_REFUNDED]
        );
    }

    /**
     * One counter purchase with its items, or null when it is not THIS
     * customer's. The items are added per medicine: a line taken from two
     * batches (FEFO) shows once, with the batch details left out.
     */
    public function find(int $customerId, int $orderId): ?array
    {
        $order = $this->fetchOne(
            'SELECT po.order_id, po.sale_date, po.total_amount, p.payment_method,
                    ' . PhysicalSale::STATUS_SQL . ' AS status
               FROM physical_orders po
          LEFT JOIN payments p ON p.physical_order_id = po.order_id
              WHERE po.order_id = :id AND po.customer_id = :customer',
            ['id' => $orderId, 'customer' => $customerId, 'refunded_status' => Status::PAYMENT_REFUNDED]
        );

        if ($order === null) {
            return null;
        }

        $order['items'] = $this->fetchAll(
            'SELECT m.name, poi.unit_price, SUM(poi.quantity) AS quantity, SUM(poi.subtotal) AS line_total
               FROM physical_order_items poi
               JOIN medicines m ON m.medicine_id = poi.medicine_id
              WHERE poi.order_id = :id
              GROUP BY poi.medicine_id, m.name, poi.unit_price
              ORDER BY MIN(poi.item_id)',
            ['id' => $orderId]
        );

        return $order;
    }

    /** The colour class word for a counter purchase status. */
    public static function tone(string $status): string
    {
        return self::TONES[$status] ?? 'pending';
    }

    /** "POS-17": the bill number the customer sees on the printed bill. */
    public static function billNumber(int $orderId): string
    {
        return 'POS-' . $orderId;
    }
}
