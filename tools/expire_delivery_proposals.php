<?php
/** Run every minute via Windows Task Scheduler or cron. Never expose as a web route. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';
spl_autoload_register(function (string $class): void {
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $class)) return;
    foreach (['/core/', '/models/'] as $dir) {
        $path = APP_PATH . $dir . $class . '.php';
        if (is_file($path)) { require_once $path; return; }
    }
});
try {
    $total = 0;
    do { $count = (new DeliveryPreference())->expireDue(100); $total += $count; } while ($count === 100);
    echo "Expired proposals cancelled: $total\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
