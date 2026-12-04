<?php
/*
 * Checkout. Expects: $lines (CustomerCart::lines), $totals, $problems,
 * $rxNames (cart medicines that need a prescription), $prescriptions
 * (usable ones for the chosen person), $plan (CustomerPrescription::checkoutPlan,
 * null when there is no Rx line), $members, $selectedMember, $addresses,
 * $onlineReady (PayHere configured), $hasEmail (PayHere needs the customer's
 * email, decision C3), $old (choices kept after an error).
 *
 * The page only collects choices. CustomerOrder::place() checks every
 * rule again on the server when "Place order" is pressed.
 */
$oldMethod  = $old['delivery_method'] ?? Status::METHOD_PICKUP;
$oldAddress = (int) ($old['address_id'] ?? 0);
$selectedRx = (int) ($plan['selected'] ?? 0);
$canPayOnline = $onlineReady && $hasEmail;
$oldPay     = $canPayOnline ? ($old['payment_method'] ?? Status::PAY_CASH) : Status::PAY_CASH;
$noFullRx   = !empty($rxNames) && !empty($prescriptions) && !$plan['anyCoversAll'];
$blocked    = $totals['invalid_promo'] || !empty($problems) || (!empty($rxNames) && empty($prescriptions)) || $noFullRx;
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/cart')) ?>">Cart</a></li>
    <li class="crumb active">Checkout</li>
  </ol>
</nav>
<h4 class="bold mb-4">Checkout</h4>

<?php if (!empty($problems)): ?>
  <div class="note note-danger">
    <strong>Please fix your cart first:</strong>
    <ul class="mb-0 mt-1">
      <?php foreach ($problems as $name => $problem): ?>
        <li><?= e($name) ?>: <?= e($problem) ?></li>
      <?php endforeach; ?>
    </ul>
    <a href="<?= e(url('/customer/cart')) ?>">Go back to your cart</a>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <form method="POST" action="<?= e(url('/customer/checkout/place-order')) ?>" id="checkoutForm">
      <?= csrf_field() ?>

      <!-- 1. Who the order is for -->
      <div class="ps-card p-4 mb-3">
        <h6 class="bold mb-3">1. Who is this order for?</h6>
        <?php /* Changing the person reloads the page, so the server lists that person's prescriptions. */ ?>
        <select name="member_id" class="field" required data-url="<?= e(url('/customer/checkout') . '?member_id=') ?>" onchange="location.href = this.dataset.url + this.value;">
          <?php foreach ($members as $m): ?>
            <option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === $selectedMember ? 'selected' : '' ?>>
              <?= e($m['relationship'] === Status::RELATIONSHIP_SELF ? 'Myself (' . $m['name'] . ')' : $m['name'] . ' (' . $m['relationship'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- 2. Pickup or Delivery -->
      <div class="ps-card p-4 mb-3">
        <h6 class="bold mb-3">2. How do you want to receive it?</h6>
        <div class="check-row mb-2">
          <input class="check-box" type="radio" name="delivery_method" id="mPickup" value="<?= e(Status::METHOD_PICKUP) ?>" <?= $oldMethod === Status::METHOD_PICKUP ? 'checked' : '' ?>>
          <label class="check-text" for="mPickup"><strong>Store pickup</strong> at <?= e(STORE_ADDRESS) ?></label>
        </div>
        <div class="check-row">
          <input class="check-box" type="radio" name="delivery_method" id="mDelivery" value="<?= e(Status::METHOD_DELIVERY) ?>" <?= $oldMethod === Status::METHOD_DELIVERY ? 'checked' : '' ?>>
          <label class="check-text" for="mDelivery"><strong>Home delivery</strong> (no delivery fee)</label>
        </div>
      </div>

      <div class="ps-card p-4 mb-3" id="pickupBlock" <?= $oldMethod === Status::METHOD_PICKUP ? '' : 'hidden' ?>>
        <h6 class="bold mb-2">Pickup date &amp; time</h6>
        <label for="pickupSlot" class="field-label small">Choose a collection slot</label>
        <select id="pickupSlot" name="pickup_slot" class="field" <?= $oldMethod === Status::METHOD_PICKUP ? 'required' : 'disabled' ?>>
          <option value="">Choose a date and time</option>
          <?php foreach ($pickupSlots as $slot): ?>
            <option value="<?= e($slot['value']) ?>" <?= ($old['pickup_slot'] ?? '') === $slot['value'] ? 'selected' : '' ?>><?= e($slot['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="muted small mt-2 mb-0"><?= e(STORE_HOURS) ?>. Allow at least <?= (int) STORE_PICKUP_PREP_HOURS ?> hours for preparation. Please wait for the ready-for-pickup notification and bring a valid photo ID.</p>
      </div>
      <!-- 3. Address (home delivery only) -->
      <div class="ps-card p-4 mb-3" id="deliveryAddressBlock" <?= $oldMethod === Status::METHOD_DELIVERY ? '' : 'hidden' ?>>
        <h6 class="bold mb-1">3. Delivery address</h6>
        <p class="muted small mb-3">Only needed for home delivery.</p>
        <?php if (empty($addresses)): ?>
          <p class="muted small mb-0">You have no saved address yet. Add one below.</p>
        <?php else: ?>
          <?php foreach ($addresses as $i => $a): ?>
            <?php $checked = $oldAddress > 0 ? (int) $a['id'] === $oldAddress : $i === 0; ?>
            <div class="check-row mb-2">
              <input class="check-box" type="radio" name="address_id" id="addr<?= (int) $a['id'] ?>" value="<?= (int) $a['id'] ?>" <?= $checked ? 'checked' : '' ?>>
              <label class="check-text" for="addr<?= (int) $a['id'] ?>">
                <strong><?= e($a['label']) ?>:</strong> <?= e($a['line1'] . ', ' . $a['city']) ?>
              </label>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <!-- 4. Prescription (only when the cart has Rx medicines) -->
      <?php if (!empty($rxNames)): ?>
        <div class="ps-card p-4 mb-3">
          <h6 class="bold mb-1">4. Prescription</h6>
          <p class="small mb-3">These medicines need an approved prescription for the same person: <strong><?= e(implode(', ', $rxNames)) ?></strong>.</p>

          <?php if (empty($prescriptions)): ?>
            <div class="note note-warn mb-0">
              There is no approved prescription for this person that can be used right now (it must be approved, still valid, and not used by another order).
              <a href="<?= e(url('/customer/prescription/upload')) ?>">Upload a prescription</a> or remove these medicines from your cart.
            </div>
          <?php else: ?>
            <?php foreach ($prescriptions as $i => $rx): ?>
              <?php $checked = (int) $rx['prescription_id'] === $selectedRx; ?>
              <div class="check-row mb-2">
                <input class="check-box" type="radio" name="prescription_id" id="rx<?= (int) $rx['prescription_id'] ?>" value="<?= (int) $rx['prescription_id'] ?>" <?= $checked ? 'checked' : '' ?>>
                <label class="check-text" for="rx<?= (int) $rx['prescription_id'] ?>">
                  Prescription #<?= (int) $rx['prescription_id'] ?> for <strong><?= e(CustomerPrescription::whoFor($rx)) ?></strong>,
                  valid until <?= e(dt($rx['valid_until'])) ?>
                  <?php $covers = $coverage[(int) $rx['prescription_id']] ?? []; ?>
                  <span class="block muted small">
                    Allows:
                    <?php if (empty($covers)): ?>
                      nothing (the pharmacist listed no medicines)
                    <?php else: ?>
                      <?= e(implode(', ', array_map(
                          fn($c) => $c['name'] . ' up to ' . (int) $c['quantity']
                              . ($c['substitute_name'] !== null ? ' (instead of ' . $c['prescribed_name'] . ')' : ''),
                          $covers
                      ))) ?>
                    <?php endif; ?>
                  </span>
                </label>
              </div>
            <?php endforeach; ?>
            <p class="muted small mb-3">
              The prescription must be for the person chosen in step 1, and every
              prescription medicine in your cart must be on it, in at most the
              quantity the pharmacist approved.
            </p>

            <!-- What the ticked prescription covers. One table per prescription;
                 the small script below shows the one that is ticked. -->
            <?php foreach ($plan['coverage'] as $rxId => $rows): ?>
              <div data-coverage-for="<?= (int) $rxId ?>" <?= $rxId === $selectedRx ? '' : 'hidden' ?>>
                <div class="table-wrap">
                  <table class="table mb-0">
                    <thead><tr><th>Prescription medicine in your cart</th><th>In cart</th><th>Prescription #<?= (int) $rxId ?></th></tr></thead>
                    <tbody>
                      <?php foreach ($rows as $row): ?>
                        <tr>
                          <td><?= e($row['name']) ?></td>
                          <td><?= (int) $row['quantity'] ?></td>
                          <td class="small <?= $row['state'] === CustomerPrescription::COVER_OK ? '' : 'text-danger' ?>"><?= e(CustomerPrescription::coverageLabel($row)) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            <?php endforeach; ?>

            <?php if ($noFullRx): ?>
              <div class="note note-danger mt-3 mb-0">
                No single prescription covers every prescription medicine in your cart.
                Not covered: <strong><?= e(implode(', ', $plan['uncovered'])) ?></strong>.
                One order can use one prescription. Remove the uncovered items or place a separate order.
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- Payment -->
      <div class="ps-card p-4 mb-3">
        <h6 class="bold mb-3">Payment</h6>
        <div class="check-row mb-2">
          <input class="check-box" type="radio" name="payment_method" id="pCash" value="<?= e(Status::PAY_CASH) ?>" <?= $oldPay === Status::PAY_CASH ? 'checked' : '' ?>>
          <label class="check-text" for="pCash"><strong>Cash</strong>: pay the delivery partner when it arrives (Cash on Delivery), or pay at the counter when you pick it up.</label>
        </div>
        <div class="check-row">
          <input class="check-box" type="radio" name="payment_method" id="pOnline" value="<?= e(Status::PAY_ONLINE_GATEWAY) ?>" <?= $oldPay === Status::PAY_ONLINE_GATEWAY ? 'checked' : '' ?> <?= $canPayOnline ? '' : 'disabled' ?>>
          <label class="check-text" for="pOnline"><strong>Pay online</strong> with PayHere (test mode)<?php if (!$onlineReady): ?><br><span class="muted small">Online payment is not configured.</span><?php elseif (!$hasEmail): ?><br><span class="muted small"><?= e(CustomerPayment::NEED_EMAIL) ?> <a href="<?= e(url('/customer/profile')) ?>">Add it on your profile</a>.</span><?php endif; ?></label>
        </div>
      </div>
    </form>

    <!-- Add an address (a separate form: forms cannot be inside each other) -->
    <details class="ps-card p-4 mb-3" id="addDeliveryAddress" <?= $oldMethod === Status::METHOD_DELIVERY ? '' : 'hidden' ?>>
      <summary class="semibold">Add a new delivery address</summary>
      <form method="POST" action="<?= e(url('/customer/checkout/add-address')) ?>" class="mt-3">
        <?= csrf_field() ?>
        <div class="row g-2">
          <div class="col-md-4">
            <label class="field-label small" for="aLabel">Label</label>
            <select name="label" id="aLabel" class="field">
              <?php foreach (CustomerAddress::LABELS as $label): ?>
                <option value="<?= e($label) ?>"><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-8">
            <label class="field-label small" for="aLine">Street address</label>
            <input type="text" name="line1" id="aLine" class="field" maxlength="255" required>
          </div>
          <div class="col-md-4">
            <label class="field-label small" for="aCity">City</label>
            <input type="text" name="city" id="aCity" class="field" maxlength="100" required>
          </div>
          <div class="col-md-4">
            <label class="field-label small" for="aPost">Postcode</label>
            <input type="text" name="postcode" id="aPost" class="field" maxlength="20">
          </div>
          <div class="col-md-4">
            <label class="field-label small" for="aPhone">Phone</label>
            <input type="text" name="phone" id="aPhone" class="field" maxlength="30">
          </div>
        </div>
        <button type="submit" class="btn btn-ps-outline btn-sm mt-3">Save address</button>
      </form>
    </details>
  </div>

  <div class="col-lg-4">
    <div class="ps-card p-4">
      <h6 class="bold mb-3">Order summary</h6>
      <?php foreach ($lines as $line): ?>
        <div class="flex between small mb-2 gap-2">
          <span><?= e($line['medicine']['name']) ?> &times; <?= (int) $line['quantity'] ?></span>
          <span><?= e(money($line['line_total'])) ?></span>
        </div>
      <?php endforeach; ?>
      <hr>
      <div class="flex between small mb-2"><span class="muted">Subtotal</span><span><?= e(money($totals['subtotal'])) ?></span></div>
      <?php if ($totals['discount'] > 0): ?><div class="flex between small mb-2"><span class="muted">Promo discount (<?= e($totals['promo_code']) ?>)</span><span class="text-success">- <?= e(money($totals['discount'])) ?></span></div><?php endif; ?>
      <?php if ($totals['invalid_promo']): ?><p class="note note-danger small">Promo code unavailable (inactive, expired or usage limit reached). <a href="<?= e(url('/customer/cart')) ?>">Return to cart</a> to remove or replace it.</p><?php endif; ?>
      <div class="flex between small mb-2"><span class="muted">Delivery fee</span><span><?= e(money(0)) ?></span></div>
      <div class="flex between small mb-2"><span class="muted">Tax (<?= e(rtrim(rtrim(number_format(TAX_RATE * 100, 2), '0'), '.')) ?>%)</span><span><?= e(money($totals['tax'])) ?></span></div>
      <hr>
      <div class="flex between bold mb-3"><span>Total</span><span><?= e(money($totals['total'])) ?></span></div>

      <button type="submit" form="checkoutForm" class="btn btn-ps-primary w-100 py-2" <?= $blocked ? 'disabled' : '' ?>>Place order</button>
      <?php if ($blocked): ?>
        <p class="muted small mt-2 mb-0">You cannot place the order until the problems above are fixed.</p>
      <?php else: ?>
        <p class="muted small mt-2 mb-0">A pharmacist reviews every order before it is prepared.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if (!empty($plan['coverage'])): ?>
<script>
  // Show the coverage table of the prescription that is ticked.
  document.querySelectorAll('input[name="prescription_id"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      document.querySelectorAll('[data-coverage-for]').forEach(function (box) {
        box.hidden = box.getAttribute('data-coverage-for') !== radio.value;
      });
    });
  });
</script>
<?php endif; ?>

<script>
(function () {
  const pickup = document.getElementById('mPickup');
  const delivery = document.getElementById('mDelivery');
  const slot = document.getElementById('pickupSlot');
  const address = document.getElementById('deliveryAddressBlock');
  const addAddress = document.getElementById('addDeliveryAddress');
  function update() {
    document.getElementById('pickupBlock').hidden = !pickup.checked;
    slot.disabled = !pickup.checked; slot.required = pickup.checked;
    const home = delivery.checked;
    address.hidden = !home; addAddress.hidden = !home;
    address.querySelectorAll('input').forEach(i => { i.disabled = !home; i.required = home; });
    addAddress.querySelectorAll('input,select,button').forEach(i => i.disabled = !home);
  }
  pickup.addEventListener('change', update); delivery.addEventListener('change', update);
  update();
})();
</script>
