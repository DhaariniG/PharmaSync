<?php
/**
 * PayHere - the PayHere SANDBOX (test mode) checkout, in plain PHP.
 * PayHere sandbox is the only payment gateway the supervisors approved
 * (CLAUDE.md section 2). No SDK and no library: PayHere only needs an
 * HTML form posted to its checkout page and two MD5 hashes.
 *
 * Plain static methods, no state. Formulas from the official PayHere
 * Checkout API page (support.payhere.lk, "Checkout API"):
 *
 *   checkout hash = UPPER( md5( merchant_id . order_id . amount(2 dp) . currency
 *                               . UPPER(md5(merchant_secret)) ) )
 *   notify md5sig = UPPER( md5( merchant_id . order_id . payhere_amount
 *                               . payhere_currency . status_code
 *                               . UPPER(md5(merchant_secret)) ) )
 *
 * The merchant id and secret are NOT in the code: they are read from
 * config/payhere.local.php, which git ignores (copy payhere.local.example.php).
 */
class PayHere
{
    /** Sandbox only: real money is never taken in this project. */
    public const CHECKOUT_URL = 'https://sandbox.payhere.lk/pay/checkout';

    public const CURRENCY = 'LKR';
    public const COUNTRY  = 'Sri Lanka';

    /** status_code values PayHere sends to notify_url. */
    public const STATUS_SUCCESS     = 2;
    public const STATUS_PENDING     = 0;
    public const STATUS_CANCELLED   = -1;
    public const STATUS_FAILED      = -2;
    public const STATUS_CHARGEDBACK = -3;

    /** Values in payhere.local.example.php that mean "not filled in yet". */
    private const PLACEHOLDER_PREFIX = 'YOUR_';

    /**
     * The settings array from config/payhere.local.php, or null when the
     * file does not exist. $file is only passed by tests.
     */
    public static function config(?string $file = null): ?array
    {
        $file = $file ?? CONFIG_PATH . '/payhere.local.php';
        if (!is_file($file)) {
            return null;
        }
        $config = require $file;
        return is_array($config) ? $config : null;
    }

    /**
     * True when online payment can be offered: the file exists, the
     * merchant id is a real (numeric) id, the secret is filled in, and
     * sandbox is on (only test mode is approved).
     */
    public static function isConfigured(?array $config): bool
    {
        if ($config === null) {
            return false;
        }
        $merchantId = (string) ($config['merchant_id'] ?? '');
        $secret     = (string) ($config['merchant_secret'] ?? '');

        return ctype_digit($merchantId)
            && $secret !== ''
            && strpos($secret, self::PLACEHOLDER_PREFIX) !== 0
            && ($config['sandbox'] ?? false) === true;
    }

    /**
     * Demo-only switch (see CustomerPaymentController::returned()): trust
     * the customer's return from PayHere as "paid", because PayHere cannot
     * reach notify_url on localhost. Needs BOTH flags to be true AND the
     * browser to be on this same computer (127.0.0.1 / ::1), which is the
     * XAMPP demo. On any other machine (a real server, or another device on
     * the network) only PayHere's signed notify can mark a payment paid,
     * so a typed-in return URL can never mark an order paid there.
     */
    public static function trustReturnInSandbox(array $config): bool
    {
        return ($config['sandbox'] ?? false) === true
            && ($config['trust_return_in_sandbox'] ?? false) === true
            && self::isLocalRequest();
    }

    /** True when the request comes from this computer (loopback address). */
    public static function isLocalRequest(): bool
    {
        return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }

    /** 1234.5 -> "1234.50", the exact text PayHere hashes. */
    public static function formatAmount($amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    /** The hash field of the checkout form (formula at the top of this file). */
    public static function makeCheckoutHash(string $merchantId, string $orderId, $amount, string $currency, string $merchantSecret): string
    {
        return strtoupper(md5(
            $merchantId . $orderId . self::formatAmount($amount) . $currency . strtoupper(md5($merchantSecret))
        ));
    }

    /**
     * True when the md5sig PayHere posted to notify_url is genuine.
     * Only someone who knows the merchant secret can make this signature,
     * so it is what protects the notify route (it has no login and no CSRF).
     * hash_equals() compares in constant time.
     */
    public static function verifyNotifySignature(array $post, string $merchantId, string $merchantSecret): bool
    {
        $local = strtoupper(md5(
            $merchantId
            . (string) ($post['order_id'] ?? '')
            . (string) ($post['payhere_amount'] ?? '')
            . (string) ($post['payhere_currency'] ?? '')
            . (string) ($post['status_code'] ?? '')
            . strtoupper(md5($merchantSecret))
        ));

        return (string) ($post['merchant_id'] ?? '') === $merchantId
            && hash_equals($local, strtoupper((string) ($post['md5sig'] ?? '')));
    }

    /**
     * Every field of the checkout form, in PayHere's order.
     * $order: order_reference, total_amount, item_count, full_name, email,
     *         phone, billing_address, billing_city.
     * $urls:  return, cancel, notify (absolute URLs).
     */
    public static function checkoutFields(array $config, array $order, array $urls): array
    {
        // PayHere wants first and last name apart: first word / the rest.
        $parts     = explode(' ', trim($order['full_name']), 2);
        $firstName = $parts[0];
        $lastName  = $parts[1] ?? $parts[0];

        $merchantId = (string) $config['merchant_id'];
        $amount     = self::formatAmount($order['total_amount']);

        return [
            'merchant_id' => $merchantId,
            'return_url'  => $urls['return'],
            'cancel_url'  => $urls['cancel'],
            'notify_url'  => $urls['notify'],
            'order_id'    => $order['order_reference'],
            'items'       => 'PharmaSync order ' . $order['order_reference'] . ' (' . (int) $order['item_count'] . ' items)',
            'currency'    => self::CURRENCY,
            'amount'      => $amount,
            'first_name'  => $firstName,
            'last_name'   => $lastName,
            'email'       => $order['email'],
            'phone'       => $order['phone'],
            'address'     => $order['billing_address'],
            'city'        => $order['billing_city'],
            'country'     => self::COUNTRY,
            'hash'        => self::makeCheckoutHash($merchantId, $order['order_reference'], $amount, self::CURRENCY, (string) $config['merchant_secret']),
        ];
    }
}
