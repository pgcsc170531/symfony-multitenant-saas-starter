-- ============================================================================
-- KYA-HI POS — db_upgrade_045_dashboard_visibility.sql
-- ============================================================================
-- Purpose : Let the business choose whether the dashboard's money cards open
--           masked or with their figures showing.
--
--           Today every pulse card (today's sales, purchases, expenses, cash
--           flow, returns, supplier payable) starts masked and each eye icon
--           reveals one figure. A shop that works behind a counter with no
--           walk-in trade reads that as a chore; a shop with customers looking
--           over the counter reads it as protection. It is a business decision,
--           so it belongs in Settings -> Business Profile, not in code.
--
--           1 = start masked (the current behaviour, and the default for every
--               existing install), 0 = start showing.
--
-- Safe to run more than once (idempotent).
-- ============================================================================

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'dashboard_values_hidden'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting` ADD COLUMN `dashboard_values_hidden` TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_percentage`',
    'SELECT ''site_setting.dashboard_values_hidden already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verified:
-- SELECT id, dashboard_values_hidden FROM site_setting;
