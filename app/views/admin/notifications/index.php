<?php
/**
 * The Admin's notifications. Variables: $notifications (one page), $total,
 * paging, and $unread_notifications (from AdminBaseController).
 */
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Notifications</h1>
        <p><?= (int) $unread_notifications ?> unread of <?= (int) $total ?>. Orders ready to assign and failed deliveries appear here.</p>
    </div>
    <?php if ($unread_notifications > 0): ?>
    <div class="page-head-actions">
        <form method="post" action="<?= url('/admin/notifications/read-all') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline">Mark all read</button>
        </form>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr><th>Message</th><th>Received</th><th></th></tr>
        </thead>
        <tbody>
            <?php if (empty($notifications)): ?>
            <tr><td colspan="3" class="empty-row">No notifications yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($notifications as $notification): ?>
            <?php $isUnread = (int) $notification['is_read'] === 0; ?>
            <tr class="<?= $isUnread ? 'nt-unread' : '' ?>">
                <td>
                    <div class="u-name"><?= e($notification['title']) ?></div>
                    <div class="u-sub"><?= e($notification['message']) ?></div>
                </td>
                <td class="nowrap"><?= e(dt($notification['created_at'], 'M d, Y g:i a')) ?></td>
                <td>
                    <?php if ($isUnread): ?>
                    <form method="post" action="<?= url('/admin/notifications/' . (int) $notification['notification_id'] . '/read') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Mark read</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($notifications);
    $label   = 'notifications';
    $baseUrl = url('/admin/notifications');
    $filters = [];
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
