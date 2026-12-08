-- ============================================================================
-- KYA-HI POS — db_upgrade_026_low_stock_threshold.sql
-- ============================================================================
-- Purpose : Make the "low stock" warning level configurable from the business
--           profile instead of being hard-coded to 5.
--
--           Dashboard widgets / lists use it:
--             - Dashboard::dashboard_data()   (low_stock widget)
--             - Dashboard::low_stock()        (View all -> Low stock)
--             - Dashboard::notifications()    (admin login popup)
--
-- Safe to run more than once (idempotent).
-- ============================================================================

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'low_stock_threshold'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting` ADD COLUMN `low_stock_threshold` INT(11) NOT NULL DEFAULT 5 AFTER `show_percentage`',
    'SELECT ''site_setting.low_stock_threshold already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verified:
-- SELECT id, low_stock_threshold FROM site_setting;
