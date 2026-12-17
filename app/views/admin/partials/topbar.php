<?php
// Admin topbar. Name and initials come from the signed-in user in the session.
// The bell links to the Admin's notifications; $unread_notifications comes
// from AdminBaseController.
$topUnread   = (int) ($unread_notifications ?? 0);
$topName     = Session::name() ?? 'Admin';
$topWords    = preg_split('/\s+/', trim($topName));
$topInitials = strtoupper(substr($topWords[0], 0, 1) . (count($topWords) > 1 ? substr(end($topWords), 0, 1) : ''));
?>
<header class="topbar">
  <?php require APP_PATH . '/views/partials/sidebar_toggle.php'; ?>
  <div class="topbar-actions">
    <a class="topbar-bell" href="<?= url('/admin/notifications') ?>" title="Notifications" aria-label="<?= $topUnread ?> unread notifications">
      <i data-lucide="bell"></i>
      <?php if ($topUnread > 0): ?>
      <span class="topbar-bell-count"><?= $topUnread ?></span>
      <?php endif; ?>
    </a>
    <a class="topbar-user" href="<?= url('/admin/profile') ?>" title="My Profile">
      <div class="topbar-user-info">
        <div class="topbar-user-name"><?= e($topName) ?></div>
        <div class="topbar-user-role">ADMINISTRATOR</div>
      </div>
      <div class="avatar topbar-avatar"><?= e($topInitials) ?></div>
    </a>
  </div>
</header>
