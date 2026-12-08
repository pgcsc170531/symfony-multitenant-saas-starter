-- KYA-HI POS — "This server is always online" deployment mode (additive only).
-- Run ONCE against the DEFAULT database (kyahidb) on every installation.
-- Idempotent: guarded with information_schema, so a second run is a no-op.
--
-- Why: the offline POS is only useful when the browser and the server are on
-- DIFFERENT machines across a link that can drop. When the whole stack runs on
-- one PC (a local host, usually with no internet at all) the offline machinery
-- is pure downside: navigator.onLine is false, so sales get queued instead of
-- posted to the server sitting in the same box.
--
-- Values of site_setting.pos_always_online:
--   'auto' (default) -> always online when the app is served from localhost /
--                       127.0.0.1 / ::1 (detected in Offline_model::host_is_local()).
--                       Private/LAN addresses are NOT auto-forced: a LAN install
--                       with tablets is a legitimate offline-POS customer.
--   'yes'            -> always online on every host; the offline POS is off.
--   'no'             -> never auto-force; the offline POS is governed only by
--                       the existing offline_pos_enabled switch.
--
-- When POS is "always online":
--   * Offline_model::is_enabled() returns false, so every offline endpoint is inert;
--   * the POS header skips the manifest / pill / pos-offline.js and instead runs a
--     small teardown that unregisters the service worker and deletes its caches.
--
-- The application reads this column behind a field_exists() guard, so deploying
-- the code before running this migration changes nothing.

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'site_setting'
      AND COLUMN_NAME = 'pos_always_online'
);

SET @sql := IF(@has_col = 0,
    'ALTER TABLE `site_setting`
       ADD COLUMN `pos_always_online` VARCHAR(10) NOT NULL DEFAULT ''auto''',
    'SELECT ''site_setting.pos_always_online already present'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------------
-- Verified:
--   SHOW COLUMNS FROM site_setting LIKE 'pos_always_online';
--   SELECT pos_always_online, offline_pos_enabled FROM site_setting;
-- ---------------------------------------------------------------------------
