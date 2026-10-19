<?php
/**
 * My active deliveries (not Delivered or Failed).
 * Variables: $deliveries, $filters (status, q), $total, $page, $pages.
 */
?>
<div class="page-header-row">
  <div>
    <h2 class="page-heading">My Deliveries</h2>
    <p class="page-subheading"><?= (int) $total ?> active deliver<?= (int) $total === 1 ? 'y' : 'ies' ?> assigned to you.</p>
  </div>
</div>

<div class="card table-card">
  <form class="table-header filter-bar" method="get" action="<?= e(url('/deliveryPartner/deliveries')) ?>">
    <select name="status" aria-label="Status">
      <option value="">All statuses</option>
      <?php foreach (DeliveryPartnerDelivery::ACTIVE_STATUSES as $status): ?>
        <option value="<?= e($status) ?>"<?= $filters['status'] === $status ? ' selected' : '' ?>><?= e(str_replace('_', ' ', $status)) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Order reference or customer name" aria-label="Search">
    <button type="submit" class="btn-primary">Filter</button>
    <?php if ($filters['status'] !== '' || $filters['q'] !== ''): ?>
      <a href="<?= e(url('/deliveryPartner/deliveries')) ?>" class="btn-outline">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($deliveries)): ?>
    <p class="empty-note">No active deliveries match.</p>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Address</th>
            <th>Assigned</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($deliveries as $row): ?>
            <tr>
              <td class="order-id"><a class="order-id-link" href="<?= e(url('/deliveryPartner/deliveries/' . (int) $row['delivery_id'])) ?>"><?= e($row['order_reference']) ?></a></td>
              <td><?= e($row['customer_name']) ?></td>
              <td class="wrap"><?= e($row['delivery_address']) ?></td>
              <td><?= e(dt($row['assigned_at'])) ?></td>
              <td><span class="status-badge <?= e(DeliveryPartnerDelivery::BADGE[$row['status']]) ?>"><?= e(str_replace('_', ' ', $row['status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
    <div class="pagination">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <a class="<?= $p === $page ? 'active' : '' ?>" href="<?= e(url('/deliveryPartner/deliveries?' . http_build_query(['status' => $filters['status'], 'q' => $filters['q'], 'page' => $p]))) ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
</div>
