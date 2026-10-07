<?php
/**
 * InventoryManagerNotificationController - the signed-in user's notifications.
 *
 *   index()           list (newest first, 10 per page) + live alert counts
 *   markRead($id)     POST: mark one read
 *   markAllRead()     POST: mark all read
 *
 * This screen never creates notifications. Other modules add rows (for
 * example when the Admin approves or rejects a purchase order).
 */
class InventoryManagerNotificationController extends InventoryManagerBaseController
{
    /** GET /InventoryManager/notifications?page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();

        $userId  = (int) Session::id();
        $model   = new InventoryNotification();
        $perPage = InventoryNotification::PER_PAGE;
        $total   = $model->countForUser($userId);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('notifications/index', [
            'notifications' => $model->forUser($userId, $perPage, ($page - 1) * $perPage),
            'unread'        => $model->unreadCount($userId),
            'alerts'        => [
                'low_stock'   => (new InventoryMedicine())->countLowStock(),
                'near_expiry' => (new InventoryBatch())->countExpiringSoon(),
                'requests'    => (new InventoryStockRequest())->count(['status' => Status::REQUEST_PENDING]),
            ],
            'filters'       => [],
            'total'         => $total,
            'page'          => $page,
            'pages'         => $pages,
            'per_page'      => $perPage,
            'page_title'    => 'Notifications',
            'active_page'   => 'notifications',
            'page_css'      => 'notifications.css',
        ]);
    }

    /** POST /InventoryManager/notifications/{id}/read */
    public function markRead(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        // The model only touches rows of the signed-in user.
        (new InventoryNotification())->markRead((int) $id, (int) Session::id());

        header('Location: ' . $this->safeReferer('/InventoryManager/notifications'));
        exit;
    }

    /** POST /InventoryManager/notifications/read-all */
    public function markAllRead(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $changed = (new InventoryNotification())->markAllRead((int) Session::id());

        $this->flash('success', $changed > 0 ? 'All notifications marked as read.' : 'There were no unread notifications.');
        header('Location: ' . $this->safeReferer('/InventoryManager/notifications'));
        exit;
    }
}
