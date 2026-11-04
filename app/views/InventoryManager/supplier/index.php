<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div>
            <h1 class="page-title">Suppliers</h1>
            <p class="page-subtitle">Manage your medicine suppliers and contacts.</p>
        </div>

        <div class="summary-cards">
            <div class="summary-card">
                <div class="summary-icon total"><?= icon('users', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Total Suppliers</p>
                    <p class="summary-value"><?= (int) $summary['total'] ?></p>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon active"><?= icon('circle-check', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Active Suppliers</p>
                    <p class="summary-value"><?= (int) $summary['active'] ?></p>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon inactive"><?= icon('x', 'material-symbols-outlined') ?></div>
                <div>
                    <p class="summary-label">Inactive Suppliers</p>
                    <p class="summary-value"><?= (int) $summary['inactive'] ?></p>
                </div>
            </div>
        </div>

        <div class="action-bar">
            <!-- Search + filter: a GET form, so the choices stay in the URL -->
            <form class="filter-form" method="get" action="<?= url('/InventoryManager/suppliers') ?>">
                <div class="search-box">
                    <?= icon('search', 'material-symbols-outlined') ?>
                    <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name, email or phone...">
                </div>
                <select name="status" class="filter-select" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-filter">Search</button>
                <a class="link-clear" href="<?= url('/InventoryManager/suppliers') ?>">Clear</a>
            </form>
            <a href="<?= url('/InventoryManager/suppliers/create') ?>" class="btn-add">
                <?= icon('plus', 'material-symbols-outlined') ?>
                Add Supplier
            </a>
        </div>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Supplier Name</th>
                        <th>Phone</th>
                        <th>Email</th>
                        <th>Medicines Supplied</th>
                        <th>Status</th>
                        <th class="align-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($suppliers)): ?>
                    <tr>
                        <td colspan="6" class="empty-row">No suppliers found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($suppliers as $supplier): ?>
                    <?php
                    // Show the first two medicine names as tags, then "+N more".
                    $medicineNames = $supplier['medicines'] ? explode(', ', $supplier['medicines']) : [];
                    $isActive      = $supplier['status'] === Status::SUPPLIER_ACTIVE;
                    ?>
                    <tr>
                        <td>
                            <div class="supplier-name-cell">
                                <span class="supplier-name"><?= e($supplier['name']) ?></span>
                                <span class="supplier-location"><?= e($supplier['address'] ?? '') ?></span>
                            </div>
                        </td>
                        <td><?= e($supplier['phone']) ?></td>
                        <td><?= $supplier['email'] ? e($supplier['email']) : '-' ?></td>
                        <td>
                            <div class="tag-list">
                                <?php if (!$medicineNames): ?>
                                    <span class="td-muted">None yet</span>
                                <?php endif; ?>
                                <?php foreach (array_slice($medicineNames, 0, 2) as $name): ?>
                                    <span class="tag"><?= e($name) ?></span>
                                <?php endforeach; ?>
                                <?php if (count($medicineNames) > 2): ?>
                                    <span class="tag">+<?= count($medicineNames) - 2 ?> more</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><span class="badge <?= $isActive ? 'badge-green' : 'badge-gray' ?>"><?= e($supplier['status']) ?></span></td>
                        <td>
                            <div class="row-actions">
                                <a class="icon-btn view" title="Purchase orders from this supplier"
                                   href="<?= url('/InventoryManager/purchase-orders?supplier_id=' . (int) $supplier['supplier_id']) ?>">
                                    <?= icon('eye', 'material-symbols-outlined', 'font-size:20px;') ?>
                                </a>
                                <a class="icon-btn edit" title="Edit"
                                   href="<?= url('/InventoryManager/suppliers/' . (int) $supplier['supplier_id'] . '/edit') ?>">
                                    <?= icon('pencil', 'material-symbols-outlined', 'font-size:20px;') ?>
                                </a>
                                <!-- Nothing is deleted: Deactivate only sets the status to Inactive. -->
                                <?php if ($isActive): ?>
                                <form method="post" action="<?= url('/InventoryManager/suppliers/' . (int) $supplier['supplier_id'] . '/deactivate') ?>"
                                      onsubmit="return confirm('Deactivate this supplier? It will not appear on new purchase orders, but its history is kept.');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="icon-btn delete" title="Deactivate" aria-label="Deactivate">
                                        <?= icon('x', 'material-symbols-outlined', 'font-size:20px;') ?>
                                    </button>
                                </form>
                                <?php else: ?>
                                <form method="post" action="<?= url('/InventoryManager/suppliers/' . (int) $supplier['supplier_id'] . '/reactivate') ?>"
                                      onsubmit="return confirm('Reactivate this supplier?');">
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
            $shown   = count($suppliers);
            $label   = 'suppliers';
            $baseUrl = url('/InventoryManager/suppliers');
            require __DIR__ . '/../partials/pagination.php';
            ?>
        </div>

    </div>
</main>
