<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h2 class="page-title">Supplier Returns</h2>
                <p class="page-subtitle">Damaged or expired stock sent back to suppliers. Each return reduces the batch and is kept in the stock log.</p>
            </div>
            <a href="<?= url('/InventoryManager/supplier-returns/create') ?>" class="btn-add">
                <?= icon('plus', 'material-symbols-outlined') ?>
                New Return
            </a>
        </div>

        <!-- Filters: a GET form, so the choices stay in the URL -->
        <form class="action-bar filter-form" method="get" action="<?= url('/InventoryManager/supplier-returns') ?>">
            <select name="supplier_id" class="filter-select" aria-label="Supplier">
                <option value="">All suppliers</option>
                <?php foreach ($suppliers as $supplier): ?>
                    <option value="<?= (int) $supplier['supplier_id'] ?>"
                        <?= (string) $filters['supplier_id'] === (string) $supplier['supplier_id'] ? 'selected' : '' ?>>
                        <?= e($supplier['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="reason" class="filter-select" aria-label="Reason">
                <option value="">All reasons</option>
                <?php foreach ($reasons as $reason): ?>
                    <option value="<?= e($reason) ?>" <?= $filters['reason'] === $reason ? 'selected' : '' ?>><?= e($reason) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-filter">Filter</button>
            <a class="link-clear" href="<?= url('/InventoryManager/supplier-returns') ?>">Clear</a>
        </form>

        <div class="table-card">
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Medicine</th>
                        <th>Batch Number</th>
                        <th>Supplier</th>
                        <th class="align-center">Quantity</th>
                        <th>Reason</th>
                        <th>Notes</th>
                        <th>By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($returns)): ?>
                    <tr>
                        <td colspan="8" class="empty-row">No supplier returns found.</td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($returns as $return): ?>
                    <?php $reasonCss = [Status::RETURN_DAMAGED => 'badge-red', Status::RETURN_EXPIRED => 'badge-amber', Status::RETURN_OTHER => 'badge-gray']; ?>
                    <tr>
                        <td class="td-muted"><?= e(dt($return['returned_at'], 'd M Y')) ?></td>
                        <td class="td-name"><?= e($return['medicine_name']) ?></td>
                        <td class="td-muted"><?= e($return['batch_number']) ?></td>
                        <td><?= e($return['supplier_name']) ?></td>
                        <td class="td-center td-danger">-<?= (int) $return['quantity'] ?></td>
                        <td><span class="badge <?= $reasonCss[$return['reason']] ?? 'badge-gray' ?>"><?= e($return['reason']) ?></span></td>
                        <td class="td-muted"><?= e($return['notes'] ?? '') ?></td>
                        <td class="td-muted"><?= e($return['created_by_name']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <?php
        $shown   = count($returns);
        $label   = 'returns';
        $baseUrl = url('/InventoryManager/supplier-returns');
        require __DIR__ . '/../partials/pagination.php';
        ?>

    </div>
</main>
