<?php
/**
 * CustomerHomeController - the public landing page (Home).
 *
 * This is what someone sees when they type the site address. It is open to
 * guests. HomeController (the site root, '/') hands guests to index() here;
 * signed-in users go straight to their own dashboard instead.
 * Also reachable at /customer/home.
 *
 * Shows three lists from the database: top selling, popular, available.
 */
class CustomerHomeController extends Controller
{
    use CustomerGuestAccess;

    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->allowGuest();

        $medicineModel = new CustomerMedicine();

        // Guests have no cart, so their count is 0.
        $cartCount = $this->isGuest() ? 0 : (new CustomerCart())->count((int) Session::id());

        $this->renderBare('home.index', [
            'user'        => Session::user(),
            'categories'  => $medicineModel->categories(),
            'topSelling'  => $medicineModel->topSelling(4),
            'popular'     => $medicineModel->popular(4),
            'available'   => $medicineModel->available(4),
            'suggestions' => $medicineModel->suggestionList(),
            'cartCount'   => $cartCount,
            'flash'       => Session::takeFlash(),
        ]);
    }
}
