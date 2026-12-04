<?php
/*
 * My orders. Expects: $orders (one page), $status (filter, '' = all),
 * $page, $pages, $total. The status filter stays on the page links.
 */
$pageUrl = function (int $p) use ($status): string {
    $query = [];
    if ($status !== '') {
        $query['status'] = $status;
    }
    if ($p > 1) {
        $query['page'] = $p;
    }
    return url('/customer/orders') . ($query ? '?' . http_build_query($query) : '');
};
?>
<div class="flex between middle mb-4 wrap gap-2">
  <div>
    <h4 class="bold mb-1">My Orders</h4>
    <p class="muted mb-0"><?= (int) $total ?> order<?= (int) $total === 1 ? '' : 's' ?><?= $status !== '' ? ' with status "' . e(CustomerOrder::label($status)) . '"' : '' ?>.</p>
  </div>

  <form method="GET" action="<?= e(url('/customer/orders')) ?>" class="flex middle gap-2">
    <label class="small muted mb-0" for="statusFilter">Status:</label>
    <select name="status" id="statusFilter" class="field field-sm" style="width:auto;" onchange="this.form.submit()">
      <option value="">All orders</option>
      <?php foreach (CustomerOrder::LABELS as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button type="submit" class="btn btn-ps-outline btn-sm">Filter</button></noscript>
  </form>
</div>

<?php if (empty($orders)): ?>
  <div class="ps-empty-state ps-card">
    <?= icon('package-open') ?>
    <h5 class="mt-3"><?= $status === '' ? 'You have no orders yet' : 'No orders with this status' ?></h5>
    <p class="muted"><?= $status === '' ? 'Browse the catalog to place your first order.' : 'Choose another status, or show all orders.' ?></p>
    <a href="<?= e(url($status === '' ? '/customer/catalog' : '/customer/orders')) ?>" class="btn btn-ps-primary mt-2"><?= $status === '' ? 'Browse medicines' : 'Show all orders' ?></a>
  </div>
<?php else: ?>
  <div class="ps-card">
    <div class="table-wrap">
      <table class="table mb-0">
        <thead>
          <tr><th>Order</th><th>Date</th><th>For</th><th>How</th><th>Items</th><th>Total</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td class="semibold"><a href="<?= e(url('/customer/orders/' . (int) $o['order_id'])) ?>"><?= e($o['order_reference']) ?></a></td>
              <td><?= e(dt($o['created_at'], 'M j, Y')) ?></td>
              <td><?= e(CustomerOrder::whoFor($o)) ?></td>
              <td><?= e($o['delivery_method'] === Status::METHOD_DELIVERY ? 'Home delivery' : 'Store pickup') ?><?php if (pickup_label($o) !== null): ?><div class="small muted"><?= e(pickup_label($o)) ?></div><?php endif; ?></td>
              <td><?= (int) $o['item_count'] ?></td>
              <td><?= e(money($o['total_amount'])) ?></td>
              <td>
                <span class="ps-status ps-status-<?= e(CustomerOrder::tone($o['status'])) ?>"><?= e(CustomerOrder::label($o['status'])) ?></span>
                <?php if (CustomerOrder::canPayOnline($o)): ?>
                  <a href="<?= e(url('/customer/payhere/pay/' . (int) $o['order_id'])) ?>" class="btn btn-ps-primary btn-sm ms-2">Pay now</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php require __DIR__ . '/../partials/simple-pager.php'; ?>
<?php endif; ?>

<?php
/*
 * Counter purchases (NIC change, D11): sales made at the pharmacy counter
 * and linked to this customer by NIC. $counterPurchases holds ONLY this
 * customer's own sales (CustomerCounterPurchase). Read only.
 */
?>
<div class="flex between middle mt-5 mb-3 wrap gap-2">
  <div>
    <h4 class="bold mb-1">Counter purchases</h4>
    <p class="muted mb-0">Bought at the pharmacy counter with your NIC. Read only.</p>
  </div>
</div>

<?php if (empty($counterPurchases)): ?>
  <div class="ps-card p-4">
    <p class="muted mb-0">No counter purchases yet. When you buy at our counter, give your NIC and they will show here.</p>
  </div>
<?php else: ?>
  <div class="ps-card">
    <div class="table-wrap">
      <table class="table mb-0">
        <thead>
          <tr><th>Bill</th><th>Date</th><th>Payment</th><th>Total</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($counterPurchases as $cp): ?>
            <tr>
              <td class="semibold"><a href="<?= e(url('/customer/orders/counter/' . (int) $cp['order_id'])) ?>"><?= e(CustomerCounterPurchase::billNumber((int) $cp['order_id'])) ?></a></td>
              <td><?= e(dt($cp['sale_date'], 'M j, Y')) ?></td>
              <td><?= e($cp['payment_method'] ?? '-') ?></td>
              <td><?= e(money($cp['total_amount'])) ?></td>
              <td><span class="ps-status ps-status-<?= e(CustomerCounterPurchase::tone($cp['status'])) ?>"><?= e($cp['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
