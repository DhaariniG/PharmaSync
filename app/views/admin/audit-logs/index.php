<?php
/**
 * Audit Logs (read only). Variables: $logs, $users, $modules, $actions,
 * $filters, paging. There are no edit or delete controls on purpose.
 */
$actionBadge = [
    Status::ACTION_CREATE          => 'badge-green',
    Status::ACTION_UPDATE          => 'badge-cyan',
    Status::ACTION_DELETE          => 'badge-red',
    Status::ACTION_LOGIN           => 'badge-teal',
    Status::ACTION_LOGOUT          => 'badge-gray',
    Status::ACTION_APPROVE         => 'badge-green',
    Status::ACTION_REJECT          => 'badge-red',
    Status::ACTION_ASSIGN          => 'badge-amber',
    Status::ACTION_GENERATE_REPORT => 'badge-gray',
    Status::ACTION_OTHER           => 'badge-amber',
];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Audit Logs</h1>
        <p>Every important action in the system, newest first. This log cannot be edited or deleted.</p>
    </div>
</div>

<div class="panel">
    <!-- Filters: a GET form, so the choices stay in the URL and survive paging -->
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/audit-logs') ?>">
        <select name="user_id" aria-label="User">
            <option value="">All users</option>
            <?php foreach ($users as $user): ?>
                <option value="<?= (int) $user['user_id'] ?>" <?= (string) $filters['user_id'] === (string) $user['user_id'] ? 'selected' : '' ?>>
                    <?= e($user['full_name'] . ' (' . str_replace('_', ' ', $user['role']) . ')') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="module" aria-label="Module">
            <option value="">All modules</option>
            <?php foreach ($modules as $module): ?>
                <option value="<?= e($module) ?>" <?= $filters['module'] === $module ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $module)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="action" aria-label="Action">
            <option value="">All actions</option>
            <?php foreach ($actions as $action): ?>
                <option value="<?= e($action) ?>" <?= $filters['action'] === $action ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $action)) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From date">
        <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To date">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Keyword in description">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/audit-logs') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Time</th>
                <th>User</th>
                <th>Action</th>
                <th>Module</th>
                <th>Description</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($logs)): ?>
            <tr><td colspan="6" class="empty-row">No log entries match these filters.</td></tr>
            <?php endif; ?>

            <?php foreach ($logs as $log): ?>
            <tr>
                <td class="log-when"><?= e(dt($log['created_at'], 'M d, Y')) ?><br><span class="u-sub"><?= e(dt($log['created_at'], 'g:i:s a')) ?></span></td>
                <td>
                    <div class="u-name"><?= e($log['full_name']) ?></div>
                    <div class="u-sub"><?= e(str_replace('_', ' ', $log['role'])) ?></div>
                </td>
                <td><span class="badge <?= $actionBadge[$log['action']] ?? 'badge-gray' ?>"><?= e(str_replace('_', ' ', $log['action'])) ?></span></td>
                <td><?= e(str_replace('_', ' ', $log['module'])) ?></td>
                <td class="log-text"><?= e($log['description'] ?? '') ?></td>
                <td class="u-sub"><?= e($log['ip_address'] ?? '-') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($logs);
    $label   = 'log entries';
    $baseUrl = url('/admin/audit-logs');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
