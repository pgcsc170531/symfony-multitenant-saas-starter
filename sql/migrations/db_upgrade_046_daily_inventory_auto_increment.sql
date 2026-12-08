-- ============================================================================
-- KYA-HI POS — db_upgrade_046_daily_inventory_key_and_code.sql
-- ============================================================================
-- Purpose : `daily_inventory` could not accept a row, so every sale died at the
--           last step (after the order and its payments were written):
--
--             Error 1364: Field 'id' doesn't have a default value
--
--           Two defects together:
--             1. `id` was INT NOT NULL with no default and no AUTO_INCREMENT, and
--                the table had no primary key — MySQL refuses AUTO_INCREMENT
--                without one;
--             2. `product_id` was INT while the only writer
--                (Constant_model::update_daily_count) passes the product CODE
--                ("DEMO001"), so the value was coerced to 0 and the per-day
--                count could never match the product again.
--
--           This widens `product_id` to the code the application actually uses,
--           makes `id` the key, and keeps every existing row. Nothing is dropped.
--
-- Safe to run more than once (idempotent).
-- ============================================================================

ALTER TABLE `daily_inventory`
  MODIFY COLUMN `product_id` VARCHAR(499) NOT NULL;

SET @has_pk := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'daily_inventory'
      AND INDEX_NAME = 'PRIMARY'
);

SET @sql := IF(@has_pk = 0,
    'ALTER TABLE `daily_inventory` ADD PRIMARY KEY (`id`)',
    'SELECT ''daily_inventory already has a primary key'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @is_auto := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'daily_inventory'
      AND COLUMN_NAME = 'id'
      AND EXTRA LIKE '%auto_increment%'
);

SET @sql := IF(@is_auto = 0,
    'ALTER TABLE `daily_inventory` MODIFY COLUMN `id` INT(11) NOT NULL AUTO_INCREMENT',
    'SELECT ''daily_inventory.id is already AUTO_INCREMENT'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verified:
-- SHOW COLUMNS FROM daily_inventory;
