<?php
/**
 * Raise Purchase Order.
 *
 * Variables:
 *   $old       - ['supplier_id' => ...] to re-select after an error
 *   $rows      - item rows to show: medicine_id, quantity, unit_price
 *   $errors    - 'supplier_id', 'items' (list of messages), 'form'
 *   $suppliers - Active suppliers with contact details
 *   $medicines - Active medicines
 *
 * The item rows are sent as three lists: medicine_id[], quantity[],
 * unit_price[]. The total shown on the right is only a preview - the
 * server works out the real totals when the order is saved.
 */
?>
<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">
    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h1 class="page-title">Raise Purchase Order</h1>
                <p class="page-subtitle">Create a new purchase order for medicine restocking.</p>
            </div>
            <a href="<?= url('/InventoryManager/purchase-orders') ?>" class="btn-back-link">
                <?= icon('arrow-right', 'material-symbols-outlined', 'transform:rotate(180deg);') ?>
                Back to Purchase Orders
            </a>
        </div>

        <?php if (isset($errors['form'])): ?>
            <div class="form-error"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <form class="po-grid" method="post" action="<?= url('/InventoryManager/purchase-orders') ?>">
            <?= csrf_field() ?>

            <!-- Left: form -->
            <div class="form-column">
                <section class="form-section">
                    <div class="section-header">
                        <?= icon('truck', 'material-symbols-outlined') ?>
                        <h4>Supplier Details</h4>
                    </div>
                    <div class="form-field">
                        <label for="supplier_id">Select Supplier</label>
                        <select id="supplier_id" name="supplier_id">
                            <option value="">Select an active supplier...</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?= (int) $supplier['supplier_id'] ?>"
                                        data-email="<?= e($supplier['email'] ?? '-') ?>"
                                        data-phone="<?= e($supplier['phone']) ?>"
                                        data-address="<?= e($supplier['address'] ?? '-') ?>"
                                    <?= (string) $old['supplier_id'] === (string) $supplier['supplier_id'] ? 'selected' : '' ?>>
                                    <?= e($supplier['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['supplier_id'])): ?><p class="field-error"><?= e($errors['supplier_id']) ?></p><?php endif; ?>
                    </div>
                    <div class="supplier-info-box">
                        <div class="supplier-icon">
                            <?= icon('store', 'material-symbols-outlined') ?>
                        </div>
                        <div class="supplier-info-grid">
                            <div>
                                <p class="info-label">Email</p>
                                <p class="info-value" id="supplier-email">-</p>
                            </div>
                            <div>
                                <p class="info-label">Phone</p>
                                <p class="info-value" id="supplier-phone">-</p>
                            </div>
                            <div class="full-width">
                                <p class="info-label">Address</p>
                                <p class="info-value" id="supplier-address">-</p>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="form-section">
                    <div class="section-header with-action">
                        <div style="display:flex; align-items:center; gap: var(--space-sm);">
                            <?= icon('pill', 'material-symbols-outlined') ?>
                            <h4>Medicine Items</h4>
                        </div>
                        <button type="button" class="btn-add-pill" id="add-row">
                            <?= icon('plus', 'material-symbols-outlined', 'font-size:18px;') ?>
                            Add Medicine
                        </button>
                    </div>

                    <?php if (!empty($errors['items'])): ?>
                        <div class="form-error">
                            <?php foreach ($errors['items'] as $message): ?>
                                <p><?= e($message) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="item-rows-header">
                        <span>Medicine Name</span>
                        <span>Quantity</span>
                        <span>Unit Cost (Rs.)</span>
                        <span></span>
                    </div>

                    <div id="item-rows">
                        <?php foreach ($rows as $row): ?>
                        <div class="item-row">
                            <select name="medicine_id[]" aria-label="Medicine">
                                <option value="">Select a medicine...</option>
                                <?php foreach ($medicines as $medicine): ?>
                                    <option value="<?= (int) $medicine['medicine_id'] ?>"
                                        <?= (string) $row['medicine_id'] === (string) $medicine['medicine_id'] ? 'selected' : '' ?>>
                                        <?= e($medicine['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="quantity[]" min="1" step="1" placeholder="0" aria-label="Quantity" value="<?= e($row['quantity']) ?>">
                            <input type="number" name="unit_price[]" min="0" step="0.01" placeholder="0.00" aria-label="Unit cost" value="<?= e($row['unit_price']) ?>">
                            <div class="item-row-delete">
                                <button type="button" class="remove-row" title="Remove this row"><?= icon('trash-2', 'material-symbols-outlined', 'font-size:20px;') ?></button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>

            <!-- Right: order summary (a preview; the server recalculates on save) -->
            <div class="summary-column">
                <div class="summary-card">
                    <div class="summary-header">
                        <h4>Order Summary</h4>
                    </div>
                    <div class="summary-rows">
                        <div class="summary-row">
                            <span class="label">Supplier</span>
                            <span class="value" id="summary-supplier" style="font-weight:500;">-</span>
                        </div>
                        <div class="summary-row">
                            <span class="label">Order Date</span>
                            <span class="value" style="font-weight:500;"><?= e(date('M d, Y')) ?></span>
                        </div>
                        <div class="summary-row">
                            <span class="label">Status after saving</span>
                            <span class="status-pending-chip"><span class="dot"></span> Pending</span>
                        </div>
                    </div>
                    <hr class="summary-divider">
                    <div>
                        <p class="summary-items-title">Medicines Ordered</p>
                        <div class="summary-item-list" id="summary-items"></div>
                    </div>
                    <div class="total-box">
                        <div class="sub-row">
                            <span>Total Quantity</span>
                            <span id="summary-quantity">0 Units</span>
                        </div>
                        <div class="total-row">
                            <span class="total-label">Estimated Total</span>
                            <span class="total-value" id="summary-total">Rs. 0.00</span>
                        </div>
                    </div>
                    <div class="summary-actions">
                        <button type="submit" class="btn-submit">Submit Purchase Order</button>
                        <a href="<?= url('/InventoryManager/purchase-orders') ?>" class="btn-cancel-link">Cancel</a>
                    </div>
                </div>
                <div class="info-note" style="margin-top: var(--space-lg);">
                    <?= icon('info', 'material-symbols-outlined') ?>
                    <p>Submitted purchase orders go to the Admin for approval. Once approved, you can receive the stock from the Purchase Orders list.</p>
                </div>
            </div>
        </form>
    </div>
</main>

<script>
    // Plain JavaScript, display only: adds/removes item rows and keeps the
    // summary on the right up to date. Nothing here is trusted by the server.
    const rowsBox   = document.getElementById('item-rows');
    const supplier  = document.getElementById('supplier_id');

    // Copy the first row as an empty template for "Add Medicine".
    const template = rowsBox.querySelector('.item-row').cloneNode(true);
    template.querySelectorAll('input').forEach(function (input) { input.value = ''; });
    template.querySelector('select').selectedIndex = 0;

    document.getElementById('add-row').addEventListener('click', function () {
        rowsBox.appendChild(template.cloneNode(true));
        updateSummary();
    });

    // Remove a row (but always keep at least one).
    rowsBox.addEventListener('click', function (event) {
        const button = event.target.closest('.remove-row');
        if (button && rowsBox.querySelectorAll('.item-row').length > 1) {
            button.closest('.item-row').remove();
            updateSummary();
        }
    });

    rowsBox.addEventListener('input', updateSummary);
    rowsBox.addEventListener('change', updateSummary);
    supplier.addEventListener('change', showSupplier);

    function showSupplier() {
        const option = supplier.options[supplier.selectedIndex];
        const chosen = supplier.value !== '';
        document.getElementById('supplier-email').textContent   = chosen ? option.dataset.email : '-';
        document.getElementById('supplier-phone').textContent   = chosen ? option.dataset.phone : '-';
        document.getElementById('supplier-address').textContent = chosen ? option.dataset.address : '-';
        document.getElementById('summary-supplier').textContent = chosen ? option.textContent.trim() : '-';
    }

    function updateSummary() {
        const list = document.getElementById('summary-items');
        list.innerHTML = '';
        let units = 0;
        let total = 0;

        rowsBox.querySelectorAll('.item-row').forEach(function (row) {
            const select   = row.querySelector('select');
            const quantity = parseInt(row.querySelector('input[name="quantity[]"]').value, 10) || 0;
            const price    = parseFloat(row.querySelector('input[name="unit_price[]"]').value) || 0;
            if (select.value === '') {
                return;
            }
            units += quantity;
            total += quantity * price;

            const line = document.createElement('div');
            line.className = 'summary-item-row';
            const name = document.createElement('span');
            name.textContent = select.options[select.selectedIndex].textContent.trim();
            const qty = document.createElement('span');
            qty.className = 'qty';
            qty.textContent = quantity + ' Units';
            line.appendChild(name);
            line.appendChild(qty);
            list.appendChild(line);
        });

        document.getElementById('summary-quantity').textContent = units + ' Units';
        document.getElementById('summary-total').textContent = 'Rs. ' + total.toFixed(2);
    }

    showSupplier();
    updateSummary();
</script>
