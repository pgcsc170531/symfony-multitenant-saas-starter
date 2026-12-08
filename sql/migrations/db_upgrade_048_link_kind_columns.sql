-- ============================================================================
-- KYA-HI POS — db_upgrade_048_link_kind_columns.sql
-- ============================================================================
-- S11 of docs/online/INTER_TENANT_TRADE.md (§4.2 and §4.7).
--
-- When a supply link is approved, each tenant needs to know that the other side
-- exists in its own books:
--
--   • the SUPPLIER gets one `customers` row of kind 'linked_tenant' — the buyer
--     tenant as a debtor. It rides on the existing customer ledger, statement,
--     repayment list and balance rule, so nothing else has to learn a new idea.
--   • the BUYER gets one `suppliers` row of kind 'linked_tenant' — the supplier
--     tenant as a creditor. Its payables land in the existing supplier ledger.
--
-- Both rows are created and matched by `linked_link_id` (the registry
-- `tenant_links.id`), never by name: a shop may rename either side freely.
--
-- Additive only. No existing row changes meaning: `kind` defaults to 'local'
-- for suppliers and to 'person' for customers, which is exactly what every
-- current row is.
--
-- Safe to run more than once (guarded by information_schema).
-- ============================================================================

-- ---------------------------------------------------------------- customers --
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
               AND COLUMN_NAME = 'kind');
SET @sql := IF(@has = 0,
    'ALTER TABLE `customers` ADD COLUMN `kind` ENUM(''person'',''walkin'',''linked_tenant'') NOT NULL DEFAULT ''person'' AFTER `mobile`',
    'SELECT ''customers.kind already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
               AND COLUMN_NAME = 'linked_link_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `customers` ADD COLUMN `linked_link_id` INT NULL AFTER `kind`',
    'SELECT ''customers.linked_link_id already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
               AND COLUMN_NAME = 'linked_tenant');
SET @sql := IF(@has = 0,
    'ALTER TABLE `customers` ADD COLUMN `linked_tenant` VARCHAR(40) NULL AFTER `linked_link_id`',
    'SELECT ''customers.linked_tenant already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------- suppliers --
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers'
               AND COLUMN_NAME = 'kind');
SET @sql := IF(@has = 0,
    'ALTER TABLE `suppliers` ADD COLUMN `kind` ENUM(''local'',''linked_tenant'') NOT NULL DEFAULT ''local'' AFTER `fax`',
    'SELECT ''suppliers.kind already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers'
               AND COLUMN_NAME = 'linked_link_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `suppliers` ADD COLUMN `linked_link_id` INT NULL AFTER `kind`',
    'SELECT ''suppliers.linked_link_id already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers'
               AND COLUMN_NAME = 'linked_tenant');
SET @sql := IF(@has = 0,
    'ALTER TABLE `suppliers` ADD COLUMN `linked_tenant` VARCHAR(40) NULL AFTER `linked_link_id`',
    'SELECT ''suppliers.linked_tenant already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- One shadow row per link and side. A second delivery must reuse the same
-- supplier row or the buyer's payables split into two ledgers.
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
               AND INDEX_NAME = 'uq_customer_link');
SET @sql := IF(@has = 0,
    'ALTER TABLE `customers` ADD UNIQUE KEY `uq_customer_link` (`linked_link_id`)',
    'SELECT ''customers.uq_customer_link already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers'
               AND INDEX_NAME = 'uq_supplier_link');
SET @sql := IF(@has = 0,
    'ALTER TABLE `suppliers` ADD UNIQUE KEY `uq_supplier_link` (`linked_link_id`)',
    'SELECT ''suppliers.uq_supplier_link already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Verified:
-- SELECT id, fullname, kind, linked_link_id FROM customers WHERE kind <> 'person';
-- SELECT id, name,   kind, linked_link_id FROM suppliers WHERE kind <> 'local';
