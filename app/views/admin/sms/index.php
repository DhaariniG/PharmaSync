<?php
/**
 * SMS inbox (demo), read only. Variables: $messages (newest first), $show.
 * Reuses the Audit Logs table classes (audit_logs.css) and the shared
 * ui-alert note. No edit, delete or send controls on purpose.
 */
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>SMS Inbox (demo)</h1>
        <p>The messages the system would have sent by SMS (one-time codes), newest first. Showing the latest <?= (int) $show ?>.</p>
    </div>
</div>

<div class="ui-alert ui-alert-info" role="note">
    <strong>Demo only. No real SMS is sent. In a real system the text goes to a gateway.</strong>
    The messages contain live one-time codes, so only the Admin can open this page.
</div>

<div class="panel">
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Time</th>
                <th>Mobile</th>
                <th>Purpose</th>
                <th>Message</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($messages)): ?>
            <tr><td colspan="4" class="empty-row">No messages yet.</td></tr>
            <?php endif; ?>

            <?php foreach ($messages as $sms): ?>
            <tr>
                <td class="log-when"><?= e(dt($sms['created_at'], 'M d, Y')) ?><br><span class="u-sub"><?= e(dt($sms['created_at'], 'g:i:s a')) ?></span></td>
                <td><?= e($sms['to_mobile']) ?></td>
                <td><span class="badge badge-gray"><?= e(str_replace('_', ' ', $sms['purpose'])) ?></span></td>
                <td class="log-text"><?= e($sms['message']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
