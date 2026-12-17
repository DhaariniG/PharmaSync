<?php
/**
 * Settings. Variables: $values (key => value in the box), $errors (key => message),
 * $rows (key => system_settings row), $ranges (key => [min, max]).
 * Only settings that really exist in system_settings are shown.
 * The Admin's own name, email and password are on the Profile screen.
 */
$fields = [
    SystemSetting::NEAR_EXPIRY_DAYS => [
        'label' => 'Near-expiry window (days)',
        'help'  => 'A batch that expires within this many days shows on the Inventory Manager\'s Expiry Alerts and dashboard.',
    ],
    SystemSetting::PRESCRIPTION_VALID_HOURS => [
        'label' => 'Prescription valid for (hours)',
        'help'  => 'How long an approved prescription can be ordered against. Used by the Pharmacist when approving.',
    ],
    SystemSetting::MIN_SHELF_LIFE_DAYS => [
        'label' => 'Minimum shelf life (days)',
        'help'  => 'A batch can be sold only with at least this many days left before expiry. Applies to the shop, online orders and the POS.',
    ],
];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>System Settings</h1>
        <p>Business rules the Admin can change without editing code. Every change is written to the audit log.</p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-outline" href="<?= url('/admin/profile') ?>"><i data-lucide="user"></i> My Profile</a>
    </div>
</div>

<form class="panel" method="post" action="<?= url('/admin/settings') ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-panel">
        <?php foreach ($fields as $key => $field): ?>
        <?php $row = $rows[$key] ?? null; ?>
        <div class="form-group setting-row">
            <label for="<?= e($key) ?>"><?= e($field['label']) ?></label>
            <input id="<?= e($key) ?>" type="number" name="<?= e($key) ?>" value="<?= e($values[$key] ?? '') ?>"
                   min="<?= (int) $ranges[$key][0] ?>" max="<?= (int) $ranges[$key][1] ?>" step="1" required>
            <span class="hint"><?= e($field['help']) ?> Allowed: <?= (int) $ranges[$key][0] ?> to <?= (int) $ranges[$key][1] ?>.</span>
            <?php if (isset($errors[$key])): ?>
                <span class="field-error"><?= e($errors[$key]) ?></span>
            <?php endif; ?>
            <?php if ($row): ?>
                <span class="setting-meta">
                    Last changed <?= e(dt($row['updated_at'], 'M d, Y g:i a')) ?>
                    by <?= e($row['updated_by_name'] ?? 'the database setup') ?>
                </span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Save Settings</button>
    </div>
</form>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
