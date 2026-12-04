<?php
/**
 * CustomerCartController - the shopping cart (CustomerCart model).
 *
 *   index()   GET  /customer/cart          the cart page
 *   add()     POST /customer/cart/add      add a medicine (merges quantities)
 *   resume()  GET  /customer/cart/resume   finish a guest's "Add to cart" after login
 *   update()  POST /customer/cart/update   change a line's quantity
 *   remove()  POST /customer/cart/remove   remove one line
 *   clear()   POST /customer/cart/clear    empty the cart
 *
 * Only a signed-in Customer has a cart. Every quantity is checked against
 * the sellable stock in the model, never trusted from the page.
 */
class CustomerCartController extends Controller
{
    use CustomerGuestAccess;

    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $cart       = new CustomerCart();
        $customerId = (int) Session::id();
        $lines      = $cart->lines($customerId);
        $totals     = $cart->totals($customerId);

        $this->render('cart.index', [
            'offers'     => (new PromoCode())->availableOffers(),
            'lines'      => $lines,
            'subtotal'   => $totals['subtotal'],
            'tax'        => $totals['tax'],
            'discount'   => $totals['discount'],
            'promoCode'  => $totals['promo_code'],
            'invalidPromo' => $totals['invalid_promo'],
            'cartTotal'  => $totals['total'],
            'hasRxItem'  => $cart->hasRxItem($customerId),
            // [medicine_id => usable prescription that covers it, or null]
            'rxCoverage' => (new CustomerPrescription())->cartCoverage($customerId, $cart->rxLines($customerId)),
        ]);
    }

    public function applyPromo(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);
        $code = strtoupper(trim((string) $this->input('promo_code', '')));
        $error = (new CustomerCart())->applyPromo((int) Session::id(), $code);
        $this->flash($error === null ? 'success' : 'error',
            $error ?? ($code === '' ? 'Promo code removed.' : 'Promo code applied.'));
        $this->redirect('/customer/cart');
    }

    public function add(): void
    {
        $this->verifyCsrf();

        $medicineId = (int) $this->input('medicine_id');
        $quantity   = (int) $this->input('quantity', 1);

        // A guest must log in first. Remember what they wanted and where
        // they were; resume() finishes the add once they are logged in.
        if ($this->isGuest()) {
            $_SESSION['pending_cart_add'] = [
                'medicine_id' => $medicineId,
                'quantity'    => $quantity,
                'back'        => $this->safeReferer('/customer/catalog'),
            ];
            $this->sendGuestToLogin('/customer/cart/resume', 'Please log in to add medicines to your cart.');
        }

        $this->requireRole(Status::ROLE_CUSTOMER);

        $this->addAndFlash($medicineId, $quantity);

        // Back to the page the form was on (same-site paths only).
        header('Location: ' . $this->safeReferer('/customer/cart'));
        exit;
    }

    /** After login: add what the guest asked for, then go back to that page. */
    public function resume(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $pending = $_SESSION['pending_cart_add'] ?? null;
        unset($_SESSION['pending_cart_add']);

        if (!is_array($pending)) {
            $this->redirect('/customer/cart');
        }

        $this->addAndFlash((int) $pending['medicine_id'], (int) $pending['quantity']);

        // 'back' came from safeReferer(), so it is always a page on this site.
        header('Location: ' . $pending['back']);
        exit;
    }

    public function update(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $error = (new CustomerCart())->setQuantity(
            (int) Session::id(),
            (int) $this->input('medicine_id'),
            (int) $this->input('quantity')
        );

        if ($error !== null) {
            $this->flash('error', $error);
        } else {
            $this->flash('success', 'Cart updated.');
        }
        $this->redirect('/customer/cart');
    }

    public function remove(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        (new CustomerCart())->remove((int) Session::id(), (int) $this->input('medicine_id'));

        $this->flash('success', 'Item removed from your cart.');
        $this->redirect('/customer/cart');
    }

    public function clear(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        (new CustomerCart())->clear((int) Session::id());

        $this->flash('success', 'Your cart is now empty.');
        $this->redirect('/customer/cart');
    }

    /** Add to the signed-in customer's cart and set the flash message. */
    private function addAndFlash(int $medicineId, int $quantity): void
    {
        $error = (new CustomerCart())->add((int) Session::id(), $medicineId, $quantity);

        if ($error !== null) {
            $this->flash('error', $error);
        } else {
            $this->flash('success', 'Added to your cart.');
        }
    }
}
