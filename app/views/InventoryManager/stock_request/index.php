<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h2 class="page-title">Stock Requests</h2>
                <p class="page-subtitle">Customers who asked to be told when an out-of-stock medicine is back. Resolve a request once stock has arrived.</p>
            </div>
        </div>

        <div class="summary-cards">
            <div class="summary-card">
                <div>
                    <p class="summary-label">Waiting (Pending)</p>
                    <h3 class="summary-value"><?= (int) $pending_count ?></h3>
                </div>
                <div class="summary-icon warning"><?= icon('hand', 'material-symbols-outlined') ?></div>
            </div>
        </div>

        <!-- Status filter: a GET form, so the choice stays in the URL -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/stock-requests') ?>">
            <select name="status" class="filter-select" aria-label="Status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-filter">Filter</button>
            <a class="link-clear" href="<?= url('/InventoryManager/stock-requests') ?>">Clear</a>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Customer</th>
                        <th>Requested</th>
                        <th class="align-center">Sellable Stock Now</th>
                        <th>Status</th>
                        <th class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requests)): ?>
                    <tr>
                        <td colspan="6" class="empty-row">No stock requests found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($requests as $request): ?>
                    <?php $isPending = $request['status'] === Status::REQUEST_PENDING; ?>
                    <tr>
                        <td class="td-name"><?= e($request['medicine_name']) ?></td>
                        <td><?= e($request['customer_name']) ?></td>
                        <td class="td-muted"><?= e(dt($request['requested_at'], 'd M Y, g:i a')) ?></td>
                        <td class="td-center<?= (int) $request['stock'] === 0 ? ' td-danger' : '' ?>"><?= (int) $request['stock'] ?></td>
                        <td>
                            <span class="badge <?= $isPending ? 'badge-amber' : 'badge-green' ?>"><?= e($request['status']) ?></span>
                            <?php if (!$isPending): ?>
                                <br><span class="td-muted">by <?= e($request['resolved_by_name'] ?? '-') ?>, <?= e(dt($request['resolved_at'], 'd M Y')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="align-right">
                            <?php if ($isPending && (int) $request['stock'] === 0): ?>
                                <span class="td-muted">No sellable stock yet</span>
                            <?php elseif ($isPending): ?>
                            <form method="post" action="<?= url('/InventoryManager/stock-requests/' . (int) $request['stock_request_id'] . '/resolve') ?>"
                                  onsubmit="return confirm('Mark resolved and tell the customer it is back in stock?');">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn-resolve">Mark resolved</button>
                            </form>
                            <?php else: ?>
                                <span class="td-muted">Done</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <?php
        $shown   = count($requests);
        $label   = 'requests';
        $baseUrl = url('/InventoryManager/stock-requests');
        require __DIR__ . '/../partials/pagination.php';
        ?>

    </div>
</main>
