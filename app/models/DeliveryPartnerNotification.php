<?php
/**
 * DeliveryPartnerNotification - the logged-in Delivery Partner's
 * notifications (table notifications). Owner: Delivery Partner module.
 *
 * Rows are written by others (e.g. the Admin's "New delivery assigned").
 * Every read and "mark read" here has "user_id = :user" with the id from
 * the session, so a partner only ever sees and changes their own rows.
 */
class DeliveryPartnerNotification extends Model
{
    protected string $table = 'notifications';

    public const PER_PAGE = 10;

    public function listForUser(int $userId, int $limit, int $offset): array
    {
        return $this->fetchAll(
            'SELECT notification_id, title, message, is_read, created_at
               FROM notifications
              WHERE user_id = :user
              ORDER BY created_at DESC, notification_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            ['user' => $userId]
        );
    }

    public function countForUser(int $userId): int
    {
        return (int) $this->fetchValue('SELECT COUNT(*) FROM notifications WHERE user_id = :user', ['user' => $userId]);
    }

    /** The number on the bell in the top bar. */
    public function unreadCount(int $userId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user AND is_read = 0',
            ['user' => $userId]
        );
    }

    /** Mark one as read. False if it is not this user's. */
    public function markRead(int $userId, int $notificationId): bool
    {
        $mine = $this->fetchValue(
            'SELECT 1 FROM notifications WHERE notification_id = :id AND user_id = :user',
            ['id' => $notificationId, 'user' => $userId]
        );
        if ($mine === null) {
            return false;
        }
        $this->exec(
            'UPDATE notifications SET is_read = 1 WHERE notification_id = :id AND user_id = :user',
            ['id' => $notificationId, 'user' => $userId]
        );
        return true;
    }

    public function markAllRead(int $userId): int
    {
        return $this->exec(
            'UPDATE notifications SET is_read = 1 WHERE user_id = :user AND is_read = 0',
            ['user' => $userId]
        );
    }
}
