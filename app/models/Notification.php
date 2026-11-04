<?php
/**
 * Notification - the ONE shared way to write an in-app message
 * (table notifications). Used by every module.
 *
 *   send($userId, $title, $message)          one person
 *   sendToRole($role, $title, $message)      every Active user with that role
 *   sendToCustomer($id, $setting, $t, $m)    a customer, unless they switched
 *                                            that kind off in Settings
 *
 * These only INSERT. They do not open a transaction, so the caller can
 * call them INSIDE its own transaction: the message then exists only if
 * the action itself was saved (a rollback removes both).
 *
 * Reading a person's notifications is done by each module's own screen
 * (CustomerNotification, InventoryNotification, ...), always scoped to
 * the logged-in user.
 */
class Notification extends Model
{
    protected string $table = 'notifications';

    /** notifications.title is VARCHAR(150). */
    private const TITLE_MAX = 150;

    /** Write one notification for one user, optionally about one medicine. */
    public function send(int $userId, string $title, string $message, ?int $medicineId = null): void
    {
        $this->insertRow([
            'user_id'     => $userId,
            'medicine_id' => $medicineId,
            'title'       => mb_substr($title, 0, self::TITLE_MAX),
            'message'     => $message,
        ]);
    }

    /**
     * Write the same notification for every ACTIVE user with this role,
     * e.g. all pharmacists. One INSERT ... SELECT, so it is a single
     * statement however many people get it. Returns how many were written.
     */
    public function sendToRole(string $role, string $title, string $message): int
    {
        return $this->exec(
            'INSERT INTO notifications (user_id, title, message)
             SELECT user_id, :title, :message
               FROM users
              WHERE role = :role AND status = :active',
            [
                'title'   => mb_substr($title, 0, self::TITLE_MAX),
                'message' => $message,
                'role'    => $role,
                'active'  => Status::USER_ACTIVE,
            ]
        );
    }

    /**
     * A message for a customer about their orders or prescriptions.
     * $setting is 'notify_orders' or 'notify_prescriptions'
     * (customer_settings). If the customer switched it off, nothing is
     * written. Returns true if a row was written.
     */
    public function sendToCustomer(int $customerId, string $setting, string $title, string $message, ?int $medicineId = null): bool
    {
        if (empty((new CustomerSettings())->get($customerId)[$setting])) {
            return false;
        }
        $this->send($customerId, $title, $message, $medicineId);
        return true;
    }
}
