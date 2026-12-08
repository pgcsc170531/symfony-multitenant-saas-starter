-- ============================================================================
-- KYA-HI POS — db_upgrade_027_offline_pos.sql
-- ============================================================================
-- Purpose : Offline POS (PWA). Additive only — nothing existing is modified
--           or dropped, so the online POS keeps working untouched.
--
--           Adds:
--             1. orders.offline_ref / provenance columns (identity of an
--                offline sale, see docs/OFFLINE_POS_PROPOSAL.md §5 and §8)
--             2. offline_sync_log   — import audit + conflict flags (§4.3)
--             3. pos_devices        — device registry that drives the
--                                     "report is not verified" flag (§4A.2)
--             4. site_setting toggles (offline_pos_enabled, stale window)
--
-- Safe to run more than once (idempotent).
-- Run against the DEFAULT database (kyahi).
-- ============================================================================


-- ---------------------------------------------------------------------------
-- 1) Identity + provenance of an offline sale
-- ---------------------------------------------------------------------------
-- offline_ref is the client-generated idempotency key.
--   OUT-<outlet>-<device>-<epoch_ms>-<counter>
-- It is NULL for every sale rung online, so the UNIQUE index (MySQL allows
-- unlimited NULLs in a UNIQUE index) never collides with normal sales.
-- ---------------------------------------------------------------------------

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'offline_ref'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `orders`
       ADD COLUMN `offline_ref`              VARCHAR(64) NULL DEFAULT NULL,
       ADD COLUMN `offline_credit`           TINYINT(1) NOT NULL DEFAULT 0,
       ADD COLUMN `device_label`             VARCHAR(64) NULL DEFAULT NULL,
       ADD COLUMN `offline_created_datetime` DATETIME NULL DEFAULT NULL,
       ADD COLUMN `synced_datetime`          DATETIME NULL DEFAULT NULL',
    'SELECT ''orders offline columns already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Unique index on offline_ref (guarded separately — MySQL has no CREATE INDEX
-- IF NOT EXISTS).
SET @has_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'offline_ref'
);

SET @sql := IF(@has_idx = 0,
    'ALTER TABLE `orders` ADD UNIQUE KEY `offline_ref` (`offline_ref`)',
    'SELECT ''orders.offline_ref index already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------------
-- 2) Import audit + conflict flags
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `offline_sync_log` (
  `id`               INT(11) NOT NULL AUTO_INCREMENT,
  `offline_ref`      VARCHAR(64) NOT NULL,
  `outlet_id`        INT(11) NOT NULL DEFAULT 0,
  `device_uuid`      VARCHAR(64) DEFAULT NULL,
  `device_label`     VARCHAR(64) DEFAULT NULL,
  `status`           VARCHAR(20) NOT NULL,           -- imported | duplicate | error
  `order_id`         INT(11) DEFAULT NULL,
  `message`          VARCHAR(255) DEFAULT NULL,
  `conflict_flags`   VARCHAR(255) DEFAULT NULL,      -- negative_stock, clock_skew, offline_credit
  `payload_json`     LONGTEXT,
  `created_user_id`  INT(11) DEFAULT NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `offline_ref` (`offline_ref`),
  KEY `created_datetime` (`created_datetime`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;


-- ---------------------------------------------------------------------------
-- 2b) Stock conflicts raised by an offline import (§6.4)
-- ---------------------------------------------------------------------------
-- One row per product whose stock went negative because of an offline sale,
-- keeping the contributing offline_ref so a manager can trace it back.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `offline_conflicts` (
  `id`               INT(11) NOT NULL AUTO_INCREMENT,
  `offline_ref`      VARCHAR(64) NOT NULL,
  `order_id`         INT(11) DEFAULT NULL,
  `product_code`     VARCHAR(64) NOT NULL,
  `outlet_id`        INT(11) NOT NULL DEFAULT 0,
  `qty_after`        DECIMAL(15,4) NOT NULL DEFAULT 0,
  `device_label`     VARCHAR(64) DEFAULT NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `offline_ref` (`offline_ref`),
  KEY `product_code` (`product_code`),
  KEY `outlet_id` (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;


-- ---------------------------------------------------------------------------
-- 3) Device registry
-- ---------------------------------------------------------------------------
-- The server can never know HOW MANY sales are waiting on an unreachable
-- till, but a 60-second heartbeat lets it know WHICH till has gone silent.
-- Staleness is the signal that drives the report flag (§4A.1).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pos_devices` (
  `id`                 INT(11) NOT NULL AUTO_INCREMENT,
  `device_uuid`        VARCHAR(64) NOT NULL,
  `device_label`       VARCHAR(64) NOT NULL,
  `outlet_id`          INT(11) NOT NULL DEFAULT 0,
  `user_id`            INT(11) NOT NULL DEFAULT 0,
  `pending_count`      INT(11) NOT NULL DEFAULT 0,
  `last_seen_datetime` DATETIME NULL DEFAULT NULL,
  `last_sync_datetime` DATETIME NULL DEFAULT NULL,
  `app_version`        VARCHAR(20) DEFAULT NULL,
  `status`             TINYINT(1) NOT NULL DEFAULT 1,   -- 0 = retired (excluded from the flag)
  `retired_note`       VARCHAR(255) DEFAULT NULL,
  `created_datetime`   DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_uuid` (`device_uuid`),
  KEY `outlet_id` (`outlet_id`),
  KEY `last_seen_datetime` (`last_seen_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;


-- ---------------------------------------------------------------------------
-- 4) site_setting toggles
-- ---------------------------------------------------------------------------
SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'offline_pos_enabled'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting`
       ADD COLUMN `offline_pos_enabled` TINYINT(1) NOT NULL DEFAULT 1,
       ADD COLUMN `offline_stale_minutes` INT(11) NOT NULL DEFAULT 15',
    'SELECT ''site_setting offline columns already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------------
-- Verified:
--   SHOW COLUMNS FROM orders LIKE 'offline%';
--   SELECT * FROM offline_sync_log ORDER BY id DESC LIMIT 10;
--   SELECT device_label, pending_count, last_seen_datetime, status FROM pos_devices;
--   SELECT offline_pos_enabled, offline_stale_minutes FROM site_setting;
-- ---------------------------------------------------------------------------
