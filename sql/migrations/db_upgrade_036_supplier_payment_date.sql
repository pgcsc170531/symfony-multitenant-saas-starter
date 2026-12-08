-- KYA-HI POS — Supplier ledger: the DATE THE MONEY MOVED (additive only).
-- Run ONCE against the DEFAULT database (kyahidbs) on every installation.
-- Safe to re-run (guarded below).
--
-- Why: a payment entered today may have left the shop yesterday (or be recorded
-- days later from a delivery note). Until now the only date on a supplier ledger
-- row was created_datetime — WHEN THE ROW WAS TYPED, not when the payment was
-- made. Those are two different facts and a statement needs the second one:
--
--   payment_date      business date of the payment (chosen on screen, today by default)
--   created_datetime  audit date: when the row was actually written (never changes)
--
-- Old rows keep payment_date NULL; every reader falls back to created_datetime,
-- so nothing needs back-filling and nothing breaks before this runs.
--
-- Verified afterwards with:
--   SHOW COLUMNS FROM supplier_ledger LIKE 'payment_date';
--   SELECT id, entry_type, amount, payment_date, created_datetime
--     FROM supplier_ledger ORDER BY id DESC LIMIT 10;

SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'supplier_ledger'
     AND COLUMN_NAME = 'payment_date'
);

SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `supplier_ledger` ADD COLUMN `payment_date` DATE NULL DEFAULT NULL AFTER `created_datetime`',
  'SELECT ''supplier_ledger.payment_date already present'' AS note'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
