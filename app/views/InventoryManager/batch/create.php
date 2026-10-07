<?php
/**
 * Add Batch form.
 *
 * Variables:
 *   $old       - values to re-fill after a failed save (empty when new)
 *   $errors    - validation messages keyed by field name ('form' = whole form)
 *   $medicines - Active medicines (medicine_id, name)
 *   $suppliers - Active suppliers (supplier_id, name)
 */

// Small helper so every field shows its own error the same way.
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
                    <h1 class="page-title">Add New Batch</h1>
                    <p class="page-subtitle">Record stock received for a medicine. The stock log is updated automatically.</p>
                </div>
                <a href="<?= url('/InventoryManager/batches') ?>" class="btn-back">
                    <?= icon('arrow-right', 'material-symbols-outlined', 'font-size:20px; transform:rotate(180deg);') ?>
                    Back to Stock &amp; Batches
                </a>
            </div>

            <div class="form-card">
                <?php if (isset($errors['form'])): ?>
                    <div class="form-error"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= url('/InventoryManager/batches') ?>">
                    <?= csrf_field() ?>
                    <div class="form-grid">

                        <!-- Left column -->
                        <div class="form-column">
                            <div class="form-field">
                                <label for="medicine_id">Medicine</label>
                                <div class="select-wrap">
                                    <select id="medicine_id" name="medicine_id">
                                        <option value="">Select a medicine...</option>
                                        <?php foreach ($medicines as $medicine): ?>
                                            <option value="<?= (int) $medicine['medicine_id'] ?>"
                                                <?= (string) ($old['medicine_id'] ?? '') === (string) $medicine['medicine_id'] ? 'selected' : '' ?>>
                                                <?= e($medicine['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= icon('chevron-down', 'material-symbols-outlined') ?>
                                </div>
                                <p class="field-hint">Only Active medicines are listed.</p>
                                <?= $fieldError('medicine_id') ?>
                            </div>

                            <div class="form-field">
                                <label for="batch_number">Batch Number</label>
                                <input type="text" id="batch_number" name="batch_number" maxlength="50"
                                       placeholder="e.g. PCM-2026-03" value="<?= old('batch_number', $old) ?>">
                                <?= $fieldError('batch_number') ?>
                            </div>

                            <div class="form-field">
                                <label for="quantity">Quantity</label>
                                <div class="input-suffix-wrap">
                                    <input type="number" id="quantity" name="quantity" min="1" step="1"
                                           placeholder="0" value="<?= old('quantity', $old) ?>">
                                    <span class="suffix-label">Units</span>
                                </div>
                                <?= $fieldError('quantity') ?>
                            </div>

                            <div class="form-field">
                                <label for="manufacture_date">Manufacturing Date</label>
                                <input type="date" id="manufacture_date" name="manufacture_date"
                                       max="<?= date('Y-m-d') ?>" value="<?= old('manufacture_date', $old) ?>">
                                <?= $fieldError('manufacture_date') ?>
                            </div>

                            <div class="form-field">
                                <label for="expiry_date">Expiry Date</label>
                                <input type="date" id="expiry_date" name="expiry_date"
                                       min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= old('expiry_date', $old) ?>">
                                <?= $fieldError('expiry_date') ?>
                            </div>
                        </div>

                        <!-- Right column -->
                        <div class="form-column">
                            <div class="form-field">
                                <label for="supplier_id">Supplier</label>
                                <div class="select-wrap">
                                    <select id="supplier_id" name="supplier_id">
                                        <option value="">Select a supplier...</option>
                                        <?php foreach ($suppliers as $supplier): ?>
                                            <option value="<?= (int) $supplier['supplier_id'] ?>"
                                                <?= (string) ($old['supplier_id'] ?? '') === (string) $supplier['supplier_id'] ? 'selected' : '' ?>>
                                                <?= e($supplier['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= icon('chevron-down', 'material-symbols-outlined') ?>
                                </div>
                                <?= $fieldError('supplier_id') ?>
                            </div>

                            <div class="form-field">
                                <label for="purchase_price">Purchase Price per Unit (Rs.)</label>
                                <input type="number" id="purchase_price" name="purchase_price" min="0" step="0.01"
                                       placeholder="0.00" value="<?= old('purchase_price', $old) ?>">
                                <?= $fieldError('purchase_price') ?>
                            </div>

                            <div class="form-field">
                                <label for="selling_price">Selling Price per Unit (Rs.)</label>
                                <input type="number" id="selling_price" name="selling_price" min="0" step="0.01"
                                       placeholder="0.00" value="<?= old('selling_price', $old) ?>">
                                <?= $fieldError('selling_price') ?>
                            </div>

                            <div class="form-field">
                                <label for="notes">Notes (optional)</label>
                                <textarea id="notes" name="notes" maxlength="500"
                                          placeholder="e.g. delivery note number, storage instructions..."><?= old('notes', $old) ?></textarea>
                                <p class="field-hint">Saved with this batch's entry in the stock log.</p>
                                <?= $fieldError('notes') ?>
                            </div>
                        </div>

                    </div>

                    <div class="form-footer">
                        <a href="<?= url('/InventoryManager/batches') ?>" class="btn-cancel">Cancel</a>
                        <button type="submit" class="btn-save">
                            <?= icon('plus', 'material-symbols-outlined', 'font-size:20px;') ?>
                            Save Batch
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</main>
