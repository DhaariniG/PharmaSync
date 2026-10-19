<?php
/*
 * The pharmacist's notifications. Expects: $notifications (one page),
 * $page, $pages, $total, $unread_notifications (from the base
 * controller), and the live "needs attention" counts:
 * $pendingPrescriptions, $orders ([status => count]).
 */
$pageUrl = fn(int $p) => url('/pharmacist/notifications' . ($p > 1 ? '?page=' . $p : ''));
$attention = [
    ['Prescriptions to review', $pendingPrescriptions, '/pharmacist/prescriptions?status=' . Status::RX_PENDING],
    ['Orders to review', $orders[Status::ORDER_PENDING_REVIEW], '/pharmacist/orders?status=' . Status::ORDER_PENDING_REVIEW],
    ['Approved, ready to prepare', $orders[Status::ORDER_APPROVED], '/pharmacist/orders?status=' . Status::ORDER_APPROVED],
    ['Waiting for pickup', $orders[Status::ORDER_READY_FOR_PICKUP], '/pharmacist/pickup'],
];
?>
<div class="nt-attention">
    <?php foreach ($attention as [$label, $count, $link]): ?>
        <a href="<?= e(url($link)) ?>" class="nt-count">
            <span class="nt-count-num"><?= (int) $count ?></span>
            <span><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="nt-card">
    <div class="nt-head">
        <h3>Notifications <span class="nt-muted"><?= (int) $unread_notifications ?> unread of <?= (int) $total ?></span></h3>
        <?php if ($unread_notifications > 0): ?>
            <form method="POST" action="<?= e(url('/pharmacist/notifications/read-all')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="nt-btn">Mark all read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (empty($notifications)): ?>
        <p class="nt-empty">No notifications yet. New prescriptions and orders appear here.</p>
    <?php endif; ?>

    <?php foreach ($notifications as $n): ?>
        <?php $isUnread = (int) $n['is_read'] === 0; ?>
        <div class="nt-row <?= $isUnread ? 'nt-unread' : '' ?>">
            <div>
                <div class="nt-title"><?= e($n['title']) ?></div>
                <div class="nt-message"><?= e($n['message']) ?></div>
                <div class="nt-muted"><?= e(dt($n['created_at'])) ?></div>
            </div>
            <?php if ($isUnread): ?>
                <form method="POST" action="<?= e(url('/pharmacist/notifications/' . (int) $n['notification_id'] . '/read')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="nt-link">Mark read</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php if ($pages > 1): ?>
        <nav class="nt-pager" aria-label="Pages">
            <?php for ($p = 1; $p <= $pages; $p++): ?>
                <a href="<?= e($pageUrl($p)) ?>" class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</div>
