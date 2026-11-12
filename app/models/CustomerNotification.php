<?php
/**
 * CustomerNotification - the customer's in-app messages (table
 * notifications). Owner: Customer module.
 *
 * SECURITY RULE: every read and every "mark read" has
 * "user_id = :user" in its WHERE, with the id from the session, so one
 * customer can never see or change another customer's notifications.
 *
 * Who writes rows:
 *   - this module: order placed, order cancelled, prescription uploaded
 *     (through the shared Notification::sendToCustomer(), inside the
 *     same transaction as the action)
 *   - Inventory Manager: "Back in stock" when a stock request is resolved
 *     (InventoryStockRequest::resolve)
 *   - later steps (Pharmacist, Delivery): see docs/modules/Customer.md
 */
class CustomerNotification extends Model
{
    protected string $table = 'notifications';

    /** Notifications per page. */
    public const PER_PAGE = 10;

    /* ==================================================================
     * Reading (always the logged-in user's own)
     * ================================================================== */

    /** One page, newest first. */
    public function listForUser(int $userId, int $limit, int $offset): array
    {
        return $this->fetchAll(
            'SELECT notification_id, medicine_id, link, title, message, is_read, created_at
               FROM notifications
              WHERE user_id = :user
              ORDER BY created_at DESC, notification_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            ['user' => $userId]
        );
    }

    public function countForUser(int $userId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user',
            ['user' => $userId]
        );
    }

    /** The number on the bell in the header. */
    public function unreadCount(int $userId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user AND is_read = 0',
            ['user' => $userId]
        );
    }

    /* ==================================================================
     * Marking as read
     * ================================================================== */

    /** Mark one as read. False if it is not this user's (or does not exist). */
    public function markRead(int $userId, int $notificationId): bool
    {
        // rowCount is 0 when it was already read too, so check ownership first.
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

    /** Mark every unread one as read. Returns how many changed. */
    public function markAllRead(int $userId): int
    {
        return $this->exec(
            'UPDATE notifications SET is_read = 1 WHERE user_id = :user AND is_read = 0',
            ['user' => $userId]
        );
    }
}
