<?php
/**
 * PaymentIssue - money the pharmacy must sort out by hand (migration 029).
 *
 * The project has no automatic refund (PayHere sandbox only), so whenever a
 * customer is owed money, or a Delivery Partner brings back less cash than
 * the order total, a row is written here. It shows on Admin > Payment Issues
 * until an Admin marks it Resolved (for example "refunded by bank transfer,
 * ref 1234").
 *
 *   Refund_due     the pharmacy owes the customer `amount`
 *   Cod_shortfall  the order is `amount` short in cash
 *
 * payment_id is set only when the money is part of that payment row (a
 * reduction refund, or the extra paid over the total). Money that arrived
 * separately (a second PayHere charge, a payment after cancellation) has
 * payment_id NULL, so settleCancelledOrder() does not subtract it.
 *
 * Used by several modules (customer cancel, pharmacist reject/adjust/cancel,
 * PayHere notify, Delivery Partner COD), so it has a plain domain name.
 * open() must run inside the caller's transaction, so the issue is saved
 * together with the change that caused it, or not at all.
 */
class PaymentIssue extends Model
{
    protected string $table = 'payment_issues';

    public const PER_PAGE = 15;
    public const NOTE_MAX = 255;

    /**
     * Record one issue and tell every Admin. Returns false (and does
     * nothing) when the same PayHere payment id was already recorded, so a
     * repeated PayHere message never records the money twice.
     */
    public function open(int $orderId, ?int $paymentId, string $type, float $amount, string $details, ?string $gatewayReference = null): bool
    {
        if (!in_array($type, Status::PAYMENT_ISSUE_TYPES, true)) {
            throw new LogicException('Unknown payment issue type ' . $type);
        }
        if ($gatewayReference !== null && $this->gatewayReferenceExists($gatewayReference)) {
            return false;
        }

        $this->insertRow([
            'online_order_id'   => $orderId,
            'payment_id'        => $paymentId,
            'issue_type'        => $type,
            'amount'            => round($amount, 2),
            'details'           => mb_substr($details, 0, self::NOTE_MAX),
            'gateway_reference' => $gatewayReference === null ? null : mb_substr($gatewayReference, 0, 100),
            'status'            => Status::PAYMENT_ISSUE_OPEN,
        ]);

        $label = $type === Status::PAYMENT_ISSUE_REFUND_DUE ? 'Refund due' : 'Cash shortfall';
        (new Notification())->sendToRole(Status::ROLE_ADMIN,
            $label . ': ' . money($amount),
            $details . ' See Payment Issues.');
        return true;
    }

    /**
     * The order was just cancelled or rejected (call inside that
     * transaction). A Pending payment becomes Failed: nothing will be
     * collected. A Successful payment becomes Refunded and a Refund_due
     * issue records the money still to return (the amount paid minus any
     * refund already recorded for it, e.g. after a quantity reduction).
     * Returns the amount the customer is now owed (0 if nothing).
     */
    public function settleCancelledOrder(int $orderId, string $why): float
    {
        $this->exec(
            'UPDATE payments SET payment_status = :failed WHERE online_order_id = :id AND payment_status = :pending',
            ['failed' => Status::PAYMENT_FAILED, 'id' => $orderId, 'pending' => Status::PAYMENT_PENDING]
        );

        $paid = $this->fetchAll(
            'SELECT payment_id, amount FROM payments
              WHERE online_order_id = :id AND payment_status = :successful FOR UPDATE',
            ['id' => $orderId, 'successful' => Status::PAYMENT_SUCCESSFUL]
        );

        $owed = 0.0;
        foreach ($paid as $payment) {
            $this->exec(
                'UPDATE payments SET payment_status = :refunded WHERE payment_id = :id',
                ['refunded' => Status::PAYMENT_REFUNDED, 'id' => (int) $payment['payment_id']]
            );
            $alreadyRecorded = (float) $this->fetchValue(
                'SELECT COALESCE(SUM(amount), 0) FROM payment_issues WHERE payment_id = :id AND issue_type = :refund',
                ['id' => (int) $payment['payment_id'], 'refund' => Status::PAYMENT_ISSUE_REFUND_DUE]
            );
            $amount = round((float) $payment['amount'] - $alreadyRecorded, 2);
            if ($amount > 0) {
                $this->open($orderId, (int) $payment['payment_id'], Status::PAYMENT_ISSUE_REFUND_DUE, $amount, $why);
                $owed += $amount;
            }
        }
        return $owed;
    }

    private function gatewayReferenceExists(string $reference): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM payment_issues WHERE gateway_reference = :reference',
            ['reference' => mb_substr($reference, 0, 100)]
        ) > 0;
    }

    /** Every issue of one order, oldest first (order detail screens). */
    public function forOrder(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT issue_id, issue_type, amount, details, status, created_at, resolved_at, resolution_note
               FROM payment_issues WHERE online_order_id = :id
              ORDER BY created_at, issue_id',
            ['id' => $orderId]
        );
    }

    /** $status '' = all. */
    private function listWhere(string $status): array
    {
        if ($status === '') {
            return ['', []];
        }
        return [' WHERE pi.status = :status', ['status' => $status]];
    }

    /** One page for the Admin, open issues first, newest first. */
    public function list(string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($status);
        return $this->fetchAll(
            'SELECT pi.*, o.order_reference, c.full_name AS customer_name, c.phone AS customer_phone,
                    a.full_name AS resolved_by_name
               FROM payment_issues pi
               JOIN online_orders o ON o.order_id = pi.online_order_id
               JOIN users c ON c.user_id = o.customer_id
          LEFT JOIN users a ON a.user_id = pi.resolved_by' . $where . '
              ORDER BY pi.status = \'Resolved\', pi.created_at DESC, pi.issue_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(string $status): int
    {
        [$where, $params] = $this->listWhere($status);
        return (int) $this->fetchValue('SELECT COUNT(*) FROM payment_issues pi' . $where, $params);
    }

    /** Open issues and their total, for the page header. */
    public function openSummary(): array
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS issues, COALESCE(SUM(amount), 0) AS total
               FROM payment_issues WHERE status = :open',
            ['open' => Status::PAYMENT_ISSUE_OPEN]
        );
        return ['issues' => (int) $row['issues'], 'total' => (float) $row['total']];
    }

    /**
     * Open -> Resolved, with the Admin's note (what was done, e.g. a bank
     * reference). The conditional UPDATE means two Admins cannot both
     * resolve it. Returns the order reference for the audit log.
     */
    public function resolve(int $issueId, int $adminId, string $note): string
    {
        $note = trim($note);
        if ($note === '') {
            throw new RuntimeException('Write what was done (for example the refund reference).');
        }
        if (mb_strlen($note) > self::NOTE_MAX) {
            throw new RuntimeException('The note must be at most ' . self::NOTE_MAX . ' characters.');
        }

        $changed = $this->exec(
            'UPDATE payment_issues
                SET status = :resolved, resolved_by = :admin, resolved_at = NOW(), resolution_note = :note
              WHERE issue_id = :id AND status = :open',
            [
                'resolved' => Status::PAYMENT_ISSUE_RESOLVED,
                'admin'    => $adminId,
                'note'     => $note,
                'id'       => $issueId,
                'open'     => Status::PAYMENT_ISSUE_OPEN,
            ]
        );
        if ($changed !== 1) {
            throw new RuntimeException('That issue is already resolved or does not exist.');
        }

        return (string) $this->fetchValue(
            'SELECT o.order_reference FROM payment_issues pi
               JOIN online_orders o ON o.order_id = pi.online_order_id
              WHERE pi.issue_id = :id',
            ['id' => $issueId]
        );
    }
}
