-- KYA-HI POS — Notifications + Daily Reporting (additive only).
-- Run ONCE against the DEFAULT database (kyahi). Safe to re-run (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) DEFAULT NULL,
  `type` VARCHAR(50) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `message` TEXT,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT '0',
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `is_read` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `daily_reports` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `report_date` DATE NOT NULL,
  `outlet_id` INT(11) NOT NULL DEFAULT '0',
  `total_sales` DECIMAL(14,2) NOT NULL DEFAULT '0.00',
  `total_stock_in` DECIMAL(14,2) NOT NULL DEFAULT '0.00',
  `total_expenses` DECIMAL(14,2) NOT NULL DEFAULT '0.00',
  `cash_total` DECIMAL(14,2) NOT NULL DEFAULT '0.00',
  `transfer_total` DECIMAL(14,2) NOT NULL DEFAULT '0.00',
  `other_payment_total` DECIMAL(14,2) NOT NULL DEFAULT '0.00',
  `cashier_data` TEXT,
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_date_outlet` (`report_date`, `outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
