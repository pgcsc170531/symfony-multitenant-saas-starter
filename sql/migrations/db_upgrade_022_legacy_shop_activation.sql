-- =============================================================================
-- KYA-HI POS — minimal Online Store activation patch for OLD databases.
-- ---------------------------------------------------------------------------
-- Run this ONCE on a live database that does NOT yet have the online-store
-- (db_upgrade_015) columns. It adds ONLY what is required for:
--   1. a customer to submit an access request (shop_access_requests),
--   2. the admin to activate it (customers.shop_* columns),
--   3. the customer to log in with the issued PIN (shop_login_attempts).
--
-- For the FULL online store (orders/payments/shipping/notifications), run
-- db_upgrade_015_ecommerce.sql then db_upgrade_016..021 in order instead.
-- =============================================================================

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
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `mobile_normalized` (`mobile_normalized`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `shop_login_attempts` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `mobile_normalized` VARCHAR(20) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `attempt_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mobile_normalized` (`mobile_normalized`),
  KEY `attempt_datetime` (`attempt_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

ALTER TABLE `customers`
  ADD COLUMN `shop_password_hash` VARCHAR(255) DEFAULT NULL,
  ADD COLUMN `shop_access_status` ENUM('none','pending','active','disabled') NOT NULL DEFAULT 'none',
  ADD COLUMN `shop_password_is_temp` TINYINT(1) NOT NULL DEFAULT '0';
