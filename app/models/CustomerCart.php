<?php
/**
 * CustomerCart - the customer's shopping cart. Owner: Customer module.
 *
 * Tables: carts (one row per customer, UNIQUE customer_id) and
 *         cart_items (one row per medicine in the cart, UNIQUE cart_id +
 *         medicine_id, so adding the same medicine again merges the
 *         quantities into the one row).
 *
 * The cart stores only medicine + quantity. Prices and stock are read
 * fresh every time, so the cart page always shows today's price
 * (medicines.unit_price) and today's sellable stock.
 *
 * The server never trusts a quantity from the page: add() and
 * setQuantity() check it against the sellable stock every time.
 */
class CustomerCart extends Model
{
    protected string $table = 'carts';

    /* ==================================================================
     * The cart row
     * ================================================================== */

    /** The customer's cart_id, or null if they have no cart yet. */
    private function cartId(int $customerId): ?int
    {
        $id = $this->fetchValue(
            'SELECT cart_id FROM carts WHERE customer_id = :customer',
            ['customer' => $customerId]
        );
        return $id === null ? null : (int) $id;
    }

    /** The customer's cart_id, creating their (one) cart the first time. */
    private function cartIdOrCreate(int $customerId): int
    {
        $id = $this->cartId($customerId);
        if ($id !== null) {
            return $id;
        }
        return $this->insertRow(['customer_id' => $customerId]);
    }

    /** Remember when the cart last changed. */
    private function touch(int $cartId): void
    {
        $this->exec('UPDATE carts SET updated_at = NOW() WHERE cart_id = :cart', ['cart' => $cartId]);
    }

    /* ==================================================================
     * Reading the cart
     * ================================================================== */

    /**
     * Every line in the cart, oldest first. Each line:
     *   'medicine'   the medicine row (schema names + category_name + stock)
     *   'quantity'   packs in the cart
     *   'line_total' quantity x current unit_price
     *   'problem'    a warning to show on the line, or null
     * Inactive medicines are kept in the list (with a warning) so the
     * customer can see what happened and remove them.
     */
    public function lines(int $customerId): array
    {
        $rows = $this->fetchAll(
            'SELECT ci.quantity, m.medicine_id, m.category_id, m.name, m.generic_name,
                    m.unit_price, m.requires_prescription, m.image, m.status,
                    c.category_name, ' . CustomerMedicine::STOCK_SQL . ' AS stock
               FROM carts ct
               JOIN cart_items ci          ON ci.cart_id = ct.cart_id
               JOIN medicines m            ON m.medicine_id = ci.medicine_id
               JOIN medicine_categories c  ON c.category_id = m.category_id
              WHERE ct.customer_id = :customer
              ORDER BY ci.added_at, ci.cart_item_id',
            ['customer' => $customerId]
        );

        $lines = [];
        foreach ($rows as $row) {
            $quantity = (int) $row['quantity'];
            $lines[] = [
                'medicine'   => $row,
                'quantity'   => $quantity,
                'line_total' => round($quantity * (float) $row['unit_price'], 2),
                'problem'    => $this->problemFor($row, $quantity),
            ];
        }
        return $lines;
    }

    /**
     * Why this line cannot be bought as it is, or null if it is fine.
     * Stock or status can change after the medicine was added.
     */
    private function problemFor(array $medicine, int $quantity): ?string
    {
        if ($medicine['status'] !== Status::MEDICINE_ACTIVE) {
            return 'This medicine is no longer sold. Please remove it.';
        }

        $stock = (int) $medicine['stock'];
        if ($stock < 1) {
            return 'Out of stock right now. Please remove it.';
        }
        if ($quantity > $stock) {
            return 'Only ' . $stock . ' left in stock. Please lower the quantity.';
        }
        return null;
    }

    /** Total packs in the cart (the number on the header cart icon). */
    public function count(int $customerId): int
    {
        return (int) $this->fetchValue(
            'SELECT COALESCE(SUM(ci.quantity), 0)
               FROM carts ct
               JOIN cart_items ci ON ci.cart_id = ct.cart_id
              WHERE ct.customer_id = :customer',
            ['customer' => $customerId]
        );
    }

    public function isEmpty(int $customerId): bool
    {
        return $this->count($customerId) === 0;
    }

    /** Packs of one medicine already in the cart (0 if none). */
    private function quantityOf(int $cartId, int $medicineId): int
    {
        return (int) $this->fetchValue(
            'SELECT quantity FROM cart_items WHERE cart_id = :cart AND medicine_id = :medicine',
            ['cart' => $cartId, 'medicine' => $medicineId]
        );
    }

    /* ==================================================================
     * Changing the cart. Each method returns an error message for the
     * customer, or null when it worked.
     * ================================================================== */

    /**
     * Add $quantity packs. If the medicine is already in the cart the two
     * quantities are merged, and the TOTAL may not exceed sellable stock.
     */
    public function add(int $customerId, int $medicineId, int $quantity): ?string
    {
        if ($quantity < 1) {
            return 'Please choose a quantity of at least 1.';
        }

        // find() only returns Active medicines, with their sellable stock.
        $medicine = (new CustomerMedicine())->find($medicineId);
        if ($medicine === null) {
            return 'That medicine is not available.';
        }

        $cartId   = $this->cartIdOrCreate($customerId);
        $inCart   = $this->quantityOf($cartId, $medicineId);
        $stock    = (int) $medicine['stock'];

        if ($stock < 1) {
            return $medicine['name'] . ' is out of stock.';
        }
        if ($inCart + $quantity > $stock) {
            return 'Only ' . $stock . ' of ' . $medicine['name'] . ' in stock'
                . ($inCart > 0 ? ' (you already have ' . $inCart . ' in your cart).' : '.');
        }

        // One row per medicine: a second add merges into the same row.
        $this->exec(
            'INSERT INTO cart_items (cart_id, medicine_id, quantity)
             VALUES (:cart, :medicine, :quantity)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)',
            ['cart' => $cartId, 'medicine' => $medicineId, 'quantity' => $quantity]
        );
        $this->touch($cartId);

        return null;
    }

    /** Set one line to exactly $quantity packs (0 removes the line). */
    public function setQuantity(int $customerId, int $medicineId, int $quantity): ?string
    {
        $cartId = $this->cartId($customerId);
        if ($cartId === null || $this->quantityOf($cartId, $medicineId) === 0) {
            return 'That medicine is not in your cart.';
        }

        if ($quantity < 1) {
            $this->remove($customerId, $medicineId);
            return null;
        }

        $medicine = (new CustomerMedicine())->find($medicineId);
        if ($medicine === null) {
            return 'That medicine is no longer sold. Please remove it from your cart.';
        }
        if ($quantity > (int) $medicine['stock']) {
            return 'Only ' . (int) $medicine['stock'] . ' of ' . $medicine['name'] . ' in stock.';
        }

        $this->exec(
            'UPDATE cart_items SET quantity = :quantity WHERE cart_id = :cart AND medicine_id = :medicine',
            ['quantity' => $quantity, 'cart' => $cartId, 'medicine' => $medicineId]
        );
        $this->touch($cartId);

        return null;
    }

    public function remove(int $customerId, int $medicineId): void
    {
        $cartId = $this->cartId($customerId);
        if ($cartId === null) {
            return;
        }

        $this->exec(
            'DELETE FROM cart_items WHERE cart_id = :cart AND medicine_id = :medicine',
            ['cart' => $cartId, 'medicine' => $medicineId]
        );
        $this->touch($cartId);
    }

    /** Empty the cart. The carts row stays (one per customer). */
    public function clear(int $customerId): void
    {
        $cartId = $this->cartId($customerId);
        if ($cartId === null) {
            return;
        }

        $this->exec('DELETE FROM cart_items WHERE cart_id = :cart', ['cart' => $cartId]);
        $this->touch($cartId);
    }

    /* ==================================================================
     * Summaries (cart page, and checkout until Step 4B rebuilds it)
     * ================================================================== */

    public function subtotal(int $customerId): float
    {
        return round(array_sum(array_column($this->lines($customerId), 'line_total')), 2);
    }

    /** Every line with a problem: [medicine name => problem]. */
    public function problems(int $customerId): array
    {
        $problems = [];
        foreach ($this->lines($customerId) as $line) {
            if ($line['problem'] !== null) {
                $problems[$line['medicine']['name']] = $line['problem'];
            }
        }
        return $problems;
    }

    public function hasRxItem(int $customerId): bool
    {
        return count($this->rxLines($customerId)) > 0;
    }

    /** Prescription lines only: [medicine_id => quantity]. */
    public function rxLines(int $customerId): array
    {
        $rx = [];
        foreach ($this->lines($customerId) as $line) {
            if ((int) $line['medicine']['requires_prescription'] === 1) {
                $rx[(int) $line['medicine']['medicine_id']] = $line['quantity'];
            }
        }
        return $rx;
    }

    /**
     * Money figures for the cart page and the order. There is no delivery
     * fee in this version (SPEC decision 17); tax is TAX_RATE of the subtotal.
     */
    public function totals(int $customerId): array
    {
        $subtotal = $this->subtotal($customerId);
        $tax      = round($subtotal * TAX_RATE, 2);

        return [
            'subtotal' => $subtotal,
            'tax'      => $tax,
            'total'    => round($subtotal + $tax, 2),
        ];
    }
}
