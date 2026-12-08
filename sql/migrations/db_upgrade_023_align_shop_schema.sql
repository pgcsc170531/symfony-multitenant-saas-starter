-- =============================================================================
-- KYA-HI POS — align the Online Store schema on EXISTING (already-patched) DBs.
-- ---------------------------------------------------------------------------
-- Safe to run on ANY database, fresh or live: it only adds what is MISSING,
-- so it will not error if a column/table already exists. Run against the
-- DEFAULT database.
--
-- Use this when activation works on a freshly packaged install but not on an
-- existing live database (i.e. the live schema drifted from the package).
-- =============================================================================

SET @db = DATABASE();

-- ---------------------------------------------------------------------------
-- customers
-- ---------------------------------------------------------------------------
SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='customers' AND COLUMN_NAME='shop_password_hash');
SET @s = IF(@e=0, 'ALTER TABLE `customers` ADD COLUMN `shop_password_hash` VARCHAR(255) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='customers' AND COLUMN_NAME='shop_access_status');
SET @s = IF(@e=0, 'ALTER TABLE `customers` ADD COLUMN `shop_access_status` ENUM(''none'',''pending'',''active'',''disabled'') NOT NULL DEFAULT ''none''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='customers' AND COLUMN_NAME='shop_password_is_temp');
SET @s = IF(@e=0, 'ALTER TABLE `customers` ADD COLUMN `shop_password_is_temp` TINYINT(1) NOT NULL DEFAULT ''0''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='customers' AND COLUMN_NAME='shop_price_mode');
SET @s = IF(@e=0, 'ALTER TABLE `customers` ADD COLUMN `shop_price_mode` ENUM(''retail'',''wholesale'') NOT NULL DEFAULT ''retail''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- The new code writes `branch` when creating a customer, but older live
-- databases only have `customer_type`. Add `branch` if it is missing.
SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='customers' AND COLUMN_NAME='branch');
SET @s = IF(@e=0, 'ALTER TABLE `customers` ADD COLUMN `branch` TINYINT(4) NOT NULL DEFAULT ''0''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- shop_access_requests (create if missing, then top up any missing columns)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shop_access_requests` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `customer_id` INT(11) DEFAULT NULL,
  `fullname` VARCHAR(499) NOT NULL,
  `mobile` VARCHAR(255) NOT NULL,
  `mobile_normalized` VARCHAR(20) DEFAULT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_user_id` INT(11) DEFAULT NULL,
  `reviewed_datetime` DATETIME DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='customer_id');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `customer_id` INT(11) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='fullname');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `fullname` VARCHAR(499) NOT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='mobile');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `mobile` VARCHAR(255) NOT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='mobile_normalized');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `mobile_normalized` VARCHAR(20) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='status');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `status` ENUM(''pending'',''approved'',''rejected'') NOT NULL DEFAULT ''pending''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='reviewed_user_id');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `reviewed_user_id` INT(11) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='reviewed_datetime');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `reviewed_datetime` DATETIME DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @e = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='shop_access_requests' AND COLUMN_NAME='created_datetime');
SET @s = IF(@e=0, 'ALTER TABLE `shop_access_requests` ADD COLUMN `created_datetime` DATETIME DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- shop_login_attempts (needed for PIN login rate-limiting)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shop_login_attempts` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `mobile_normalized` VARCHAR(20) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `attempt_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mobile_normalized` (`mobile_normalized`),
  KEY `attempt_datetime` (`attempt_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
