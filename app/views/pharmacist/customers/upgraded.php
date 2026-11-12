<?php
/*
 * The temporary password, shown ONCE (NIC change, D6a). Expects: $customer,
 * $password (null when the page is opened again: it is gone by then).
 */
?>
<a href="<?= e(url('/pharmacist/customers/' . (int) $customer['user_id'])) ?>" class="queue-clear"><i data-lucide="arrow-left"></i> Back to the record</a>

<section class="ui-card" style="margin-top: 12px;">
    <div class="ui-card-head"><h3>Online access for <?= e($customer['full_name']) ?></h3></div>
    <div class="ui-card-body">
        <?php if ($password !== null): ?>
            <div class="ui-alert ui-alert-success">
                Temporary password: <strong style="font-size: 18px; letter-spacing: 1px;"><?= e($password) ?></strong>
            </div>
            <p>Give this to the customer now. It is shown only this once and is not stored anywhere in readable form.
               They log in with their NIC (<?= e(Nic::mask((string) $customer['nic'])) ?>) and this password, and must choose their own password at once.</p>
        <?php else: ?>
            <div class="ui-alert ui-alert-info">The temporary password was shown once and cannot be shown again. If the customer did not receive it, they can use "Forgot password" with their NIC and mobile.</div>
        <?php endif; ?>
        <div class="ui-form-actions">
            <a href="<?= e(url('/pharmacist/customers')) ?>" class="ui-btn ui-btn-secondary">Done</a>
        </div>
    </div>
</section>
