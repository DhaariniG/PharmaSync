<?php /* Shared create/edit form; $editing and $values are set by the parent view. */ ?>
<form class="panel promo-form" method="post" action="<?= e(url('/admin/promo-codes/' . ($editing ? 'update' : 'create'))) ?>">
    <?= csrf_field() ?>
    <div class="form-panel">
        <h2><?= $editing ? 'Edit promotion' : 'Create promo code' ?></h2>
        <div class="form-grid">
            <div class="form-group"><label for="promo-code">Code</label>
                <input id="promo-code" name="code" maxlength="30" pattern="[A-Za-z0-9_\-]{1,30}" required value="<?= e($values['code'] ?? '') ?>" <?= $editing ? 'readonly' : '' ?>>
                <span class="hint"><?= $editing ? 'Code text cannot be renamed because it identifies past orders.' : 'Letters, numbers, hyphens and underscores. Case insensitive.' ?></span>
            </div>
            <div class="form-group"><label for="promo-pct">Discount (%)</label><input id="promo-pct" name="discount_pct" type="number" min="0.01" max="100" step="0.01" required value="<?= e($values['discount_pct'] ?? '') ?>"></div>
            <div class="form-group"><label for="promo-start">Start date (optional)</label><input id="promo-start" name="starts_on" type="date" value="<?= e($values['starts_on'] ?? '') ?>"></div>
            <div class="form-group"><label for="promo-end">Expiry date (optional)</label><input id="promo-end" name="expires_on" type="date" value="<?= e($values['expires_on'] ?? '') ?>"><span class="hint">Valid through this date, Sri Lanka time.</span></div>
            <div class="form-group"><label for="promo-limit">Maximum total uses (optional)</label><input id="promo-limit" name="usage_limit" type="number" min="1" max="999999999" step="1" value="<?= e($values['usage_limit'] ?? '') ?>"><span class="hint">Blank means unlimited. One use per placed order, even if later cancelled.</span></div>
            <div class="form-group"><label for="promo-active">Activation</label><select id="promo-active" name="active"><option value="1" <?= (int) ($values['active'] ?? 1) === 1 ? 'selected' : '' ?>>Active</option><option value="0" <?= (int) ($values['active'] ?? 1) === 0 ? 'selected' : '' ?>>Inactive</option></select></div>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><i data-lucide="save"></i> <?= $editing ? 'Save changes' : 'Create promo code' ?></button></div>
</form>
