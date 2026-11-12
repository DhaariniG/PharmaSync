<?php
/*
 * One counter (POS) purchase of the logged-in customer, read only
 * (NIC change, D11). Expects: $purchase (CustomerCounterPurchase::find, so it
 * is always this customer's own sale) with its items.
 * Shows the items, the total and the payment method only: no prescription
 * patient or doctor, no pharmacist notes, no batch numbers.
 * Same classes as the online order page (order/show.php).
 */
$p    = $purchase;
$bill = CustomerCounterPurchase::billNumber((int) $p['order_id']);
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/orders')) ?>">My Orders</a></li>
    <li class="crumb active">Counter purchase <?= e($bill) ?></li>
  </ol>
</nav>

<div class="flex between middle mb-3 wrap gap-2">
  <div>
    <h4 class="bold mb-1">Counter purchase <?= e($bill) ?></h4>
    <p class="muted mb-0">Bought at <?= e(STORE_NAME) ?> on <?= e(dt($p['sale_date'])) ?></p>
  </div>
  <span class="ps-status ps-status-<?= e(CustomerCounterPurchase::tone($p['status'])) ?> size-6"><?= e($p['status']) ?></span>
</div>

<?php if ($p['status'] !== PhysicalSale::LABEL_COMPLETED): ?>
  <div class="note note-plain">This purchase was <?= e(strtolower($p['status'])) ?> at the counter, so the money was given back.</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Items</h6>
      <div class="table-wrap">
        <table class="table mb-0">
          <thead><tr><th>Medicine</th><th>Price</th><th>Qty</th><th class="text-end">Total</th></tr></thead>
          <tbody>
            <?php foreach ($p['items'] as $item): ?>
              <tr>
                <td><?= e($item['name']) ?></td>
                <td><?= e(money($item['unit_price'])) ?></td>
                <td><?= (int) $item['quantity'] ?></td>
                <td class="text-end"><?= e(money($item['line_total'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <hr>
      <div class="flex between bold mt-2"><span>Total</span><span><?= e(money($p['total_amount'])) ?></span></div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Payment</h6>
      <div class="small mb-1"><span class="muted">Method:</span> <?= e($p['payment_method'] ?? 'No payment recorded') ?></div>
      <div class="small"><span class="muted">Status:</span> <?= e($p['status'] === PhysicalSale::LABEL_COMPLETED ? 'Paid at the counter' : 'Given back') ?></div>
    </div>
    <a href="<?= e(url('/customer/orders')) ?>" class="btn btn-ps-outline w-100">Back to My Orders</a>
  </div>
</div>
