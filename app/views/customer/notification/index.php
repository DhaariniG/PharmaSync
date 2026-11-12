<?php
/*
 * Notifications. Expects: $notifications (one page, newest first),
 * $page, $pages, $total, $unread.
 */
$pageUrl = fn(int $p) => url('/customer/notifications' . ($p > 1 ? '?page=' . $p : ''));
?>
<div class="flex between top mb-3 wrap gap-2">
  <div>
    <h3 class="bold mb-1">Notifications</h3>
    <p class="muted mb-0"><?= (int) $unread ?> unread of <?= (int) $total ?>.</p>
  </div>
  <?php if ($unread > 0): ?>
    <form method="POST" action="<?= e(url('/customer/notifications/read-all')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-ps-outline btn-sm"><?= icon('check-check', 'me-2') ?>Mark all read</button>
    </form>
  <?php endif; ?>
</div>

<?php if (empty($notifications)): ?>
  <div class="ps-empty-state ps-card">
    <?= icon('bell') ?>
    <h5 class="mt-3">No notifications yet</h5>
    <p class="muted">We will tell you here when your orders and prescriptions change.</p>
  </div>
<?php else: ?>
  <?php foreach ($notifications as $n): ?>
    <?php $unreadRow = (int) $n['is_read'] === 0; ?>
    <div class="ps-card p-3 mb-3 <?= $unreadRow ? 'border-start border-4 border-primary' : '' ?>">
      <div class="flex between top gap-3">
        <div class="grow">
          <div class="bold">
            <?= e($n['title']) ?>
            <?php if ($unreadRow): ?><span class="tag ps-badge-rx ms-1">NEW</span><?php endif; ?>
          </div>
          <div class="small mt-1"><?= e($n['message']) ?></div>
          <div class="muted small mt-1"><?= e(dt($n['created_at'])) ?></div>
          <?php if ($n['medicine_id'] !== null): ?>
            <a href="<?= e(url('/customer/product/' . (int) $n['medicine_id'])) ?>" class="small semibold">View the medicine</a>
          <?php endif; ?>
          <?php if (!empty($n['link'])): ?>
            <?php /* link is a path our own code wrote (migration 018), e.g. a prescription page */ ?>
            <a href="<?= e(url($n['link'])) ?>" class="small semibold">View details</a>
          <?php endif; ?>
        </div>
        <?php if ($unreadRow): ?>
          <form method="POST" action="<?= e(url('/customer/notifications/read/' . (int) $n['notification_id'])) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-text btn-sm">Mark read</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <?php require __DIR__ . '/../partials/simple-pager.php'; ?>
<?php endif; ?>
