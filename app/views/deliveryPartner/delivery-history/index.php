<?php
/**
 * My finished deliveries (Delivered and Failed), newest first, with the
 * Cash on Delivery collected.
 * Variables: $deliveries, $total, $page, $pages.
 */
?>
<div class="page-header-row">
  <div>
    <h2 class="page-heading">Delivery History</h2>
    <p class="page-subheading"><?= (int) $total ?> finished deliver<?= (int) $total === 1 ? 'y' : 'ies' ?>.</p>
  </div>
</div>

<div class="card table-card">
  <?php if (empty($deliveries)): ?>
    <p class="empty-note">No finished deliveries yet.</p>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Finished</th>
            <th>Order</th>
            <th>Customer</th>
            <th>Address</th>
            <th>Status</th>
            <th>COD collected</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($deliveries as $row): ?>
            <tr>
              <td><?= e(dt($row['finished_at'])) ?></td>
              <td class="order-id"><a class="order-id-link" href="<?= e(url('/deliveryPartner/deliveries/' . (int) $row['delivery_id'])) ?>"><?= e($row['order_reference']) ?></a></td>
              <td><?= e($row['customer_name']) ?></td>
              <td class="wrap"><?= e($row['delivery_address']) ?></td>
              <td><span class="status-badge <?= e(DeliveryPartnerDelivery::BADGE[$row['status']]) ?>"><?= e(str_replace('_', ' ', $row['status'])) ?></span></td>
              <td><?= (int) $row['is_payment_collected'] === 1 ? e(money($row['payment_amount'])) : '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
    <div class="pagination">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <a class="<?= $p === $page ? 'active' : '' ?>" href="<?= e(url('/deliveryPartner/history?page=' . $p)) ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
</div>
