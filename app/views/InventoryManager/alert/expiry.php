<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">
    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-block">
            <h2 class="page-title">Expiry Alerts</h2>
            <p class="page-subtitle">Batches with stock that are expired or expire within <?= (int) $near_expiry_days ?> days.</p>
        </div>

        <!-- Stock the sellable rule holds back. Nothing is removed automatically:
             the Inventory Manager decides whether to return it or write it off. -->
        <section class="unsellable-section">
            <h3 class="section-title">Unsellable, action needed</h3>
            <p class="page-subtitle">Batches with stock that are past expiry or have fewer than <?= (int) $min_shelf_life_days ?> days left. They cannot be sold.</p>
            <div class="table-card">
                <div class="ui-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Batch Number</th>
                            <th>Medicine Name</th>
                            <th>Expiry Date</th>
                            <th>Days Left</th>
                            <th>Quantity</th>
                            <th class="align-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($unsellable)): ?>
                        <tr>
                            <td colspan="6" class="empty-row">No unsellable stock.</td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($unsellable as $batch): ?>
                        <tr>
                            <td><?= e($batch['batch_number']) ?></td>
                            <td class="td-name"><?= e($batch['medicine_name']) ?></td>
                            <td><?= e(dt($batch['expiry_date'], 'M d, Y')) ?></td>
                            <td><?= (int) $batch['days_left'] ?></td>
                            <td><?= (int) $batch['quantity'] ?></td>
                            <td class="align-right">
                                <a class="btn-dispose" href="<?= url('/InventoryManager/supplier-returns/create?batch_id=' . (int) $batch['batch_id']) ?>">Return to supplier</a>
                                <a class="btn-dispose" href="<?= url('/InventoryManager/batches/' . (int) $batch['batch_id'] . '/adjust?type=' . Status::CHANGE_EXPIRED) ?>">Write off</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </section>

        <div class="summary-cards">
            <div class="summary-card">
                <div class="summary-icon expired"><?= icon('calendar', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Already Expired</p>
                    <p class="summary-value expired"><?= (int) $expired ?></p>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon soon30"><?= icon('triangle-alert', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Expiring in <?= (int) $near_expiry_days ?> Days</p>
                    <p class="summary-value soon30"><?= (int) $soon ?></p>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon soon60"><?= icon('package', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Units at Risk</p>
                    <p class="summary-value soon60"><?= (int) $at_risk ?></p>
                </div>
            </div>
        </div>

        <!-- Filters: a GET form, so the choices stay in the URL -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/expiry-alerts') ?>">
            <div class="search-box">
                <?= icon('search', 'material-symbols-outlined') ?>
                <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Search medicine or batch number...">
            </div>
            <select name="state" class="status-filter filter-select" aria-label="Status">
                <option value="">All</option>
                <option value="expired" <?= $filters['state'] === 'expired' ? 'selected' : '' ?>>Expired</option>
                <option value="soon" <?= $filters['state'] === 'soon' ? 'selected' : '' ?>>Expiring soon</option>
            </select>
            <button type="submit" class="btn-filter">Search</button>
            <a class="link-clear" href="<?= url('/InventoryManager/expiry-alerts') ?>">Clear</a>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Medicine Name</th>
                        <th>Batch Number</th>
                        <th>Expiry Date</th>
                        <th>Quantity at Risk</th>
                        <th>Days Until Expiry</th>
                        <th>Status</th>
                        <th class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($batches)): ?>
                    <tr>
                        <td colspan="7" class="empty-row">No batches are expired or close to expiry.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($batches as $batch): ?>
                    <?php
                    $daysLeft  = (int) $batch['days_left'];
                    $isExpired = $daysLeft < 0;
                    // Expired = red, 7 days or less = amber, otherwise the lighter "notice" colour.
                    if ($isExpired) {
                        $level = 'expired';
                        $dateCss = 'td-expiry-critical';
                    } elseif ($daysLeft <= 7) {
                        $level = 'soon30';
                        $dateCss = 'td-expiry-warning';
                    } else {
                        $level = 'soon60';
                        $dateCss = 'td-expiry-notice';
                    }
                    ?>
                    <tr>
                        <td class="td-name"><?= e($batch['medicine_name']) ?></td>
                        <td><?= e($batch['batch_number']) ?></td>
                        <td class="<?= $dateCss ?>"><?= e(dt($batch['expiry_date'], 'M d, Y')) ?></td>
                        <td><?= (int) $batch['quantity'] ?></td>
                        <td>
                            <span class="days-badge <?= $level ?>">
                                <?= $isExpired ? 'Expired ' . abs($daysLeft) . ' days ago' : ($daysLeft === 0 ? 'Today' : $daysLeft . ' Days') ?>
                            </span>
                        </td>
                        <td>
                            <span class="status-flag <?= $level ?>"><span class="status-dot <?= $level ?>"></span><?= $isExpired ? 'Expired' : 'Expiring Soon' ?></span>
                        </td>
                        <td class="align-right">
                            <a class="btn-dispose"
                               href="<?= url('/InventoryManager/supplier-returns/create?batch_id=' . (int) $batch['batch_id']) ?>">Return to supplier</a>
                            <?php if ($isExpired): ?>
                                <!-- Opens the stock correction form, ready to remove the expired units -->
                                <a class="btn-dispose"
                                   href="<?= url('/InventoryManager/batches/' . (int) $batch['batch_id'] . '/adjust?type=' . Status::CHANGE_EXPIRED) ?>">Dispose</a>
                            <?php else: ?>
                                <a class="btn-dispose"
                                   href="<?= url('/InventoryManager/stock-movements?batch_id=' . (int) $batch['batch_id']) ?>">History</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

    </div>
</main>
