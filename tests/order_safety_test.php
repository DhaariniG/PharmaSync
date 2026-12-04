<?php
/**
 * Database-free checks for migrations 028 (scheduled delivery removed) and
 * 029 (order and payment safety). Run: php tests/order_safety_test.php
 * The money and stock flows themselves need the database: see README,
 * "Order and payment safety (migration 029)", for the live checks.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
require_once APP_PATH . '/core/Status.php';
require_once APP_PATH . '/core/PayHere.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/models/PharmacistOrder.php';
require_once APP_PATH . '/models/PaymentIssue.php';
require_once APP_PATH . '/models/LoginAttempt.php';
function check(bool $value, string $label): void {
    if (!$value) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}

// 1. The scheduled delivery feature is gone.
check(!is_file(APP_PATH . '/models/DeliveryPreference.php'), 'DeliveryPreference model removed');
check(!is_file(ROOT_PATH . '/tools/expire_delivery_proposals.php'), 'Proposal expiry script removed');
$routes = require CONFIG_PATH . '/routes.php';
foreach (['POST /customer/orders/delivery-proposal/{id}', 'POST /customer/orders/delivery-preference/{id}', 'POST /pharmacist/orders/{id}/delivery-preference'] as $gone) {
    check(!isset($routes[$gone]), 'Route removed: ' . $gone);
}
foreach (['app', 'config', 'public'] as $dir) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') continue;
        $text = file_get_contents($file->getPathname());
        check(!preg_match('/DeliveryPreference|preferred_slot|proposal_expires_at|reschedule_count|delivery_type/', $text),
            'No scheduling code left in ' . substr($file->getPathname(), strlen(ROOT_PATH) + 1));
    }
}

// 2. New routes exist and point at real methods.
$new = [
    'POST /pharmacist/orders/{id}/repick'        => ['PharmacistOrderController', 'repick'],
    'POST /pharmacist/orders/{id}/cancel-packed' => ['PharmacistOrderController', 'cancelPacked'],
    'GET /admin/payment-issues'                  => ['AdminPaymentIssueController', 'index'],
    'POST /admin/payment-issues/resolve'         => ['AdminPaymentIssueController', 'resolve'],
];
foreach ($new as $route => [$class, $method]) {
    $found = false;
    foreach ($routes as $pattern => $target) {
        if (preg_replace('/\s+/', ' ', $pattern) === $route && $target === [$class, $method]) $found = true;
    }
    check($found, 'Route registered: ' . $route);
    check(strpos(file_get_contents(APP_PATH . '/controllers/' . $class . '.php'), 'function ' . $method . '(') !== false, $class . '::' . $method . ' exists');
}

// 3. Statuses used by the fixes.
check(in_array(Status::DELIVERY_CANCELLED, Status::DELIVERY_STATUSES, true), 'Delivery status Cancelled exists');
check(Status::PAYMENT_ISSUE_TYPES === ['Refund_due', 'Cod_shortfall'], 'Payment issue types');
check(PharmacistOrder::RELEASABLE === [Status::ORDER_PREPARING, Status::ORDER_READY_FOR_PICKUP, Status::ORDER_READY_FOR_DISPATCH],
    'Only packed orders still in the pharmacy can be re-picked or cancelled');
check(array_intersect(PharmacistOrder::RELEASABLE, PharmacistOrder::REJECTABLE) === [], 'Re-pick/cancel and reject never overlap');

// 4. The sandbox "trust the return page" switch works only on this computer.
$config = ['sandbox' => true, 'trust_return_in_sandbox' => true];
foreach (['127.0.0.1' => true, '::1' => true, '192.168.1.20' => false, '203.0.113.9' => false, '' => false] as $ip => $trusted) {
    $_SERVER['REMOTE_ADDR'] = $ip;
    check(PayHere::trustReturnInSandbox($config) === $trusted, 'Return page trusted from [' . $ip . ']: ' . ($trusted ? 'yes' : 'no'));
}
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
check(!PayHere::trustReturnInSandbox(['sandbox' => true, 'trust_return_in_sandbox' => false]), 'Return page not trusted when the switch is off');

// 5. Login throttling limits.
check(LoginAttempt::MAX_PER_ACCOUNT === 5 && LoginAttempt::MAX_PER_IP === 20 && LoginAttempt::WINDOW_MINUTES === 15, 'Login throttling limits');

// 6. Settings can be overridden from config/local.php.
$configText = file_get_contents(CONFIG_PATH . '/config.php');
foreach (['DB_USER', 'DB_PASS', 'APP_ENV', 'BASE_URL'] as $constant) {
    check(preg_match("/defined\\('" . $constant . "'\\)\\s*\\|\\|/", $configText) === 1, $constant . ' can be set in config/local.php');
}
check(strpos($configText, "require __DIR__ . '/local.php'") < strpos($configText, "defined('DB_USER')"), 'local.php is read before the defaults');

// 7. Cancelling or rejecting an order closes a delivery record it still has.
$customerOrderText   = file_get_contents(APP_PATH . '/models/CustomerOrder.php');
$pharmacistOrderText = file_get_contents(APP_PATH . '/models/PharmacistOrder.php');
check(strpos($customerOrderText, "'reason'    => 'Order cancelled by the customer.'") !== false, 'Customer cancel closes the delivery record');
check(strpos($pharmacistOrderText, "resetDelivery(\$orderId, Status::DELIVERY_CANCELLED, 'Order rejected: '") !== false, 'Reject closes the delivery record');
echo 'All order safety checks passed.' . PHP_EOL;
