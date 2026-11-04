<?php
// Top bar, shared by every Pharmacist page.
// $page_title is set by the controller; $unread_notifications by
// PharmacistBaseController. The name and role come from the session.
$unread_notifications = (int) ($unread_notifications ?? 0);
?>
<header class="top-navbar">
    <div class="header-left">
        <?php require APP_PATH . '/views/partials/sidebar_toggle.php'; ?>
        <h2 class="page-title"><?= e($page_title ?? 'Pharmacist Portal') ?></h2>
    </div>
    <div class="header-right-profile">
        <a href="<?= e(url('/pharmacist/notifications')) ?>" class="notification-wrapper" title="Notifications" aria-label="<?= $unread_notifications ?> unread notifications">
            <i data-lucide="bell"></i>
            <?php if ($unread_notifications > 0): ?>
                <span class="topbar-badge"><?= $unread_notifications ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e(url('/pharmacist/settings')) ?>" class="profile-details" style="text-decoration: none;">
            <span class="profile-name"><?= e(Session::name()) ?></span>
            <span class="profile-role"><?= e(strtoupper((string) Session::role())) ?></span>
        </a>
    </div>
</header>
