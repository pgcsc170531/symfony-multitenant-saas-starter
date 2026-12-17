-- ============================================================================
-- KYA-HI POS — db_upgrade_049_branch_transfers.sql
-- ============================================================================
-- B3 of docs/online/BRANCH_NETWORK.md: goods transfers between linked tenants.
--
-- A transfer is NOT a sale and NOT a purchase: no orders, no purchase order, no
-- supplier_ledger, no customer_ledger. Both tenants keep the same two tables
-- (each is the mirror of the other):
--
--   • stock_transfers       one document (sender: direction='out';
--                           receiver: direction='in' with the same supply_ref)
--   • stock_transfer_items  the lines and their valuation (qty × unit_cost)
--
-- `tenant_sync_state` remembers the last document cursor pulled from each link.
-- `inventory_movement` is the additive movement log the transfer dispatch,
-- receipt and cancellation write (source='transfer'); existing sale/purchase
-- reports keep reading their own tables and are never changed by a transfer.
--
-- Additive only; safe to run more than once.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `stock_transfers` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transfer_no`         VARCHAR(40) NOT NULL,
  `direction`           ENUM('out','in') NOT NULL,
  `counter_tenant`      VARCHAR(40) NOT NULL,
  `counter_name`        VARCHAR(190) NOT NULL,
  `link_id`             INT UNSIGNED NULL,
  `outlet_id`           INT NOT NULL DEFAULT 0,
  `status`              ENUM('draft','dispatched','received','cancelled') NOT NULL DEFAULT 'draft',
  `note`                VARCHAR(255) NULL,
  `supply_ref`          VARCHAR(64) NULL,
  `created_user_id`     INT NOT NULL,
  `created_datetime`    DATETIME NOT NULL,
  `dispatched_datetime` DATETIME NULL,
  `received_datetime`   DATETIME NULL,
  `received_user_id`    INT NULL,
  `updated_datetime`    DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_supply_ref` (`supply_ref`),
  KEY `idx_status` (`status`),
  KEY `idx_counter` (`counter_tenant`),
  KEY `idx_updated` (`updated_datetime`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_transfer_items` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transfer_id`  BIGINT UNSIGNED NOT NULL,
  `product_code` VARCHAR(499) NOT NULL,
  `product_name` VARCHAR(499) NOT NULL,
  `qty_sent`     DECIMAL(11,3) NOT NULL DEFAULT 0.000,
  `qty_received` DECIMAL(11,3) NOT NULL DEFAULT 0.000,
  `unit_cost`    DECIMAL(11,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_transfer` (`transfer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_sync_state` (
  `id`               INT NOT NULL AUTO_INCREMENT,
  `link_id`          INT UNSIGNED NOT NULL,
  `peer_tenant`      VARCHAR(40) NOT NULL,
  `last_pull_cursor` VARCHAR(64) NULL,
  `last_pull_at`     DATETIME NULL,
  `last_status_at`   DATETIME NULL,
  `last_error`       VARCHAR(255) NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sync_link` (`link_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `inventory_movement` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source`           ENUM('sale','purchase','return','transfer','adjust') NOT NULL DEFAULT 'adjust',
  `direction`        ENUM('in','out') NOT NULL,
  `ref`              VARCHAR(64) NULL,
  `product_code`     VARCHAR(499) NOT NULL,
  `product_name`     VARCHAR(499) NOT NULL,
  `qty`              DECIMAL(11,3) NOT NULL DEFAULT 0.000,
  `outlet_id`        INT NOT NULL DEFAULT 0,
  `unit_cost`        DECIMAL(11,2) NOT NULL DEFAULT 0.00,
  `counter_tenant`   VARCHAR(40) NULL,
  `note`             VARCHAR(255) NULL,
  `created_user_id`  INT NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_ref` (`source`, `ref`),
  KEY `idx_product_date` (`product_code`, `created_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verified:
-- SHOW TABLES LIKE 'stock_transfer%';
-- SELECT source, direction, ref, product_code, qty FROM inventory_movement ORDER BY id DESC LIMIT 10;
