<?php
/**
 * InventoryManagerBaseController - the parent of every Inventory Manager
 * controller.
 *
 * WHY: the topbar on every Inventory Manager page shows the number of
 * unread notifications. Instead of every action passing that number, this
 * class adds it once, in render(). Views stay display-only: the topbar just
 * prints $unread_notifications. The same goes for $near_expiry_days.
 */
class InventoryManagerBaseController extends Controller
{
    protected string $viewBase = 'InventoryManager';

    protected function render(string $view, array $data = [], ?string $base = null): void
    {
        $userId = Session::id();
        $data['unread_notifications'] = $userId ? (new InventoryNotification())->unreadCount($userId) : 0;

        // The near-expiry window is an Admin setting (system_settings), so
        // every label such as "Expiring in 30 Days" prints the live value.
        $data['near_expiry_days'] = (new SystemSetting())->nearExpiryDays();

        parent::render($view, $data, $base);
    }
}
