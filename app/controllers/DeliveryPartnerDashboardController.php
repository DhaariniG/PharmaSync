<?php
/**
 * DeliveryPartnerDashboardController - the partner's start page.
 *
 *   index()  GET /deliveryPartner/dashboard
 *            counts of MY deliveries by status + my next 5 active ones.
 */
class DeliveryPartnerDashboardController extends DeliveryPartnerBaseController
{
    /** How many upcoming deliveries the dashboard lists. */
    private const NEXT_LIMIT = 5;

    public function index(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $partnerId = (int) Session::id();
        $model     = new DeliveryPartnerDelivery();

        $this->render('dashboard.index', [
            'counts'         => $model->countsByStatus($partnerId),
            'deliveredToday' => $model->deliveredToday($partnerId),
            'next'           => $model->nextActive($partnerId, self::NEXT_LIMIT),
            'page_title'     => 'Dashboard',
            'active_page'    => 'dashboard',
        ]);
    }
}
