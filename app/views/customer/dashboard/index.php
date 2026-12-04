<?php
/*
 * Customer dashboard. Expects: $user, $activeOrders, $pendingPrescriptions,
 * $recentOrders, $recentPrescriptions, $categories, $popular.
 * Every number and row comes from the database.
 */
$hour     = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
?>
<div class="flex between top mb-4 wrap gap-2">
  <div>
    <h3 class="bold mb-1"><?= e($greeting) ?>, <?= e(explode(' ', (string) $user['name'])[0]) ?></h3>
    <p class="muted mb-0">Your orders and prescriptions at a glance.</p>
  </div>
  <span class="tag bg-white border text-dark px-3 py-2"><?= icon('calendar', 'me-2') ?><?= e(date('l, M j')) ?></span>
</div>

<?php require __DIR__ . '/../partials/prescription-expiry.php'; ?>
<?php require __DIR__ . '/../partials/available-offers.php'; ?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <a href="<?= e(url('/customer/orders')) ?>" class="nounderline text-dark">
      <div class="ps-stat-card p-3">
        <div class="ps-stat-icon mb-2"><?= icon('package') ?></div>
        <div class="bold size-4"><?= (int) $activeOrders ?></div>
        <div class="muted small">Active orders</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= e(url('/customer/prescriptions')) ?>" class="nounderline text-dark">
      <div class="ps-stat-card p-3">
        <div class="ps-stat-icon mb-2"><?= icon('scroll-text') ?></div>
        <div class="bold size-4"><?= (int) $pendingPrescriptions ?></div>
        <div class="muted small">Prescriptions waiting for review</div>
      </div>
    </a>
  </div>
  <div class="col-12 col-md-6">
    <div class="ps-stat-card p-3 h-100 flex middle between wrap gap-2">
      <div>
        <div class="semibold">Have a prescription?</div>
        <div class="muted small">Upload a JPG, PNG or PDF. A pharmacist checks it before you order.</div>
      </div>
      <a href="<?= e(url('/customer/prescription/upload')) ?>" class="btn btn-ps-primary btn-sm"><?= icon('upload', 'me-1') ?>Upload</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="ps-card">
      <div class="flex between middle p-3 border-bottom">
        <h6 class="bold mb-0">Recent orders</h6>
        <a href="<?= e(url('/customer/orders')) ?>" class="small">See all</a>
      </div>
      <?php if (empty($recentOrders)): ?>
        <div class="ps-empty-state">
          <?= icon('package-open') ?>
          <p class="muted mt-2 mb-2">You have no orders yet.</p>
          <a href="<?= e(url('/customer/catalog')) ?>" class="btn btn-ps-primary btn-sm">Browse medicines</a>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table mb-0">
            <thead><tr><th>Order</th><th>Date</th><th>Total</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($recentOrders as $o): ?>
                <tr>
                  <td class="semibold"><a href="<?= e(url('/customer/orders/' . (int) $o['order_id'])) ?>"><?= e($o['order_reference']) ?></a></td>
                  <td><?= e(dt($o['created_at'], 'M j, Y')) ?></td>
                  <td><?= e(money($o['total_amount'])) ?></td>
                  <td><span class="ps-status ps-status-<?= e(CustomerOrder::tone($o['status'])) ?>"><?= e(CustomerOrder::label($o['status'])) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="ps-card">
      <div class="flex between middle p-3 border-bottom">
        <h6 class="bold mb-0">Recent prescriptions</h6>
        <a href="<?= e(url('/customer/prescriptions')) ?>" class="small">See all</a>
      </div>
      <?php if (empty($recentPrescriptions)): ?>
        <div class="ps-empty-state">
          <?= icon('scroll-text') ?>
          <p class="muted mt-2 mb-0">You have not uploaded a prescription yet.</p>
        </div>
      <?php else: ?>
        <?php foreach ($recentPrescriptions as $p): ?>
          <a href="<?= e(url('/customer/prescription/status/' . (int) $p['prescription_id'])) ?>" class="flex between middle p-3 border-bottom nounderline text-dark">
            <div>
              <div class="semibold small">Prescription #<?= (int) $p['prescription_id'] ?></div>
              <div class="muted small">For <?= e(CustomerPrescription::whoFor($p)) ?> &middot; <?= e(dt($p['uploaded_at'], 'M j, Y')) ?></div>
            </div>
            <span class="ps-status ps-status-<?= e(CustomerPrescription::tone($p['status'])) ?>"><?= e(CustomerPrescription::label($p['status'])) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="flex between middle mb-3">
  <h5 class="ps-section-title mb-0">Shop by category</h5>
  <a href="<?= e(url('/customer/catalog')) ?>" class="small">View all</a>
</div>
<div class="flex wrap gap-2 mb-4">
  <?php foreach ($categories as $id => $name): ?>
    <a href="<?= e(url('/customer/catalog?category=' . (int) $id)) ?>" class="btn btn-ps-outline btn-sm"><?= e($name) ?></a>
  <?php endforeach; ?>
</div>

<div class="flex between middle mb-3">
  <h5 class="ps-section-title mb-0">Popular medicines</h5>
  <a href="<?= e(url('/customer/catalog')) ?>" class="small">View all</a>
</div>
<div class="row g-3 mb-4">
  <?php foreach ($popular as $m): ?>
    <div class="col-6 col-md-3">
      <?php require __DIR__ . '/../partials/medicine-card.php'; ?>
    </div>
  <?php endforeach; ?>
</div>
