<?php
/**
 * Delivery Partner dashboard: counts of MY deliveries and my next ones.
 * Variables: $counts (status => number), $deliveredToday, $next (rows).
 */
$cards = [
    ['label' => 'ASSIGNED',        'value' => $counts[Status::DELIVERY_ASSIGNED],   'link' => '/deliveryPartner/deliveries?status=' . Status::DELIVERY_ASSIGNED],
    ['label' => 'ACCEPTED',        'value' => $counts[Status::DELIVERY_ACCEPTED],   'link' => '/deliveryPartner/deliveries?status=' . Status::DELIVERY_ACCEPTED],
    ['label' => 'IN TRANSIT',      'value' => $counts[Status::DELIVERY_IN_TRANSIT], 'link' => '/deliveryPartner/deliveries?status=' . Status::DELIVERY_IN_TRANSIT],
    ['label' => 'DELIVERED TODAY', 'value' => $deliveredToday,                      'link' => '/deliveryPartner/history'],
    ['label' => 'FAILED',          'value' => $counts[Status::DELIVERY_FAILED],     'link' => '/deliveryPartner/history'],
];
?>
<div class="welcome">
  <div>
    <h2>Hello, <?= e(Session::name()) ?></h2>
    <p>Your deliveries at a glance.</p>
  </div>
  <div class="welcome-actions">
    <a href="<?= e(url('/deliveryPartner/deliveries')) ?>" class="btn-primary">My Deliveries</a>
  </div>
</div>

<div class="metric-grid">
  <?php foreach ($cards as $card): ?>
    <a class="metric-card" href="<?= e(url($card['link'])) ?>">
      <div class="metric-top">
        <span class="metric-label"><?= e($card['label']) ?></span>
      </div>
      <div class="metric-bottom">
        <span class="metric-value"><?= (int) $card['value'] ?></span>
      </div>
    </a>
  <?php endforeach; ?>
</div>

<div class="card table-card">
  <div class="table-header">
    <span class="card-title">Next deliveries</span>
    <a href="<?= e(url('/deliveryPartner/deliveries')) ?>" class="view-all">View all</a>
  </div>

  <?php if (empty($next)): ?>
    <p class="empty-note">You have no active deliveries right now.</p>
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
          <?php foreach ($next as $row): ?>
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
</div>
