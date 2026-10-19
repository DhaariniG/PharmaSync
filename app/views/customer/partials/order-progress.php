<?php
/*
 * The order's progress line. Expects $progress from
 * CustomerOrder::progress(): a list of ['label', 'done', 'current'].
 * Built from the real order status only; empty for cancelled/rejected.
 */
?>
<?php if (!empty($progress)): ?>
  <div class="ps-steps wrap mb-3" aria-label="Order progress">
    <?php foreach ($progress as $i => $step): ?>
      <div class="ps-step <?= $step['done'] ? 'active' : '' ?>"<?= $step['current'] ? ' aria-current="step"' : '' ?>>
        <span class="circle"><?= $step['done'] ? icon('check', 'small') : (int) ($i + 1) ?></span>
        <span><?= e($step['label']) ?></span>
      </div>
      <?php if ($i < count($progress) - 1): ?><span class="muted">&rsaquo;</span><?php endif; ?>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
