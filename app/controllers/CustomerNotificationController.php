<?php
/**
 * CustomerNotificationController - the customer's notifications.
 *
 *   index()        GET  /customer/notifications?page=       newest first, 10 per page
 *   markRead()     POST /customer/notifications/read/{id}   one, only if it is mine
 *   markAllRead()  POST /customer/notifications/read-all    all of mine
 *
 * The id comes from the URL, but CustomerNotification checks it against
 * the logged-in user, so nobody can mark someone else's.
 */
class CustomerNotificationController extends Controller
{
    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $model  = new CustomerNotification();
        $userId = (int) Session::id();

        $total = $model->countForUser($userId);
        $pages = max(1, (int) ceil($total / CustomerNotification::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('notification.index', [
            'notifications' => $model->listForUser($userId, CustomerNotification::PER_PAGE, ($page - 1) * CustomerNotification::PER_PAGE),
            'page'          => $page,
            'pages'         => $pages,
            'total'         => $total,
            'unread'        => $model->unreadCount($userId),
        ]);
    }

    public function markRead($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        if (!(new CustomerNotification())->markRead((int) Session::id(), (int) $id)) {
            $this->notFound();
        }

        header('Location: ' . $this->safeReferer('/customer/notifications'));
        exit;
    }

    public function markAllRead(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $changed = (new CustomerNotification())->markAllRead((int) Session::id());

        $this->flash('success', $changed > 0 ? 'All notifications marked as read.' : 'Nothing new to mark.');
        $this->redirect('/customer/notifications');
    }
}
