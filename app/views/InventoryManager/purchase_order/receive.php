<?php
/**
 * Receive an Approved purchase order (full receipt, in one go).
 *
 * One table row per ordered medicine. Each row becomes one new batch, so
 * it asks for that batch's details. Quantity starts at the ordered amount.
 *
 * Variables:
 *   $order  - the purchase order with 'items'
 *   $number - "PO-0005"
 *   $lines  - values to show, keyed by item_id
 *   $errors - messages keyed "item_id.field", plus 'form'
 */
$fieldError = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
};
$value = function ($itemId, string $field) use ($lines): string {
    return e($lines[$itemId][$field] ?? '');
};
?>
<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">
    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h1 class="page-title">Receive <?= e($number) ?></h1>
                <p class="page-subtitle">
                    From <?= e($order['supplier_name']) ?>.
                    Approved by <?= e($order['approved_by_name'] ?? '-') ?> on <?= e(dt($order['approved_at'], 'M d, Y')) ?>.
                    Each line below becomes a new stock batch.
                </p>
            </div>
            <a href="<?= url('/InventoryManager/purchase-orders') ?>" class="btn-back">
                <?= icon('arrow-right', 'material-symbols-outlined', 'font-size:20px; transform:rotate(180deg);') ?>
                Back to Purchase Orders
            </a>
        </div>

        <?php if (isset($errors['form'])): ?>
            <div class="form-error"><?= e($errors['form']) ?></div>
        <?php elseif ($errors): ?>
            <div class="form-error">Please fix the highlighted fields. Nothing has been saved yet.</div>
        <?php endif; ?>

        <form class="form-card" method="post" action="<?= url('/InventoryManager/purchase-orders/' . (int) $order['purchase_id'] . '/receive') ?>">
            <?= csrf_field() ?>

            <div class="ui-table-wrap">
            <table class="receive-table">
                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Ordered</th>
                        <th>Batch Number</th>
                        <th>Mfg. Date</th>
                        <th>Expiry Date</th>
                        <th>Qty Received</th>
                        <th>Selling Price (Rs.)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['items'] as $item): ?>
                    <?php $id = (int) $item['item_id']; $name = 'lines[' . $id . ']'; ?>
                    <tr>
                        <td>
                            <span class="medicine-name"><?= e($item['medicine_name']) ?></span>
                            <span class="muted">Cost <?= money($item['unit_price']) ?> each</span>
                        </td>
                        <td><?= (int) $item['quantity_ordered'] ?></td>
                        <td>
                            <input type="text" name="<?= $name ?>[batch_number]" maxlength="50" aria-label="Batch number"
                                   value="<?= $value($id, 'batch_number') ?>">
                            <?= $fieldError($id . '.batch_number') ?>
                        </td>
                        <td>
                            <input type="date" name="<?= $name ?>[manufacture_date]" max="<?= date('Y-m-d') ?>" aria-label="Manufacturing date"
                                   value="<?= $value($id, 'manufacture_date') ?>">
                            <?= $fieldError($id . '.manufacture_date') ?>
                        </td>
                        <td>
                            <input type="date" name="<?= $name ?>[expiry_date]" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" aria-label="Expiry date"
                                   value="<?= $value($id, 'expiry_date') ?>">
                            <?= $fieldError($id . '.expiry_date') ?>
                        </td>
                        <td>
                            <input type="number" name="<?= $name ?>[quantity]" min="1" max="<?= (int) $item['quantity_ordered'] ?>" step="1" aria-label="Quantity received"
                                   value="<?= $value($id, 'quantity') ?>">
                            <?= $fieldError($id . '.quantity') ?>
                        </td>
                        <td>
                            <input type="number" name="<?= $name ?>[selling_price]" min="0" step="0.01" aria-label="Selling price"
                                   value="<?= $value($id, 'selling_price') ?>">
                            <?= $fieldError($id . '.selling_price') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <p class="field-hint">
                Full receipt only: saving adds every batch above, logs the stock as received against
                <?= e($number) ?>, and marks the order Received. It cannot be received twice.
            </p>

            <div class="form-footer">
                <a href="<?= url('/InventoryManager/purchase-orders') ?>" class="btn-cancel">Cancel</a>
                <button type="submit" class="btn-save" onclick="return confirm('Receive <?= e($number) ?> and add this stock?');">
                    <?= icon('package', 'material-symbols-outlined', 'font-size:20px;') ?>
                    Receive Stock
                </button>
            </div>
        </form>

    </div>
</main>
