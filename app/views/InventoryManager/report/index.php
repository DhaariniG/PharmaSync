<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">
    <div class="content-area">
        <div class="content-inner">

            <?php require __DIR__ . '/../partials/flash.php'; ?>

            <div class="page-header-block">
                <h1 class="page-title">Reports</h1>
                <p class="page-subtitle">Live inventory reports. Each one can be printed, saved as PDF, or downloaded as a CSV file for Excel.</p>
            </div>

            <div class="report-cards">
                <!-- Inventory Report -->
                <form class="report-card" method="get" action="<?= url('/InventoryManager/reports/inventory') ?>">
                    <div class="report-icon inventory"><?= icon('package', 'material-symbols-outlined') ?></div>
                    <h3>Inventory Report</h3>
                    <p class="report-card-desc">Sellable stock of every medicine, compared with its reorder level, and the value of that stock.</p>
                    <p class="report-includes-label">Report Includes</p>
                    <ul class="report-includes-list">
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Sellable stock per medicine</li>
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Reorder level and status</li>
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Stock value at purchase price</li>
                    </ul>
                    <div class="report-field">
                        <label for="inv_category">Category</label>
                        <select id="inv_category" name="category_id">
                            <option value="">All categories</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int) $category['category_id'] ?>"><?= e($category['category_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="report-field">
                        <label for="inv_status">Medicine status</label>
                        <select id="inv_status" name="status">
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= e($status) ?>" <?= $status === Status::MEDICINE_ACTIVE ? 'selected' : '' ?>><?= e($status) ?></option>
                            <?php endforeach; ?>
                            <option value="all">All statuses</option>
                        </select>
                    </div>
                    <button type="submit" class="btn-generate inventory">
                        <?= icon('scroll-text', 'material-symbols-outlined') ?>
                        Generate Report
                    </button>
                </form>

                <!-- Expiry Report -->
                <form class="report-card" method="get" action="<?= url('/InventoryManager/reports/expiry') ?>">
                    <div class="report-icon expiry"><?= icon('clock', 'material-symbols-outlined') ?></div>
                    <h3>Expiry Report</h3>
                    <p class="report-card-desc">Batches that still hold stock and are already expired or expire within the chosen window.</p>
                    <p class="report-includes-label">Report Includes</p>
                    <ul class="report-includes-list">
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Expired and near-expiry batches</li>
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Quantity at risk</li>
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Value at risk</li>
                    </ul>
                    <div class="report-field">
                        <label for="exp_days">Expiry Window</label>
                        <select id="exp_days" name="days">
                            <?php foreach ($windows as $window): ?>
                                <option value="<?= (int) $window ?>" <?= $window === $near_expiry_days ? 'selected' : '' ?>>Next <?= (int) $window ?> days</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-generate expiry">
                        <?= icon('calendar', 'material-symbols-outlined') ?>
                        Generate Report
                    </button>
                </form>

                <!-- Stock Movement Report -->
                <form class="report-card" method="get" action="<?= url('/InventoryManager/reports/stock-movement') ?>">
                    <div class="report-icon po"><?= icon('shuffle', 'material-symbols-outlined') ?></div>
                    <h3>Stock Movement Report</h3>
                    <p class="report-card-desc">Units in, units out and the net change for each medicine between two dates.</p>
                    <p class="report-includes-label">Report Includes</p>
                    <ul class="report-includes-list">
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Stock in (received, returns from sales)</li>
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Stock out (sales, returns, disposals)</li>
                        <li><?= icon('circle-check', 'material-symbols-outlined') ?> Net change per medicine</li>
                    </ul>
                    <div class="report-field">
                        <label>Date Range</label>
                        <div class="date-range-grid">
                            <input type="date" name="date_from" value="<?= e($default_from) ?>" aria-label="From">
                            <input type="date" name="date_to" value="<?= e($default_to) ?>" aria-label="To">
                        </div>
                    </div>
                    <div class="report-field">
                        <label for="mov_medicine">Medicine (optional)</label>
                        <select id="mov_medicine" name="medicine_id">
                            <option value="">All medicines</option>
                            <?php foreach ($medicines as $medicine): ?>
                                <option value="<?= (int) $medicine['medicine_id'] ?>"><?= e($medicine['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-generate po">
                        <?= icon('scroll-text', 'material-symbols-outlined') ?>
                        Generate Report
                    </button>
                </form>
            </div>

            <div class="recent-header">
                <h3>Your Recently Generated Reports</h3>
            </div>
            <div class="reports-table-card">
                <div class="ui-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Report</th>
                            <th>Generated On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent)): ?>
                        <tr>
                            <td colspan="2" class="empty-row">You have not generated any reports yet.</td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($recent as $report): ?>
                        <tr>
                            <td>
                                <div class="file-cell">
                                    <?= icon('scroll-text', 'material-symbols-outlined') ?>
                                    <span class="file-name"><?= e($report['description']) ?></span>
                                </div>
                            </td>
                            <td class="td-muted"><?= e(dt($report['created_at'], 'M d, Y · g:i A')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</main>
