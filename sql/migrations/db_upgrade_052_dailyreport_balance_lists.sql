-- KYA-HI POS — Daily report: the customer lists behind the two balance figures
-- (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
--
--   outstanding_items : JSON list of the customers who OWE, at the moment the
--                       day was compiled — [{name, mobile, balance}, …].
--   deposit_items     : JSON list of the customers whose balance is a CREDIT
--                       (money the shop holds for them) — [{name, mobile,
--                       balance}, …].
--
-- Snapshotted with the rest of the day, so reprinting yesterday's paper shows
-- yesterday's debtors, not today's. NULL means the day was compiled before the
-- lists existed: the report simply prints no lists for it.

ALTER TABLE `daily_reports`
  ADD COLUMN `outstanding_items` LONGTEXT NULL AFTER `customer_deposits`,
  ADD COLUMN `deposit_items` LONGTEXT NULL AFTER `outstanding_items`;
