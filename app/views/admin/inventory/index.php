<?php
/**
 * Inventory (read only). Variables: $medicines, $summary, $filters, $statuses, paging.
 * Stock = sellable stock (InventoryBatch::sellableSql()).
 */
$statusBadge = [
    Status::MEDICINE_ACTIVE       => 'badge-green',
    Status::MEDICINE_INACTIVE     => 'badge-gray',
    Status::MEDICINE_DISCONTINUED => 'badge-red',
];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Inventory</h1>
        <p>View only. Medicines, batches and stock are managed by the Inventory Manager.</p>
    </div>
</div>

<div class="stat-grid cols-3">
    <a class="stat-card accent-red" href="<?= url('/admin/inventory?stock=low') ?>">
        <div class="stat-label">Low Stock (Active medicines)</div>
        <div class="stat-value"><?= (int) $summary['low_stock'] ?></div>
    </a>
    <div class="stat-card accent-amber">
        <div class="stat-label">Batches Expiring in <?= (int) $near_expiry_days ?> Days</div>
        <div class="stat-value"><?= (int) $summary['expiring'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Sellable Stock Value</div>
        <div class="stat-value"><?= money($summary['stock_value']) ?></div>
    </div>
</div>

<div class="panel">
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/inventory') ?>">
        <span class="label">Filter by:</span>
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Medicine or generic name">
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="stock" aria-label="Stock level">
            <option value="">Any stock level</option>
            <option value="low" <?= $filters['stock'] === 'low' ? 'selected' : '' ?>>Below reorder level</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Search</button>
        <a class="link-clear" href="<?= url('/admin/inventory') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Medicine</th>
                <th>Category</th>
                <th>Sellable Stock</th>
                <th>Reorder Level</th>
                <th>Nearest Expiry</th>
                <th>Status</th>
                <th>View</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($medicines)): ?>
            <tr><td colspan="7" class="empty-row">No medicines found.</td></tr>
            <?php endif; ?>

            <?php foreach ($medicines as $medicine): ?>
            <?php $low = $medicine['stock'] < $medicine['reorder_level'] || (int) $medicine['stock'] === 0; ?>
            <tr>
                <td>
                    <div class="u-name"><?= e($medicine['name']) ?></div>
                    <div class="u-sub"><?= e($medicine['generic_name'] ?? '') ?></div>
                </td>
                <td><?= e($medicine['category_name']) ?></td>
                <td class="<?= $low ? 'stock-low' : '' ?>"><?= (int) $medicine['stock'] ?></td>
                <td><?= (int) $medicine['reorder_level'] ?></td>
                <td><?= $medicine['nearest_expiry'] ? e(dt($medicine['nearest_expiry'], 'M d, Y')) : '<span class="u-sub">No stock</span>' ?></td>
                <td><span class="badge <?= $statusBadge[$medicine['status']] ?? 'badge-gray' ?>"><?= e($medicine['status']) ?></span></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= url('/admin/inventory/detail?id=' . (int) $medicine['medicine_id']) ?>" title="View batches and movements"><i data-lucide="eye"></i></a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($medicines);
    $label   = 'medicines';
    $baseUrl = url('/admin/inventory');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
