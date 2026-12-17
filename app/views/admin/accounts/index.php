<?php
/**
 * Accounts list. Variables: $accounts, $summary, $filters, $roles, $statuses,
 * paging ($total, $page, $pages, $per_page).
 */
$roleBadge = [
    Status::ROLE_ADMIN             => 'badge-teal',
    Status::ROLE_PHARMACIST        => 'badge-cyan',
    Status::ROLE_INVENTORY_MANAGER => 'badge-green',
    Status::ROLE_DELIVERY_PARTNER  => 'badge-amber',
    Status::ROLE_CUSTOMER          => 'badge-gray',
];
$statusCss = [
    Status::USER_ACTIVE    => 'active',
    Status::USER_INACTIVE  => 'inactive',
    Status::USER_SUSPENDED => 'suspended',
];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Accounts Management</h1>
        <p>Create staff accounts and activate or deactivate any account. Accounts are never deleted.</p>
    </div>
    <div class="page-head-actions">
        <a href="<?= url('/admin/accounts/create') ?>" class="btn btn-dark">
            <i data-lucide="user-plus"></i> Create Staff Account
        </a>
    </div>
</div>

<div class="stat-grid cols-4">
    <div class="stat-card">
        <div class="stat-label">Total Accounts</div>
        <div class="stat-value"><?= (int) $summary['total'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active Accounts</div>
        <div class="stat-value"><?= (int) $summary['active'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active Pharmacists</div>
        <div class="stat-value"><?= (int) $summary['pharmacists'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active Delivery Partners</div>
        <div class="stat-value"><?= (int) $summary['delivery_partners'] ?></div>
    </div>
</div>

<div class="panel">
    <!-- Search + filters: a GET form, so the choices stay in the URL -->
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/accounts') ?>">
        <span class="label">Filter by:</span>
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, NIC, email or phone">
        <select name="role" aria-label="Role">
            <option value="">All roles</option>
            <?php foreach ($roles as $role): ?>
                <option value="<?= e($role) ?>" <?= $filters['role'] === $role ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $role)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Search</button>
        <a class="link-clear" href="<?= url('/admin/accounts') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>User</th>
                <th>NIC</th>
                <th>Contact</th>
                <th>Role</th>
                <th>Status</th>
                <th>Last Login</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($accounts)): ?>
            <tr><td colspan="7" class="empty-row">No accounts found.</td></tr>
            <?php endif; ?>

            <?php foreach ($accounts as $account): ?>
            <?php
            $words    = preg_split('/\s+/', trim($account['full_name']));
            $initials = strtoupper(substr($words[0], 0, 1) . (count($words) > 1 ? substr(end($words), 0, 1) : ''));
            $detail   = url('/admin/accounts/detail?id=' . (int) $account['user_id']);
            ?>
            <tr>
                <td>
                    <div class="user-cell">
                        <div class="avatar"><?= e($initials) ?></div>
                        <div>
                            <div class="u-name"><?= e($account['full_name']) ?></div>
                            <div class="u-id">ID: <?= (int) $account['user_id'] ?></div>
                        </div>
                    </div>
                </td>
                <?php // The full NIC: the Admin needs it to spot and correct typos. ?>
                <td><?= e($account['nic'] ?? '-') ?></td>
                <td>
                    <div><?= e($account['email'] ?: '-') ?></div>
                    <div class="u-sub"><?= e($account['phone'] ?: '-') ?></div>
                </td>
                <td><span class="badge <?= $roleBadge[$account['role']] ?? 'badge-gray' ?>"><?= e(str_replace('_', ' ', $account['role'])) ?></span></td>
                <td><span class="status-text <?= $statusCss[$account['status']] ?? 'inactive' ?>">● <?= e($account['status']) ?></span></td>
                <td><?= e(dt($account['last_login'], 'M d, Y H:i')) ?></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= e($detail) ?>" title="View account"><i data-lucide="eye"></i></a>
                        <?php if ($account['role'] !== Status::ROLE_CUSTOMER): ?>
                            <a href="<?= e($detail . '&mode=edit') ?>" title="Edit contact details"><i data-lucide="pencil"></i></a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($accounts);
    $label   = 'accounts';
    $baseUrl = url('/admin/accounts');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
