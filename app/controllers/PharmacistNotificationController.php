<?php
/**
 * PharmacistNotificationController - the pharmacist's own notifications.
 *
 *   index()        GET  /pharmacist/notifications?page=
 *   markRead()     POST /pharmacist/notifications/{id}/read     (own rows only, else 404)
 *   markAllRead()  POST /pharmacist/notifications/read-all
 *
 * Above the list: live counts of what needs attention (PharmacistDashboard).
 */
class PharmacistNotificationController extends PharmacistBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $model  = new PharmacistNotification();
        $userId = (int) Session::id();
        $total  = $model->countForUser($userId);
        $pages  = max(1, (int) ceil($total / PharmacistNotification::PER_PAGE));
        $page   = min(max(1, (int) $this->input('page', 1)), $pages);
        $counts = new PharmacistDashboard();

        $this->render('notifications.index', [
            'notifications'        => $model->listForUser($userId, PharmacistNotification::PER_PAGE, ($page - 1) * PharmacistNotification::PER_PAGE),
            'page'                 => $page,
            'pages'                => $pages,
            'total'                => $total,
            'pendingPrescriptions' => $counts->pendingPrescriptions(),
            'orders'               => $counts->ordersByStatus(),
            'page_title'           => 'Notifications',
            'active_page'          => 'notifications',
            'page_css'             => 'notification.css',
        ]);
    }

    public function markRead($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        if (!(new PharmacistNotification())->markRead((int) Session::id(), (int) $id)) {
            $this->notFound();
        }
        header('Location: ' . $this->safeReferer('/pharmacist/notifications'));
        exit;
    }

    public function markAllRead(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $changed = (new PharmacistNotification())->markAllRead((int) Session::id());
        $this->flash('success', $changed > 0 ? 'All notifications marked as read.' : 'Nothing new to mark.');
        $this->redirect('/pharmacist/notifications');
    }
}
