-- =============================================================================
-- KYA-HI POS — Sale edit audit log (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- One row per completed-sale edit: who edited it, when, the before/after
-- item snapshot and the grand-total change.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `sale_edits` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_id` INT(11) NOT NULL DEFAULT '0',
  `edited_user_id` INT(11) NOT NULL DEFAULT '0',
  `edited_datetime` DATETIME NOT NULL,
  `old_grandtotal` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `new_grandtotal` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `before_json` LONGTEXT,
  `after_json` LONGTEXT,
  `note` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `edited_datetime` (`edited_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
