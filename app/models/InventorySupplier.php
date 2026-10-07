<?php
/**
 * InventorySupplier - the `suppliers` table. Owner: Inventory Manager.
 *
 * Suppliers are never deleted (batches, purchase orders and returns point
 * at them). They are set Inactive instead, which hides them from the
 * purchase order and batch dropdowns.
 */
class InventorySupplier extends Model
{
    protected string $table = 'suppliers';

    /** Rows per page on the Suppliers list. */
    public const PER_PAGE = 10;

    /** Column sizes from docs/SCHEMA.md, checked before saving. */
    public const MAX_LENGTHS = ['name' => 150, 'email' => 150, 'phone' => 20, 'address' => 255];

    /* ==================================================================
     * List
     * ================================================================== */

    /**
     * WHERE clause + parameters for the filters, shared by list() and count().
     * $filters keys: q (name, email or phone), status.
     */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['q'] ?? '') !== '') {
            // One placeholder per use: real prepared statements cannot reuse a name.
            $where[] = '(s.name LIKE :q1 OR s.email LIKE :q2 OR s.phone LIKE :q3)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
            $params['q3'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['status'])) {
            $where[] = 's.status = :status';
            $params['status'] = $filters['status'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /**
     * One page of suppliers. medicines = the names of the medicines this
     * supplier has delivered batches of, comma separated (or NULL).
     */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            "SELECT s.*,
                    (SELECT GROUP_CONCAT(DISTINCT m.name ORDER BY m.name SEPARATOR ', ')
                       FROM stock_batches b
                       JOIN medicines m ON m.medicine_id = b.medicine_id
                      WHERE b.supplier_id = s.supplier_id) AS medicines
               FROM suppliers s"
            . $where .
            ' ORDER BY s.name
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM suppliers s' . $where, $params);
    }

    /** Total / Active / Inactive numbers for the summary cards. */
    public function summary(): array
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = :active), 0)   AS active,
                    COALESCE(SUM(status = :inactive), 0) AS inactive
               FROM suppliers',
            ['active' => Status::SUPPLIER_ACTIVE, 'inactive' => Status::SUPPLIER_INACTIVE]
        );

        return ['total' => (int) $row['total'], 'active' => (int) $row['active'], 'inactive' => (int) $row['inactive']];
    }

    /* ==================================================================
     * Single supplier and dropdowns
     * ================================================================== */

    public function find(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM suppliers WHERE supplier_id = :id', ['id' => $id]);
    }

    /** id + name of every supplier (any status), for filter dropdowns. */
    public function options(): array
    {
        return $this->fetchAll('SELECT supplier_id, name, status FROM suppliers ORDER BY name');
    }

    /** Active suppliers with their contact details, for dropdowns. */
    public function activeOptions(): array
    {
        return $this->fetchAll(
            'SELECT supplier_id, name, email, phone, address
               FROM suppliers WHERE status = :status ORDER BY name',
            ['status' => Status::SUPPLIER_ACTIVE]
        );
    }

    /** True if this id is an Active supplier (so a forged id is rejected). */
    public function isActive(int $supplierId): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM suppliers WHERE supplier_id = :id AND status = :status',
            ['id' => $supplierId, 'status' => Status::SUPPLIER_ACTIVE]
        ) > 0;
    }

    /** True if another supplier already uses this name ($exceptId = the one being edited). */
    public function nameTaken(string $name, int $exceptId = 0): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM suppliers WHERE name = :name AND supplier_id <> :id',
            ['name' => $name, 'id' => $exceptId]
        ) > 0;
    }

    /* ==================================================================
     * Writes
     * ================================================================== */

    /** $data keys: name, email, phone, address, status. Returns the new id. */
    public function create(array $data): int
    {
        return $this->insertRow($data);
    }

    public function update(int $id, array $data): int
    {
        return $this->updateRow($id, $data, null, 'supplier_id');
    }

    /** Soft delete / undo: Active or Inactive. The row is never removed. */
    public function setStatus(int $id, string $status): int
    {
        return $this->exec(
            'UPDATE suppliers SET status = :status WHERE supplier_id = :id',
            ['status' => $status, 'id' => $id]
        );
    }
}
