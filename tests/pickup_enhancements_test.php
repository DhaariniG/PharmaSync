<?php
/** Database-free tests. Run: php tests/pickup_enhancements_test.php */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
require_once APP_PATH . '/core/Status.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/models/SystemSetting.php';
require_once APP_PATH . '/models/PickupBooking.php';
require_once APP_PATH . '/models/PickupCode.php';
function check(bool $value, string $label): void {
    if (!$value) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}
check((new PickupBooking())->slots() === pickup_slots(), 'Pickup slots have no capacity limit');
foreach (Status::ORDER_STATUSES as $status) {
    check(PickupBooking::canReschedule(['delivery_method' => Status::METHOD_PICKUP, 'status' => $status]) === in_array($status, PickupBooking::ACTIVE, true), 'Reschedule policy: ' . $status);
    check(!PickupBooking::canReschedule(['delivery_method' => Status::METHOD_DELIVERY, 'status' => $status]), 'Delivery reschedule refused: ' . $status);
}
$key = str_repeat('K', 32); $nonce = str_repeat('a', 32); $id = 101;
$code = PickupCode::derive($id, $nonce, $key);
check((bool) preg_match('/^\d{6}$/D', $code), 'Code is exactly six digits');
check($code === PickupCode::derive($id, $nonce, $key), 'Owner can redisplay the same code');
$hash = PickupCode::verifier($id, $code, $key);
check(strlen($hash) === 64 && $hash !== $code, 'Only keyed verifier is stored');
check(hash_equals($hash, PickupCode::verifier($id, $code, $key)), 'Correct code accepted');
$wrong = $code === '000000' ? '000001' : '000000';
check(!hash_equals($hash, PickupCode::verifier($id, $wrong, $key)), 'Wrong code refused');
check(!hash_equals($hash, PickupCode::verifier($id + 1, $code, $key)), 'Verification bound to order');
check(!hash_equals($hash, PickupCode::verifier($id, $code, str_repeat('J', 32))), 'Verification bound to local secret');
$now = strtotime('2026-12-01 10:00:00');
check(PickupCode::expiry(null, $now) === '2026-12-08 10:00:00', 'Legacy order expires seven days after generation');
check(PickupCode::expiry('2026-12-04 11:00', $now) === '2026-12-11 11:00:00', 'Future scheduled pickup extends validity');
$row = ['pickup_code_hash' => $hash, 'pickup_code_nonce' => $nonce, 'pickup_code_expires_at' => '2026-12-08 10:00:00', 'pickup_verified_at' => null];
check(PickupCode::isCurrent($row, $now), 'Unexpired and unused code valid');
check(!PickupCode::isCurrent($row, strtotime('2026-12-08 10:00:00')), 'Code expires at exact expiry');
check(!PickupCode::isCurrent(array_replace($row, ['pickup_verified_at' => '2026-12-01 11:00:00']), $now), 'Verified code cannot be reused');
check(!PickupCode::isCurrent(array_replace($row, ['pickup_code_hash' => null]), $now), 'Missing or invalidated verifier refused');
check(PickupCode::MAX_ATTEMPTS === 5 && PickupCode::LOCK_SECONDS === 900, 'Attempt limit and lockout period');
$routes = require CONFIG_PATH . '/routes.php';
check(($routes['POST /customer/orders/reschedule/{id}'] ?? null) === ['CustomerOrderController', 'reschedule'], 'Reschedule route');
check(($routes['POST /customer/orders/pickup-code/{id}'] ?? null) === ['CustomerOrderController', 'renewPickupCode'], 'Collection code route');
check(($routes['POST /pharmacist/orders/{id}/handover'] ?? null) === ['PharmacistOrderController', 'handover'], 'Pharmacist handover route preserved');
