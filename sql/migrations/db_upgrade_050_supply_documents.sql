-- ============================================================================
-- KYA-HI POS — db_upgrade_050_supply_documents.sql
-- ============================================================================
-- B4 of docs/online/BRANCH_NETWORK.md: supply (a real sale at the supplier
-- that lands in the buyer's purchase order).
--
-- Additive only; safe to run more than once.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `supply_outbox` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `link_id`          INT UNSIGNED NULL,
  `supplier_tenant`  VARCHAR(40) NOT NULL,
  `buyer_tenant`     VARCHAR(40) NOT NULL,
  `order_id`         INT NOT NULL,
  `ref`              VARCHAR(64) NOT NULL,
  `kind`             ENUM('supply') NOT NULL DEFAULT 'supply',
  `payload`          LONGTEXT NOT NULL,
  `status`           ENUM('pending','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NOT NULL,
  `delivered_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_supply_ref` (`ref`),
  KEY `idx_buyer_status` (`buyer_tenant`, `status`),
  KEY `idx_updated` (`updated_datetime`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The buyer's purchase order remembers where it came from.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order'
               AND COLUMN_NAME = 'supply_ref');
SET @sql := IF(@has = 0,
    'ALTER TABLE `purchase_order` ADD COLUMN `supply_ref` VARCHAR(64) NULL AFTER `sale_value`',
    'SELECT ''purchase_order.supply_ref already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order'
               AND COLUMN_NAME = 'supply_from');
SET @sql := IF(@has = 0,
    'ALTER TABLE `purchase_order` ADD COLUMN `supply_from` VARCHAR(40) NULL AFTER `supply_ref`',
    'SELECT ''purchase_order.supply_from already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order'
               AND COLUMN_NAME = 'supply_from_name');
SET @sql := IF(@has = 0,
    'ALTER TABLE `purchase_order` ADD COLUMN `supply_from_name` VARCHAR(190) NULL AFTER `supply_from`',
    'SELECT ''purchase_order.supply_from_name already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order'
               AND INDEX_NAME = 'uq_po_supply_ref');
SET @sql := IF(@has = 0,
    'ALTER TABLE `purchase_order` ADD UNIQUE KEY `uq_po_supply_ref` (`supply_ref`)',
    'SELECT ''purchase_order.uq_po_supply_ref already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Supply and transfer cursors are per kind on the same link.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenant_sync_state'
               AND COLUMN_NAME = 'supply_cursor');
SET @sql := IF(@has = 0,
    'ALTER TABLE `tenant_sync_state` ADD COLUMN `supply_cursor` VARCHAR(64) NULL AFTER `last_pull_cursor`',
    'SELECT ''tenant_sync_state.supply_cursor already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenant_sync_state'
               AND COLUMN_NAME = 'supply_pull_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `tenant_sync_state` ADD COLUMN `supply_pull_at` DATETIME NULL AFTER `supply_cursor`',
    'SELECT ''tenant_sync_state.supply_pull_at already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenant_sync_state'
               AND COLUMN_NAME = 'supply_error');
SET @sql := IF(@has = 0,
    'ALTER TABLE `tenant_sync_state` ADD COLUMN `supply_error` VARCHAR(255) NULL AFTER `supply_pull_at`',
    'SELECT ''tenant_sync_state.supply_error already present'' AS result');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Verified:
-- SHOW COLUMNS FROM purchase_order LIKE 'supply%';
-- SELECT ref, buyer_tenant, status FROM supply_outbox ORDER BY id DESC LIMIT 5;
