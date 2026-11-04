<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">
        <div class="content-inner">

            <?php require __DIR__ . '/../partials/flash.php'; ?>

            <div class="page-header-row">
                <div>
                    <h1 class="page-title">Low Stock Alerts</h1>
                    <p class="page-subtitle">Active medicines whose sellable stock is below their reorder level, or zero.</p>
                </div>
                <a href="<?= url('/InventoryManager/purchase-orders/create') ?>" class="btn-bulk-po">
                    <?= icon('shopping-cart', 'material-symbols-outlined') ?>
                    Raise Purchase Order
                </a>
            </div>

            <div class="summary-cards">
                <div class="summary-card">
                    <div class="summary-icon-box critical"><?= icon('triangle-alert', 'material-symbols-outlined') ?></div>
                    <div>
                        <p class="summary-label">Total Low Stock</p>
                        <h3 class="summary-value critical"><?= (int) $total ?></h3>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon-box warning"><?= icon('circle-alert', 'material-symbols-outlined') ?></div>
                    <div>
                        <p class="summary-label">Critical (empty or under half)</p>
                        <h3 class="summary-value warning"><?= (int) $critical ?></h3>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon-box success"><?= icon('shield-check', 'material-symbols-outlined') ?></div>
                    <div>
                        <p class="summary-label">Open Purchase Orders</p>
                        <h3 class="summary-value success"><?= (int) $open_pos ?></h3>
                    </div>
                </div>
            </div>

            <!-- Filters: a GET form, so the choices stay in the URL -->
            <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/low-stock') ?>">
                <div class="search-box">
                    <?= icon('search', 'material-symbols-outlined') ?>
                    <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Search medicine name...">
                </div>
                <div class="filter-group">
                    <label for="category_id">Category:</label>
                    <select id="category_id" name="category_id" class="filter-select">
                        <option value="">All categories</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['category_id'] ?>"
                                <?= (string) $filters['category_id'] === (string) $category['category_id'] ? 'selected' : '' ?>>
                                <?= e($category['category_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-filter">Search</button>
                <a class="link-clear" href="<?= url('/InventoryManager/low-stock') ?>">Clear</a>
            </form>

            <div class="table-card">
                <div class="ui-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Medicine Name</th>
                            <th>Category</th>
                            <th>Sellable Stock</th>
                            <th class="align-center">Reorder Level</th>
                            <th class="align-center">Shortfall</th>
                            <th>Severity</th>
                            <th class="align-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($medicines)): ?>
                        <tr>
                            <td colspan="7" class="empty-row">No medicines are low on stock.</td>
                        </tr>
                        <?php endif; ?>

                        <?php foreach ($medicines as $medicine): ?>
                        <?php
                        $level   = $medicine['critical'] ? 'critical' : 'warning';
                        // Bar width: how full the stock is compared with the reorder level.
                        $percent = $medicine['reorder_level'] > 0
                            ? min(100, (int) round($medicine['stock'] / $medicine['reorder_level'] * 100))
                            : 0;
                        ?>
                        <tr>
                            <td class="td-name"><?= e($medicine['name']) ?></td>
                            <td class="td-muted"><?= e($medicine['category_name']) ?></td>
                            <td>
                                <div class="stock-bar-wrap">
                                    <p class="stock-bar-label <?= $level ?>"><?= (int) $medicine['stock'] ?> / <?= (int) $medicine['reorder_level'] ?></p>
                                    <div class="stock-bar-track<?= $level === 'warning' ? ' warning' : '' ?>">
                                        <div class="stock-bar-fill<?= $level === 'warning' ? ' warning' : '' ?>" style="width:<?= $percent ?>%;"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="td-center"><?= (int) $medicine['reorder_level'] ?> Units</td>
                            <td class="td-center"><span class="shortage-value <?= $level ?>">-<?= (int) $medicine['shortfall'] ?></span></td>
                            <td>
                                <span class="severity-badge <?= $medicine['critical'] ? 'critical' : 'low' ?>">
                                    <?= (int) $medicine['stock'] === 0 ? 'Out of stock' : ($medicine['critical'] ? 'Critical' : 'Low') ?>
                                </span>
                            </td>
                            <td class="align-right">
                                <a class="btn-raise-po"
                                   href="<?= url('/InventoryManager/purchase-orders/create?medicine_id=' . (int) $medicine['medicine_id']) ?>">Raise PO</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <?php
                $shown   = count($medicines);
                $label   = 'low stock items';
                $baseUrl = url('/InventoryManager/low-stock');
                require __DIR__ . '/../partials/pagination.php';
                ?>
            </div>

        </div>
    </div>
</main>
