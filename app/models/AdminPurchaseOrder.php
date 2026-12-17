<?php
/**
 * AdminPurchaseOrder - the Admin's decision on a purchase order.
 * Owner: Admin.
 *
 * Listing and reading purchase orders reuses InventoryPurchaseOrder (same
 * tables, no duplicated SQL). This model only does what the Admin is
 * allowed to do: approve or reject a Pending order. The Admin can never
 * create, edit or receive one.
 *
 * Each decision is ONE transaction: the purchase order row, a notification
 * for the Inventory Manager who raised it, and the audit log row.
 */
class AdminPurchaseOrder extends Model
{
    protected string $table = 'purchase_orders';

    /** Approve a Pending PO. Throws RuntimeException (message for the user) otherwise. */
    public function approve(int $purchaseId, int $adminId, string $adminName): void
    {
        $this->decide($purchaseId, $adminId, $adminName, Status::PO_APPROVED, null);
    }

    /** Reject a Pending PO with a reason. Throws RuntimeException otherwise. */
    public function reject(int $purchaseId, int $adminId, string $adminName, string $note): void
    {
        $this->decide($purchaseId, $adminId, $adminName, Status::PO_REJECTED, $note);
    }

    /** Shared by approve() and reject(). $note is only used when rejecting. */
    private function decide(int $purchaseId, int $adminId, string $adminName, string $newStatus, ?string $note): void
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            // Lock the row: two Admins clicking at once cannot both decide.
            $order = $this->fetchOne(
                'SELECT purchase_id, status, created_by FROM purchase_orders
                  WHERE purchase_id = :id FOR UPDATE',
                ['id' => $purchaseId]
            );

            $number = InventoryPurchaseOrder::number($purchaseId);

            if (!$order) {
                throw new RuntimeException('That purchase order does not exist.');
            }
            if ($order['status'] !== Status::PO_PENDING) {
                throw new RuntimeException($number . ' is already ' . $order['status'] . '. Only a Pending order can be approved or rejected.');
            }

            $this->exec(
                'UPDATE purchase_orders
                    SET status = :status, approved_by = :admin, approved_at = NOW(), rejection_note = :note
                  WHERE purchase_id = :id',
                ['status' => $newStatus, 'admin' => $adminId, 'note' => $note, 'id' => $purchaseId]
            );

            // Tell the Inventory Manager who raised it.
            if ($newStatus === Status::PO_APPROVED) {
                $title   = $number . ' approved';
                $message = $number . ' was approved by ' . $adminName . '. You can now receive the stock.';
                $action  = Status::ACTION_APPROVE;
            } else {
                $title   = $number . ' rejected';
                $message = $number . ' was rejected by ' . $adminName . ': ' . $note;
                $action  = Status::ACTION_REJECT;
            }

            $this->insertRow([
                'user_id' => $order['created_by'],
                'title'   => $title,
                'message' => $message,
            ], 'notifications');

            // Same connection, so the audit row is part of this transaction.
            (new AuditLog())->record($action, Status::MODULE_INVENTORY,
                ($newStatus === Status::PO_APPROVED ? 'Approved ' : 'Rejected ') . 'purchase order ' . $number
                . ($note !== null ? '. Note: ' . $note : ''));

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
