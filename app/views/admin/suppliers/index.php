<?php
/**
 * Suppliers (read only). Variables: $suppliers, $summary, $filters, $statuses, paging.
 */
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Suppliers</h1>
        <p>View only. Suppliers are added and updated by the Inventory Manager.</p>
    </div>
</div>

<div class="stat-grid cols-3">
    <div class="stat-card">
        <div class="stat-label">Total Suppliers</div>
        <div class="stat-value"><?= (int) $summary['total'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active</div>
        <div class="stat-value"><?= (int) $summary['active'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Inactive</div>
        <div class="stat-value"><?= (int) $summary['inactive'] ?></div>
    </div>
</div>

<div class="panel">
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/suppliers') ?>">
        <span class="label">Filter by:</span>
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email or phone">
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Search</button>
        <a class="link-clear" href="<?= url('/admin/suppliers') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Supplier</th>
                <th>Contact</th>
                <th>Medicines Supplied</th>
                <th>Status</th>
                <th>View</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($suppliers)): ?>
            <tr><td colspan="5" class="empty-row">No suppliers found.</td></tr>
            <?php endif; ?>

            <?php foreach ($suppliers as $supplier): ?>
            <tr>
                <td>
                    <div class="u-name"><?= e($supplier['name']) ?></div>
                    <div class="u-sub"><?= e($supplier['address'] ?? '') ?></div>
                </td>
                <td>
                    <div><?= e($supplier['phone']) ?></div>
                    <div class="u-sub"><?= e($supplier['email'] ?? '-') ?></div>
                </td>
                <td><?= $supplier['medicines'] ? e($supplier['medicines']) : '<span class="u-sub">None yet</span>' ?></td>
                <td><span class="badge <?= $supplier['status'] === Status::SUPPLIER_ACTIVE ? 'badge-green' : 'badge-gray' ?>"><?= e($supplier['status']) ?></span></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= url('/admin/suppliers/detail?id=' . (int) $supplier['supplier_id']) ?>" title="View supplier"><i data-lucide="eye"></i></a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($suppliers);
    $label   = 'suppliers';
    $baseUrl = url('/admin/suppliers');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
