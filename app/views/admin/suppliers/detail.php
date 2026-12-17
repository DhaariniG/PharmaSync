<?php
/**
 * One supplier (read only) and its recent purchase orders.
 * Variables: $supplier, $orders (with items), $order_count
 */
$statusBadge = [
    Status::PO_PENDING   => 'badge-amber',
    Status::PO_APPROVED  => 'badge-teal',
    Status::PO_REJECTED  => 'badge-red',
    Status::PO_RECEIVED  => 'badge-green',
    Status::PO_CANCELLED => 'badge-gray',
];
require __DIR__ . '/../partials/layout_top.php';
?>

<a class="back-link" href="<?= url('/admin/suppliers') ?>"><i data-lucide="arrow-left"></i> Back to Suppliers</a>

<div class="detail-grid">
    <div class="panel">
        <div class="detail-header">
            <div class="avatar"><i data-lucide="warehouse"></i></div>
            <div>
                <h2><?= e($supplier['name']) ?></h2>
                <div class="sub">
                    Supplier #<?= (int) $supplier['supplier_id'] ?> &middot;
                    <span class="status-text <?= $supplier['status'] === Status::SUPPLIER_ACTIVE ? 'active' : 'inactive' ?>">● <?= e($supplier['status']) ?></span>
                </div>
            </div>
        </div>
        <div class="detail-section">
            <h3>Contact</h3>
            <div class="detail-row"><span class="k">Phone</span><span class="v"><?= e($supplier['phone']) ?></span></div>
            <div class="detail-row"><span class="k">Email</span><span class="v"><?= e($supplier['email'] ?? '-') ?></span></div>
            <div class="detail-row"><span class="k">Address</span><span class="v"><?= e($supplier['address'] ?? '-') ?></span></div>
            <div class="detail-row"><span class="k">Added</span><span class="v"><?= e(dt($supplier['created_at'], 'd M Y')) ?></span></div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><h2><i data-lucide="eye"></i> View Only</h2></div>
        <p class="readonly-note">Suppliers are managed by the Inventory Manager, who also raises purchase orders. You approve or reject them on PO Approvals.</p>
        <div class="action-list">
            <a href="<?= url('/admin/purchase-orders?status=all&supplier_id=' . (int) $supplier['supplier_id']) ?>" class="btn btn-outline">
                <i data-lucide="clipboard-check"></i> All <?= (int) $order_count ?> purchase orders
            </a>
        </div>
    </div>
</div>

<div class="panel section-gap">
    <div class="panel-header"><h2><i data-lucide="clipboard-list"></i> Recent Purchase Orders</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>PO Number</th>
                <th>Items</th>
                <th>Total</th>
                <th>Raised</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($orders)): ?>
            <tr><td colspan="5" class="empty-row">No purchase orders for this supplier yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $order): ?>
            <tr>
                <td><span class="po-number"><?= e(InventoryPurchaseOrder::number((int) $order['purchase_id'])) ?></span></td>
                <td>
                    <ul class="po-items">
                        <?php foreach ($order['items'] as $item): ?>
                            <li><?= e($item['medicine_name']) ?> <span class="qty">&times; <?= (int) $item['quantity_ordered'] ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </td>
                <td><?= money($order['total_amount']) ?></td>
                <td><?= e(dt($order['created_at'], 'M d, Y')) ?></td>
                <td><span class="badge <?= $statusBadge[$order['status']] ?? 'badge-gray' ?>"><?= e($order['status']) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
