<?php
/**
 * CustomerDashboardController - the customer's home page after login.
 *
 *   index()  GET /customer/dashboard
 *
 * Everything on it comes from the database: active orders and pending
 * prescriptions (counts), the 3 newest orders and prescriptions, the
 * categories and the popular medicines.
 */
class CustomerDashboardController extends Controller
{
    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $customerId    = (int) Session::id();
        $orders        = new CustomerOrder();
        $prescriptions = new CustomerPrescription();
        $medicines     = new CustomerMedicine();

        $this->render('dashboard.index', [
            'offers'              => (new PromoCode())->availableOffers(),
            'expiringPrescriptions' => $prescriptions->expiringSoon($customerId),
            'user'                => $this->currentUser(),
            'activeOrders'        => $orders->countActive($customerId),
            'pendingPrescriptions'=> $prescriptions->countPending($customerId),
            'recentOrders'        => $orders->recent($customerId, 3),
            'recentPrescriptions' => $prescriptions->recent($customerId, 3),
            'categories'          => $medicines->categories(),
            'popular'             => $medicines->popular(4),
        ]);
    }
}
