-- ============================================================================
-- KYA-HI POS — db_upgrade_044_primary_color.sql
-- ============================================================================
-- Purpose : Let the business choose its primary (accent) colour from
--           Settings -> Business Profile. The colour drives:
--             * the sidebar rail's glow (edus-style gradient),
--             * active navigation rows,
--             * primary buttons and links in the app shell.
--
--           Stored as a 7-character hex (#RRGGBB). The default is PaySync's
--           accent blue #2563EB, so an install that never opens the setting
--           looks exactly as it does today.
--
--           Secondary states are derived in application/helpers/theme_helper.php
--           (dark = 12% black, soft = 12% alpha) so only ONE value is stored.
--
-- Safe to run more than once (idempotent).
-- ============================================================================

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'primary_color'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting` ADD COLUMN `primary_color` CHAR(7) NOT NULL DEFAULT ''#2563EB'' AFTER `site_logo`',
    'SELECT ''site_setting.primary_color already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verified:
-- SELECT id, primary_color FROM site_setting;
