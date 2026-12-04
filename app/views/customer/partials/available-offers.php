<?php if (!empty($offers)): ?>
<section class="ps-card p-3 mb-3">
  <h6 class="bold mb-2"><?= icon('tag', 'me-1') ?>Available promotional offers</h6>
  <?php foreach ($offers as $offer): ?>
    <div class="border-bottom py-2 flex middle between wrap gap-2">
      <div><strong><?= e($offer['code']) ?> — <?= e(rtrim(rtrim(number_format((float) $offer['discount_pct'], 2), '0'), '.')) ?>% off</strong>
        <div class="small muted"><?= $offer['expires_on'] ? 'Valid through ' . e(dt($offer['expires_on'], 'M j, Y')) : 'No expiry date' ?><?= $offer['usage_limit'] !== null ? ' · ' . max(0, (int) $offer['usage_limit'] - (int) $offer['used_count']) . ' uses remaining' : '' ?></div>
      </div>
      <?php if (!empty($offersInCart)): ?>
        <form method="POST" action="<?= e(url('/customer/cart/apply-promo')) ?>">
          <?= csrf_field() ?><input type="hidden" name="promo_code" value="<?= e($offer['code']) ?>">
          <button type="submit" class="btn btn-ps-outline btn-sm" <?= ($promoCode ?? null) === $offer['code'] ? 'disabled' : '' ?>><?= ($promoCode ?? null) === $offer['code'] ? 'Applied' : 'Apply' ?></button>
        </form>
      <?php else: ?>
        <a href="<?= e(url('/customer/cart')) ?>" class="btn btn-ps-outline btn-sm">View cart</a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <p class="small muted mt-2 mb-0">Offers are rechecked at checkout and subject to availability.</p>
</section>
<?php endif; ?>
