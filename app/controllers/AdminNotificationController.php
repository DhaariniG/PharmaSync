<?php
/**
 * AdminNotificationController - the Admin's own notifications.
 *
 *   index()        GET  /admin/notifications?page=
 *   markRead()     POST /admin/notifications/{id}/read     (own rows only, else 404)
 *   markAllRead()  POST /admin/notifications/read-all
 */
class AdminNotificationController extends AdminBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $model   = new AdminNotification();
        $userId  = (int) Session::id();
        $perPage = AdminNotification::PER_PAGE;
        $total   = $model->countForUser($userId);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = $this->pageNumber($pages);

        $this->render('notifications/index', [
            'notifications' => $model->listForUser($userId, $perPage, ($page - 1) * $perPage),
            'total'         => $total,
            'page'          => $page,
            'pages'         => $pages,
            'per_page'      => $perPage,
            'page_title'    => 'Notifications',
            'active_page'   => 'notifications',
            'page_css'      => 'notifications.css',
        ]);
    }

    public function markRead($id): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->verifyCsrf();

        if (!(new AdminNotification())->markRead((int) Session::id(), (int) $id)) {
            $this->notFound();
        }
        header('Location: ' . $this->safeReferer('/admin/notifications'));
        exit;
    }

    public function markAllRead(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->verifyCsrf();

        $changed = (new AdminNotification())->markAllRead((int) Session::id());
        $this->flash('success', $changed > 0 ? 'All notifications marked as read.' : 'Nothing new to mark.');
        $this->redirect('/admin/notifications');
    }
}
