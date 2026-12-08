-- KYA-HI POS — Customer Ledger (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- Safe to re-run (uses CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS `customer_ledger` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `customer_id` INT(11) NOT NULL,
  `entry_type` ENUM('debit','credit') NOT NULL DEFAULT 'debit',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  `payment_method_id` INT(11) DEFAULT NULL,
  `payment_method_name` VARCHAR(100) DEFAULT NULL,
  `reference_id` VARCHAR(100) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_user_id` INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
