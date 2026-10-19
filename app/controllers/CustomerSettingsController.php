<?php
/**
 * CustomerSettingsController - only what customer_settings stores.
 *
 *   index()              GET  /customer/settings
 *   saveNotifications()  POST /customer/settings/notifications
 *
 * The switches decide whether Notification::sendToCustomer() sends order
 * and prescription messages. Name, email, phone and password are changed
 * on the Profile page (shared User model).
 */
class CustomerSettingsController extends Controller
{
    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $this->render('settings.index', [
            'settings' => (new CustomerSettings())->get((int) Session::id()),
        ]);
    }

    public function saveNotifications(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        // A checkbox that is off is simply not sent, so "not posted" = off.
        $changes = [];
        foreach (array_keys(CustomerSettings::NOTIFICATION_TYPES) as $key) {
            $changes[$key] = $this->input($key) ? 1 : 0;
        }
        (new CustomerSettings())->save((int) Session::id(), $changes);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Customer changed notification settings');

        $this->flash('success', 'Notification settings saved.');
        $this->redirect('/customer/settings');
    }
}
