<?php
/**
 * CustomerStockRequest - "Notify me when available" (table stock_requests),
 * the customer side. Owner: Customer module.
 *
 * Rule (checked HERE, not only in the page): a customer may have at most
 * ONE Pending request per medicine. The Inventory Manager resolves it in
 * the Stock Requests screen (InventoryStockRequest::resolve), which also
 * sends the customer a notification.
 */
class CustomerStockRequest extends Model
{
    protected string $table = 'stock_requests';

    /** Results of request(), so the controller can pick the message. */
    public const CREATED        = 'created';
    public const ALREADY_EXISTS = 'already_exists';
    public const IN_STOCK       = 'in_stock';
    public const NOT_FOUND      = 'not_found';

    /** True if this customer already has a Pending request for this medicine. */
    public function hasPending(int $customerId, int $medicineId): bool
    {
        $id = $this->fetchValue(
            'SELECT stock_request_id FROM stock_requests
              WHERE customer_id = :customer AND medicine_id = :medicine AND status = :pending
              LIMIT 1',
            ['customer' => $customerId, 'medicine' => $medicineId, 'pending' => Status::REQUEST_PENDING]
        );
        return $id !== null;
    }

    /**
     * Ask to be notified. Inserts a Pending row only when the medicine is
     * Active, really out of stock, and there is no Pending request yet.
     * Returns one of the constants above.
     */
    public function request(int $customerId, int $medicineId): string
    {
        $medicine = (new CustomerMedicine())->find($medicineId);
        if ($medicine === null) {
            return self::NOT_FOUND;
        }
        if ((int) $medicine['stock'] > 0) {
            return self::IN_STOCK;
        }
        if ($this->hasPending($customerId, $medicineId)) {
            return self::ALREADY_EXISTS;
        }

        // status defaults to Pending and requested_at to NOW() in the table,
        // but we write the status on purpose so the rule is easy to read.
        $this->insertRow([
            'customer_id' => $customerId,
            'medicine_id' => $medicineId,
            'status'      => Status::REQUEST_PENDING,
        ]);

        return self::CREATED;
    }
}
