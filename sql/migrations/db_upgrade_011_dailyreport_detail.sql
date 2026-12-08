-- KYA-HI POS — Daily Report detail columns (additive only).
-- Run ONCE against the DEFAULT database (kyahi).

ALTER TABLE `daily_reports`
  ADD COLUMN `total_repayments` DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER `other_payment_total`,
  ADD COLUMN `total_debits` DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER `total_repayments`,
  ADD COLUMN `outstanding_balance` DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER `total_debits`,
  ADD COLUMN `sales_items` LONGTEXT NULL AFTER `outstanding_balance`,
  ADD COLUMN `stock_in_items` LONGTEXT NULL AFTER `sales_items`,
  ADD COLUMN `expense_items` LONGTEXT NULL AFTER `stock_in_items`,
  ADD COLUMN `repayment_items` LONGTEXT NULL AFTER `expense_items`;
