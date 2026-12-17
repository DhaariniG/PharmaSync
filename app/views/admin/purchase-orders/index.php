<?php
/**
 * PO Approvals. Variables: $orders (with items), $counts, $suppliers,
 * $filters, $statuses, paging.
 * Approve / Reject appear only on Pending orders. Reject needs a reason.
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

<div class="page-head">
    <div>
        <h1>Purchase Order Approvals</h1>
        <p>Approve or reject purchase orders raised by the Inventory Manager. You cannot create, edit or receive orders.</p>
    </div>
</div>

<!-- One tab per status, with the real count. Each tab is a link (GET filter). -->
<div class="panel">
    <div class="tabs">
        <?php foreach ($statuses as $status): ?>
            <a class="tab<?= $filters['status'] === $status ? ' active' : '' ?>"
               href="<?= url('/admin/purchase-orders?status=' . urlencode($status) . ($filters['supplier_id'] ? '&supplier_id=' . (int) $filters['supplier_id'] : '')) ?>">
                <?= e($status) ?> <span class="tab-count"><?= (int) $counts[$status] ?></span>
            </a>
        <?php endforeach; ?>
        <a class="tab<?= $filters['status'] === '' ? ' active' : '' ?>"
           href="<?= url('/admin/purchase-orders?status=all' . ($filters['supplier_id'] ? '&supplier_id=' . (int) $filters['supplier_id'] : '')) ?>">
            All <span class="tab-count"><?= (int) array_sum($counts) ?></span>
        </a>
    </div>

    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/purchase-orders') ?>">
        <input type="hidden" name="status" value="<?= e($filters['status'] ?: 'all') ?>">
        <span class="label">Supplier:</span>
        <select name="supplier_id" aria-label="Supplier">
            <option value="">All suppliers</option>
            <?php foreach ($suppliers as $supplier): ?>
                <option value="<?= (int) $supplier['supplier_id'] ?>"
                    <?= (string) $filters['supplier_id'] === (string) $supplier['supplier_id'] ? 'selected' : '' ?>>
                    <?= e($supplier['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/purchase-orders') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>PO Number</th>
                <th>Supplier</th>
                <th>Items</th>
                <th>Total</th>
                <th>Raised</th>
                <th>Status</th>
                <th>Decision</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($orders)): ?>
            <tr><td colspan="7" class="empty-row">No purchase orders found.</td></tr>
            <?php endif; ?>

            <?php foreach ($orders as $order): ?>
            <?php $number = InventoryPurchaseOrder::number((int) $order['purchase_id']); ?>
            <tr>
                <td><span class="po-number"><?= e($number) ?></span></td>
                <td><?= e($order['supplier_name']) ?></td>
                <td>
                    <ul class="po-items">
                        <?php foreach ($order['items'] as $item): ?>
                            <li><?= e($item['medicine_name']) ?> <span class="qty">&times; <?= (int) $item['quantity_ordered'] ?> @ <?= money($item['unit_price']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </td>
                <td><?= money($order['total_amount']) ?></td>
                <td>
                    <?= e(dt($order['created_at'], 'M d, Y')) ?>
                    <span class="po-reason">by <?= e($order['created_by_name']) ?></span>
                </td>
                <td><span class="badge <?= $statusBadge[$order['status']] ?? 'badge-gray' ?>"><?= e($order['status']) ?></span></td>
                <td>
                    <?php if ($order['status'] === Status::PO_PENDING): ?>
                        <div class="po-actions">
                            <form class="inline-form" method="post" action="<?= url('/admin/purchase-orders/approve') ?>"
                                  onsubmit="return confirm('Approve <?= e($number) ?> for <?= e(money($order['total_amount'])) ?>?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="purchase_id" value="<?= (int) $order['purchase_id'] ?>">
                                <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="check"></i> Approve</button>
                            </form>
                            <!-- <details> opens the reason box without any JavaScript -->
                            <details class="reject-box">
                                <summary class="btn btn-outline btn-sm"><i data-lucide="x"></i> Reject</summary>
                                <form method="post" action="<?= url('/admin/purchase-orders/reject') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="purchase_id" value="<?= (int) $order['purchase_id'] ?>">
                                    <label for="note-<?= (int) $order['purchase_id'] ?>">Reason (required, shown to the Inventory Manager)</label>
                                    <textarea id="note-<?= (int) $order['purchase_id'] ?>" name="rejection_note" maxlength="1000" required></textarea>
                                    <button type="submit" class="btn btn-danger btn-sm">Reject <?= e($number) ?></button>
                                </form>
                            </details>
                        </div>
                    <?php elseif ($order['approved_by_name']): ?>
                        <?= $order['status'] === Status::PO_REJECTED ? 'Rejected' : 'Approved' ?>
                        by <?= e($order['approved_by_name']) ?>
                        <span class="po-reason"><?= e(dt($order['approved_at'], 'M d, Y g:i a')) ?></span>
                        <?php if ($order['rejection_note']): ?>
                            <span class="po-reason">Reason: <?= e($order['rejection_note']) ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="po-reason">No decision (<?= e(strtolower($order['status'])) ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($orders);
    $label   = 'purchase orders';
    $baseUrl = url('/admin/purchase-orders');
    $filters = ['status' => $filters['status'] ?: 'all', 'supplier_id' => $filters['supplier_id']];
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
