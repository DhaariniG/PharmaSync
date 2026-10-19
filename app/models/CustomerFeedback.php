<?php
/**
 * CustomerFeedback - feedback and complaints, the customer side
 * (table feedback). Owner: Customer module. The Admin reads and resolves
 * them in AdminFeedback.
 *
 * SECURITY RULE: the customer sees only rows with customer_id = their own
 * id, and may attach only one of their OWN orders (checked in create()).
 */
class CustomerFeedback extends Model
{
    protected string $table = 'feedback';

    /**
     * Longest message we accept. The column is TEXT (65,535 bytes); 5000
     * characters fits even if every character takes 4 bytes in UTF-8.
     */
    public const MESSAGE_MAX = 5000;

    /** The customer's own submissions, newest first, with the order reference. */
    public function listForCustomer(int $customerId): array
    {
        return $this->fetchAll(
            'SELECT f.feedback_id, f.type, f.message, f.status, f.created_at, f.order_id, o.order_reference
               FROM feedback f
          LEFT JOIN online_orders o ON o.order_id = f.order_id
              WHERE f.customer_id = :customer
              ORDER BY f.created_at DESC, f.feedback_id DESC',
            ['customer' => $customerId]
        );
    }

    /** The customer's orders for the "related order" dropdown. */
    public function ordersForCustomer(int $customerId): array
    {
        return $this->fetchAll(
            'SELECT order_id, order_reference, created_at
               FROM online_orders
              WHERE customer_id = :customer
              ORDER BY created_at DESC',
            ['customer' => $customerId]
        );
    }

    /**
     * Save a new Pending row. $orderId NULL = not about an order.
     * Returns the new id, or null if the order is not this customer's.
     */
    public function create(int $customerId, string $type, ?int $orderId, string $message): ?int
    {
        if ($orderId !== null) {
            $mine = $this->fetchValue(
                'SELECT 1 FROM online_orders WHERE order_id = :id AND customer_id = :customer',
                ['id' => $orderId, 'customer' => $customerId]
            );
            if ($mine === null) {
                return null;
            }
        }

        return $this->insertRow([
            'customer_id' => $customerId,
            'order_id'    => $orderId,
            'type'        => $type,
            'message'     => $message,
            'status'      => Status::FEEDBACK_PENDING,
        ]);
    }
}
