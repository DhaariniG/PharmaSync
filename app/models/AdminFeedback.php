<?php
/**
 * AdminFeedback - customer feedback and complaints for the Admin.
 * Owner: Admin.
 *
 * Customers create the rows (Customer step). The Admin reads them and can
 * only do one thing: mark a Pending row Resolved. Nothing is ever deleted.
 */
class AdminFeedback extends Model
{
    protected string $table = 'feedback';

    public const PER_PAGE = 10;

    /** $filters keys: type, status. */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['type'])) {
            $where[] = 'f.type = :type';
            $params['type'] = $filters['type'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'f.status = :status';
            $params['status'] = $filters['status'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page, newest first, with the customer and the order reference (if any). */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            'SELECT f.*, u.full_name AS customer_name, u.nic AS customer_nic, u.email AS customer_email, o.order_reference
               FROM feedback f
               JOIN users u ON u.user_id = f.customer_id
          LEFT JOIN online_orders o ON o.order_id = f.order_id' . $where . '
              ORDER BY f.created_at DESC, f.feedback_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM feedback f' . $where, $params);
    }

    /** Complaints still Pending (dashboard card). */
    public function countUnresolvedComplaints(): int
    {
        return $this->count(['type' => Status::FEEDBACK_TYPE_COMPLAINT, 'status' => Status::FEEDBACK_PENDING]);
    }

    /**
     * Pending -> Resolved, with the audit row, in ONE transaction.
     * Throws RuntimeException (message for the user) if not allowed.
     */
    public function resolve(int $feedbackId): void
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $row = $this->fetchOne(
                'SELECT feedback_id, type, status FROM feedback WHERE feedback_id = :id FOR UPDATE',
                ['id' => $feedbackId]
            );

            if (!$row) {
                throw new RuntimeException('That feedback entry does not exist.');
            }
            if ($row['status'] !== Status::FEEDBACK_PENDING) {
                throw new RuntimeException('This entry is already ' . $row['status'] . '.');
            }

            $this->exec(
                'UPDATE feedback SET status = :resolved WHERE feedback_id = :id',
                ['resolved' => Status::FEEDBACK_RESOLVED, 'id' => $feedbackId]
            );

            // audit_log.module has no "Feedback" value; feedback is about orders.
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
                'Marked ' . strtolower($row['type']) . ' #' . $feedbackId . ' as resolved');

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
