<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">
        <div class="content-inner">

            <?php require __DIR__ . '/../partials/flash.php'; ?>

            <div class="page-header-row">
                <div>
                    <h1 class="page-title">Edit Supplier</h1>
                    <p class="page-subtitle">Update the details of <?= e($supplier['name'] ?? 'this supplier') ?>.</p>
                </div>
                <a href="<?= url('/InventoryManager/suppliers') ?>" class="btn-back">
                    <?= icon('arrow-right', 'material-symbols-outlined', 'font-size:20px; transform:rotate(180deg);') ?>
                    Back to Suppliers
                </a>
            </div>

            <?php
            $formAction  = url('/InventoryManager/suppliers/' . (int) $supplier['supplier_id'] . '/update');
            $submitLabel = 'Save Changes';
            require __DIR__ . '/_form.php';
            ?>

        </div>
    </div>
</main>
