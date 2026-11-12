<?php
/*
 * One customer record (NIC change, D6a). Expects: $customer.
 * - A record WITHOUT a password: name and mobile can be edited, and it can
 *   be given online access (a temporary password, shown once).
 * - A customer WITH an online account: read only (they edit their own profile).
 * The NIC is shown masked. Forms use the shared ui- classes.
 */
$id          = (int) $customer['user_id'];
$hasPassword = (int) $customer['has_password'] === 1;
$isActive    = $customer['status'] === Status::USER_ACTIVE;
?>
<a href="<?= e(url('/pharmacist/customers')) ?>" class="queue-clear"><i data-lucide="arrow-left"></i> Back to Customers</a>

<section class="ui-card" style="margin-top: 12px;">
    <div class="ui-card-head"><h3><?= e($customer['full_name']) ?></h3></div>
    <div class="ui-card-body">
        <p>NIC <strong><?= e(Nic::mask((string) $customer['nic'])) ?></strong>
           &middot; Mobile <?= e($customer['phone'] ? Mobile::mask($customer['phone']) : '-') ?>
           &middot; <?= status_badge($customer['status']) ?>
           &middot; <?= $hasPassword ? status_badge('Yes', 'Online account') : status_badge('No', 'Counter only') ?></p>

        <?php if ($hasPassword): ?>
            <p class="ui-hint">This customer has an online account<?= (int) $customer['must_change_password'] === 1 ? ' (still using the temporary password)' : '' ?>. They change their own details on their profile page; a forgotten password is reset with "Forgot password".</p>
        <?php else: ?>
            <form method="POST" action="<?= e(url('/pharmacist/customers/' . $id . '/update')) ?>">
                <?= csrf_field() ?>
                <div class="ui-form-grid">
                    <div class="ui-field">
                        <label class="ui-label" for="eName">Full name</label>
                        <input class="ui-input" type="text" id="eName" name="full_name" maxlength="150" value="<?= e($customer['full_name']) ?>" required>
                    </div>
                    <div class="ui-field">
                        <label class="ui-label" for="eMobile">Mobile</label>
                        <input class="ui-input" type="tel" id="eMobile" name="phone" maxlength="20" value="<?= e($customer['phone'] ?? '') ?>" required>
                    </div>
                </div>
                <p class="ui-hint">The NIC is corrected by the Admin only.</p>
                <div class="ui-form-actions">
                    <button type="submit" class="ui-btn ui-btn-secondary"><i data-lucide="save"></i> Save name and mobile</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if (!$hasPassword && $isActive): ?>
<section class="ui-card" style="margin-top: 20px;">
    <div class="ui-card-head"><h3>Give online access</h3></div>
    <div class="ui-card-body">
        <p class="ui-hint">A temporary password is made and shown ONCE on the next page. Give it to the customer: they log in with their NIC and must choose their own password straight away.</p>
        <form method="POST" action="<?= e(url('/pharmacist/customers/' . $id . '/upgrade')) ?>">
            <?= csrf_field() ?>
            <label class="ui-label"><input type="checkbox" name="physical_nic_checked" value="1" required> I have checked the physical NIC.</label>
            <div class="ui-form-actions">
                <button type="submit" class="ui-btn ui-btn-primary"><i data-lucide="key"></i> Give online access</button>
            </div>
        </form>
    </div>
</section>
<?php endif; ?>
