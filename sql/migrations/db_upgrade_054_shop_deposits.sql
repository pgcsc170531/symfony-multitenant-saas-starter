-- ============================================================================
-- KYA-HI POS — db_upgrade_054_shop_deposits.sql
-- ============================================================================
-- Purpose : Online Store — a customer can pay towards their credit balance from
--           the storefront.
--
--   The shopper asks to pay an amount (bank transfer / cash at the shop). The
--   request is kept here as `pending` — it is NOT money until the shop confirms
--   it. Confirming writes the credit into `customer_ledger` through the same
--   funnel the till uses (LedgerRepository::post, carry captured first), so the
--   balance shown in the back office, on the receipt and in the shop can never
--   disagree. Rejecting records why nothing was credited.
--
-- Additive + idempotent. Safe to run more than once.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `shop_deposits` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `customer_id` INT NOT NULL DEFAULT 0,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `method` VARCHAR(20) NOT NULL DEFAULT 'bank_transfer',
    `note` VARCHAR(255) NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `ledger_id` INT NULL,
    `reviewed_user_id` INT NULL,
    `reviewed_datetime` DATETIME NULL,
    `created_datetime` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `shop_deposits_customer` (`customer_id`),
    KEY `shop_deposits_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
