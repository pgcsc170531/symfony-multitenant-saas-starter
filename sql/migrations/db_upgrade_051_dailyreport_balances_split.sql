-- KYA-HI POS — Daily report: separate what customers owe from what they have on
-- deposit with the shop (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
--
--   owed_by_customers : the day's receivables snapshot — the sum of every
--                       customer whose balance is a DEBT (money owed to the
--                       shop), taken when the day was compiled.
--   customer_deposits : the sum of every customer whose balance is a CREDIT
--                       (money the shop holds for them — the "Available
--                       Deposit" the till spends on their next sale).
--
-- `outstanding_balance` stays as it was: the net of the two (what the Customers
-- screen totals). A balance sheet carries receivables and customer deposits on
-- opposite sides, so the printed day no longer nets one customer's deposit
-- against another customer's debt.
--
-- NULL means "this day was compiled before the split existed": the report falls
-- back to printing the single net figure. The repository guards the writes with
-- hasColumn(), so the app keeps working before this file is run.

ALTER TABLE `daily_reports`
  ADD COLUMN `owed_by_customers` DECIMAL(14,2) NULL AFTER `outstanding_balance`,
  ADD COLUMN `customer_deposits` DECIMAL(14,2) NULL AFTER `owed_by_customers`;
