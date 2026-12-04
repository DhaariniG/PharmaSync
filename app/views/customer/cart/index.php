<?php
/*
 * Cart page. Expects: $lines (CustomerCart::lines), $subtotal, $tax,
 * $cartTotal, $hasRxItem, $rxCoverage ([medicine_id => covering prescription
 * or null], CustomerPrescription::cartCoverage). Prices are today's
 * medicines.unit_price. Nothing is ever removed from the cart automatically.
 */
?>
<h4 class="bold mb-1">Shopping Cart</h4>
<p class="muted mb-4">Prices and stock are checked again every time you open this page.</p>

<?php if (empty($lines)): ?>
  <?php require __DIR__ . '/../partials/available-offers.php'; ?>

  <div class="ps-empty-state ps-card">
    <?= icon('shopping-cart') ?>
    <h5 class="mt-3">Your cart is empty</h5>
    <p class="muted">Browse medicines to get started.</p>
    <a href="<?= e(url('/customer/catalog')) ?>" class="btn btn-ps-primary mt-2"><?= icon('briefcase-medical', 'me-2') ?>Browse Medicines</a>
  </div>

<?php else: ?>

  <div class="row g-4">
    <div class="col-lg-8">
      <?php if ($hasRxItem): ?>
        <div class="note note-warn flex middle gap-2">
          <?= icon('scroll-text') ?>
          <div class="small">Your cart has prescription (Rx) medicines. They need an approved prescription at checkout.</div>
        </div>
      <?php endif; ?>

      <div class="ps-card">
        <?php foreach ($lines as $line): $m = $line['medicine']; ?>
          <div class="p-3 border-bottom">
            <div class="flex middle gap-3 wrap">
              <img src="<?= e(medicine_image($m)) ?>" class="rounded" width="64" height="64" style="object-fit:cover;" alt="<?= e($m['name']) ?>" onerror="this.onerror=null;this.src='<?= e(asset('assets/images/medicines/_placeholder.svg')) ?>';">

              <div class="grow">
                <a href="<?= e(url('/customer/product/' . (int) $m['medicine_id'])) ?>" class="semibold text-dark"><?= e($m['name']) ?></a>
                <div class="muted small"><?= e($m['category_name']) ?> &middot; <?= e(money($m['unit_price'])) ?> each</div>
                <?php if ((int) $m['requires_prescription'] === 1): ?>
                  <?php $coveredBy = $rxCoverage[(int) $m['medicine_id']] ?? null; ?>
                  <?php if ($coveredBy !== null): ?>
                    <span class="tag ps-badge-rx mt-1">Covered by prescription #<?= (int) $coveredBy['prescription_id'] ?>, valid until <?= e(dt($coveredBy['valid_until'])) ?></span>
                  <?php else: ?>
                    <span class="tag ps-badge-rx mt-1">No valid approved prescription covers this item.</span>
                    <div class="small muted mt-1"><a href="<?= e(url('/customer/prescription/upload')) ?>">Upload a prescription</a>; an earlier approval may have expired.</div>
                  <?php endif; ?>
                <?php endif; ?>
              </div>

              <form method="POST" action="<?= e(url('/customer/cart/update')) ?>" class="flex middle gap-2">
                <?= csrf_field() ?>
                <input type="hidden" name="medicine_id" value="<?= (int) $m['medicine_id'] ?>">
                <input type="number" aria-label="Quantity of <?= e($m['name']) ?>" name="quantity" value="<?= (int) $line['quantity'] ?>" min="1" class="field field-sm text-center" style="width:70px;">
                <button type="submit" class="btn btn-ps-outline btn-sm">Update</button>
              </form>

              <div class="ps-price text-end" style="min-width:100px;"><?= e(money($line['line_total'])) ?></div>

              <form method="POST" action="<?= e(url('/customer/cart/remove')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="medicine_id" value="<?= (int) $m['medicine_id'] ?>">
                <button type="submit" class="btn btn-sm text-danger p-0" title="Remove"><?= icon('trash-2') ?></button>
              </form>
            </div>

            <?php if ($line['problem'] !== null): ?>
              <div class="note note-danger small py-2 mt-2 mb-0"><?= icon('triangle-alert', 'me-1') ?><?= e($line['problem']) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <form method="POST" action="<?= e(url('/customer/cart/clear')) ?>" class="mt-2" onsubmit="return confirm('Remove everything from your cart?');">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-text btn-sm text-danger p-0">Clear cart</button>
      </form>
    </div>

    <div class="col-lg-4">
      <?php $offersInCart = true; require __DIR__ . '/../partials/available-offers.php'; ?>
      <div class="ps-card p-4">
        <h6 class="bold mb-3">Order Summary</h6>
        <div class="flex between mb-2 small">
          <span class="muted">Subtotal</span><span><?= e(money($subtotal)) ?></span>
        </div>
        <?php if ($discount > 0): ?>
          <div class="flex between mb-2 small"><span class="muted">Promo discount (<?= e($promoCode) ?>)</span><span class="text-success">- <?= e(money($discount)) ?></span></div>
        <?php endif; ?>
        <div class="flex between mb-2 small">
          <span class="muted">Estimated Tax (<?= e(rtrim(rtrim(number_format(TAX_RATE * 100, 2), '0'), '.')) ?>%)</span><span><?= e(money($tax)) ?></span>
        </div>
        <hr>
        <div class="flex between bold mb-1">
          <span>Total</span>
          <span><?= e(money($cartTotal)) ?></span>
        </div>
        <p class="muted small mb-3">No delivery fee. Choose home delivery or store pickup, and how to pay, at checkout.</p>

        <?php if ($invalidPromo): ?><p class="note note-danger small">Your promo is no longer available (inactive, expired or usage limit reached). Remove or replace it before checkout.</p><?php endif; ?>
        <form method="POST" action="<?= e(url('/customer/cart/apply-promo')) ?>" class="mb-3">
          <?= csrf_field() ?>
          <label class="field-label small" for="promoCode">Promo code</label>
          <div class="flex gap-2"><input id="promoCode" name="promo_code" class="field field-sm" maxlength="30" value="<?= e($promoCode ?? '') ?>" placeholder="Enter promo code"><button class="btn btn-ps-outline btn-sm" type="submit">Apply</button></div>
        </form>
        <?php if ($promoCode !== null || $invalidPromo): ?>
          <form method="POST" action="<?= e(url('/customer/cart/apply-promo')) ?>" class="mb-3"><?= csrf_field() ?><input type="hidden" name="promo_code" value=""><button class="btn btn-text btn-sm text-danger" type="submit">Remove promo code</button></form>
        <?php endif; ?>
        <a href="<?= e(url('/customer/checkout')) ?>" class="btn btn-ps-primary w-100 py-2">Proceed to Checkout <?= icon('arrow-right', 'ms-1') ?></a>
        <a href="<?= e(url('/customer/catalog')) ?>" class="btn btn-text w-100 mt-1">Continue shopping</a>
      </div>
    </div>
  </div>

<?php endif; ?>
