<?php
// Admin topbar. Name and initials come from the signed-in user in the session.
// The search box and notification bell were removed (Step 3B): they had no
// real function yet. The bell comes back when Admin notifications exist.
$topName     = Session::name() ?? 'Admin';
$topWords    = preg_split('/\s+/', trim($topName));
$topInitials = strtoupper(substr($topWords[0], 0, 1) . (count($topWords) > 1 ? substr(end($topWords), 0, 1) : ''));
?>
<header class="topbar">
  <div class="topbar-actions">
    <a class="topbar-user" href="<?= url('/admin/profile') ?>" title="My Profile">
      <div class="topbar-user-info">
        <div class="topbar-user-name"><?= e($topName) ?></div>
        <div class="topbar-user-role">ADMINISTRATOR</div>
      </div>
      <div class="avatar topbar-avatar"><?= e($topInitials) ?></div>
    </a>
  </div>
</header>
