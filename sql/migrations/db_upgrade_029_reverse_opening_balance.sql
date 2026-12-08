-- ============================================================================
-- KYA-HI POS — 029 · REVERSES 028. Per-customer carry instead of a company-wide
--               opening balance.
-- ----------------------------------------------------------------------------
-- The opening-balance cutover is withdrawn: it would require re-entering balances
-- and that undermines trust in the system. Instead:
--
--   * balances keep coming from the vt_status debtors, exactly as before;
--   * the FIRST time money is received on a customer's account, that customer's
--     vt_status balance is recorded silently in `customer_balance_carry` — that
--     recorded figure is the old system's closing balance for that customer;
--   * from that moment the customer is driven by the ledger only. vt_status is
--     neither read nor updated for them again;
--   * every ledger row stores `balance_after`, so a receipt reprint shows the
--     outstanding as of that receipt, not today's.
--
-- RUN: against the DEFAULT database (kyahidb), once per branch database.
--      Safe to re-run. Step 1 was verified empty before being written.
-- ============================================================================

-- 1. Reverse 028 (all four artifacts were verified empty / zero rows).
DROP TABLE IF EXISTS `customer_opening_balance`;

ALTER TABLE `orders`          DROP COLUMN IF EXISTS `balance_migrated`;
ALTER TABLE `customer_ledger` DROP COLUMN IF EXISTS `is_opening`;
ALTER TABLE `site_setting`    DROP COLUMN IF EXISTS `ledger_cutover_datetime`;

-- 2. The carry: one row per customer, written the first time money arrives.
--    `order_id_mark` is the boundary — orders above it are post-carry, so the
--    vt_status rule and the ledger rule can never both count the same sale.
CREATE TABLE IF NOT EXISTS `customer_balance_carry` (
  `id`               INT(11) NOT NULL AUTO_INCREMENT,
  `customer_id`      INT(11) NOT NULL,
  `carry_amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'vt_status balance recorded at the first deposit',
  `order_id_mark`    INT(11) NOT NULL DEFAULT 0 COMMENT 'orders with a greater id are post-carry',
  `carried_datetime` DATETIME DEFAULT NULL,
  `ledger_entry_id`  INT(11) DEFAULT NULL COMMENT 'the first deposit that triggered the carry',
  `note`             VARCHAR(255) DEFAULT NULL,
  `created_user_id`  INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  `updated_user_id`  INT(11) DEFAULT NULL,
  `updated_datetime` DATETIME DEFAULT NULL,
  `deleted_at`       DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 3. Each ledger row remembers the outstanding it produced (receipt reprints).
ALTER TABLE `customer_ledger`
  ADD COLUMN IF NOT EXISTS `balance_after` DECIMAL(12,2) DEFAULT NULL;

-- 4. Audit — customers still on the old vt_status rule vs carried over.
-- SELECT (SELECT COUNT(*) FROM customers) -
--        (SELECT COUNT(*) FROM customer_balance_carry WHERE deleted_at IS NULL) AS still_on_vt_status,
--        (SELECT COUNT(*) FROM customer_balance_carry WHERE deleted_at IS NULL) AS carried_over;
