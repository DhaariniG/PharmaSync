<?php
/**
 * PharmacistDeliveryIssue - every issue a Delivery Partner reported, for
 * the Pharmacist's read-only list (SPEC 7: Deliveries - Pharmacist "view
 * issues"). Rows are written by DeliveryPartnerDelivery::reportIssue();
 * nothing here changes them.
 *
 * Tables: delivery_issues -> deliveries -> online_orders -> users (customer),
 * and users again for the Delivery Partner who reported the issue.
 */
class PharmacistDeliveryIssue extends Model
{
    /** Rows per page. */
    public const PER_PAGE = 10;

    /** The joins every query needs. */
    private const FROM =
        ' FROM delivery_issues di
          JOIN deliveries d     ON d.delivery_id = di.delivery_id
          JOIN online_orders o  ON o.order_id = d.order_id
          JOIN users c          ON c.user_id = o.customer_id
          JOIN users partner    ON partner.user_id = di.reported_by';

    /**
     * WHERE + parameters for the filters. Shared by list() and count() so
     * the page count always matches the rows shown.
     * $filters keys: type, date_from, date_to (Y-m-d or '').
     */
    private function where(array $filters): array
    {
        $where  = [];
        $params = [];

        if ($filters['type'] !== '') {
            $where[] = 'di.issue_type = :type';
            $params['type'] = $filters['type'];
        }
        if ($filters['date_from'] !== '') {
            $where[] = 'di.reported_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to'] !== '') {
            $where[] = 'di.reported_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    /** One page of issues, newest first. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($filters);

        // LIMIT/OFFSET are cast to int, so gluing them into the SQL is safe.
        return $this->fetchAll(
            'SELECT di.delivery_issue_id, di.issue_type, di.description, di.reported_at,
                    d.delivery_id, d.status AS delivery_status,
                    o.order_id, o.order_reference, o.status AS order_status,
                    c.full_name AS customer_name, c.nic AS customer_nic, partner.full_name AS partner_name'
            . self::FROM . $where .
            ' ORDER BY di.reported_at DESC, di.delivery_issue_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->where($filters);

        return (int) $this->fetchValue('SELECT COUNT(*)' . self::FROM . $where, $params);
    }
}
