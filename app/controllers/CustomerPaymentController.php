<?php
/**
 * CustomerPaymentController - paying an order online with PayHere SANDBOX.
 *
 *   pay($id)       GET  /customer/payhere/pay/{id}     page that auto-posts the PayHere form
 *   returned($id)  GET  /customer/payhere/return/{id}  customer is back from PayHere
 *   cancelled($id) GET  /customer/payhere/cancel/{id}  customer pressed cancel on PayHere
 *   notify()       POST /customer/payhere/notify       PayHere's server tells us the result
 *
 * The flow: checkout creates the order (Pending_review) with a Pending
 * Online_Gateway payment -> pay() sends the browser to PayHere -> PayHere
 * posts the result to notify() (the real confirmation) and sends the
 * customer back to returned() or cancelled().
 *
 * No SQL here: CustomerPayment (model) and PayHere (core helper).
 */
class CustomerPaymentController extends Controller
{
    protected string $viewBase = 'customer';

    /** Build the PayHere form for this customer's unpaid online order and auto-post it. */
    public function pay($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $orderId = (int) $id;
        $config  = PayHere::config();
        if (!PayHere::isConfigured($config)) {
            $this->flash('error', 'Online payment is not configured. Please choose Cash on Delivery, or ask the pharmacy.');
            $this->redirect('/customer/orders/' . $orderId);
        }

        $order = (new CustomerPayment())->forCheckout((int) Session::id(), $orderId);
        if ($order === null) {
            $this->notFound();
        }
        if (!CustomerOrder::canPayOnline($order)) {
            $this->flash('error', 'This order does not need an online payment.');
            $this->redirect('/customer/orders/' . $orderId);
        }
        // PayHere needs an email (decision C3). The checkout already disables
        // "Pay online" without one; this stops a typed or old "Pay now" link.
        if (trim((string) $order['email']) === '') {
            $this->flash('error', CustomerPayment::NEED_EMAIL);
            $this->redirect('/customer/orders/' . $orderId);
        }

        $fields = PayHere::checkoutFields($config, $order, [
            'return' => url('/customer/payhere/return/' . $orderId),
            'cancel' => url('/customer/payhere/cancel/' . $orderId),
            'notify' => url('/customer/payhere/notify'),
        ]);

        (new AuditLog())->record(Status::ACTION_OTHER, Status::MODULE_ORDER,
            'Sent to PayHere sandbox to pay order ' . $order['order_reference']);

        // A page of its own: it only holds the hidden form and posts it.
        $this->renderBare('payment.redirect', [
            'action' => PayHere::CHECKOUT_URL,
            'fields' => $fields,
        ]);
    }

    /** The customer is back from PayHere. Show the order with the REAL payment status. */
    public function returned($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $orderId    = (int) $id;
        $customerId = (int) Session::id();
        $order      = (new CustomerOrder())->find($customerId, $orderId);
        if ($order === null) {
            $this->notFound();
        }

        // ================================================================
        // DEMO-ONLY FALLBACK - MUST BE OFF IN PRODUCTION.
        // PayHere confirms a payment by calling notify_url from ITS server,
        // and it cannot reach "localhost". So for the sandbox demo only, when
        // config/payhere.local.php has BOTH sandbox = true AND
        // trust_return_in_sandbox = true, coming back here counts as paid
        // (only the logged-in owner's order, only while still Pending), and
        // the payment is marked "Sandbox: confirmed on return".
        // A return URL proves nothing (anyone can type it), so on a real,
        // public server trust_return_in_sandbox MUST be false and only
        // notify() may mark a payment paid.
        // ================================================================
        $config = PayHere::config();
        if ($config !== null && PayHere::trustReturnInSandbox($config)
            && $order['payment_method'] === Status::PAY_ONLINE_GATEWAY
            && $order['payment_status'] === Status::PAYMENT_PENDING) {
            (new CustomerPayment())->confirmOnReturn($customerId, $orderId);
            $order = (new CustomerOrder())->find($customerId, $orderId);   // read the new status
        }

        if ($order['payment_status'] === Status::PAYMENT_SUCCESSFUL) {
            $this->flash('success', 'Payment received. Thank you!');
        } else {
            $this->flash('error', 'We have not received the payment confirmation yet ('
                . CustomerOrder::paymentLabel($order['payment_status'], $order['payment_method'])
                . '). If you paid, it will show here once PayHere confirms it.');
        }
        $this->redirect('/customer/order/confirmation/' . $orderId);
    }

    /** The customer cancelled on PayHere. The order and its payment stay as they are. */
    public function cancelled($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $orderId = (int) $id;
        if ((new CustomerOrder())->find((int) Session::id(), $orderId) === null) {
            $this->notFound();
        }

        $this->flash('error', 'Payment was cancelled. You can pay again, or cancel this order and place a new one with Cash on Delivery.');
        $this->redirect('/customer/orders/' . $orderId);
    }

    /**
     * PayHere's server-to-server message with the payment result.
     *
     * The ONE action without requireRole() and without verifyCsrf():
     * PayHere's server calls it, not a logged-in browser. What protects it
     * is the md5sig signature, which only someone with our merchant secret
     * can make (PayHere::verifyNotifySignature). Then the model checks the
     * amount against the order total before changing anything.
     *
     * Always answers HTTP 200 with plain text, so PayHere does not keep retrying.
     */
    public function notify(): void
    {
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');

        $config = PayHere::config();
        if (!PayHere::isConfigured($config)) {
            echo 'refused: online payment is not configured';
            exit;
        }

        if (!PayHere::verifyNotifySignature($_POST, (string) $config['merchant_id'], (string) $config['merchant_secret'])) {
            error_log('PayHere notify refused: bad signature for order ' . (string) ($_POST['order_id'] ?? '?'));
            echo 'refused: bad signature';
            exit;
        }

        try {
            $result = (new CustomerPayment())->applyNotify(
                (string) $_POST['order_id'],
                (string) $_POST['payhere_amount'],
                (string) $_POST['payhere_currency'],
                (int) $_POST['status_code'],
                (string) ($_POST['payment_id'] ?? '')
            );
            echo 'ok: ' . $result;
        } catch (RuntimeException $e) {
            error_log('PayHere notify refused: ' . $e->getMessage());
            echo 'refused: ' . $e->getMessage();
        } catch (Throwable $e) {
            error_log('PayHere notify failed: ' . $e->getMessage());
            echo 'error';
        }
        exit;
    }
}
