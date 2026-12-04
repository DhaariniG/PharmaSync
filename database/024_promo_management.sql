-- PharmaSync migration 024, after 023. MariaDB 10.4+. Safe to rerun.
USE pharmasync;
ALTER TABLE promo_codes
    ADD COLUMN IF NOT EXISTS starts_on DATE NULL,
    ADD COLUMN IF NOT EXISTS expires_on DATE NULL,
    ADD COLUMN IF NOT EXISTS usage_limit INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS used_count INT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;

-- Backfill usage from existing orders only once per code. Orders are the
-- usage history; a placed order consumes a use even if later cancelled.
CREATE INDEX IF NOT EXISTS idx_online_orders_promo_code ON online_orders (promo_code);
UPDATE promo_codes p
SET used_count = (SELECT COUNT(*) FROM online_orders o WHERE o.promo_code = p.code)
WHERE p.used_count IS NULL;
ALTER TABLE promo_codes MODIFY COLUMN used_count INT UNSIGNED NOT NULL DEFAULT 0;
