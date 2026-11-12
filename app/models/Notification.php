<?php
/**
 * Notification - the ONE shared way to write an in-app message
 * (table notifications). Used by every module.
 *
 *   send($userId, $title, $message)          one person (optional medicine id and link)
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

    /**
     * Write one notification for one user, optionally about one medicine,
     * optionally with a link: a path inside the site such as
     * '/customer/prescription/status/109' (migration 018). Both default to
     * null, so every older caller works unchanged.
     */
    public function send(int $userId, string $title, string $message, ?int $medicineId = null, ?string $link = null): void
    {
        $this->insertRow([
            'user_id'     => $userId,
            'medicine_id' => $medicineId,
            'link'        => $link,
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
              WHERE role = :role AND status = :active
                AND is_walk_in = 0',   // the Walk-in row is not a person (NIC change, D4)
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
     * written. Returns true if a row was written. $link: see send().
     */
    public function sendToCustomer(int $customerId, string $setting, string $title, string $message, ?int $medicineId = null, ?string $link = null): bool
    {
        if (empty((new CustomerSettings())->get($customerId)[$setting])) {
            return false;
        }
        $this->send($customerId, $title, $message, $medicineId, $link);
        return true;
    }
}
