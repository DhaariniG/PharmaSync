<?php
/*
 * Settings: only what customer_settings stores. Expects: $settings.
 */
?>
<h3 class="bold mb-1">Settings</h3>
<p class="muted mb-4">Choose which messages you get. Your name, email, phone and password are on the <a href="<?= e(url('/customer/profile')) ?>">Profile</a> page.</p>

<div class="row g-4">
  <div class="col-lg-8">
    <form method="POST" action="<?= e(url('/customer/settings/notifications')) ?>" class="ps-card p-4 mb-3">
      <?= csrf_field() ?>
      <h6 class="bold mb-1">Notifications</h6>
      <p class="muted small mb-2">When a switch is off, we do not send that kind of message. "Back in stock" messages are always sent, because you asked for them.</p>

      <?php foreach (CustomerSettings::NOTIFICATION_TYPES as $key => [$label, $hint]): ?>
        <div class="flex between middle py-3 border-bottom">
          <label for="<?= e($key) ?>" class="grow" style="cursor:pointer;">
            <div class="semibold"><?= e($label) ?></div>
            <div class="muted small"><?= e($hint) ?></div>
          </label>
          <span class="switch"><input class="check-box" type="checkbox" name="<?= e($key) ?>" id="<?= e($key) ?>" value="1" <?= !empty($settings[$key]) ? 'checked' : '' ?>></span>
        </div>
      <?php endforeach; ?>

      <button type="submit" class="btn btn-ps-primary btn-sm mt-3">Save</button>
    </form>
  </div>

  <div class="col-lg-4">
    <div class="ps-card p-4">
      <h6 class="bold mb-2">Password</h6>
      <p class="muted small mb-2">
        <?= !empty($settings['password_changed_at']) ? 'Last changed ' . e(dt($settings['password_changed_at'], 'd M Y')) . '.' : 'Not changed since you registered.' ?>
      </p>
      <a href="<?= e(url('/customer/profile#password')) ?>" class="btn btn-ps-outline btn-sm">Change password</a>
    </div>
  </div>
</div>
