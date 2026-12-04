<?php
/*
 * One online order. Expects: $order (PharmacistOrder::find), $items,
 * $shortages (only before preparing), $interactions, $flags (patient's
 * allergies / conditions), $rxLines (what the prescription allows),
 * $issues (delivery issues, read only).
 * The action buttons shown depend on the status (SPEC decision 24).
 */
$o          = $order;
$id         = (int) $o['order_id'];
$status     = $o['status'];
$allocated  = !in_array($status, PharmacistOrder::ADJUSTABLE, true);
$noInvoice  = in_array($status, [Status::ORDER_REJECTED, Status::ORDER_CANCELLED], true);
$allergies  = array_filter($flags, fn($f) => $f['type'] === Status::FLAG_ALLERGY);
$conditions = array_filter($flags, fn($f) => $f['type'] === Status::FLAG_CONDITION);
?>
<div class="od-head">
    <a href="<?= e(url('/pharmacist/orders')) ?>" class="btn-back"><i data-lucide="arrow-left"></i> Back to orders</a>
    <div class="od-head-right">
        <span class="od-status od-status-<?= e(strtolower($status)) ?>"><?= e(str_replace('_', ' ', $status)) ?></span>
        <?php if (!$noInvoice): ?>
            <a href="<?= e(url('/pharmacist/orders/' . $id . '/invoice')) ?>" target="_blank" rel="noopener" class="od-btn od-btn-light"><i data-lucide="printer"></i> Invoice</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($interactions): ?>
    <div class="od-alert od-alert-danger">
        <strong>Drug interaction warning for this order</strong>
        <?php foreach ($interactions as $x): ?>
            <div><?= e($x['severity']) ?>: <?= e($x['medicine1'] . ' + ' . $x['medicine2']) ?> - <?= e($x['description'] ?? '') ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($shortages): ?>
    <div class="od-alert od-alert-warn">
        <strong>Not enough stock to prepare this order.</strong> Reduce or remove the short lines (the customer is told and the total is recomputed), then start preparing again.
        <div class="ui-table-wrap">
        <table class="od-table od-short">
            <thead><tr><th>Medicine</th><th>Ordered</th><th>In stock</th><th>Short by</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($shortages as $s): ?>
                    <tr>
                        <td><?= e($s['medicine_name']) ?></td>
                        <td><?= (int) $s['quantity'] ?></td>
                        <td><?= (int) $s['stock'] ?></td>
                        <td><?= (int) $s['short'] ?></td>
                        <td class="od-inline-forms">
                            <?php if ($s['stock'] > 0): ?>
                                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/items/' . $s['item_id'] . '/reduce')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="quantity" value="<?= (int) $s['stock'] ?>">
                                    <button type="submit" class="od-btn od-btn-light">Reduce quantity to <?= (int) $s['stock'] ?></button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/items/' . $s['item_id'] . '/remove')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="od-btn od-btn-danger">Remove item</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
<?php endif; ?>

<div class="od-grid">
    <div class="od-main">
        <div class="card od-card">
            <h3><?= $allocated && $status !== Status::ORDER_REJECTED && $status !== Status::ORDER_CANCELLED ? 'Packing list (batches picked by FEFO)' : 'Items' ?></h3>
            <div class="ui-table-wrap">
            <table class="od-table">
                <thead>
                    <tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th>Qty to pick</th><th>Unit price</th><th>Subtotal</th><?php if (!$allocated): ?><th>Stock now</th><?php endif; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['medicine_name']) ?><?= (int) $item['requires_prescription'] === 1 ? ' <span class="od-rx">Rx</span>' : '' ?></td>
                            <td><?= e($item['batch_number'] ?? '— (allocated when preparing)') ?></td>
                            <td><?= $item['expiry_date'] !== null ? e(dt($item['expiry_date'], 'd M Y')) : '—' ?></td>
                            <td><strong><?= (int) $item['quantity'] ?></strong></td>
                            <td><?= e(money($item['unit_price'])) ?></td>
                            <td><?= e(money($item['subtotal'])) ?></td>
                            <?php if (!$allocated): ?><td><?= (int) $item['stock'] ?></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="od-totals">
                <div><span>Subtotal</span><span><?= e(money($o['subtotal'])) ?></span></div>
                <div><span>Delivery fee</span><span><?= e(money($o['delivery_fee'])) ?></span></div>
                <?php if ((float) $o['discount'] > 0): ?><div><span>Promo discount (<?= e($o['promo_code']) ?>)</span><span>- <?= e(money($o['discount'])) ?></span></div><?php endif; ?>
                <div><span>Tax</span><span><?= e(money($o['tax'])) ?></span></div>
                <div class="od-total"><span>Total</span><span><?= e(money($o['total_amount'])) ?></span></div>
            </div>
        </div>

        <!-- Actions for the current status -->
        <div class="card od-card">
            <h3>Actions</h3>
            <?php if ($status === Status::ORDER_PENDING_REVIEW): ?>
                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/approve')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="od-btn od-btn-primary"><i data-lucide="check"></i> Approve order</button>
                </form>
            <?php elseif ($status === Status::ORDER_APPROVED && $o['payment_method'] !== null && PharmacistOrder::awaitingOnlinePayment($o)): ?>
                <span class="od-tag od-tag-red">Payment pending</span>
                <p class="od-alert od-alert-warn"><?= e(PharmacistOrder::UNPAID_MESSAGE) ?></p>
            <?php elseif ($status === Status::ORDER_APPROVED): ?>
                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/prepare')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="od-btn od-btn-primary"><i data-lucide="package"></i> Start preparing (allocate stock)</button>
                </form>
            <?php elseif ($status === Status::ORDER_PREPARING): ?>
                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/ready')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="od-btn od-btn-primary"><i data-lucide="package-check"></i> Mark ready for <?= $o['delivery_method'] === Status::METHOD_PICKUP ? 'pickup' : 'dispatch' ?></button>
                </form>
            <?php elseif ($status === Status::ORDER_READY_FOR_PICKUP): ?>
                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/handover')) ?>" class="od-handover">
                    <?= csrf_field() ?>
                    <input type="text" name="pickup_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" required aria-label="Six-digit collection code" placeholder="6-digit collection code">
                <input type="text" name="representative" maxlength="100" placeholder="Collected by (leave empty if the customer)">
                    <?php if ($o['payment_method'] !== null && PharmacistOrder::collectsCash($o)): ?>
                        <button type="submit" class="od-btn od-btn-primary"><i data-lucide="hand-coins"></i> Hand over and take <?= e(money($o['total_amount'])) ?> cash</button>
                    <?php else: ?>
                        <?php if ($o['payment_status'] === Status::PAYMENT_SUCCESSFUL): ?>
                            <p class="od-muted">Paid online, nothing to collect</p>
                        <?php endif; ?>
                        <button type="submit" class="od-btn od-btn-primary"><i data-lucide="package-check"></i> Hand over</button>
                    <?php endif; ?>
                </form>
            <?php elseif ($status === Status::ORDER_READY_FOR_DISPATCH): ?>
                <p class="od-muted">Waiting for the Admin to assign a delivery partner.</p>
            <?php else: ?>
                <p class="od-muted">No pharmacist action for an order that is <?= e(str_replace('_', ' ', $status)) ?>.</p>
            <?php endif; ?>

            <?php if (in_array($status, PharmacistOrder::REJECTABLE, true)): ?>
                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/reject')) ?>" class="od-reject">
                    <?= csrf_field() ?>
                    <textarea name="reason" maxlength="<?= (int) PharmacistOrder::NOTES_MAX ?>" placeholder="Reason for rejecting (required)"></textarea>
                    <button type="submit" class="od-btn od-btn-danger"><i data-lucide="x"></i> Reject order</button>
                </form>
            <?php endif; ?>

            <?php if (in_array($status, PharmacistOrder::RELEASABLE, true)): ?>
                <!-- Undo the packing: re-pick (e.g. a batch is now too close to expiry) or cancel (e.g. never collected). -->
                <form method="POST" action="<?= e(url('/pharmacist/orders/' . $id . '/repick')) ?>" class="od-reject">
                    <?= csrf_field() ?>
                    <p class="od-muted">Packed medicines still in the pharmacy can be returned. Re-pick sends the order back to Approved; cancel ends it (an online payment becomes a refund for the Admin).</p>
                    <textarea name="reason" maxlength="<?= (int) PharmacistOrder::NOTES_MAX ?>" required placeholder="Reason (required)"></textarea>
                    <label class="od-muted"><input type="checkbox" name="damaged" value="1"> The packed medicines are damaged (write them off, do not return them to stock)</label>
                    <button type="submit" class="od-btn od-btn-light"><i data-lucide="rotate-ccw"></i> Return medicines and re-pick</button>
                    <button type="submit" class="od-btn od-btn-danger" formaction="<?= e(url('/pharmacist/orders/' . $id . '/cancel-packed')) ?>"
                            onclick="return confirm('Cancel this packed order?');"><i data-lucide="x"></i> Cancel order</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="od-side">
        <div class="card od-card">
            <h3>Customer</h3>
            <div class="od-row"><span>Placed</span><span><?= e(dt($o['created_at'])) ?></span></div>
            <div class="od-row"><span>For</span><span><?= e(PharmacistOrder::patientLabel($o)) ?></span></div>
            <div class="od-row"><span>NIC</span><span><?= e(masked_nic($o['customer_nic'] ?? null)) ?></span></div>
            <div class="od-row"><span>Phone</span><span><?= e($o['customer_phone']) ?></span></div>
            <?php if (pickup_label($o) !== null): ?><div class="od-row"><span>Scheduled pickup</span><span><?= e(pickup_label($o)) ?></span></div><?php endif; ?>
            <?php if (!empty($o['pickup_verified_at'])): ?><p><strong>Collection verified:</strong> <?= e(dt($o['pickup_verified_at'])) ?></p><?php endif; ?>
            <div class="od-row"><span>Type</span><span><?= e($o['delivery_method']) ?></span></div>
            <?php if ($o['delivery_address'] !== null): ?>
                <div class="od-row"><span>Address</span><span><?= e($o['delivery_address']) ?></span></div>
            <?php endif; ?>
            <div class="od-label">Allergies</div>
            <div><?php foreach ($allergies as $f): ?><span class="od-tag od-tag-red"><?= e($f['value']) ?></span><?php endforeach; ?><?= $allergies ? '' : '<span class="od-muted">None recorded</span>' ?></div>
            <div class="od-label">Conditions</div>
            <div><?php foreach ($conditions as $f): ?><span class="od-tag"><?= e($f['value']) ?></span><?php endforeach; ?><?= $conditions ? '' : '<span class="od-muted">None recorded</span>' ?></div>
        </div>

        <?php if ($o['prescription_id'] !== null): ?>
            <div class="card od-card">
                <h3>Prescription #RX-<?= (int) $o['prescription_id'] ?></h3>
                <div class="od-row"><span>Status</span><span><?= e($o['prescription_status']) ?></span></div>
                <div class="od-label">It allows</div>
                <?php foreach ($rxLines as $line): ?>
                    <div class="od-muted"><?= e(($line['substitute_name'] ?? $line['medicine_name']) . ' up to ' . $line['prescribed_quantity']
                        . ($line['substitute_name'] !== null ? ' (substitute for ' . $line['medicine_name'] . ')' : '')) ?></div>
                <?php endforeach; ?>
                <a href="<?= e(url('/pharmacist/prescriptions/' . (int) $o['prescription_id'])) ?>" class="od-link">Open the prescription</a>
            </div>
        <?php endif; ?>

        <div class="card od-card">
            <h3>Payment</h3>
            <?php if ($o['payment_method'] !== null && PharmacistOrder::awaitingOnlinePayment($o)): ?>
                <span class="od-tag od-tag-red">Payment pending</span>
            <?php endif; ?>
            <div class="od-row"><span>Method</span><span><?= e($o['payment_method'] ?? 'No payment recorded') ?></span></div>
            <div class="od-row"><span>Status</span><span><?= e($o['payment_status'] ?? '—') ?></span></div>
            <div class="od-row"><span>Amount</span><span><?= $o['payment_amount'] !== null ? e(money($o['payment_amount'])) : '—' ?></span></div>
            <?php if ($o['collected_at'] !== null): ?>
                <div class="od-row"><span>Collected</span><span><?= e(($o['collected_by_name'] ?? '') . ', ' . dt($o['collected_at'])) ?></span></div>
            <?php endif; ?>
            <?php foreach (PharmacistOrder::refundDueLines($o['payment_notes']) as $refundLine): ?>
                <p class="od-alert od-alert-warn"><?= e($refundLine) ?></p>
            <?php endforeach; ?>
            <?php foreach ($paymentIssues as $issue): ?>
                <p class="od-alert od-alert-warn"><?= e(str_replace('_', ' ', $issue['issue_type']) . ' ' . money($issue['amount']) . ' (' . $issue['status'] . '): ' . $issue['details']) ?></p>
            <?php endforeach; ?>
        </div>

        <?php if ($o['delivery_method'] === Status::METHOD_DELIVERY): ?>
            <div class="card od-card">
                <h3>Delivery</h3>
                <div class="od-row"><span>Status</span><span><?= e($o['partner_delivery_status'] ?? 'No delivery record yet') ?></span></div>
                <div class="od-row"><span>Partner</span><span><?= e($o['partner_name'] ?? 'Not assigned') ?></span></div>
                <?php foreach ($issues as $issue): ?>
                    <div class="od-alert od-alert-warn od-issue">
                        <strong><?= e(str_replace('_', ' ', $issue['issue_type'])) ?></strong> - <?= e($issue['description'] ?? '') ?>
                        <div class="od-muted"><?= e($issue['reported_by_name'] . ', ' . dt($issue['reported_at'])) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($o['notes'])): ?>
            <div class="card od-card">
                <h3>Notes</h3>
                <div class="od-muted"><?= nl2br(e($o['notes'])) ?></div>
            </div>
        <?php endif; ?>
    </div>
</div>
