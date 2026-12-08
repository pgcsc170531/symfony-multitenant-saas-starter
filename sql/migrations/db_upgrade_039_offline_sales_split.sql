-- ============================================================================
-- KYA-HI POS — db_upgrade_039_offline_sales_split.sql
-- ============================================================================
-- Purpose : Split "fast load" from "offline sales"
--           (docs/OFFLINE_SALES_SPLIT_PROPOSAL.md, phases S1 + S2)
--
--           Adds, additively only:
--             1. site_setting.pos_offline_sales — may a sale be QUEUED when the
--                server is unreachable?  auto | yes | no
--                  auto = decided by where the server lives: localhost / a
--                         private LAN address / an intranet hostname means the
--                         server is next to the till, so queueing is OFF;
--                         a public host keeps today's behaviour (queue).
--             2. orders.client_ref — idempotency key of a TILL-GENERATED sale.
--                The POS re-sends the same reference when the cashier retries
--                after "server unreachable". If the first attempt actually
--                reached the server (its response was lost), the retry returns
--                the existing order instead of writing a second sale.
--                Kept separate from offline_ref so "is this an offline sale?"
--                keeps its current meaning in every report.
--
-- Nothing is renamed, dropped or retyped. Safe to run more than once.
-- Run against the DEFAULT database.
-- ============================================================================


-- ---------------------------------------------------------------------------
-- 1) site_setting.pos_offline_sales
-- ---------------------------------------------------------------------------
-- Before this migration Offline_model::offline_sales_mode() reports 'yes', so
-- deploying the code without running this file changes NOTHING. Once the
-- migration is applied the column default ('auto') takes over.
-- ---------------------------------------------------------------------------
SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'pos_offline_sales'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting`
       ADD COLUMN `pos_offline_sales` VARCHAR(6) NOT NULL DEFAULT ''auto''',
    'SELECT ''site_setting.pos_offline_sales already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------------
-- 2) orders.client_ref — idempotency of a till-generated sale
-- ---------------------------------------------------------------------------
-- NULL for every sale that arrived without one (channel imports, older tills),
-- and MySQL allows unlimited NULLs in a UNIQUE index, so this never collides.
-- ---------------------------------------------------------------------------
SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'client_ref'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `orders` ADD COLUMN `client_ref` VARCHAR(64) NULL DEFAULT NULL',
    'SELECT ''orders.client_ref already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'client_ref'
);

SET @sql := IF(@has_idx = 0,
    'ALTER TABLE `orders` ADD UNIQUE KEY `client_ref` (`client_ref`)',
    'SELECT ''orders.client_ref index already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------------
-- Existing installations: keep today's behaviour until the owner decides.
-- 'auto' is what a NEW install gets; an existing shop upgraded by this script
-- is set to 'auto' too, which is the intent of the change (a LAN/local server
-- stops queueing, a hosted server keeps queueing). Set 'yes' explicitly on any
-- installation that must keep queueing on a LAN.
-- ---------------------------------------------------------------------------
UPDATE `site_setting`
   SET `pos_offline_sales` = 'auto'
 WHERE `pos_offline_sales` IS NULL OR `pos_offline_sales` = '';


-- ---------------------------------------------------------------------------
-- Verified:
--   SHOW COLUMNS FROM site_setting LIKE 'pos_offline_sales';
--   SHOW COLUMNS FROM orders LIKE 'client_ref';
--   SELECT id, client_ref, offline_ref, grandtotal FROM orders WHERE client_ref IS NOT NULL ORDER BY id DESC LIMIT 10;
-- ---------------------------------------------------------------------------
