-- ============================================================================
-- KYA-HI POS — 028 · Customer opening balance / ledger cutover  (ADDITIVE ONLY)
-- ----------------------------------------------------------------------------
-- !! SUPERSEDED AND REVERSED BY db_upgrade_029_reverse_opening_balance.sql !!
-- The company-wide opening balance was withdrawn by the owner: re-entering
-- balances would make the system untrustworthy. The replacement is a PER-CUSTOMER
-- carry, recorded silently the first time money is received on an account.
-- Kept only as history. On a fresh install run 028 then 029, or skip 028.
-- ----------------------------------------------------------------------------
-- WHY (withdrawn): invoice-based repayment is retired. Balances carried over from
--      the old software are booked as ONE signed opening entry per customer, and the
--      pre-cutover orders are frozen so they can never be counted twice.
--
--   balance = SUM(customer_ledger debit) - SUM(customer_ledger credit)
--           + SUM(GREATEST(orders.grandtotal - orders.paid_amt, 0))   <- post-cutover sales
--
-- RUN: against the DEFAULT database (kyahidb), once per branch database.
--      Safe to re-run (every statement is IF NOT EXISTS).
-- ============================================================================

-- 1. Freeze flag: 1 = this order belongs to the pre-cutover era; its balance has
--    been absorbed into the customer's opening entry and must not be counted again.
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `balance_migrated` TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `balance_migrated` (`balance_migrated`);

-- 2. Marks a ledger row as an OPENING entry so receipts/ledger label it
--    "Opening balance" instead of "Payment", and so it is not editable as one.
ALTER TABLE `customer_ledger`
  ADD COLUMN IF NOT EXISTS `is_opening` TINYINT(1) NOT NULL DEFAULT 0;

-- 3. The cutover switch. NULL = legacy mode (derive from orders.vt_status).
--    Set = ledger mode (frozen orders excluded, opening entries used).
ALTER TABLE `site_setting`
  ADD COLUMN IF NOT EXISTS `ledger_cutover_datetime` DATETIME DEFAULT NULL;

-- 4. The written-off register. The owner chose NOT to carry legacy over-payments
--    forward, so they are recorded here (never posted as spendable credit) — this
--    keeps the decision auditable and reversible instead of silently dropping it.
CREATE TABLE IF NOT EXISTS `customer_opening_balance` (
  `id`               INT(11) NOT NULL AUTO_INCREMENT,
  `customer_id`      INT(11) NOT NULL,
  `legacy_unpaid`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `legacy_overpaid`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `opening_amount`   DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'signed: + customer owes, - in credit',
  `entry_type`       ENUM('debit','credit') DEFAULT NULL,
  `ledger_entry_id`  INT(11) DEFAULT NULL,
  `written_off`      DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'legacy over-payment NOT carried forward',
  `note`             VARCHAR(255) DEFAULT NULL,
  `created_user_id`  INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  `updated_user_id`  INT(11) DEFAULT NULL,
  `updated_datetime` DATETIME DEFAULT NULL,
  `deleted_at`       DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  KEY `deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 5. Quick audit: what the opening entries look like once generated.
--    (Read-only — run after db_upgrade_028 + the cutover runbook.)
-- SELECT customer_id, legacy_unpaid, legacy_overpaid, opening_amount, written_off
--   FROM customer_opening_balance WHERE deleted_at IS NULL ORDER BY customer_id;
