<?php
// Top bar, shared by every Inventory Manager page.
// $page_title is set by the controller. Name and initials come from the
// signed-in user in the session.
// $unread_notifications is added to every page by InventoryManagerBaseController
// (the number of unread rows in the notifications table for this user).
$page_title        = $page_title ?? '';
$notificationCount = (int) ($unread_notifications ?? 0);
$signedIn          = Session::user() ?? [];
$fullName          = $signedIn['name'] ?? 'Inventory Manager';

// Initials: first letter of the first and last word of the name.
$words    = preg_split('/\s+/', trim($fullName));
$initials = strtoupper(substr($words[0], 0, 1) . (count($words) > 1 ? substr(end($words), 0, 1) : ''));
?>
<header class="topbar">
    <?php require APP_PATH . '/views/partials/sidebar_toggle.php'; ?>
    <h1 class="topbar-title"><?= e($page_title) ?></h1>
    <div class="topbar-actions">
        <a class="notification-btn" href="<?= url('/InventoryManager/notifications') ?>"
           title="<?= $notificationCount ?> unread notification<?= $notificationCount === 1 ? '' : 's' ?>">
            <?= icon('bell', 'material-symbols-outlined') ?>
            <?php if ($notificationCount > 0): ?>
                <span class="notification-badge"><?= $notificationCount ?></span>
            <?php endif; ?>
        </a>
        <a class="user-block" href="<?= url('/InventoryManager/profile') ?>">
            <div>
                <p class="user-name"><?= e($fullName) ?></p>
                <p class="user-role">Inventory Manager</p>
            </div>
            <div class="user-avatar"><?= e($initials) ?></div>
        </a>
    </div>
</header>
