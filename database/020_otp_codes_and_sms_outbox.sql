-- ============================================================
-- PharmaSync - migration 020: one-time codes and the demo SMS outbox
-- (NIC login change, docs/NIC_CHANGE_PLAN.md, D6b, D9, D10)
--
-- WHY: "Forgot password" and "claim my counter record" now send a
-- 6-digit code to the mobile number on file.
--
-- otp_codes: the code itself is NEVER stored, only its hash
--   (password_hash), like a password. One row per user and purpose
--   (UNIQUE), so a new request REPLACES the old code
--   (INSERT ... ON DUPLICATE KEY UPDATE).
--     expires_at  created + 10 minutes
--     attempts    wrong tries; at 5 the code is dead
--     used_at     set once the code has been accepted
--     created_at  also gives the 60 second cooldown between requests
--
-- sms_outbox: there is no real SMS gateway. Every "SMS" is a row here
--   and the Admin reads them on the "SMS inbox (demo)" page. The
--   message text contains the code (documented demo limitation).
--   Column name `id` as agreed in the design (like addresses.id).
--
-- Purpose values (also in app/core/Status.php):
--   Reset_password  forgot password
--   Claim_account   self-registration for a NIC that already has a
--                   record without a password
--
-- Safe to run twice (CREATE TABLE IF NOT EXISTS). Run AFTER 019.
-- ============================================================

USE pharmasync;

CREATE TABLE IF NOT EXISTS otp_codes (
    otp_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    purpose     ENUM('Reset_password','Claim_account') NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL DEFAULT NULL,
    created_at  DATETIME NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (otp_id),
    UNIQUE KEY uq_otp_codes_user_purpose (user_id, purpose),
    CONSTRAINT fk_otp_codes_user FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS sms_outbox (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    to_mobile   VARCHAR(15)  NOT NULL,
    message     VARCHAR(500) NOT NULL,
    purpose     ENUM('Reset_password','Claim_account') NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_sms_outbox_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
