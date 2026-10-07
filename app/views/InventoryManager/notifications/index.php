<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">
    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <div class="page-header-row">
            <div>
                <h2 class="page-title">Notifications</h2>
                <p class="page-subtitle">Messages for you, and the live stock alerts.</p>
            </div>
            <?php if ($unread > 0): ?>
            <form method="post" action="<?= url('/InventoryManager/notifications/read-all') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn-mark-all">Mark all read (<?= (int) $unread ?>)</button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Live alert counts, worked out now (not stored as notifications) -->
        <div class="alert-counts">
            <a class="card alert-count" href="<?= url('/InventoryManager/low-stock') ?>">
                <span class="alert-count-value"><?= (int) $alerts['low_stock'] ?></span>
                <span class="alert-count-label">Medicines low on stock</span>
            </a>
            <a class="card alert-count" href="<?= url('/InventoryManager/expiry-alerts?state=soon') ?>">
                <span class="alert-count-value"><?= (int) $alerts['near_expiry'] ?></span>
                <span class="alert-count-label">Batches expiring in <?= (int) $near_expiry_days ?> days</span>
            </a>
            <a class="card alert-count" href="<?= url('/InventoryManager/stock-requests?status=Pending') ?>">
                <span class="alert-count-value"><?= (int) $alerts['requests'] ?></span>
                <span class="alert-count-label">Pending stock requests</span>
            </a>
        </div>

        <div class="card notification-list">
            <?php if (empty($notifications)): ?>
                <p class="empty-row">You have no notifications.</p>
            <?php endif; ?>

            <?php foreach ($notifications as $n): ?>
            <div class="notification-item<?= $n['is_read'] ? '' : ' unread' ?>">
                <span class="notification-icon">
                    <?= icon($n['is_read'] ? 'mail-open' : 'mail', 'material-symbols-outlined') ?>
                </span>
                <span class="notification-body">
                    <span class="notification-title"><?= e($n['title']) ?></span>
                    <span class="notification-desc"><?= e($n['message']) ?></span>
                </span>
                <span class="notification-time"><?= e(dt($n['created_at'], 'd M Y, g:i a')) ?></span>
                <?php if (!$n['is_read']): ?>
                <form method="post" action="<?= url('/InventoryManager/notifications/' . (int) $n['notification_id'] . '/read') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-mark-read">Mark read</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <?php
        $shown   = count($notifications);
        $label   = 'notifications';
        $baseUrl = url('/InventoryManager/notifications');
        require __DIR__ . '/../partials/pagination.php';
        ?>
    </div>
</main>
