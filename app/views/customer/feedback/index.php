<?php
/*
 * Feedback and complaints. Expects: $submissions (the customer's own),
 * $orders (the customer's own orders for the dropdown), $old (form values
 * kept after an error).
 */
$oldType  = $old['type'] ?? Status::FEEDBACK_TYPE_FEEDBACK;
$oldOrder = (int) ($old['order_id'] ?? 0);
?>
<h3 class="bold mb-1">Feedback &amp; Complaints</h3>
<p class="muted mb-4">Tell the pharmacy what went well or what went wrong. A member of staff reads every message.</p>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="ps-card p-4">
      <h6 class="bold mb-3">Send a message</h6>
      <form method="POST" action="<?= e(url('/customer/feedback')) ?>">
        <?= csrf_field() ?>

        <div class="field-label semibold">Type</div>
        <?php foreach (Status::FEEDBACK_TYPES as $type): ?>
          <div class="check-row mb-1">
            <input class="check-box" type="radio" name="type" id="type<?= e($type) ?>" value="<?= e($type) ?>" <?= $oldType === $type ? 'checked' : '' ?>>
            <label class="check-text" for="type<?= e($type) ?>"><?= e($type) ?></label>
          </div>
        <?php endforeach; ?>

        <label class="field-label semibold mt-3" for="orderId">Related order (optional)</label>
        <select name="order_id" id="orderId" class="field mb-3">
          <option value="">Not about an order</option>
          <?php foreach ($orders as $o): ?>
            <option value="<?= (int) $o['order_id'] ?>" <?= (int) $o['order_id'] === $oldOrder ? 'selected' : '' ?>>
              <?= e($o['order_reference'] . ' (' . dt($o['created_at'], 'M j, Y') . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>

        <label class="field-label semibold" for="message">Message</label>
        <textarea name="message" id="message" class="field mb-1" rows="5" maxlength="<?= (int) CustomerFeedback::MESSAGE_MAX ?>" required><?= e($old['message'] ?? '') ?></textarea>
        <p class="muted small mb-3">Up to <?= (int) CustomerFeedback::MESSAGE_MAX ?> characters.</p>

        <button type="submit" class="btn btn-ps-primary">Send</button>
      </form>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="ps-card">
      <div class="p-3 border-bottom"><h6 class="bold mb-0">Your messages</h6></div>
      <?php if (empty($submissions)): ?>
        <div class="ps-empty-state">
          <?= icon('messages-square') ?>
          <p class="muted mt-2 mb-0">You have not sent any feedback yet.</p>
        </div>
      <?php else: ?>
        <?php foreach ($submissions as $s): ?>
          <div class="p-3 border-bottom">
            <div class="flex between middle gap-2 mb-1">
              <span class="semibold"><?= e($s['type']) ?><?= $s['order_reference'] !== null ? ' about ' . e($s['order_reference']) : '' ?></span>
              <span class="ps-status ps-status-<?= $s['status'] === Status::FEEDBACK_RESOLVED ? 'delivered' : 'pending' ?>"><?= e($s['status']) ?></span>
            </div>
            <div class="small"><?= nl2br(e($s['message'])) ?></div>
            <div class="muted small mt-1"><?= e(dt($s['created_at'])) ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
