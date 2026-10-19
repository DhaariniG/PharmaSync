<?php
/**
 * CustomerStockRequestController - "Notify me when available".
 *
 *   store()  POST /customer/stock-request
 *
 * The one-Pending-request rule is checked in CustomerStockRequest, so it
 * holds even if someone posts the form twice.
 */
class CustomerStockRequestController extends Controller
{
    use CustomerGuestAccess;

    protected string $viewBase = 'customer';

    public function store(): void
    {
        $this->verifyCsrf();

        $medicineId  = (int) $this->input('medicine_id');
        $productPage = '/customer/product/' . $medicineId;

        // Guests log in first and come back to the product page.
        if ($this->isGuest()) {
            $this->sendGuestToLogin($productPage, 'Please log in so we can notify you.');
        }

        $this->requireRole(Status::ROLE_CUSTOMER);

        $result = (new CustomerStockRequest())->request((int) Session::id(), $medicineId);

        if ($result === CustomerStockRequest::CREATED) {
            $this->flash('success', 'Thank you. We will notify you when it is back in stock.');
        } elseif ($result === CustomerStockRequest::ALREADY_EXISTS) {
            $this->flash('error', 'Request already submitted. We will notify you when it is back in stock.');
        } elseif ($result === CustomerStockRequest::IN_STOCK) {
            $this->flash('error', 'Good news: this medicine is in stock now, so you can add it to your cart.');
        } else {
            $this->flash('error', 'That medicine could not be found.');
            $this->redirect('/customer/catalog');
        }

        $this->redirect($productPage);
    }
}
