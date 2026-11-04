<?php
/**
 * The one PharmaSync brand block: logo and name, used by every sidebar and
 * auth page. Set these before requiring this file:
 *   $brand_sub  - optional line under the name, e.g. 'Admin Terminal'
 *   $brand_dark - optional, true on a dark background (the login page)
 */
$brand_sub  = $brand_sub ?? '';
$brand_dark = $brand_dark ?? false;
?>
<div class="ui-brand<?= $brand_dark ? ' ui-brand-dark' : '' ?>">
    <span class="ui-brand-logo"><?= icon('plus') ?></span>
    <span class="ui-brand-text">
        <span class="ui-brand-name">PharmaSync</span>
        <?php if ($brand_sub !== ''): ?>
            <span class="ui-brand-sub"><?= e($brand_sub) ?></span>
        <?php endif; ?>
    </span>
</div>
