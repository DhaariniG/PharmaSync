<?php
/**
 * PayHere SANDBOX settings - EXAMPLE (tracked in git, placeholders only).
 *
 * To turn on "Pay online":
 *   1. Copy this file to config/payhere.local.php (git ignores that file).
 *   2. Sign up at https://sandbox.payhere.lk, then Settings > Domains & Credentials:
 *      add your domain (e.g. localhost) and copy the Merchant ID and the
 *      Merchant Secret it gives you for that domain.
 *   3. Put them below. Never commit real credentials.
 *
 * While the values below are placeholders, the checkout shows
 * "Online payment is not configured" and only Cash on Delivery works.
 */
return [
    'merchant_id'     => 'YOUR_SANDBOX_MERCHANT_ID',      // digits only, e.g. 1211149
    'merchant_secret' => 'YOUR_SANDBOX_MERCHANT_SECRET',

    // Must stay true: only PayHere's test mode is approved for this project.
    'sandbox' => true,

    // DEMO ONLY. PayHere cannot call notify_url on localhost, so when this is
    // true (and sandbox is true) a payment is marked paid when the customer
    // comes back from PayHere. It only works for a browser on the same
    // computer as XAMPP (127.0.0.1); everywhere else it is ignored and only
    // PayHere's signed notify counts. Set it to false on a real server.
    'trust_return_in_sandbox' => true,
];
