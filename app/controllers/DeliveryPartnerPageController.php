<?php
/**
 * Authenticated routes for the Delivery Partner UI prototype.
 * Only the Proposal-scope screens are allowed (SPEC decision 14).
 * They are still static; Step 6 wires them to the database.
 */
class DeliveryPartnerPageController extends Controller
{
    protected string $viewBase = 'deliveryPartner';

    public function show(string $page): void
    {
        $this->requireRole('Delivery_Partner');
        $allowed = ['deliveries', 'delivery-history', 'order-detail', 'profile', 'edit-profile'];
        if (!in_array($page, $allowed, true)) {
            http_response_code(404);
            $this->renderShared('errors/404');
            return;
        }
        $this->render($page . '/index', ['user' => $this->currentUser()]);
    }
}
