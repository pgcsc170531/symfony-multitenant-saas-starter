-- KYA-HI POS — Customer Ledger audit columns (additive only).
-- Enables edit + soft-delete of ledger payment entries with traceability.
-- Run ONCE against the DEFAULT database (kyahi).

ALTER TABLE `customer_ledger`
  ADD COLUMN `updated_user_id` INT(11) DEFAULT NULL AFTER `created_datetime`,
  ADD COLUMN `updated_datetime` DATETIME DEFAULT NULL AFTER `updated_user_id`,
  ADD COLUMN `deleted_at` DATETIME DEFAULT NULL AFTER `updated_datetime`;
