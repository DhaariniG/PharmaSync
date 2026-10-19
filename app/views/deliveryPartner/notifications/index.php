<?php
/**
 * My notifications, newest first.
 * Variables: $notifications, $page, $pages, $total, $unread_notifications.
 */
?>
<div class="page-header-row">
  <div>
    <h2 class="page-heading">Notifications</h2>
    <p class="page-subheading"><?= (int) $unread_notifications ?> unread of <?= (int) $total ?>.</p>
  </div>
  <?php if ($unread_notifications > 0): ?>
    <form method="post" action="<?= e(url('/deliveryPartner/notifications/read-all')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn-outline">Mark all as read</button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <?php if (empty($notifications)): ?>
    <p class="empty-note">You have no notifications.</p>
  <?php else: ?>
    <?php foreach ($notifications as $n): ?>
      <?php $isUnread = (int) $n['is_read'] === 0; ?>
      <div class="notification-row<?= $isUnread ? ' unread' : '' ?>">
        <div>
          <p class="notification-title"><?= e($n['title']) ?></p>
          <p class="notification-message"><?= e($n['message']) ?></p>
          <p class="muted"><?= e(dt($n['created_at'])) ?></p>
        </div>
        <?php if ($isUnread): ?>
          <form method="post" action="<?= e(url('/deliveryPartner/notifications/' . (int) $n['notification_id'] . '/read')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn-outline">Mark read</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
    <div class="pagination">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <a class="<?= $p === $page ? 'active' : '' ?>" href="<?= e(url('/deliveryPartner/notifications?page=' . $p)) ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
</div>
