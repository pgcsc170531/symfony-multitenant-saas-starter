-- KYA-HI POS — Supplier payable ledger (additive only).
-- Run ONCE against the DEFAULT database (kyahidbs) on every installation.
-- Safe to re-run (uses CREATE TABLE IF NOT EXISTS).
--
-- Why: a purchase order records WHAT arrived; nothing recorded WHAT IS STILL OWED
-- to the supplier. This table is the supplier-side twin of `customer_ledger`:
--
--   entry_type = 'debit'   goods arrived and were NOT paid for -> we owe more
--   entry_type = 'credit'  money left the shop (partial or full) -> we owe less
--
--   balance (what we still owe) = SUM(debit) - SUM(credit)
--
-- Every amount is stored POSITIVE; the direction lives in entry_type only, so a
-- statement is a simple running total and no sign can be lost.
--
-- reference_id ties a row back to its source:
--   'PO-<id>'   the purchase order that produced the payable
--   'SPY-000123' a supplier payment (the id of its own ledger row)
-- It is also the idempotency key: the receiving code refuses to post the same
-- purchase order twice (see Purchase_order::ReceiveItemsPO()).
--
-- Verified afterwards with:
--   SHOW COLUMNS FROM supplier_ledger;
--   SELECT s.name, SUM(l.entry_type = 'debit') AS debits, SUM(l.entry_type = 'credit') AS credits
--     FROM supplier_ledger l JOIN suppliers s ON s.id = l.supplier_id GROUP BY s.id;

CREATE TABLE IF NOT EXISTS `supplier_ledger` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` INT(11) NOT NULL,
  `entry_type` ENUM('debit','credit') NOT NULL DEFAULT 'debit',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  `payment_method_id` INT(11) DEFAULT NULL,
  `payment_method_name` VARCHAR(100) DEFAULT NULL,
  `reference_id` VARCHAR(100) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `balance_after` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  `created_user_id` INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `supplier_id` (`supplier_id`),
  KEY `reference_id` (`reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
