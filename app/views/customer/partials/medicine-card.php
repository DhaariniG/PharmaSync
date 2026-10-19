<?php
/*
 * One medicine card. Expects $m: a row from CustomerMedicine (schema names
 * plus category_name and stock).
 *   In stock      -> Details + Add to cart (Rx medicines too; the
 *                    prescription is checked at checkout).
 *   Out of stock  -> label, Details + Alternates.
 */
$inStock = (int) $m['stock'] > 0;
$isRx    = (int) $m['requires_prescription'] === 1;
?>
<div class="ps-card ps-medicine-card h-100 flex flex-col">
  <img src="<?= e(medicine_image($m)) ?>" class="w-100" style="height:160px;object-fit:cover;" alt="<?= e($m['name']) ?>" onerror="this.onerror=null;this.src='<?= e(asset('assets/images/medicines/_placeholder.svg')) ?>';">
  <div class="p-3 flex flex-col grow">
    <div class="flex between top mb-1">
      <span class="tag <?= $isRx ? 'ps-badge-rx' : 'ps-badge-otc' ?>"><?= $isRx ? 'Rx' : 'OTC' ?></span>
      <?php if (!$inStock): ?>
        <span class="tag bg-secondary">Out of stock</span>
      <?php endif; ?>
    </div>
    <div class="semibold small mb-1"><?= e($m['name']) ?></div>
    <div class="muted small mb-2"><?= e($m['category_name']) ?></div>
    <div class="ps-price mb-3"><?= e(money($m['unit_price'])) ?></div>
    <div class="mt-auto flex gap-2">
      <a href="<?= e(url('/customer/product/' . (int) $m['medicine_id'])) ?>" class="btn btn-ps-outline btn-sm grow">Details</a>
      <?php if ($inStock): ?>
        <form method="POST" action="<?= e(url('/customer/cart/add')) ?>" class="grow">
          <?= csrf_field() ?>
          <input type="hidden" name="medicine_id" value="<?= (int) $m['medicine_id'] ?>">
          <input type="hidden" name="quantity" value="1">
          <button type="submit" class="btn btn-ps-primary btn-sm w-100" title="Add to cart"><?= icon('shopping-cart') ?></button>
        </form>
      <?php else: ?>
        <a href="<?= e(url('/customer/alternate/' . (int) $m['medicine_id'])) ?>" class="btn btn-ps-primary btn-sm grow">Alternates</a>
      <?php endif; ?>
    </div>
  </div>
</div>
