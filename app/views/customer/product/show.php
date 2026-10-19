<?php
/*
 * Product page. Expects: $medicine (CustomerMedicine row), $related,
 * $requestPending (bool), $isGuest (bool).
 */
$inStock = (int) $medicine['stock'] > 0;
$isRx    = (int) $medicine['requires_prescription'] === 1;
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/catalog')) ?>">Medicines</a></li>
    <li class="crumb"><a href="<?= e(url('/customer/catalog?category=' . (int) $medicine['category_id'])) ?>"><?= e($medicine['category_name']) ?></a></li>
    <li class="crumb active"><?= e($medicine['name']) ?></li>
  </ol>
</nav>

<div class="row g-4">
  <div class="col-md-5">
    <div class="ps-card p-3 mb-2">
      <img src="<?= e(medicine_image($medicine)) ?>" class="w-100 rounded" style="height:360px;object-fit:cover;" alt="<?= e($medicine['name']) ?>" onerror="this.onerror=null;this.src='<?= e(asset('assets/images/medicines/_placeholder.svg')) ?>';">
    </div>
  </div>

  <div class="col-md-7">
    <div class="flex gap-2 mb-2">
      <span class="tag <?= $isRx ? 'ps-badge-rx' : 'ps-badge-otc' ?>"><?= $isRx ? 'Prescription (Rx)' : 'Over the counter (OTC)' ?></span>
      <span class="tag <?= $inStock ? 'ps-badge-otc' : 'bg-secondary' ?>"><?= $inStock ? 'In stock' : 'Out of stock' ?></span>
    </div>

    <h3 class="bold mb-1"><?= e($medicine['name']) ?></h3>
    <?php if (!empty($medicine['generic_name'])): ?>
      <p class="muted mb-2">Generic name: <?= e($medicine['generic_name']) ?></p>
    <?php endif; ?>

    <div class="size-3 ps-price mb-1"><?= e(money($medicine['unit_price'])) ?></div>
    <?php if ($inStock): ?>
      <p class="muted small mb-3"><?= (int) $medicine['stock'] ?> in stock</p>
    <?php endif; ?>

    <?php if ($isRx): ?>
      <div class="note note-warn flex middle gap-2 mb-3">
        <?= icon('scroll-text') ?>
        <div class="small">Needs an approved prescription at checkout. You can add it to your cart now and
          <a href="<?= e(url('/customer/prescription/upload')) ?>">upload your prescription</a>.</div>
      </div>
    <?php endif; ?>

    <?php if ($inStock): ?>
      <form method="POST" action="<?= e(url('/customer/cart/add')) ?>" class="flex middle gap-3 wrap mb-3">
        <?= csrf_field() ?>
        <input type="hidden" name="medicine_id" value="<?= (int) $medicine['medicine_id'] ?>">
        <div>
          <label class="small muted mb-1 block" for="qty">Quantity</label>
          <div class="flex middle border rounded" data-qty-stepper>
            <button type="button" class="btn btn-sm" data-qty-minus aria-label="One less"><?= icon('minus') ?></button>
            <input type="number" id="qty" name="quantity" value="1" min="1" max="<?= (int) $medicine['stock'] ?>" class="field border-0 text-center" style="width:60px;">
            <button type="button" class="btn btn-sm" data-qty-plus aria-label="One more"><?= icon('plus') ?></button>
          </div>
        </div>
        <button type="submit" class="btn btn-ps-primary px-4"><?= icon('shopping-cart', 'me-2') ?>Add to Cart</button>
      </form>
    <?php else: ?>
      <div class="note note-plain flex middle gap-2 mb-3">
        <?= icon('package-open') ?>
        <div>Currently out of stock.</div>
      </div>

      <div class="flex gap-2 wrap">
        <?php if ($requestPending): ?>
          <span class="btn btn-ps-outline disabled" aria-disabled="true"><?= icon('bell', 'me-2') ?>Request already submitted</span>
        <?php else: ?>
          <form method="POST" action="<?= e(url('/customer/stock-request')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="medicine_id" value="<?= (int) $medicine['medicine_id'] ?>">
            <button type="submit" class="btn btn-ps-primary"><?= icon('bell', 'me-2') ?>Notify me when available</button>
          </form>
        <?php endif; ?>
        <a href="<?= e(url('/customer/alternate/' . (int) $medicine['medicine_id'])) ?>" class="btn btn-ps-outline"><?= icon('shuffle', 'me-2') ?>See alternates</a>
      </div>
      <?php if ($isGuest): ?>
        <p class="muted small mt-2">You will be asked to log in first.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($medicine['description'])): ?>
  <div class="ps-card p-4 mt-4">
    <h6 class="bold">Description</h6>
    <p class="mb-0"><?= nl2br(e($medicine['description'])) ?></p>
  </div>
<?php endif; ?>

<?php if (!empty($related)): ?>
  <h5 class="ps-section-title mt-5 mb-3">More in <?= e($medicine['category_name']) ?></h5>
  <div class="row g-3">
    <?php foreach ($related as $m): ?>
      <div class="col-6 col-md-3">
        <?php require __DIR__ . '/../partials/medicine-card.php'; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
