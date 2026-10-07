<?php
/**
 * InventoryNotification - the `notifications` table, for the signed-in
 * Inventory Manager. Owner: Inventory Manager.
 *
 * (Named with the module prefix because "Notification" is already the
 * customer module's model.)
 *
 * This module only READS notifications and marks them read. Rows are
 * created by other modules, e.g. when the Admin approves or rejects a
 * purchase order, or a customer asks for an out-of-stock medicine.
 *
 * Every query is limited to one user_id, so a user can only ever see or
 * change their own notifications.
 */
class InventoryNotification extends Model
{
    protected string $table = 'notifications';

    /** Rows per page. */
    public const PER_PAGE = 10;

    /** One page of a user's notifications, newest first. */
    public function forUser(int $userId, int $limit, int $offset): array
    {
        return $this->fetchAll(
            'SELECT n.*, m.name AS medicine_name
               FROM notifications n
          LEFT JOIN medicines m ON m.medicine_id = n.medicine_id
              WHERE n.user_id = :user_id
              ORDER BY n.created_at DESC, n.notification_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            ['user_id' => $userId]
        );
    }

    public function countForUser(int $userId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id',
            ['user_id' => $userId]
        );
    }

    /** The number on the topbar bell. */
    public function unreadCount(int $userId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0',
            ['user_id' => $userId]
        );
    }

    /** Mark one notification read - only if it belongs to this user. */
    public function markRead(int $notificationId, int $userId): bool
    {
        return $this->exec(
            'UPDATE notifications SET is_read = 1
              WHERE notification_id = :id AND user_id = :user_id',
            ['id' => $notificationId, 'user_id' => $userId]
        ) > 0;
    }

    /** Mark every notification of this user read. Returns how many changed. */
    public function markAllRead(int $userId): int
    {
        return $this->exec(
            'UPDATE notifications SET is_read = 1 WHERE user_id = :user_id AND is_read = 0',
            ['user_id' => $userId]
        );
    }
}
