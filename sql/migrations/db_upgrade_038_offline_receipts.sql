-- ============================================================================
-- KYA-HI POS — db_upgrade_038_offline_receipts.sql
-- ============================================================================
-- Purpose : Offline POS integrity & receipt recovery — PHASE P0
--           (docs/OFFLINE_POS_INTEGRITY_AND_RECOVERY_PROPOSAL.md §4)
--
--           Adds, additively only:
--             1. offline_receipts      — ONE row per offline_ref, written by the
--                                        server BEFORE the import is attempted,
--                                        so a receipt the server has seen can
--                                        never become invisible again.
--             2. site_setting.install_id — the identity of THIS installation.
--                                        A queued sale carries it; a queue that
--                                        belongs to another installation is
--                                        refused instead of posted here.
--             3. pos_devices.pending_total / pending_oldest_datetime — the
--                                        AMOUNT (not just the count) a till
--                                        says it is still holding.
--
-- Nothing is renamed, dropped or retyped. offline_sync_log is untouched.
-- Safe to run more than once (idempotent).
-- Run against the DEFAULT database.
-- ============================================================================


-- ---------------------------------------------------------------------------
-- 1) offline_receipts — the server's copy of every offline receipt
-- ---------------------------------------------------------------------------
-- One row per offline reference (UNIQUE), upserted on EVERY exit path of
-- Pos::_import_one_offline_sale(): received -> imported | duplicate | error,
-- plus 'archived' (uploaded without importing) and 'foreign' (belongs to a
-- different installation and was refused).
--
-- Money is DECIMAL(15,2): the payload's figures are parsed once, server-side.
-- No float arithmetic is introduced here and totals come from SUM() on these
-- columns (proposal §3 B1 / user principle P5).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `offline_receipts` (
  `id`                INT(11) NOT NULL AUTO_INCREMENT,
  `offline_ref`       VARCHAR(64) NOT NULL,
  `install_id`        VARCHAR(40) DEFAULT NULL,
  `origin`            VARCHAR(120) DEFAULT NULL,
  `outlet_id`         INT(11) NOT NULL DEFAULT 0,
  `device_uuid`       VARCHAR(64) DEFAULT NULL,
  `device_label`      VARCHAR(64) DEFAULT NULL,
  `user_id`           INT(11) DEFAULT NULL,
  `receipt_status`    VARCHAR(16) NOT NULL,          -- received|imported|duplicate|error|archived|foreign
  `order_id`          INT(11) DEFAULT NULL,
  `grandtotal`        DECIMAL(15,2) NOT NULL DEFAULT 0,
  `paid_total`        DECIMAL(15,2) NOT NULL DEFAULT 0,
  `item_count`        INT(11) NOT NULL DEFAULT 0,
  `total_qty`         DECIMAL(15,4) NOT NULL DEFAULT 0,
  `customer_name`     VARCHAR(120) DEFAULT NULL,
  `payment_method`    VARCHAR(64) DEFAULT NULL,
  `receipt_datetime`  DATETIME NULL DEFAULT NULL,    -- the TILL's sale time
  `payload_json`      LONGTEXT,
  `conflict_flags`    VARCHAR(255) DEFAULT NULL,
  `attempts`          INT(11) NOT NULL DEFAULT 0,
  `last_message`      VARCHAR(255) DEFAULT NULL,
  `created_datetime`  DATETIME NOT NULL,
  `updated_datetime`  DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `offline_ref` (`offline_ref`),
  KEY `receipt_status` (`receipt_status`),
  KEY `receipt_datetime` (`receipt_datetime`),
  KEY `outlet_id` (`outlet_id`),
  KEY `device_uuid` (`device_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;


-- ---------------------------------------------------------------------------
-- 2) site_setting.install_id — identity of this installation
-- ---------------------------------------------------------------------------
-- Generated once (here for an existing install; lazily by
-- Offline_model::install_id() if this migration is applied before any sale).
-- It never changes, so the queued sale of a till that has been offline for
-- weeks still reconciles to the right database.
-- ---------------------------------------------------------------------------
SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'install_id'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting` ADD COLUMN `install_id` VARCHAR(40) NULL DEFAULT NULL',
    'SELECT ''site_setting.install_id already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Backfill every row that has no identity yet.
UPDATE `site_setting`
   SET `install_id` = CONCAT('inst-', SUBSTRING(MD5(CONCAT(COALESCE(`site_name`, ''), NOW(), RAND())), 1, 12))
 WHERE `install_id` IS NULL OR `install_id` = '';


-- ---------------------------------------------------------------------------
-- 3) pos_devices — how much (not only how many) the till is holding
-- ---------------------------------------------------------------------------
-- The heartbeat already reports a COUNT. A count cannot be reconciled against
-- the books; the amount can. The server still never guesses: it shows the
-- last figure the till reported, with its age.
-- ---------------------------------------------------------------------------
SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pos_devices'
      AND COLUMN_NAME = 'pending_total'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `pos_devices`
       ADD COLUMN `pending_total` DECIMAL(15,2) NOT NULL DEFAULT 0,
       ADD COLUMN `pending_oldest_datetime` DATETIME NULL DEFAULT NULL',
    'SELECT ''pos_devices.pending_total already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------------
-- Verified:
--   SHOW COLUMNS FROM site_setting LIKE 'install_id';
--   SHOW COLUMNS FROM pos_devices LIKE 'pending%';
--   SELECT offline_ref, receipt_status, grandtotal, attempts FROM offline_receipts ORDER BY id DESC LIMIT 10;
--   SELECT device_label, pending_count, pending_total, pending_oldest_datetime FROM pos_devices;
-- ---------------------------------------------------------------------------
