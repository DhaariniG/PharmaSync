<?php
/*
 * Customers (NIC change, D6a). Expects: $customers (search result, newest
 * first, at most $limit), $q, $old (the add form after an error).
 * Only Customer records: never staff, never the Walk-in row.
 * The list shows the NIC MASKED (last 4 digits only, D11).
 * Layout and table: orderList.css classes; forms: the shared ui- classes.
 */
?>
<section class="queue-card">
    <div class="card-title-group">
        <h3>Customers</h3>
        <span class="queue-count"><?= count($customers) ?> shown<?= count($customers) >= $limit ? ' (first ' . (int) $limit . ')' : '' ?></span>
    </div>

    <form method="GET" action="<?= e(url('/pharmacist/customers')) ?>" class="queue-filter-form">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Name, NIC or mobile" aria-label="Search customers">
        <button type="submit" class="btn-action-review">Search</button>
        <?php if ($q !== ''): ?>
            <a href="<?= e(url('/pharmacist/customers')) ?>" class="queue-clear">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <div class="ui-table-wrap">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>NIC</th>
                    <th>Mobile</th>
                    <th>Online access</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="6" class="queue-empty">No customers match this search.</td></tr>
                <?php endif; ?>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td><?= e($c['full_name']) ?></td>
                        <td class="rx-code"><?= e($c['nic'] !== null ? Nic::mask($c['nic']) : '-') ?></td>
                        <td><?= e($c['phone'] ? Mobile::mask($c['phone']) : '-') ?></td>
                        <td><?= (int) $c['has_password'] === 1 ? status_badge('Yes', 'Online account') : status_badge('No', 'Counter only') ?></td>
                        <td><?= status_badge($c['status']) ?></td>
                        <td><a href="<?= e(url('/pharmacist/customers/' . (int) $c['user_id'])) ?>" class="btn-action-review"><i data-lucide="eye"></i> Open</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</section>

<section class="ui-card" style="margin-top: 20px;">
    <div class="ui-card-head"><h3>Add a customer record</h3></div>
    <div class="ui-card-body">
        <p class="ui-hint">For a customer at the counter. A record has no password, so it cannot log in; give online access from the record's page.</p>
        <form method="POST" action="<?= e(url('/pharmacist/customers')) ?>">
            <?= csrf_field() ?>
            <div class="ui-form-grid">
                <div class="ui-field">
                    <label class="ui-label" for="cName">Full name</label>
                    <input class="ui-input" type="text" id="cName" name="full_name" maxlength="150" value="<?= old('full_name', $old) ?>" required>
                </div>
                <div class="ui-field">
                    <label class="ui-label" for="cNic">NIC</label>
                    <input class="ui-input" type="text" id="cNic" name="nic" maxlength="20" placeholder="e.g. 199123405678 or 912345678V" value="<?= old('nic', $old) ?>" required>
                </div>
                <div class="ui-field">
                    <label class="ui-label" for="cMobile">Mobile</label>
                    <input class="ui-input" type="tel" id="cMobile" name="phone" maxlength="20" placeholder="077 123 4567" value="<?= old('phone', $old) ?>" required>
                </div>
            </div>
            <label class="ui-label"><input type="checkbox" name="nic_checked" value="1" required> I have checked the customer's NIC.</label>
            <div class="ui-form-actions">
                <button type="submit" class="ui-btn ui-btn-primary"><i data-lucide="user-plus"></i> Create record</button>
            </div>
        </form>
    </div>
</section>
