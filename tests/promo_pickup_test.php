<?php
/** Run with: php tests/promo_pickup_test.php (no database required). */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/models/PromoCode.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

$normal = PromoCode::totals(1000);
check($normal['discount'] === 0.0 && $normal['total'] === round(1000 + round(1000 * TAX_RATE, 2), 2), 'No-promo orders retain original price');
$promo = PromoCode::totals(1000, 30);
check($promo['discount'] === 300.0 && $promo['tax'] === round(700 * TAX_RATE, 2) && $promo['total'] === round(700 + round(700 * TAX_RATE, 2), 2), 'HEALTH30 applies 30% before tax');
$reduced = PromoCode::totals(500, 30);
check($reduced['discount'] === 150.0 && $reduced['total'] === round(350 + round(350 * TAX_RATE, 2), 2), 'Reduced order preserves discount rate');
check(PromoCode::totals(12.35, 30)['discount'] === 3.71, 'Discount rounded to cents');
check(PromoCode::totals(100, 30, 15)['total'] === round(85 + round(70 * TAX_RATE, 2), 2), 'Delivery fee is not discounted');
$before = time();
$slots = pickup_slots();
$values = array_column($slots, 'value');
check(count($values) > 0 && count($values) === count(array_unique($values)), 'Pickup slots exist and are unique');
$sorted = $values;
sort($sorted);
check($values === $sorted, 'Pickup slots in chronological order');
$valid = true;
foreach ($values as $value) {
    $t = strtotime($value);
    $hours = date('w', $t) === '0' ? STORE_PICKUP_HOURS_SUN : STORE_PICKUP_HOURS;
    $valid = $valid && $t >= $before + STORE_PICKUP_PREP_HOURS * 3600
        && $t < strtotime('today +7 days', $before)
        && in_array((int) date('G', $t), $hours, true) && date('i', $t) === '00';
}
check($valid, 'All slots respect store hours, Sundays, seven-day window and prep time');
check(!in_array(date('Y-m-d H:i', $before - 3600), $values, true) && !in_array('not-a-date', $values, true), 'Past or malformed slots rejected by allow-list');
check(pickup_label(['pickup_date' => null, 'pickup_time' => null]) === null, 'Old unscheduled orders remain supported');
[$date, $hour] = explode(' ', $values[0]);
check(pickup_label(['pickup_date' => $date, 'pickup_time' => $hour . ':00']) === dt($values[0]), 'Saved pickup date and time display correctly');
$routes = require CONFIG_PATH . '/routes.php';
check(($routes['POST /customer/cart/apply-promo'] ?? null) === ['CustomerCartController', 'applyPromo'], 'Promo POST route is registered');

// New promo management rules: no DB needed for validation and eligibility.
$input = ['code' => ' save20 ', 'discount_pct' => '20.50', 'starts_on' => '2026-11-01', 'expires_on' => '2026-11-30', 'usage_limit' => '3', 'active' => '1'];
$details = PromoCode::validateDetails($input);
check($details['code'] === 'SAVE20' && $details['usage_limit'] === 3 && (float) $details['discount_pct'] === 20.5, 'Admin details are normalized and validated');
$row = $details + ['used_count' => 2, 'deleted_at' => null];
check(PromoCode::state($row, '2026-11-01') === 'Available', 'Start date inclusive');
check(PromoCode::state($row, '2026-11-30') === 'Available', 'Expiry date inclusive');
check(PromoCode::state($row, '2026-10-31') === 'Scheduled', 'Future promotion rejected');
check(PromoCode::state($row, '2026-12-01') === 'Expired', 'Expired promotion rejected');
check(PromoCode::state(array_replace($row, ['used_count' => 3]), '2026-11-28') === 'Limit reached', 'Reached limit rejected');
check(PromoCode::state(array_replace($row, ['used_count' => 300, 'usage_limit' => null]), '2026-11-28') === 'Available', 'Unlimited promotion remains valid');
check(PromoCode::state(array_replace($row, ['active' => 0]), '2026-11-28') === 'Inactive', 'Deactivated code rejected');
check(PromoCode::state(array_replace($row, ['deleted_at' => '2026-11-28 09:00:00']), '2026-11-28') === 'Deleted', 'Deleted code rejected');
$optional = PromoCode::validateDetails(array_replace($input, ['starts_on' => '', 'expires_on' => '', 'usage_limit' => '']));
check($optional['starts_on'] === null && $optional['expires_on'] === null && $optional['usage_limit'] === null, 'Optional dates and limit are nullable');
foreach ([['discount_pct' => '101'], ['discount_pct' => '0'], ['discount_pct' => '1.111'], ['code' => 'bad code'], ['starts_on' => '2026-02-30'], ['expires_on' => '2026-10-01'], ['usage_limit' => '0'], ['usage_limit' => '-2'], ['active' => '2']] as $invalid) {
    $rejected = false;
    try { PromoCode::validateDetails(array_replace($input, $invalid)); } catch (DomainException $e) { $rejected = true; }
    check($rejected, 'Invalid admin input rejected: ' . json_encode($invalid));
}
foreach (['GET /admin/promo-codes' => 'index', 'GET /admin/promo-codes/detail' => 'detail', 'POST /admin/promo-codes/create' => 'create', 'POST /admin/promo-codes/update' => 'update', 'POST /admin/promo-codes/toggle' => 'toggle', 'POST /admin/promo-codes/delete' => 'delete'] as $route => $action) {
    check(($routes[$route] ?? null) === ['AdminPromoCodeController', $action], 'Admin route registered: ' . $route);
}
