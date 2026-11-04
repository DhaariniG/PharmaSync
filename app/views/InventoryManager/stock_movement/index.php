<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-block">
            <h1 class="page-title">Stock Movements</h1>
            <p class="page-subtitle">
                <?php if ($batch): ?>
                    History of batch <?= e($batch['batch_number']) ?> (<?= e($batch['medicine_name']) ?>).
                    <a class="link-clear" href="<?= url('/InventoryManager/stock-movements') ?>">Show all batches</a>
                <?php else: ?>
                    Every stock change across all batches. This log cannot be edited.
                <?php endif; ?>
            </p>
        </div>

        <div class="summary-cards">
            <div class="summary-card">
                <div class="summary-icon total"><?= icon('activity', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Movements</p>
                    <h3 class="summary-value"><?= (int) $total ?></h3>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon in"><?= icon('plus', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Units In</p>
                    <h3 class="summary-value in"><?= (int) $totals['in'] ?></h3>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon out"><?= icon('minus', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Units Out</p>
                    <h3 class="summary-value out"><?= (int) $totals['out'] ?></h3>
                </div>
            </div>
        </div>

        <!-- Filters: a GET form, so the choices stay in the URL -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/stock-movements') ?>">
            <?php if ($filters['batch_id']): ?>
                <input type="hidden" name="batch_id" value="<?= (int) $filters['batch_id'] ?>">
            <?php endif; ?>
            <label class="filter-label" for="date_from">From</label>
            <input type="date" id="date_from" name="date_from" class="filter-input" value="<?= e($filters['date_from']) ?>">
            <label class="filter-label" for="date_to">To</label>
            <input type="date" id="date_to" name="date_to" class="filter-input" value="<?= e($filters['date_to']) ?>">
            <select name="medicine_id" class="filter-select" aria-label="Medicine">
                <option value="">All medicines</option>
                <?php foreach ($medicines as $medicine): ?>
                    <option value="<?= (int) $medicine['medicine_id'] ?>"
                        <?= (string) $filters['medicine_id'] === (string) $medicine['medicine_id'] ? 'selected' : '' ?>>
                        <?= e($medicine['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="type" class="filter-select" aria-label="Movement type">
                <option value="">All types</option>
                <?php foreach ($types as $type): ?>
                    <option value="<?= e($type) ?>" <?= $filters['type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-filter">Filter</button>
            <a class="link-clear" href="<?= url('/InventoryManager/stock-movements') ?>">Clear</a>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Medicine Name</th>
                        <th>Batch Number</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Reference</th>
                        <th>By</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($movements)): ?>
                    <tr>
                        <td colspan="8" class="empty-row">No stock movements found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($movements as $movement): ?>
                    <?php
                    // Green = stock in, red = stock out, grey = expired stock thrown away.
                    $quantity = (int) $movement['quantity'];
                    if ($movement['change_type'] === Status::CHANGE_EXPIRED) {
                        $css = 'disposed';
                    } elseif ($quantity > 0) {
                        $css = 'in';
                    } else {
                        $css = 'out';
                    }
                    ?>
                    <tr>
                        <td class="td-muted"><?= e(dt($movement['created_at'], 'd M Y, g:i a')) ?></td>
                        <td class="td-name"><?= e($movement['medicine_name']) ?></td>
                        <td class="td-muted"><?= e($movement['batch_number']) ?></td>
                        <td><span class="movement-badge <?= $css ?>"><?= e($movement['change_type']) ?></span></td>
                        <td><span class="qty-value <?= $css ?>"><?= $quantity > 0 ? '+' . $quantity : $quantity ?></span></td>
                        <td><?= e(InventoryStockMovement::referenceLabel($movement['reference_type'], $movement['reference_id'])) ?></td>
                        <td class="td-muted"><?= e($movement['user_name']) ?></td>
                        <td><span class="td-note"><?= e($movement['notes'] ?? '') ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php
            $shown   = count($movements);
            $label   = 'movements';
            $baseUrl = url('/InventoryManager/stock-movements');
            require __DIR__ . '/../partials/pagination.php';
            ?>
        </div>

        <div class="widgets-row">
            <div class="widget-card">
                <div class="widget-header">
                    <h3>Recent Expired Stock Disposal</h3>
                    <a href="<?= url('/InventoryManager/stock-movements?type=' . Status::CHANGE_EXPIRED) ?>" class="view-all-link">View All</a>
                </div>
                <?php if (empty($disposals)): ?>
                    <p class="td-muted">No expired stock has been disposed of yet.</p>
                <?php endif; ?>
                <?php foreach ($disposals as $disposal): ?>
                <div class="disposal-item">
                    <div class="disposal-item-left">
                        <div class="disposal-icon"><?= icon('trash-2', 'material-symbols-outlined') ?></div>
                        <div>
                            <p class="disposal-med-name"><?= e($disposal['medicine_name']) ?> (Exp <?= e(dt($disposal['expiry_date'], 'm/y')) ?>)</p>
                            <p class="disposal-batch">Batch: <?= e($disposal['batch_number']) ?></p>
                        </div>
                    </div>
                    <div>
                        <p class="disposal-qty"><?= (int) $disposal['quantity'] ?> Units</p>
                        <p class="disposal-time"><?= e(dt($disposal['created_at'], 'd M Y')) ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="widget-card">
                <div class="widget-header">
                    <h3>Purchase Orders</h3>
                    <a href="<?= url('/InventoryManager/purchase-orders') ?>" class="view-all-link">View All</a>
                </div>
                <div class="status-row">
                    <span class="label">Waiting for Admin approval</span>
                    <span class="value"><?= (int) $po_pending ?></span>
                </div>
                <div class="status-row">
                    <span class="label">Approved, waiting for delivery</span>
                    <span class="value"><?= (int) $po_approved ?></span>
                </div>
            </div>
        </div>

    </div>
</main>
