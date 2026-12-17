<?php
/**
 * DeliveryPartnerBaseController - parent of every Delivery Partner controller.
 *
 * The top bar shows the number of unread notifications on every page, so
 * render() adds it once here. Views stay display-only: the top bar just
 * prints $unread_notifications. Same idea as PharmacistBaseController.
 */
class DeliveryPartnerBaseController extends Controller
{
    protected string $viewBase = 'deliveryPartner';

    protected function render(string $view, array $data = [], ?string $base = null): void
    {
        $userId = Session::id();
        $data['unread_notifications'] = $userId ? (new DeliveryPartnerNotification())->unreadCount($userId) : 0;

        parent::render($view, $data, $base);
    }
}
