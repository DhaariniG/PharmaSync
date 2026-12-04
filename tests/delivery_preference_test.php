<?php
/** Database-free checks; browser/DB acceptance cases are in docs. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
require_once APP_PATH . '/core/Status.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/models/DeliveryPreference.php';
require_once APP_PATH . '/models/InventoryBatch.php';
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function refuses(callable $f, string $label): void {
    try { $f(); } catch (RuntimeException $e) { check(true, $label); return; }
    check(false, $label);
}
[$min, $max] = DeliveryPreference::bounds();
$delivery = Status::METHOD_DELIVERY;
$scheduled = ['delivery_type' => 'scheduled', 'preferred_date' => $min, 'preferred_slot' => 'morning', 'customer_note' => '  Ring bell  '];
$validate = fn(array $input) => DeliveryPreference::validate($delivery, $input);
$asap = $validate([]);
check($asap === ['delivery_type' => 'asap', 'preferred_date' => null, 'preferred_slot' => null, 'customer_note' => null], 'ASAP default');
check($validate(['delivery_type' => 'asap'] + $scheduled) === $asap, 'ASAP discards scheduled fields');
check(DeliveryPreference::validate(Status::METHOD_PICKUP, $scheduled) === $asap, 'Pickup ignores delivery fields');
check($validate($scheduled)['customer_note'] === 'Ring bell', 'Scheduled note trimmed');
check($validate($scheduled)['preferred_date'] === $min, 'Tomorrow accepted');
check($validate(array_replace($scheduled, ['preferred_date' => $max]))['preferred_date'] === $max, 'Day fourteen accepted');
foreach (DeliveryPreference::SLOTS as $slot) check($validate(array_replace($scheduled, ['preferred_slot' => $slot]))['preferred_slot'] === $slot, 'Accept slot ' . $slot);
foreach ([date('Y-m-d'), date('Y-m-d', strtotime('+15 days')), date('Y-m-d', strtotime('-1 day')), '2026-02-30', 'tomorrow', '', ['a']] as $bad) refuses(fn() => $validate(array_replace($scheduled, ['preferred_date' => $bad])), 'Invalid date ' . json_encode($bad));
foreach (['night', '', ['morning']] as $bad) refuses(fn() => $validate(array_replace($scheduled, ['preferred_slot' => $bad])), 'Invalid slot ' . json_encode($bad));
refuses(fn() => $validate(array_replace($scheduled, ['delivery_type' => 'prediction'])), 'Invalid delivery type');
refuses(fn() => $validate(array_replace($scheduled, ['customer_note' => str_repeat('a', 256)])), 'Reject 256-character note');
refuses(fn() => $validate(array_replace($scheduled, ['customer_note' => ['bad']])), 'Reject array note');
check($validate(array_replace($scheduled, ['customer_note' => str_repeat('é', 255)]))['customer_note'] === str_repeat('é', 255), '255 Unicode characters accepted');
check($validate(array_replace($scheduled, ['customer_note' => ' ']))['customer_note'] === null, 'Blank note normalized');
$attack = '<script>alert(1)</script>';
check(e($validate(array_replace($scheduled, ['customer_note' => $attack]))['customer_note']) === '&lt;script&gt;alert(1)&lt;/script&gt;', 'HTML note safely escaped at render');
$order = ['delivery_method' => $delivery, 'delivery_type' => 'scheduled', 'status' => Status::ORDER_PENDING_REVIEW, 'delivery_status' => 'pending'];
check(DeliveryPreference::canEdit($order), 'Pending scheduled order editable');
foreach (['confirmed', 'rescheduled', 'dispatched', 'delivered'] as $status) check(!DeliveryPreference::canEdit(array_replace($order, ['delivery_status' => $status])), 'Editing blocked after ' . $status);
foreach ([Status::ORDER_CANCELLED, Status::ORDER_REJECTED, Status::ORDER_COMPLETED, Status::ORDER_DISPATCHED] as $status) check(!DeliveryPreference::canManage(array_replace($order, ['status' => $status])), 'Terminal/transit order blocked: ' . $status);
check(!DeliveryPreference::canEdit(array_replace($order, ['delivery_method' => Status::METHOD_PICKUP])), 'Pickup cannot edit delivery request');
check(InventoryBatch::dispatchBatchValid(['status' => Status::BATCH_DEPLETED, 'expiry_date' => $max], $min), 'Allocated depleted batch still valid');
check(!InventoryBatch::dispatchBatchValid(['status' => Status::BATCH_AVAILABLE, 'expiry_date' => date('Y-m-d')], $min), 'Too-close expiry blocks dispatch');
check(!InventoryBatch::dispatchBatchValid(['status' => Status::BATCH_EXPIRED, 'expiry_date' => $max], $min), 'Expired batch blocks dispatch');
check(InventoryBatch::dispatchAllocationValid(3, [['quantity' => -2], ['quantity' => -1]]), 'Ledger matches allocation');
check(!InventoryBatch::dispatchAllocationValid(3, [['quantity' => -3], ['quantity' => 1]]), 'Returned stock does not match allocation');
check(!InventoryBatch::dispatchAllocationValid(3, []), 'No ledger cannot dispatch');
$routes = require CONFIG_PATH . '/routes.php';
check(($routes['POST /customer/orders/delivery-preference/{id}'] ?? null) === ['CustomerOrderController', 'editDeliveryPreference'], 'Customer POST route');
check(($routes['POST /pharmacist/orders/{id}/delivery-preference'] ?? null) === ['PharmacistOrderController', 'deliveryPreference'], 'Pharmacist POST route');
