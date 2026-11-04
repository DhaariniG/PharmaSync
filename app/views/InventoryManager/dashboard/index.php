<?php
/**
 * Inventory Manager dashboard. Every number is live (see the controller).
 * Each card is a link to the screen that shows the details behind it.
 */
$cardList = [
    ['Active Medicines',            (string) (int) $cards['active_medicines'], 'briefcase-medical', 'primary', '/InventoryManager/medicines?status=Active'],
    ['Sellable Stock Value',        money($cards['stock_value']),              'credit-card',       'primary', '/InventoryManager/reports/inventory'],
    ['Sellable Units',              (string) (int) $cards['sellable_units'],   'package',           'primary', '/InventoryManager/reports/inventory'],
    ['Unsellable Units',            (string) (int) $cards['unsellable_units'], 'circle-alert',      'error',   '/InventoryManager/expiry-alerts'],
    ['Unsellable Batches',          (string) (int) $cards['unsellable_batches'], 'triangle-alert',  'error',   '/InventoryManager/expiry-alerts'],
    ['Low Stock',                   (string) (int) $cards['low_stock'],        'triangle-alert',    'error',   '/InventoryManager/low-stock'],
    ['Expiring in ' . $near_expiry_days . ' Days', (string) (int) $cards['near_expiry'], 'calendar', 'warning', '/InventoryManager/expiry-alerts?state=soon'],
    ['Expired With Stock',          (string) (int) $cards['expired'],          'circle-alert',      'error',   '/InventoryManager/expiry-alerts?state=expired'],
    ['POs Waiting for Approval',    (string) (int) $cards['po_pending'],       'clock',             'warning', '/InventoryManager/purchase-orders?status=Pending'],
    ['Approved POs to Receive',     (string) (int) $cards['po_approved'],      'package',           'primary', '/InventoryManager/purchase-orders?status=Approved'],
    ['Pending Stock Requests',      (string) (int) $cards['requests_pending'], 'hand',              'warning', '/InventoryManager/stock-requests?status=Pending'],
];
?>
<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">
    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div>
            <h2 class="page-title">Inventory Overview</h2>
            <p class="page-subtitle">Live status of your stock and supply chain.</p>
        </div>

        <!-- Row 1: stat cards, each a link to its screen -->
        <div class="stats-grid">
            <?php foreach ($cardList as [$label, $value, $iconName, $colour, $link]): ?>
            <a class="card stat-card" href="<?= url($link) ?>">
                <div class="stat-icon <?= $colour ?>">
                    <?= icon($iconName, 'material-symbols-outlined') ?>
                </div>
                <div>
                    <p class="stat-label"><?= e($label) ?></p>
                    <p class="stat-value"><?= e($value) ?></p>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Row 2: lowest stock + latest stock movements -->
        <div class="row-10col">
            <div class="card col-span-4">
                <div class="card-header">
                    <h3>Lowest Stock</h3>
                    <a href="<?= url('/InventoryManager/low-stock') ?>" class="view-all-link">View All</a>
                </div>
                <?php if (empty($low_stock)): ?>
                    <p class="empty-row">No medicines are low on stock.</p>
                <?php endif; ?>
                <?php foreach ($low_stock as $medicine): ?>
                <div class="alert-item">
                    <div class="alert-item-left">
                        <?= icon('triangle-alert', 'material-symbols-outlined') ?>
                        <div>
                            <p class="alert-med-name"><?= e($medicine['name']) ?></p>
                            <p class="alert-med-detail"><?= e($medicine['category_name']) ?></p>
                        </div>
                    </div>
                    <div>
                        <p class="alert-qty"><?= (int) $medicine['stock'] ?> Units</p>
                        <p class="alert-min">Min: <?= (int) $medicine['reorder_level'] ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="card table-card col-span-6">
                <div class="table-card-header">
                    <h3>Latest Stock Movements</h3>
                    <a href="<?= url('/InventoryManager/stock-movements') ?>" class="view-all-link">View All</a>
                </div>
                <div class="ui-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Medicine</th>
                            <th>Batch No</th>
                            <th>Type</th>
                            <th class="align-right">Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movements)): ?>
                        <tr>
                            <td colspan="5" class="empty-row">No stock movements yet.</td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($movements as $movement): ?>
                        <?php $quantity = (int) $movement['quantity']; ?>
                        <tr>
                            <td><?= e(dt($movement['created_at'], 'M d, Y')) ?></td>
                            <td><?= e($movement['medicine_name']) ?></td>
                            <td><?= e($movement['batch_number']) ?></td>
                            <td><?= e($movement['change_type']) ?></td>
                            <td class="align-right">
                                <span class="status-badge <?= $quantity > 0 ? 'stock-in' : 'critical' ?>"><?= $quantity > 0 ? '+' . $quantity : $quantity ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</main>

<a class="fab" href="<?= url('/InventoryManager/medicines/create') ?>" title="Add Medicine" aria-label="Add Medicine">
    <?= icon('plus', 'material-symbols-outlined', 'font-size:28px;') ?>
</a>
