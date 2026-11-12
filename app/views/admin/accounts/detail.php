<?php
/**
 * One account: details on the left, actions on the right.
 * With $editing the contact details become an edit form (staff and Admin
 * accounts only). The role is shown but can never be changed.
 *
 * Variables: $account, $editing, $errors, $is_self, $active_deliveries
 */
$fieldError = function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<span class="field-error">' . e($errors[$field]) . '</span>' : '';
};
$id         = (int) $account['user_id'];
$isActive   = $account['status'] === Status::USER_ACTIVE;
$isCustomer = $account['role'] === Status::ROLE_CUSTOMER;
$words      = preg_split('/\s+/', trim($account['full_name']));
$initials   = strtoupper(substr($words[0], 0, 1) . (count($words) > 1 ? substr(end($words), 0, 1) : ''));
require __DIR__ . '/../partials/layout_top.php';
?>

<a href="<?= url('/admin/accounts') ?>" class="back-link"><i data-lucide="arrow-left"></i> Back to Accounts</a>

<div class="detail-grid">
    <div class="panel">
        <div class="detail-header">
            <div class="avatar"><?= e($initials) ?></div>
            <div>
                <h2><?= e($account['full_name']) ?><?= $is_self ? ' (you)' : '' ?></h2>
                <div class="sub">
                    <?= e(str_replace('_', ' ', $account['role'])) ?> &middot; ID <?= $id ?> &middot;
                    <span class="status-text <?= $isActive ? 'active' : 'inactive' ?>">● <?= e($account['status']) ?></span>
                </div>
            </div>
        </div>

        <?php if ($editing): ?>
        <!-- Edit contact details. There is deliberately no role field. -->
        <form method="post" action="<?= url('/admin/accounts/update') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="form-panel">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" maxlength="150" value="<?= old('full_name', $account) ?>">
                        <?= $fieldError('full_name') ?>
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <input type="text" value="<?= e(str_replace('_', ' ', $account['role'])) ?>" disabled>
                        <span class="hint">An account's role cannot be changed.</span>
                    </div>
                    <div class="form-group">
                        <label>NIC</label>
                        <input type="text" value="<?= e($account['nic'] ?? '') ?>" disabled>
                        <span class="hint">Use "Correct NIC" on the right to change it.</span>
                    </div>
                    <div class="form-group">
                        <label for="phone">Mobile Number *</label>
                        <input type="tel" id="phone" name="phone" maxlength="20" value="<?= old('phone', $account) ?>">
                        <?= $fieldError('phone') ?>
                    </div>
                    <div class="form-group">
                        <label for="email">Email Address <span class="hint">(optional)</span></label>
                        <input type="email" id="email" name="email" maxlength="150" value="<?= old('email', $account) ?>">
                        <?= $fieldError('email') ?>
                    </div>
                    <div class="form-group full">
                        <label for="address">Address</label>
                        <input type="text" id="address" name="address" maxlength="255" value="<?= old('address', $account) ?>">
                        <?= $fieldError('address') ?>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a href="<?= url('/admin/accounts/detail?id=' . $id) ?>" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Save Changes</button>
            </div>
        </form>
        <?php else: ?>
        <div class="detail-section">
            <h3>Contact</h3>
            <div class="detail-row"><span class="k">NIC</span><span class="v"><?= e($account['nic'] ?? '-') ?></span></div>
            <div class="detail-row"><span class="k">Mobile</span><span class="v"><?= e($account['phone'] ?: '-') ?></span></div>
            <div class="detail-row"><span class="k">Email</span><span class="v"><?= e($account['email'] ?: 'Not provided') ?></span></div>
            <div class="detail-row"><span class="k">Address</span><span class="v"><?= e($account['address'] ?? '-') ?></span></div>
        </div>

        <?php if ($account['role'] === Status::ROLE_PHARMACIST): ?>
        <div class="detail-section">
            <h3>Pharmacist Profile</h3>
            <div class="detail-row"><span class="k">Licence number</span><span class="v"><?= e($account['license_number'] ?? '-') ?></span></div>
        </div>
        <?php elseif ($account['role'] === Status::ROLE_DELIVERY_PARTNER): ?>
        <div class="detail-section">
            <h3>Delivery Partner Profile</h3>
            <div class="detail-row"><span class="k">Vehicle</span><span class="v"><?= e(str_replace('_', ' ', $account['vehicle_type'] ?? '-')) ?></span></div>
            <div class="detail-row"><span class="k">Vehicle number</span><span class="v"><?= e($account['vehicle_number'] ?? '-') ?></span></div>
            <div class="detail-row"><span class="k">Availability</span><span class="v"><?= e(str_replace('_', ' ', $account['availability_status'] ?? '-')) ?></span></div>
            <div class="detail-row">
                <span class="k">Active deliveries</span>
                <span class="v"><a href="<?= url('/admin/deliveries?status=' . AdminDelivery::FILTER_ACTIVE . '&partner_id=' . $id) ?>"><?= (int) $active_deliveries ?> (view)</a></span>
            </div>
        </div>
        <?php elseif ($isCustomer): ?>
        <div class="detail-section">
            <h3>Customer</h3>
            <div class="detail-row"><span class="k">Date of birth</span><span class="v"><?= e($account['date_of_birth'] ? dt($account['date_of_birth'], 'd M Y') : '-') ?></span></div>
        </div>
        <?php endif; ?>

        <div class="detail-section">
            <h3>Activity</h3>
            <div class="detail-row"><span class="k">Created</span><span class="v"><?= e(dt($account['created_at'])) ?></span></div>
            <div class="detail-row"><span class="k">Last updated</span><span class="v"><?= e(dt($account['updated_at'])) ?></span></div>
            <div class="detail-row"><span class="k">Last login</span><span class="v"><?= e(dt($account['last_login'])) ?></span></div>
        </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-header"><h2><i data-lucide="shield-check"></i> Actions</h2></div>
        <div class="action-list">
            <?php if (!$isCustomer && !$editing): ?>
                <a class="btn btn-outline" href="<?= url('/admin/accounts/detail?id=' . $id . '&mode=edit') ?>"><i data-lucide="pencil"></i> Edit Contact Details</a>
            <?php endif; ?>

            <?php // Nothing is ever deleted: Deactivate only sets the status to Inactive. ?>
            <?php if ($isActive): ?>
            <form method="post" action="<?= url('/admin/accounts/deactivate') ?>"
                  onsubmit="return confirm('Deactivate this account? The user will not be able to log in until it is reactivated.');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="btn btn-danger"><i data-lucide="user-x"></i> Deactivate Account</button>
            </form>
            <?php else: ?>
            <form method="post" action="<?= url('/admin/accounts/reactivate') ?>"
                  onsubmit="return confirm('Reactivate this account? The user will be able to log in again.');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="btn btn-primary"><i data-lucide="user-check"></i> Reactivate Account</button>
            </form>
            <?php endif; ?>

            <?php // Correct a mistyped NIC (any account; the Walk-in row never gets here). Audited, masked. ?>
            <form method="post" action="<?= url('/admin/accounts/nic') ?>"
                  onsubmit="return confirm('Change this NIC? The person will log in with the new NIC only.');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <div class="form-group">
                    <label for="new_nic">Correct NIC</label>
                    <input type="text" id="new_nic" name="nic" maxlength="20" placeholder="New NIC (old or new form)" required>
                </div>
                <button type="submit" class="btn btn-outline"><i data-lucide="id-card"></i> Save Corrected NIC</button>
            </form>
        </div>
        <p class="readonly-note">
            <?php if ($isCustomer): ?>
                Customers manage their own details. You can activate or deactivate the account, or correct a mistyped NIC.
            <?php else: ?>
                Accounts are never deleted, so their orders and history stay intact. The role is fixed when the account is created.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
