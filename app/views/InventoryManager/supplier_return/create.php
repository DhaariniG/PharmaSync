<?php
/**
 * Return stock to a supplier.
 *
 * Variables:
 *   $old     - values to re-fill after a failed save
 *   $errors  - validation messages keyed by field name ('form' = whole form)
 *   $batches - batches that still hold stock, with medicine and supplier names
 *   $reasons - Damaged / Expired / Other
 */
$fieldError = function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<p class="field-error">' . e($errors[$field]) . '</p>' : '';
};
?>
<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">
        <div class="content-inner">

            <?php require __DIR__ . '/../partials/flash.php'; ?>

            <div class="page-header-row">
                <div>
                    <h1 class="page-title">Return to Supplier</h1>
                    <p class="page-subtitle">The units are taken off the batch and the return is written to the stock log.</p>
                </div>
                <a href="<?= url('/InventoryManager/supplier-returns') ?>" class="btn-back">
                    <?= icon('arrow-right', 'material-symbols-outlined', 'font-size:20px; transform:rotate(180deg);') ?>
                    Back to Supplier Returns
                </a>
            </div>

            <div class="form-card">
                <?php if (isset($errors['form'])): ?>
                    <div class="form-error"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= url('/InventoryManager/supplier-returns') ?>">
                    <?= csrf_field() ?>
                    <div class="form-grid">

                        <div class="form-column">
                            <div class="form-field">
                                <label for="batch_id">Batch</label>
                                <div class="select-wrap">
                                    <select id="batch_id" name="batch_id">
                                        <option value="">Select a batch...</option>
                                        <?php foreach ($batches as $batch): ?>
                                            <option value="<?= (int) $batch['batch_id'] ?>"
                                                <?= (string) ($old['batch_id'] ?? '') === (string) $batch['batch_id'] ? 'selected' : '' ?>>
                                                <?= e($batch['medicine_name'] . ' - ' . $batch['batch_number']
                                                    . ' (' . $batch['quantity'] . ' units, exp ' . dt($batch['expiry_date'], 'd/m/Y')
                                                    . ', ' . $batch['status'] . ') - ' . $batch['supplier_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= icon('chevron-down', 'material-symbols-outlined') ?>
                                </div>
                                <p class="field-hint">Only batches that still hold stock. The return goes to the supplier who delivered the batch.</p>
                                <?= $fieldError('batch_id') ?>
                            </div>

                            <div class="form-field">
                                <label for="quantity">Quantity to return</label>
                                <div class="input-suffix-wrap">
                                    <input type="number" id="quantity" name="quantity" min="1" step="1"
                                           placeholder="0" value="<?= old('quantity', $old) ?>">
                                    <span class="suffix-label">Units</span>
                                </div>
                                <?= $fieldError('quantity') ?>
                            </div>

                            <div class="form-field">
                                <label for="reason">Reason</label>
                                <div class="select-wrap">
                                    <select id="reason" name="reason">
                                        <option value="">Select a reason...</option>
                                        <?php foreach ($reasons as $reason): ?>
                                            <option value="<?= e($reason) ?>" <?= ($old['reason'] ?? '') === $reason ? 'selected' : '' ?>><?= e($reason) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= icon('chevron-down', 'material-symbols-outlined') ?>
                                </div>
                                <?= $fieldError('reason') ?>
                            </div>
                        </div>

                        <div class="form-column">
                            <div class="form-field">
                                <label for="notes">Notes (optional)</label>
                                <textarea id="notes" name="notes" maxlength="500"
                                          placeholder="e.g. 3 boxes crushed in delivery, credit note requested"><?= old('notes', $old) ?></textarea>
                                <?= $fieldError('notes') ?>
                            </div>
                        </div>

                    </div>

                    <div class="form-footer">
                        <a href="<?= url('/InventoryManager/supplier-returns') ?>" class="btn-cancel">Cancel</a>
                        <button type="submit" class="btn-save"
                                onclick="return confirm('Return these units to the supplier? The batch quantity will go down.');">
                            <?= icon('rotate-cw', 'material-symbols-outlined', 'font-size:20px;') ?>
                            Save Return
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</main>
