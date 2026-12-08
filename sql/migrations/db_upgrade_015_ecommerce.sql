-- =============================================================================
-- KYA-HI POS — Mini E-Commerce (Customer Self-Service Portal) — additive only.
-- Run ONCE against the DEFAULT database (kyahi).
-- Safe to re-run only if you remove already-added columns first; the
-- application code also checks column existence, so it will not break.
-- Full specification: docs/ECOMMERCE_PROPOSAL.md
-- =============================================================================

-- ---------------------------------------------------------------------------
-- 1. Storefront orders (kept in shop_* tables until paid + confirmed)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shop_orders` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(30) NOT NULL,          -- e.g. SO-20260910-0001
  `customer_id` INT(11) NOT NULL,
  `customer_name` VARCHAR(499) NOT NULL,
  `customer_mobile` VARCHAR(255) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `delivery_fee` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `grandtotal` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `fulfillment` ENUM('pickup','delivery') NOT NULL DEFAULT 'pickup',
  `pickup_outlet_id` INT(11) DEFAULT NULL,
  `delivery_address` TEXT,
  `delivery_city` VARCHAR(255) DEFAULT NULL,
  `payment_mode` ENUM('cod','bank_transfer') NOT NULL DEFAULT 'cod',
  `payment_status` ENUM('unpaid','pending_confirmation','paid','declined') NOT NULL DEFAULT 'unpaid',
  `status` ENUM('pending','confirmed','processing','ready_for_pickup','shipped','delivered','picked_up','cancelled') NOT NULL DEFAULT 'pending',
  `note` TEXT,
  `pos_order_id` INT(11) DEFAULT NULL,          -- set once mirrored into `orders`
  `assigned_shipper_id` INT(11) DEFAULT NULL,   -- users.id (role 7)
  `shipped_datetime` DATETIME DEFAULT NULL,
  `delivered_datetime` DATETIME DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  `updated_user_id` INT(11) DEFAULT NULL,
  `updated_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  KEY `status` (`status`),
  KEY `payment_status` (`payment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `shop_order_items` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_id` INT(11) NOT NULL,
  `product_id` INT(11) NOT NULL,
  `product_code` VARCHAR(499) NOT NULL,
  `product_name` VARCHAR(499) NOT NULL,
  `price` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `qty` INT(11) NOT NULL DEFAULT '1',
  `line_total` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `stock_status` ENUM('available','partial','out_of_stock') NOT NULL DEFAULT 'available',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `shop_order_payments` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_id` INT(11) NOT NULL,
  `payment_method_id` INT(11) DEFAULT NULL,
  `payment_method_name` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `proof_file` VARCHAR(255) DEFAULT NULL,        -- uploaded image in assets/upload/shop_payments/
  `status` ENUM('pending_confirmation','paid','declined') NOT NULL DEFAULT 'pending_confirmation',
  `confirmed_user_id` INT(11) DEFAULT NULL,
  `confirmed_datetime` DATETIME DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- ---------------------------------------------------------------------------
-- 2. Customer access (phone + admin-issued PIN login — no SMS, no OTP)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shop_access_requests` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `customer_id` INT(11) DEFAULT NULL,          -- null until admin links/creates a customer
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

-- ---------------------------------------------------------------------------
-- 3. Settings toggle (existing Setting > system_setting.php gets an "Online Store" section)
-- ---------------------------------------------------------------------------
ALTER TABLE `site_setting`
  ADD COLUMN `ecommerce_enabled` TINYINT(1) NOT NULL DEFAULT '0',
  ADD COLUMN `ecommerce_delivery_fee` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  ADD COLUMN `ecommerce_free_delivery_threshold` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  ADD COLUMN `ecommerce_low_stock_threshold` INT(11) NOT NULL DEFAULT '5',
  ADD COLUMN `ecommerce_outlet_id` INT(11) NOT NULL DEFAULT '0',
  ADD COLUMN `ecommerce_checkout_stock_policy` ENUM('block','allow_backorder') NOT NULL DEFAULT 'block',
  ADD COLUMN `ecommerce_welcome_title` VARCHAR(255) NOT NULL DEFAULT '',
  ADD COLUMN `ecommerce_welcome_message` TEXT;

-- ---------------------------------------------------------------------------
-- 4. Shipper role (7) + permissions
--    Super Admin (1) bypasses permission checks (existing convention).
-- ---------------------------------------------------------------------------
INSERT INTO `roles` (`id`, `name`, `description`, `is_system`) VALUES
  (7, 'Shipper / Delivery', 'Assigned delivery orders only', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Admin (2) and Manager (3): full online-store back office.
-- Shipper (7): only the shipping screens (view assigned, mark shipped/delivered).
INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (2,'shop_orders'),(2,'shop_orders_confirm'),(2,'shop_shipping'),(2,'shop_access_requests'),
  (3,'shop_orders'),(3,'shop_orders_confirm'),(3,'shop_shipping'),(3,'shop_access_requests'),
  (7,'shop_shipping')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);
