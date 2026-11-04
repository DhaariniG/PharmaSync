<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h2 class="page-title">Medicines</h2>
                <p class="page-subtitle">Manage all medicine records in the system.</p>
            </div>
            <a href="<?= url('/InventoryManager/medicines/create') ?>" class="btn-add">
                <?= icon('plus', 'material-symbols-outlined') ?>
                Add Medicine
            </a>
        </div>

        <!-- Search + filters: a GET form, so the choices stay in the URL -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/medicines') ?>">
            <div class="search-box">
                <?= icon('search', 'material-symbols-outlined') ?>
                <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name or generic name...">
            </div>
            <div class="filter-form">
                <select name="category_id" class="filter-select" aria-label="Category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['category_id'] ?>"
                            <?= (string) $filters['category_id'] === (string) $category['category_id'] ? 'selected' : '' ?>>
                            <?= e($category['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="filter-select" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-filter">Search</button>
                <a class="link-clear" href="<?= url('/InventoryManager/medicines') ?>">Clear</a>
            </div>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Medicine Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Reorder Level</th>
                        <th>Prescription</th>
                        <th>Status</th>
                        <th class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($medicines)): ?>
                    <tr>
                        <td colspan="8" class="empty-row">No medicines found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($medicines as $medicine): ?>
                    <tr>
                        <td class="td-medicine-name">
                            <?= e($medicine['name']) ?>
                            <?php if ($medicine['generic_name']): ?>
                                <br><span class="td-muted"><?= e($medicine['generic_name']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="td-muted"><?= e($medicine['category_name']) ?></td>
                        <td><?= money($medicine['unit_price']) ?></td>
                        <!-- Sellable stock; red when it is below the reorder level -->
                        <td<?= $medicine['stock'] < $medicine['reorder_level'] ? ' class="td-danger"' : '' ?>><?= (int) $medicine['stock'] ?></td>
                        <td><?= (int) $medicine['reorder_level'] ?></td>
                        <td>
                            <?php if ($medicine['requires_prescription']): ?>
                                <span class="badge badge-red">Yes</span>
                            <?php else: ?>
                                <span class="badge badge-green">No</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            // Active = green, Inactive = gray, Discontinued = red
                            $statusBadge = [Status::MEDICINE_ACTIVE => 'badge-green', Status::MEDICINE_INACTIVE => 'badge-gray', Status::MEDICINE_DISCONTINUED => 'badge-red'];
                            ?>
                            <span class="badge <?= e($statusBadge[$medicine['status']] ?? 'badge-gray') ?>"><?= e($medicine['status']) ?></span>
                        </td>
                        <td class="align-right">
                            <div class="row-actions">
                                <a class="icon-btn" href="<?= url('/InventoryManager/medicines/' . (int) $medicine['medicine_id'] . '/edit') ?>" title="Edit">
                                    <?= icon('pencil', 'material-symbols-outlined', 'font-size:20px;') ?>
                                </a>
                                <!-- POST forms (not links) so a crawler or a stray click cannot change data.
                                     Nothing is ever deleted: Deactivate only sets the status to Inactive. -->
                                <?php if ($medicine['status'] === Status::MEDICINE_ACTIVE): ?>
                                <form method="post" action="<?= url('/InventoryManager/medicines/' . (int) $medicine['medicine_id'] . '/deactivate') ?>"
                                      onsubmit="return confirm('Deactivate this medicine? It will no longer be sold, but its records are kept and you can reactivate it later.');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="icon-btn icon-btn-danger" title="Deactivate" aria-label="Deactivate">
                                        <?= icon('x', 'material-symbols-outlined', 'font-size:20px;') ?>
                                    </button>
                                </form>
                                <?php else: ?>
                                <form method="post" action="<?= url('/InventoryManager/medicines/' . (int) $medicine['medicine_id'] . '/reactivate') ?>"
                                      onsubmit="return confirm('Reactivate this medicine? It will be available for sale again.');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="icon-btn" title="Reactivate" aria-label="Reactivate">
                                        <?= icon('rotate-cw', 'material-symbols-outlined', 'font-size:20px;') ?>
                                    </button>
                                </form>
                                <?php endif; ?>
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
            $baseUrl = url('/InventoryManager/medicines');
            require __DIR__ . '/../partials/pagination.php';
            ?>
        </div>

        <div class="widgets-grid">
            <a class="widget-card" href="<?= url('/InventoryManager/low-stock') ?>">
                <div class="widget-top">
                    <span class="widget-label">Low Stock</span>
                    <?= icon('triangle-alert', 'material-symbols-outlined', 'color:var(--color-error);') ?>
                </div>
                <p class="widget-value"><?= (int) $low_stock_count ?></p>
                <p class="widget-note">Active medicines below reorder level</p>
            </a>
            <a class="widget-card widget-warning" href="<?= url('/InventoryManager/expiry-alerts') ?>">
                <div class="widget-top">
                    <span class="widget-label">Expiring Soon</span>
                    <?= icon('calendar', 'material-symbols-outlined', 'color:#F59E0B;') ?>
                </div>
                <p class="widget-value"><?= (int) $expiring_count ?></p>
                <p class="widget-note">Batches within the next <?= (int) $near_expiry_days ?> days</p>
            </a>
            <div class="widget-card widget-info">
                <div class="widget-top">
                    <span class="widget-label">Total Inventory Value</span>
                    <?= icon('credit-card', 'material-symbols-outlined', 'color:var(--color-secondary);') ?>
                </div>
                <p class="widget-value"><?= money($stock_value) ?></p>
                <p class="widget-note">Sellable stock at purchase price</p>
            </div>
        </div>

    </div>
</main>
