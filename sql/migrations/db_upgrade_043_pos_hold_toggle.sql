-- ============================================================================
-- KYA-HI POS — db_upgrade_043_pos_hold_toggle.sql
-- ============================================================================
-- Purpose : Give the business a master switch for the POS "Hold bill" feature.
--
--           ON  (default) : today's behaviour. WHO may hold is still decided by
--                           the role permission `pos.hold` in Roles & Permissions.
--           OFF           : the Hold button is not rendered, a hold POST is refused,
--                           the hold slip (pos/view_hold) redirects away, and the
--                           "Opened Hold" list/button is empty/hidden.
--
--           Read by Constant_model::get_pos_hold_enabled(); edited in
--           Settings -> Business Profile -> Business Preferences.
--
-- Safe to run more than once (idempotent).
-- ============================================================================

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'pos_hold_enabled'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting` ADD COLUMN `pos_hold_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `discount_enabled`',
    'SELECT ''site_setting.pos_hold_enabled already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verified:
-- SELECT id, pos_hold_enabled FROM site_setting;
