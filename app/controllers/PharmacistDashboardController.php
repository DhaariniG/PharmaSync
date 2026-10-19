<?php
/**
 * PharmacistDashboardController - the Pharmacist home screen.
 *
 *   index()  GET /pharmacist/dashboard
 *
 * Every number comes from PharmacistDashboard (the database). Each card
 * links to the screen that lists the same rows.
 */
class PharmacistDashboardController extends PharmacistBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $model = new PharmacistDashboard();

        $this->render('dashboard.index', [
            'pendingPrescriptions' => $model->pendingPrescriptions(),
            'orders'               => $model->ordersByStatus(),
            'salesToday'           => $model->counterSalesSince(date('Y-m-d')),
            'salesMonth'           => $model->counterSalesSince(date('Y-m-01')),
            'lowStock'             => $model->lowStockMedicines(),
            'recentOrders'         => $model->recentOrders(5),
            'page_title'           => 'Dashboard',
            'active_page'          => 'dashboard',
            'page_css'             => 'dashboard.css',
        ]);
    }
}
