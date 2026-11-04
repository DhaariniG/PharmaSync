<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h2 class="page-title">Stock &amp; Batches</h2>
                <p class="page-subtitle">Track all medicine batches and stock levels.</p>
            </div>
            <a href="<?= url('/InventoryManager/batches/create') ?>" class="btn-add">
                <?= icon('plus', 'material-symbols-outlined') ?>
                Add New Batch
            </a>
        </div>

        <div class="summary-cards">
            <div class="summary-card">
                <div>
                    <p class="summary-label">Total Batches</p>
                    <h3 class="summary-value"><?= (int) $summary['total'] ?></h3>
                </div>
                <div class="summary-icon total">
                    <?= icon('package', 'material-symbols-outlined') ?>
                </div>
            </div>
            <div class="summary-card">
                <div>
                    <p class="summary-label">Expiring in <?= (int) $near_expiry_days ?> Days</p>
                    <h3 class="summary-value"><?= (int) $summary['expiring'] ?></h3>
                </div>
                <div class="summary-icon warning">
                    <?= icon('triangle-alert', 'material-symbols-outlined') ?>
                </div>
            </div>
            <div class="summary-card">
                <div>
                    <p class="summary-label">Expired With Stock</p>
                    <h3 class="summary-value"><?= (int) $summary['expired'] ?></h3>
                </div>
                <div class="summary-icon danger">
                    <?= icon('circle-alert', 'material-symbols-outlined') ?>
                </div>
            </div>
        </div>

        <!-- Filters: a GET form, so the choices stay in the URL -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/batches') ?>">
            <select name="medicine_id" class="filter-select" aria-label="Medicine">
                <option value="">All medicines</option>
                <?php foreach ($medicines as $medicine): ?>
                    <option value="<?= (int) $medicine['medicine_id'] ?>"
                        <?= (string) $filters['medicine_id'] === (string) $medicine['medicine_id'] ? 'selected' : '' ?>>
                        <?= e($medicine['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="filter-select" aria-label="Status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="filter-label" for="expiring_days">Expiring within</label>
            <input type="number" id="expiring_days" name="expiring_days" class="filter-input" min="1" max="3650"
                   placeholder="days" value="<?= e($filters['expiring_days']) ?>">
            <button type="submit" class="btn-filter">Filter</button>
            <a class="link-clear" href="<?= url('/InventoryManager/batches') ?>">Clear</a>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Batch Number</th>
                        <th>Medicine</th>
                        <th>Mfg. Date</th>
                        <th>Expiry Date</th>
                        <th class="align-center">Quantity</th>
                        <th>Purchase Price</th>
                        <th>Selling Price</th>
                        <th>Status</th>
                        <th class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($batches)): ?>
                    <tr>
                        <td colspan="9" class="empty-row">No batches found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($batches as $batch): ?>
                    <?php
                    // Expiry date turns amber when it falls inside the near-expiry window.
                    $expiryCss  = (int) $batch['days_left'] <= $near_expiry_days ? 'td-warning' : 'td-muted';
                    $statusCss  = [Status::BATCH_AVAILABLE => 'badge-green', Status::BATCH_EXPIRED => 'badge-red', Status::BATCH_DEPLETED => 'badge-gray'];
                    ?>
                    <tr>
                        <td class="td-muted"><?= e($batch['batch_number']) ?></td>
                        <td class="td-name"><?= e($batch['medicine_name']) ?></td>
                        <td class="td-muted"><?= $batch['manufacture_date'] ? e(dt($batch['manufacture_date'], 'd/m/Y')) : '-' ?></td>
                        <td class="<?= $expiryCss ?>"><?= e(dt($batch['expiry_date'], 'd/m/Y')) ?></td>
                        <td class="td-center"><?= (int) $batch['quantity'] ?></td>
                        <td><?= money($batch['purchase_price']) ?></td>
                        <td><?= money($batch['selling_price']) ?></td>
                        <td><span class="badge <?= $statusCss[$batch['status']] ?? 'badge-gray' ?>"><?= e($batch['status']) ?></span></td>
                        <td class="align-right">
                            <div class="row-actions">
                                <a class="icon-btn" title="Stock history of this batch"
                                   href="<?= url('/InventoryManager/stock-movements?batch_id=' . (int) $batch['batch_id']) ?>">
                                    <?= icon('eye', 'material-symbols-outlined', 'font-size:20px;') ?>
                                </a>
                                <a class="icon-btn" title="Correct stock"
                                   href="<?= url('/InventoryManager/batches/' . (int) $batch['batch_id'] . '/adjust') ?>">
                                    <?= icon('pencil', 'material-symbols-outlined', 'font-size:20px;') ?>
                                </a>
                                <?php if ((int) $batch['quantity'] > 0): ?>
                                <a class="icon-btn" title="Return to supplier"
                                   href="<?= url('/InventoryManager/supplier-returns/create?batch_id=' . (int) $batch['batch_id']) ?>">
                                    <?= icon('rotate-cw', 'material-symbols-outlined', 'font-size:20px;') ?>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <?php
        $shown   = count($batches);
        $label   = 'batches';
        $baseUrl = url('/InventoryManager/batches');
        require __DIR__ . '/../partials/pagination.php';
        ?>

    </div>
</main>
