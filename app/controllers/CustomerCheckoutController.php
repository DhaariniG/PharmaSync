<?php
/**
 * CustomerCheckoutController - turn the cart into an order.
 *
 *   index()       GET  /customer/checkout              the checkout page
 *   placeOrder()  POST /customer/checkout/place-order  validate + CustomerOrder::place()
 *   addAddress()  POST /customer/checkout/add-address  save a new address (CustomerAddress model)
 *
 * The controller only checks the form (who, how, where) against the
 * customer's OWN family members and addresses. Every business rule
 * (stock, Active, prescription) is checked again inside
 * CustomerOrder::place(), in one transaction.
 *
 * Payment: cash (on delivery / at pickup) or online with PayHere sandbox
 * (SPEC decision 7, Step 7A). An online order is created exactly like a
 * cash one, then the customer is sent to CustomerPaymentController::pay().
 * No delivery fee.
 */
class CustomerCheckoutController extends Controller
{
    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $cart       = new CustomerCart();
        $customerId = (int) Session::id();
        $lines      = $cart->lines($customerId);

        if (empty($lines)) {
            $this->flash('error', 'Your cart is empty. Add medicines before checking out.');
            $this->redirect('/customer/cart');
        }

        // The cart lines that need a prescription (shown by name).
        $rxNames = [];
        foreach ($lines as $line) {
            if ((int) $line['medicine']['requires_prescription'] === 1) {
                $rxNames[] = $line['medicine']['name'];
            }
        }

        $rxModel    = new CustomerPrescription();
        $members    = (new CustomerFamilyMember())->forUser($customerId);
        $old        = Session::takeOld();
        $remembered = (int) ($_SESSION[CustomerPrescription::CHECKOUT_SESSION_KEY] ?? 0);

        // Who the order is for decides which prescriptions can be used.
        $member   = $this->chosenMember($customerId, $members, $old, $remembered);
        $memberId = $member['relationship'] === Status::RELATIONSHIP_SELF ? null : (int) $member['id'];

        // That person's usable prescriptions, how each covers the cart,
        // and which one to pre-select (the customer's own choice first).
        $plan = null;
        if ($rxNames) {
            $preferred = (int) ($old['prescription_id'] ?? 0);
            if ($preferred === 0) {
                $preferred = $remembered;
            }
            $plan = $rxModel->checkoutPlan($customerId, $memberId, $lines, $preferred);
        }
        $usable = $plan['prescriptions'] ?? [];

        $this->render('checkout.index', [
            'pickupSlots'    => (new PickupBooking())->slots(),
            'lines'          => $lines,
            'totals'         => $cart->totals($customerId),
            'problems'       => $cart->problems($customerId),
            'rxNames'        => $rxNames,
            'prescriptions'  => $usable,
            'coverage'       => $rxModel->coverage($customerId, array_column($usable, 'prescription_id')),
            'plan'           => $plan,
            'members'        => $members,
            'selectedMember' => (int) $member['id'],
            'addresses'      => (new CustomerAddress())->forUser($customerId),
            'onlineReady'    => PayHere::isConfigured(PayHere::config()),
            // PayHere needs the customer's email (decision C3); email is optional.
            'hasEmail'       => (new User())->hasEmail($customerId),
            'old'            => $old,
        ]);
    }

    /**
     * The family member the checkout page is for, in this order:
     * ?member_id= in the URL (the customer changed the person), the choice
     * kept after an error, the person of the prescription the customer
     * came from ("Order these medicines"), otherwise the account holder.
     * Only THIS customer's members are accepted.
     */
    private function chosenMember(int $customerId, array $members, array $old, int $rememberedRx): array
    {
        $wantedId = (int) $this->input('member_id', $old['member_id'] ?? 0);

        if ($wantedId === 0 && $rememberedRx > 0) {
            $prescription = (new CustomerPrescription())->find($customerId, $rememberedRx);
            if ($prescription !== null && CustomerPrescription::personKey($prescription) !== null) {
                $wantedId = CustomerPrescription::personKey($prescription);
            }
        }

        foreach ($members as $member) {
            if ((int) $member['id'] === $wantedId) {
                return $member;
            }
        }
        return $members[0];   // forUser() lists the account holder ('Self') first
    }

    public function placeOrder(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $customerId = (int) Session::id();

        // Keep the choices, so an error does not make the customer start again.
        Session::keepOld([
            'member_id'       => (string) $this->input('member_id', ''),
            'delivery_method' => (string) $this->input('delivery_method', ''),
            'address_id'      => (string) $this->input('address_id', ''),
            'prescription_id' => (string) $this->input('prescription_id', ''),
            'payment_method'  => (string) $this->input('payment_method', ''),
            'pickup_slot'     => (string) $this->input('pickup_slot', ''),
        ]);

        // Who the order is for: one of THIS customer's family members.
        $member = (new CustomerFamilyMember())->find($customerId, (int) $this->input('member_id'));
        if ($member === null) {
            $this->back('Please choose who this order is for.');
        }
        $memberId = $member['relationship'] === Status::RELATIONSHIP_SELF ? null : (int) $member['id'];

        // Pickup or Delivery.
        $method = (string) $this->input('delivery_method');
        if (!in_array($method, Status::DELIVERY_METHODS, true)) {
            $this->back('Please choose store pickup or home delivery.');
        }

        // Delivery needs one of THIS customer's saved addresses. The order
        // keeps a text copy, so old orders still show where they went.
        $addressText = null;
        if ($method === Status::METHOD_DELIVERY) {
            $address = (new CustomerAddress())->find($customerId, (int) $this->input('address_id'));
            if ($address === null) {
                $this->back('Please choose a delivery address, or add one.');
            }
            $addressText = $this->addressText($address);
        }

        // How to pay: cash, or online (only when PayHere is configured).
        $paymentMethod = (string) $this->input('payment_method', Status::PAY_CASH);
        if (!in_array($paymentMethod, CustomerOrder::CHECKOUT_PAYMENT_METHODS, true)) {
            $this->back('Please choose how you will pay.');
        }
        if ($paymentMethod === Status::PAY_ONLINE_GATEWAY && !PayHere::isConfigured(PayHere::config())) {
            $this->back('Online payment is not configured. Please choose Cash on Delivery.');
        }
        // Checked here too, not only by the disabled radio button: a crafted
        // POST must not start an online payment without an email (C3).
        if ($paymentMethod === Status::PAY_ONLINE_GATEWAY && !(new User())->hasEmail($customerId)) {
            $this->back(CustomerPayment::NEED_EMAIL);
        }

        try {
            $orderId = (new CustomerOrder())->place($customerId, [
                'member_id'       => $memberId,
                'method'          => $method,
                'pickup_slot'     => (string) $this->input('pickup_slot', ''),
                'address'         => $addressText,
                'prescription_id' => (int) $this->input('prescription_id', 0),
                'payment_method'  => $paymentMethod,
            ]);
        } catch (RuntimeException $e) {
            $this->back($e->getMessage());
        }

        Session::takeOld();   // success: forget the saved choices
        unset($_SESSION[CustomerPrescription::CHECKOUT_SESSION_KEY]);
        $isOnline = $paymentMethod === Status::PAY_ONLINE_GATEWAY;
        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_ORDER,
            'Placed order ' . CustomerOrder::reference($orderId) . ' (' . $method . ', ' . ($isOnline ? 'PayHere' : 'cash') . ')');

        if ($isOnline) {
            // The order exists now (Pending_review, payment Pending); pay it on PayHere.
            $this->redirect('/customer/payhere/pay/' . $orderId);
        }
        $this->flash('success', 'Thank you! Your order has been placed.');
        $this->redirect('/customer/order/confirmation/' . $orderId);
    }

    /** Add a delivery address from the checkout page and come back. */
    public function addAddress(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $address = (new CustomerAddress())->create((int) Session::id(), [
            'label'    => $this->text('label'),
            'line1'    => $this->text('line1'),
            'city'     => $this->text('city'),
            'postcode' => $this->text('postcode'),
            'phone'    => $this->text('phone'),
        ]);

        if ($address === null) {
            $this->flash('error', 'Please enter the street address and the city.');
        } else {
            (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_USER_MANAGEMENT,
                'Added a delivery address at checkout');
            $this->flash('success', 'Address saved. It is now selected below.');
            Session::keepOld(['delivery_method' => Status::METHOD_DELIVERY, 'address_id' => (string) $address['id']]);
        }

        $this->redirect('/customer/checkout');
    }

    /* ------------------------------------------------------------------ */

    /** "12 Galle Road, Colombo 00300 (Tel: 0771234567)" */
    private function addressText(array $address): string
    {
        $text = $address['line1'] . ', ' . $address['city'];
        if ($address['postcode'] !== '') {
            $text .= ' ' . $address['postcode'];
        }
        if ($address['phone'] !== '') {
            $text .= ' (Tel: ' . $address['phone'] . ')';
        }
        return mb_substr($text, 0, 255);   // online_orders.delivery_address is VARCHAR(255)
    }

    /** Back to checkout with an error message. */
    private function back(string $message): void
    {
        $this->flash('error', $message);
        $this->redirect('/customer/checkout');
    }
}
