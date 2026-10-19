<?php
/**
 * DeliveryPartnerNotificationController - the partner's own notifications.
 *
 *   index()        GET  /deliveryPartner/notifications?page=
 *   markRead()     POST /deliveryPartner/notifications/{id}/read     (own rows only, else 404)
 *   markAllRead()  POST /deliveryPartner/notifications/read-all
 */
class DeliveryPartnerNotificationController extends DeliveryPartnerBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $model  = new DeliveryPartnerNotification();
        $userId = (int) Session::id();
        $total  = $model->countForUser($userId);
        $pages  = max(1, (int) ceil($total / DeliveryPartnerNotification::PER_PAGE));
        $page   = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('notifications.index', [
            'notifications' => $model->listForUser($userId, DeliveryPartnerNotification::PER_PAGE, ($page - 1) * DeliveryPartnerNotification::PER_PAGE),
            'page'          => $page,
            'pages'         => $pages,
            'total'         => $total,
            'page_title'    => 'Notifications',
            'active_page'   => 'notifications',
        ]);
    }

    public function markRead($id): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
        $this->verifyCsrf();

        if (!(new DeliveryPartnerNotification())->markRead((int) Session::id(), (int) $id)) {
            $this->notFound();
        }
        header('Location: ' . $this->safeReferer('/deliveryPartner/notifications'));
        exit;
    }

    public function markAllRead(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
        $this->verifyCsrf();

        $changed = (new DeliveryPartnerNotification())->markAllRead((int) Session::id());
        $this->flash('success', $changed > 0 ? 'All notifications marked as read.' : 'Nothing new to mark.');
        $this->redirect('/deliveryPartner/notifications');
    }
}
