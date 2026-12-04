-- PharmaSync migration 023. MariaDB 10.4+. Safe to rerun.
USE pharmasync;

CREATE TABLE IF NOT EXISTS promo_codes (
    code VARCHAR(30) PRIMARY KEY,
    discount_pct DECIMAL(5,2) NOT NULL CHECK (discount_pct > 0 AND discount_pct <= 100),
    active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Do not overwrite existing configuration on rerun.
INSERT INTO promo_codes (code, discount_pct, active)
VALUES ('HEALTH30', 30.00, 1)
ON DUPLICATE KEY UPDATE code = VALUES(code);

ALTER TABLE carts ADD COLUMN IF NOT EXISTS promo_code VARCHAR(30) NULL;
ALTER TABLE online_orders
    ADD COLUMN IF NOT EXISTS promo_code VARCHAR(30) NULL,
    ADD COLUMN IF NOT EXISTS discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS discount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS pickup_date DATE NULL,
    ADD COLUMN IF NOT EXISTS pickup_time TIME NULL;
-- Order code and rate are snapshots, not foreign keys: past orders must
-- retain their original discount if promotions are changed or removed.
