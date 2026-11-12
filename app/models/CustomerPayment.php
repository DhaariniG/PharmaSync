<?php
/**
 * CustomerPayment - online (PayHere sandbox) payments of customer orders.
 * Owner: Customer module (Step 7A).
 *
 * Tables: payments, online_orders, users, addresses, notifications
 * (through Notification), audit_log (through AuditLog).
 *
 *   forCheckout()     what the PayHere form needs (this customer's order only)
 *   applyNotify()     PayHere's server message: Successful or Failed
 *   confirmOnReturn() DEMO ONLY: sandbox payment confirmed when the
 *                     customer comes back (see CustomerPaymentController)
 *
 * Each change is ONE transaction that first locks the payment row
 * (SELECT ... FOR UPDATE), so two messages for the same payment (PayHere
 * may send notify more than once) can never both change it.
 * The signature check is done by the controller BEFORE applyNotify().
 */
class CustomerPayment extends Model
{
    protected string $table = 'payments';

    /** Written in payments.notes when the sandbox return fallback marks a payment paid. */
    public const SANDBOX_RETURN_NOTE = 'Sandbox: confirmed on return';

    /**
     * PayHere's checkout needs the customer's email, and email is optional
     * since the NIC change (decision C3). Shown at checkout and when a
     * crafted request tries to start an online payment without one.
     */
    public const NEED_EMAIL = 'Add an email address to pay online. Cash still works.';

    /** An order in these statuses is closed: a payment is never recorded as paid for it. */
    private const CLOSED_ORDER_STATUSES = [Status::ORDER_REJECTED, Status::ORDER_CANCELLED];

    /* ==================================================================
     * Reading
     * ================================================================== */

    /**
     * This customer's order with everything the PayHere form needs, or
     * null if it does not exist or is not theirs. The billing address is
     * the customer's default saved address (or the first one); a customer
     * with no saved address uses the store's address (pickup orders).
     */
    public function forCheckout(int $customerId, int $orderId): ?array
    {
        $row = $this->fetchOne(
            'SELECT o.order_id, o.order_reference, o.status, o.total_amount,
                    u.full_name, u.email, u.phone,
                    p.payment_method, p.payment_status,
                    (SELECT COUNT(DISTINCT oi.medicine_id) FROM online_order_items oi
                      WHERE oi.order_id = o.order_id) AS item_count,
                    a.line1 AS billing_address, a.city AS billing_city
               FROM online_orders o
               JOIN users u    ON u.user_id = o.customer_id
               JOIN payments p ON p.online_order_id = o.order_id
          LEFT JOIN addresses a ON a.id = (SELECT a2.id FROM addresses a2 WHERE a2.user_id = o.customer_id
                                            ORDER BY a2.is_default DESC, a2.id LIMIT 1)
              WHERE o.order_id = :id AND o.customer_id = :customer',
            ['id' => $orderId, 'customer' => $customerId]
        );

        if ($row !== null && $row['billing_address'] === null) {
            $row['billing_address'] = STORE_ADDRESS;
            $row['billing_city']    = STORE_CITY;
        }
        return $row;
    }

    /* ==================================================================
     * Shared pieces of every change
     * ================================================================== */

    /** Lock the payment row of an online order (found by $where) and return it with its order. */
    private function lockByOrder(string $where, array $params): ?array
    {
        return $this->fetchOne(
            'SELECT p.payment_id, p.payment_method, p.payment_status, p.transaction_reference,
                    o.order_id, o.order_reference, o.customer_id, o.status AS order_status, o.total_amount
               FROM online_orders o
               JOIN payments p ON p.online_order_id = o.order_id
              WHERE ' . $where . '
                FOR UPDATE',
            $params
        );
    }

    /** Amounts are compared in whole cents, so "87.7" and "87.70" are the same. */
    private static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function tellCustomer(array $row, string $title, string $message): void
    {
        (new Notification())->sendToCustomer((int) $row['customer_id'], 'notify_orders', $title, $message);
    }

    /** Run $work inside one transaction; roll back and rethrow on any error. */
    private function inTransaction(callable $work)
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /* ==================================================================
     * PayHere notify (server to server)
     * ================================================================== */

    /**
     * Apply PayHere's notify message. The signature was checked already.
     * Throws RuntimeException ("refused") when the order is unknown, is not
     * an online payment, or the amount / currency do not match the order.
     * Returns a short text saying what happened (for the response and logs).
     *
     *   status 2  (success): Pending/Failed -> Successful, with PayHere's
     *             payment id and the paid time. Already Successful: no change.
     *   status -2 (failed):  Pending -> Failed. The customer can try again.
     *   0, -1, -3:           no change (pending, cancelled, charged back).
     */
    public function applyNotify(string $orderReference, string $paidAmount, string $currency, int $statusCode, string $payhereId): string
    {
        return $this->inTransaction(function () use ($orderReference, $paidAmount, $currency, $statusCode, $payhereId) {
            $row = $this->lockByOrder('o.order_reference = :reference', ['reference' => $orderReference]);

            if ($row === null) {
                throw new RuntimeException('unknown order ' . $orderReference);
            }
            if ($row['payment_method'] !== Status::PAY_ONLINE_GATEWAY) {
                throw new RuntimeException('order ' . $orderReference . ' is not an online payment');
            }
            if ($currency !== PayHere::CURRENCY || self::cents($paidAmount) !== self::cents($row['total_amount'])) {
                throw new RuntimeException('amount ' . $paidAmount . ' ' . $currency . ' does not match the order total '
                    . PayHere::formatAmount($row['total_amount']) . ' ' . PayHere::CURRENCY);
            }

            if ($statusCode === PayHere::STATUS_SUCCESS) {
                return $this->markPaid($row, $payhereId);
            }
            if ($statusCode === PayHere::STATUS_FAILED) {
                return $this->markFailed($row, $payhereId);
            }
            return 'no change (status ' . $statusCode . ')';
        });
    }

    /** Status 2. Idempotent: a payment that is already Successful is left alone. */
    private function markPaid(array $row, string $payhereId): string
    {
        if ($row['payment_status'] === Status::PAYMENT_SUCCESSFUL) {
            return 'already paid, no change';
        }
        if ($row['payment_status'] === Status::PAYMENT_REFUNDED
            || in_array($row['order_status'], self::CLOSED_ORDER_STATUSES, true)) {
            // The customer paid for an order that was already cancelled or
            // rejected: do not mark it paid; staff refund it by hand.
            error_log('PayHere: payment for closed order ' . $row['order_reference'] . ' (PayHere id ' . $payhereId . ') needs a manual refund');
            return 'order is ' . $row['order_status'] . ', not recorded';
        }

        $this->exec(
            'UPDATE payments
                SET payment_status = :successful, transaction_reference = :reference, collected_at = NOW()
              WHERE payment_id = :id',
            ['successful' => Status::PAYMENT_SUCCESSFUL, 'reference' => mb_substr($payhereId, 0, 100), 'id' => (int) $row['payment_id']]
        );
        $this->tellCustomer($row, 'Payment received for order ' . $row['order_reference'],
            'We received your online payment of ' . money($row['total_amount']) . '. PayHere reference: ' . $payhereId . '.');
        // No one is logged in during notify: the audit row is in the customer's name.
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
            'PayHere notify: payment received for ' . $row['order_reference'] . ' (PayHere ' . $payhereId . ')',
            (int) $row['customer_id']);
        return 'paid';
    }

    /** Status -2. Only a Pending payment becomes Failed. */
    private function markFailed(array $row, string $payhereId): string
    {
        if ($row['payment_status'] !== Status::PAYMENT_PENDING) {
            return 'payment is ' . $row['payment_status'] . ', no change';
        }

        $this->exec(
            'UPDATE payments SET payment_status = :failed, transaction_reference = :reference WHERE payment_id = :id',
            ['failed' => Status::PAYMENT_FAILED, 'reference' => mb_substr($payhereId, 0, 100), 'id' => (int) $row['payment_id']]
        );
        $this->tellCustomer($row, 'Payment failed for order ' . $row['order_reference'],
            'Your online payment did not go through. Open the order and press "Pay now" to try again.');
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
            'PayHere notify: payment failed for ' . $row['order_reference'] . ' (PayHere ' . $payhereId . ')',
            (int) $row['customer_id']);
        return 'failed';
    }

    /* ==================================================================
     * Sandbox return fallback (DEMO ONLY)
     * ================================================================== */

    /**
     * Mark this customer's PayHere payment Successful because they came
     * back from PayHere. ONLY called when the config allows it (sandbox +
     * trust_return_in_sandbox). Only the owner's order, only an online
     * payment, only while Pending, only for an open order.
     * Returns true if the payment was marked paid.
     */
    public function confirmOnReturn(int $customerId, int $orderId): bool
    {
        return $this->inTransaction(function () use ($customerId, $orderId) {
            $row = $this->lockByOrder('o.order_id = :id AND o.customer_id = :customer',
                ['id' => $orderId, 'customer' => $customerId]);

            if ($row === null
                || $row['payment_method'] !== Status::PAY_ONLINE_GATEWAY
                || $row['payment_status'] !== Status::PAYMENT_PENDING
                || in_array($row['order_status'], self::CLOSED_ORDER_STATUSES, true)) {
                return false;
            }

            $this->exec(
                'UPDATE payments SET payment_status = :successful, collected_at = NOW(), notes = :note WHERE payment_id = :id',
                ['successful' => Status::PAYMENT_SUCCESSFUL, 'note' => self::SANDBOX_RETURN_NOTE, 'id' => (int) $row['payment_id']]
            );
            $this->tellCustomer($row, 'Payment received for order ' . $row['order_reference'],
                'We received your online payment of ' . money($row['total_amount']) . ' (PayHere sandbox).');
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
                'PayHere sandbox: payment for ' . $row['order_reference'] . ' confirmed on return (demo fallback)',
                $customerId);
            return true;
        });
    }
}
