<?php
/**
 * CustomerOrderController - the customer's orders (CustomerOrder model).
 *
 *   index()           GET  /customer/orders?status=&page=     My Orders, 10 per page
 *   show()            GET  /customer/orders/{id}              order detail + progress line
 *   confirmation()    GET  /customer/order/confirmation/{id}  "thank you" page after checkout
 *   receipt()         GET  /customer/orders/receipt/{id}      printable receipt
 *   counter()         GET  /customer/orders/counter/{id}      one of my counter (POS) purchases, read only
 *   cancel()          POST /customer/orders/cancel/{id}       only Pending_review / Approved
 *   confirmReceipt()  POST /customer/orders/confirm-receipt/{id}  Delivered -> Completed
 *   reorder()         POST /customer/orders/reorder/{id}      put the medicines back in the cart
 *
 * Every id from the URL is looked up WITH the logged-in customer's id, so
 * another customer's order is simply "not found".
 */
class CustomerOrderController extends Controller
{
    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $model      = new CustomerOrder();
        $customerId = (int) Session::id();

        // Only real status values are accepted as a filter.
        $status = (string) $this->input('status', '');
        if (!in_array($status, Status::ORDER_STATUSES, true)) {
            $status = '';
        }

        $total = $model->countForCustomer($customerId, $status);
        $pages = max(1, (int) ceil($total / CustomerOrder::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('order.my-orders', [
            'orders' => $model->listForCustomer($customerId, $status, CustomerOrder::PER_PAGE, ($page - 1) * CustomerOrder::PER_PAGE),
            'status' => $status,
            'page'   => $page,
            'pages'  => $pages,
            'total'  => $total,
            // Purchases made at the pharmacy counter and linked to this
            // customer by NIC (NIC change, D11). Read only; own sales only.
            'counterPurchases' => (new CustomerCounterPurchase())->listForCustomer($customerId),
        ]);
    }

    /**
     * GET /customer/orders/counter/{id} - one counter purchase, read only.
     * The model only finds THIS customer's own sale, so another customer's
     * sale, a Walk-in sale, an online order id or a wrong id is a 404.
     */
    public function counter($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $orderId  = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $purchase = $orderId === false ? null : (new CustomerCounterPurchase())->find((int) Session::id(), $orderId);

        if ($purchase === null) {
            $this->notFound();
        }

        $this->render('order.counter', ['purchase' => $purchase]);
    }

    public function show($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $data = $this->orderData((int) $id);
        $order = $data['order'];
        $data['rescheduleSlots'] = PickupBooking::canReschedule($order) ? (new PickupBooking())->slots() : [];
        // Refunds owed to the customer (cash shortfalls are internal, not shown).
        $data['refunds'] = [];
        foreach ((new PaymentIssue())->forOrder((int) $order['order_id']) as $issue) {
            if ($issue['issue_type'] === Status::PAYMENT_ISSUE_REFUND_DUE) {
                $data['refunds'][] = $issue;
            }
        }
        $data['collectionCode'] = null;
        try { $data['collectionCode'] = (new PickupCode())->reveal($order); }
        catch (Throwable $e) { error_log($e->getMessage()); }
        header('Cache-Control: no-store, private');
        $this->render('order.show', $data);
    }

    public function confirmation($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $this->render('order.confirmation', $this->orderData((int) $id));
    }

    public function receipt($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $data = $this->orderData((int) $id);
        if (!CustomerOrder::hasReceipt($data['order'])) {
            $this->flash('error', 'There is no receipt for a cancelled or rejected order.');
            $this->redirect('/customer/orders/' . (int) $id);
        }

        // A page of its own (no sidebar), made to be printed.
        $this->renderBare('order.receipt', $data);
    }

    public function reschedule($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();
        $customerId = (int) Session::id();
        if (!(new CustomerOrder())->find($customerId, (int) $id)) $this->notFound();
        try {
            (new PickupBooking())->reschedule($customerId, (int) $id, $this->text('pickup_slot'));
            $this->flash('success', 'Pickup rescheduled. The pharmacy has been notified.');
        } catch (RuntimeException $e) { $this->flash('error', $e->getMessage()); }
        catch (Throwable $e) { error_log($e->getMessage()); $this->flash('error', 'Could not reschedule pickup. Try again.'); }
        $this->redirect('/customer/orders/' . (int) $id);
    }

    public function renewPickupCode($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();
        $customerId = (int) Session::id();
        if (!(new CustomerOrder())->find($customerId, (int) $id)) $this->notFound();
        try {
            (new PickupCode())->renew($customerId, (int) $id);
            $this->flash('success', 'Your collection code is available below.');
        } catch (RuntimeException $e) { $this->flash('error', $e->getMessage()); }
        catch (Throwable $e) { error_log($e->getMessage()); $this->flash('error', 'Could not generate a collection code. Contact the pharmacy.'); }
        $this->redirect('/customer/orders/' . (int) $id);
    }

    public function cancel($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $order = (new CustomerOrder())->find((int) Session::id(), (int) $id);
        if ($order === null) {
            $this->notFound();
        }

        if ((new CustomerOrder())->cancel((int) Session::id(), (int) $id)) {
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
                'Customer cancelled order ' . $order['order_reference']);
            $this->flash('success', 'Order ' . $order['order_reference'] . ' was cancelled.');
        } else {
            $this->flash('error', 'This order can no longer be cancelled: the pharmacy has already started preparing it.');
        }
        $this->redirect('/customer/orders/' . (int) $id);
    }

    public function confirmReceipt($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $order = (new CustomerOrder())->find((int) Session::id(), (int) $id);
        if ($order === null) {
            $this->notFound();
        }

        if ((new CustomerOrder())->confirmReceipt((int) Session::id(), (int) $id)) {
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
                'Customer confirmed receipt of order ' . $order['order_reference']);
            $this->flash('success', 'Thank you for confirming. The order is now completed.');
        } else {
            $this->flash('error', 'Only a delivered home-delivery order can be confirmed.');
        }
        $this->redirect('/customer/orders/' . (int) $id);
    }

    /** Put the order's medicines back in the cart, skipping what cannot be bought. */
    public function reorder($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $customerId = (int) Session::id();
        $orders     = new CustomerOrder();
        if ($orders->find($customerId, (int) $id) === null) {
            $this->notFound();
        }

        // CustomerCart::add() refuses Inactive and out-of-stock medicines,
        // and quantities above stock, with a message we pass on.
        $cart    = new CustomerCart();
        $added   = 0;
        $skipped = [];
        foreach ($orders->items($customerId, (int) $id) as $item) {
            $error = $cart->add($customerId, (int) $item['medicine_id'], (int) $item['quantity']);
            if ($error === null) {
                $added++;
            } else {
                $skipped[] = $item['name'] . ' (' . $error . ')';
            }
        }

        if ($added > 0) {
            $this->flash('success', $added . ' medicine(s) added to your cart.');
        }
        if ($skipped) {
            $this->flash('error', 'Skipped: ' . implode('; ', $skipped));
        }
        $this->redirect('/customer/cart');
    }

    /* ------------------------------------------------------------------ */

    /** The order, its items and its progress line, or a 404. */
    private function orderData(int $orderId): array
    {
        $model      = new CustomerOrder();
        $customerId = (int) Session::id();
        $order      = $model->find($customerId, $orderId);

        if ($order === null) {
            $this->notFound();
        }

        return [
            'order'    => $order,
            'items'    => $model->items($customerId, $orderId),
            'progress' => CustomerOrder::progress($order),
        ];
    }
}
