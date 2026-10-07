<?php
/**
 * AdminAuditLogController - the Audit Logs screen, READ ONLY.
 *
 *   index()   GET /admin/audit-logs?user_id=&module=&action=&date_from=&date_to=&q=&page=
 *
 * There is no POST action and no edit or delete route: rows are written
 * only by AuditLog::record() and can never be changed from the UI.
 */
class AdminAuditLogController extends AdminBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $model  = new AdminAuditLog();
        $module = $this->text('module');
        $action = $this->text('action');
        $from   = $this->text('date_from');
        $to     = $this->text('date_to');

        // The dropdowns only offer values that really appear in the log.
        $modules = $model->modulesInLog();
        $actions = $model->actionsInLog();

        $filters = [
            'user_id'   => (int) $this->text('user_id') ?: '',
            'module'    => in_array($module, $modules, true) ? $module : '',
            'action'    => in_array($action, $actions, true) ? $action : '',
            'date_from' => $this->isDate($from) ? $from : '',
            'date_to'   => $this->isDate($to) ? $to : '',
            'q'         => mb_substr($this->text('q'), 0, 100),
        ];

        $perPage = AdminAuditLog::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('audit-logs/index', [
            'logs'        => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'users'       => $model->usersInLog(),
            'modules'     => $modules,
            'actions'     => $actions,
            'filters'     => $filters,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Audit Logs',
            'active_page' => 'audit-logs',
            'page_css'    => 'audit_logs.css',
        ]);
    }

    /** True if $value is a real date written as YYYY-MM-DD. */
    private function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
