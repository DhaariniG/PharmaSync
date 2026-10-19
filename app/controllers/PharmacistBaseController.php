<?php
/**
 * PharmacistBaseController - the parent of every Pharmacist controller.
 *
 * WHY: the top bar on every Pharmacist page shows the number of unread
 * notifications. Instead of every action passing that number, this class
 * adds it once, in render(). Views stay display-only: the top bar just
 * prints $unread_notifications. (Same idea as InventoryManagerBaseController.)
 */
class PharmacistBaseController extends Controller
{
    protected string $viewBase = 'pharmacist';

    protected function render(string $view, array $data = [], ?string $base = null): void
    {
        $userId = Session::id();
        $data['unread_notifications'] = $userId ? (new PharmacistNotification())->unreadCount($userId) : 0;

        parent::render($view, $data, $base);
    }
}
