<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">
        <div class="content-inner">

            <?php require __DIR__ . '/../partials/flash.php'; ?>

            <div class="page-header-row">
                <div>
                    <h1 class="page-title">Add Supplier</h1>
                    <p class="page-subtitle">Add a new supplier to the system.</p>
                </div>
                <a href="<?= url('/InventoryManager/suppliers') ?>" class="btn-back">
                    <?= icon('arrow-right', 'material-symbols-outlined', 'font-size:20px; transform:rotate(180deg);') ?>
                    Back to Suppliers
                </a>
            </div>

            <?php
            $formAction  = url('/InventoryManager/suppliers');
            $submitLabel = 'Save Supplier';
            require __DIR__ . '/_form.php';
            ?>

        </div>
    </div>
</main>
