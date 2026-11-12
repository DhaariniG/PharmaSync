<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill Receipt - #POS-<?= (int) $order['order_id'] ?></title>
    <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
    <link rel="stylesheet" href="<?= role_css(Status::ROLE_PHARMACIST, 'viewBill.css') ?>">
    <script src="<?= asset('assets/js/lucide.min.js') ?>"></script>

    <style>
        /* CSS to hide non-receipt elements during print */
        @media print {
            body, html {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            body * {
                visibility: hidden;
            }

            .receipt-card, .receipt-card * {
                visibility: visible;
            }

            .receipt-card {
                position: absolute;
                left: 0;
                top: 0;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 20px !important;
                box-shadow: none !important;
                border: none !important;
            }

            .no-print, .receipt-actions {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-card">
        <?php require __DIR__ . '/../partials/flash.php'; ?>
        
        <div class="bill-header">
            <div>
                <h2 class="pharmacy-title">PharmaSync Pharmacy</h2>
                <p class="pharmacy-subtitle">Official Sales Receipt</p>
            </div>
            <div class="bill-meta-right">
                <h3 class="order-id-label">#POS-<?= (int) $order['order_id'] ?></h3>
                <p class="order-date-label"><?= date('M d, Y h:i A', strtotime($order['sale_date'])) ?></p>
            </div>
        </div>

        <div class="order-info-block">
            <p><strong>Customer Name:</strong> <?= e($order['customer_label']) ?><?= $order['customer_given_name'] ? ' (name given: ' . e($order['customer_given_name']) . ')' : '' ?></p>
            <?php if ($order['customer_nic_masked']): ?>
                <p><strong>NIC:</strong> <?= e($order['customer_nic_masked']) ?></p>
            <?php endif; ?>
            <?php if ($order['patient_name'] !== null): ?>
                <p><strong>Prescription:</strong> patient <?= e($order['patient_name']) ?>, Dr. <?= e($order['doctor_name']) ?>, dated <?= e(dt($order['prescription_date'], 'd M Y')) ?></p>
            <?php endif; ?>
            <p><strong>Pharmacist:</strong> <?= e($order['pharmacist_name']) ?></p>
            <p><strong>Payment Method:</strong> <?= e($order['payment_method'] ?? 'No payment recorded') ?></p>
            <p><strong>Status:</strong> <span class="status-badge-active"><?= e($order['status']) ?></span></p>
            <?php if (!empty($order['notes'])): ?>
                <p><strong>Notes:</strong> <?= e($order['notes']) ?></p>
            <?php endif; ?>
        </div>

        <table class="receipt-table">
            <thead>
                <tr>
                    <th>Medicine Item</th>
                    <th style="text-align: right;">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($order['items'] as $item): ?>
                    <tr>
                        <td class="med-name-cell"><?= e($item['medicine_name']) ?></td>
                        <td class="subtotal-cell" style="text-align: right;">Rs. <?= number_format((float) $item['subtotal'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="total-summary-row">
            <h3 class="grand-total-label">Total Paid: Rs. <?= number_format((float) $order['total_amount'], 2) ?></h3>
        </div>

        <div class="no-print receipt-actions">
            <a href="<?= url('/pharmacist/dashboard') ?>" class="back-link">
                <i data-lucide="arrow-left" class="action-icon"></i> Back to Dashboard
            </a>
            <button onclick="window.print()" class="btn-print">
                <i data-lucide="printer" class="action-icon"></i> Print Receipt
            </button>
        </div>
    </div>

    <script>
        if (window.lucide) {
            lucide.createIcons();
        }
    </script>
</body>
</html>