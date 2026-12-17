<?php
/**
 * One medicine (read only): its batches and its recent stock movements.
 * Variables: $medicine, $batches, $movements
 */
$batchBadge = [
    Status::BATCH_AVAILABLE => 'badge-green',
    Status::BATCH_EXPIRED   => 'badge-red',
    Status::BATCH_DEPLETED  => 'badge-gray',
];
require __DIR__ . '/../partials/layout_top.php';
?>

<a class="back-link" href="<?= url('/admin/inventory') ?>"><i data-lucide="arrow-left"></i> Back to Inventory</a>

<div class="page-head">
    <div>
        <h1><?= e($medicine['name']) ?></h1>
        <p><?= e($medicine['generic_name'] ?? '') ?> &middot; <?= e($medicine['category_name']) ?> &middot; <?= money($medicine['unit_price']) ?></p>
    </div>
    <div class="page-head-actions">
        <span class="badge <?= $medicine['status'] === Status::MEDICINE_ACTIVE ? 'badge-green' : 'badge-gray' ?>"><?= e($medicine['status']) ?></span>
    </div>
</div>

<div class="stat-grid cols-3">
    <div class="stat-card<?= $medicine['stock'] < $medicine['reorder_level'] ? ' accent-red' : '' ?>">
        <div class="stat-label">Sellable Stock</div>
        <div class="stat-value"><?= (int) $medicine['stock'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Reorder Level</div>
        <div class="stat-value"><?= (int) $medicine['reorder_level'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Nearest Expiry</div>
        <div class="stat-value"><?= $medicine['nearest_expiry'] ? e(dt($medicine['nearest_expiry'], 'M d, Y')) : '-' ?></div>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2><i data-lucide="package"></i> Batches</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Batch</th>
                <th>Supplier</th>
                <th>Expiry</th>
                <th>Quantity</th>
                <th>Purchase Price</th>
                <th>Selling Price</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($batches)): ?>
            <tr><td colspan="7" class="empty-row">This medicine has no batches.</td></tr>
            <?php endif; ?>
            <?php foreach ($batches as $batch): ?>
            <tr>
                <td><?= e($batch['batch_number']) ?></td>
                <td><?= e($batch['supplier_name']) ?></td>
                <td><?= e(dt($batch['expiry_date'], 'M d, Y')) ?></td>
                <td><?= (int) $batch['quantity'] ?></td>
                <td><?= money($batch['purchase_price']) ?></td>
                <td><?= money($batch['selling_price']) ?></td>
                <td><span class="badge <?= $batchBadge[$batch['status']] ?? 'badge-gray' ?>"><?= e($batch['status']) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="panel section-gap">
    <div class="panel-header"><h2><i data-lucide="shuffle"></i> Recent Stock Movements</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Batch</th>
                <th>Type</th>
                <th>Quantity</th>
                <th>Reference</th>
                <th>By</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($movements)): ?>
            <tr><td colspan="7" class="empty-row">No stock movements yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($movements as $movement): ?>
            <?php $quantity = (int) $movement['quantity']; ?>
            <tr>
                <td><?= e(dt($movement['created_at'], 'M d, Y g:i a')) ?></td>
                <td><?= e($movement['batch_number']) ?></td>
                <td><?= e($movement['change_type']) ?></td>
                <td class="<?= $quantity < 0 ? 'stock-low' : 'stock-in' ?>"><?= $quantity > 0 ? '+' . $quantity : $quantity ?></td>
                <td><?= e(InventoryStockMovement::referenceLabel($movement['reference_type'], $movement['reference_id'])) ?></td>
                <td><?= e($movement['user_name']) ?></td>
                <td class="u-sub"><?= e($movement['notes'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<p class="readonly-note">View only. Stock and batches are managed by the Inventory Manager.</p>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
