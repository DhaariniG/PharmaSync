<?php
/**
 * AdminAuditLog - READ-ONLY access to the `audit_log` table for the
 * Admin's Audit Logs screen. Owner: Admin.
 *
 * Rows are only ever written by AuditLog::record(). There is no update or
 * delete method here, and no route for one: an audit trail that can be
 * edited is not an audit trail.
 */
class AdminAuditLog extends Model
{
    protected string $table = 'audit_log';

    /** Rows per page. */
    public const PER_PAGE = 20;

    /** $filters keys: user_id, module, action, date_from, date_to (Y-m-d), q (keyword). */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['user_id'])) {
            $where[] = 'a.user_id = :user_id';
            $params['user_id'] = (int) $filters['user_id'];
        }
        if (!empty($filters['module'])) {
            $where[] = 'a.module = :module';
            $params['module'] = $filters['module'];
        }
        if (!empty($filters['action'])) {
            $where[] = 'a.action = :action';
            $params['action'] = $filters['action'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'a.created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'a.created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = 'a.description LIKE :q';
            $params['q'] = '%' . $filters['q'] . '%';
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of log rows, newest first, with the user's name and role. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            'SELECT a.*, u.full_name, u.role
               FROM audit_log a
               JOIN users u ON u.user_id = a.user_id' . $where . '
              ORDER BY a.created_at DESC, a.log_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM audit_log a' . $where, $params);
    }

    /* ---- Filter dropdowns: only values that really appear in the log ---- */

    public function usersInLog(): array
    {
        return $this->fetchAll(
            'SELECT DISTINCT u.user_id, u.full_name, u.role
               FROM audit_log a
               JOIN users u ON u.user_id = a.user_id
              ORDER BY u.full_name'
        );
    }

    public function modulesInLog(): array
    {
        return array_column($this->fetchAll('SELECT DISTINCT module FROM audit_log ORDER BY module'), 'module');
    }

    public function actionsInLog(): array
    {
        return array_column($this->fetchAll('SELECT DISTINCT action FROM audit_log ORDER BY action'), 'action');
    }
}
