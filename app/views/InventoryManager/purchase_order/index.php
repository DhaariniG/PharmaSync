<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h2 class="page-title">Purchase Orders</h2>
                <p class="page-subtitle">
                    <?php if ($supplier): ?>
                        Orders from <?= e($supplier['name']) ?>.
                        <a class="link-clear" href="<?= url('/InventoryManager/purchase-orders') ?>">Show all suppliers</a>
                    <?php else: ?>
                        Raise orders, follow the Admin's decision, and receive approved stock.
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?= url('/InventoryManager/purchase-orders/create') ?>" class="btn-add">
                <?= icon('plus', 'material-symbols-outlined', 'font-size:20px;') ?>
                Raise Purchase Order
            </a>
        </div>

        <div class="summary-cards">
            <div class="summary-card">
                <div>
                    <p class="summary-label">Total Orders</p>
                    <h3 class="summary-value"><?= (int) array_sum($counts) ?></h3>
                </div>
                <div class="summary-icon total"><?= icon('shopping-cart', 'material-symbols-outlined') ?></div>
            </div>
            <div class="summary-card">
                <div>
                    <p class="summary-label">Pending Approval</p>
                    <h3 class="summary-value"><?= (int) $counts[Status::PO_PENDING] ?></h3>
                </div>
                <div class="summary-icon pending"><?= icon('clock', 'material-symbols-outlined') ?></div>
            </div>
            <div class="summary-card">
                <div>
                    <p class="summary-label">Approved, to Receive</p>
                    <h3 class="summary-value"><?= (int) $counts[Status::PO_APPROVED] ?></h3>
                </div>
                <div class="summary-icon approved"><?= icon('circle-check', 'material-symbols-outlined') ?></div>
            </div>
            <div class="summary-card">
                <div>
                    <p class="summary-label">Received</p>
                    <h3 class="summary-value"><?= (int) $counts[Status::PO_RECEIVED] ?></h3>
                </div>
                <div class="summary-icon received"><?= icon('package', 'material-symbols-outlined') ?></div>
            </div>
        </div>

        <!-- Status filter, with the number of orders in each status -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/purchase-orders') ?>">
            <?php if ($filters['supplier_id']): ?>
                <input type="hidden" name="supplier_id" value="<?= (int) $filters['supplier_id'] ?>">
            <?php endif; ?>
            <select name="status" class="filter-select" aria-label="Status">
                <option value="">All statuses (<?= (int) array_sum($counts) ?>)</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                        <?= e($status) ?> (<?= (int) $counts[$status] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-filter">Filter</button>
            <a class="link-clear" href="<?= url('/InventoryManager/purchase-orders') ?>">Clear</a>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>PO Number</th>
                        <th>Supplier</th>
                        <th>Medicines</th>
                        <th class="align-center">Quantity</th>
                        <th>Total</th>
                        <th>Order Date</th>
                        <th>Status</th>
                        <th class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                    <tr>
                        <td colspan="8" class="empty-row">No purchase orders found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($orders as $order): ?>
                    <?php $number = InventoryPurchaseOrder::number((int) $order['purchase_id']); ?>
                    <tr>
                        <td class="td-po-number">
                            <?= e($number) ?>
                            <span class="td-medicine-category">by <?= e($order['created_by_name']) ?></span>
                        </td>
                        <td><?= e($order['supplier_name']) ?></td>
                        <td>
                            <?php foreach ($order['items'] as $item): ?>
                                <span class="td-medicine-name"><?= e($item['medicine_name']) ?> &times; <?= (int) $item['quantity_ordered'] ?></span>
                                <span class="td-medicine-category"><?= e($item['category_name']) ?> &middot; <?= money($item['unit_price']) ?> each</span>
                            <?php endforeach; ?>
                        </td>
                        <td class="td-center"><?= (int) array_sum(array_column($order['items'], 'quantity_ordered')) ?> Units</td>
                        <td><?= money($order['total_amount']) ?></td>
                        <td><?= e(dt($order['created_at'], 'M d, Y')) ?></td>
                        <td>
                            <span class="status-pill <?= e(strtolower($order['status'])) ?>"><?= e(strtoupper($order['status'])) ?></span>
                            <?php // The Admin's decision, shown read only. ?>
                            <?php if ($order['approved_by_name']): ?>
                                <span class="td-medicine-category">
                                    <?= $order['status'] === Status::PO_REJECTED ? 'Rejected' : 'Approved' ?>
                                    by <?= e($order['approved_by_name']) ?>, <?= e(dt($order['approved_at'], 'M d, Y')) ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($order['rejection_note']): ?>
                                <span class="td-rejection-note">Note: <?= e($order['rejection_note']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="align-right">
                            <div class="row-actions">
                                <?php if ($order['status'] === Status::PO_APPROVED): ?>
                                    <a class="btn-row-action" href="<?= url('/InventoryManager/purchase-orders/' . (int) $order['purchase_id'] . '/receive') ?>">Receive</a>
                                <?php elseif ($order['status'] === Status::PO_PENDING): ?>
                                    <form method="post" action="<?= url('/InventoryManager/purchase-orders/' . (int) $order['purchase_id'] . '/cancel') ?>"
                                          onsubmit="return confirm('Cancel <?= e($number) ?>? This cannot be undone.');">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="icon-btn delete" title="Cancel order" aria-label="Cancel order">
                                            <?= icon('x', 'material-symbols-outlined', 'font-size:20px;') ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="td-medicine-category">No action</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php
            $shown   = count($orders);
            $label   = 'orders';
            $baseUrl = url('/InventoryManager/purchase-orders');
            require __DIR__ . '/../partials/pagination.php';
            ?>
        </div>

    </div>
</main>
