-- KYA-HI POS — Roles & Permissions (additive only).
-- Run ONCE against the DEFAULT database (kyahi). Safe to re-run (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT '0',
  `created_user_id` INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `role_id` INT(11) NOT NULL,
  `permission` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `role_id` (`role_id`),
  UNIQUE KEY `role_perm` (`role_id`, `permission`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Seed system roles (IDs match the existing users.role_id semantics).
INSERT INTO `roles` (`id`, `name`, `description`, `is_system`) VALUES
  (1, 'Super Admin', 'Full access to everything', 1),
  (2, 'Admin', 'All features except roles & permissions', 1),
  (3, 'Manager', 'Operations without settings', 1),
  (6, 'Staff', 'Basic sales & payments', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Admin (role 2): everything except roles management.
INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (2,'dashboard'),(2,'customers'),(2,'add_customer'),(2,'edit_customer'),(2,'delete_customer'),
  (2,'customer_history'),(2,'receive_payment'),(2,'repayment_list'),(2,'debit_transaction'),
  (2,'sales'),(2,'opened_bill'),(2,'reports'),(2,'pnl'),(2,'pos'),(2,'return_order'),
  (2,'expenses'),(2,'inventory'),(2,'stock_take'),(2,'products'),(2,'product_category'),
  (2,'purchase_order'),(2,'outlets'),(2,'users'),(2,'suppliers'),(2,'system_setting'),
  (2,'payment_methods'),(2,'business_profile'),(2,'gift_card'),(2,'expense_order')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);

-- Manager (role 3): operations only, no settings / user / roles.
INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (3,'dashboard'),(3,'customers'),(3,'add_customer'),(3,'edit_customer'),(3,'customer_history'),
  (3,'receive_payment'),(3,'repayment_list'),(3,'debit_transaction'),(3,'sales'),(3,'opened_bill'),
  (3,'reports'),(3,'pnl'),(3,'pos'),(3,'return_order'),(3,'expenses'),(3,'inventory'),
  (3,'stock_take'),(3,'products'),(3,'product_category'),(3,'purchase_order'),(3,'suppliers'),(3,'gift_card')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);

-- Staff (role 6): basic sales & payments.
INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (6,'dashboard'),(6,'pos'),(6,'customers'),(6,'receive_payment'),(6,'sales'),(6,'opened_bill')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);
