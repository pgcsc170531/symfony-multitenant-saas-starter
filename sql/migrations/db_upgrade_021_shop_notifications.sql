-- =============================================================================
-- KYA-HI POS — customer order notifications (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- One row per order-stage transition for a customer; drives the bell icon
-- and browser notifications. The application checks table existence, so it
-- will not break.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `shop_notifications` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `customer_id` INT(11) NOT NULL DEFAULT '0',
  `order_id` INT(11) NOT NULL DEFAULT '0',
  `order_number` VARCHAR(40) NOT NULL DEFAULT '',
  `stage` VARCHAR(40) NOT NULL DEFAULT '',
  `message` VARCHAR(255) NOT NULL DEFAULT '',
  `read_at` DATETIME NULL DEFAULT NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
