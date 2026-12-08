-- KYA-HI POS — Multi-outlet stock take (additive only).
-- Run ONCE against the DEFAULT database (kyahi).

ALTER TABLE `site_setting`
  ADD COLUMN `multi_outlet` TINYINT(1) NOT NULL DEFAULT 0 AFTER `auto_product_code`;

ALTER TABLE `stock_take_items`
  ADD COLUMN `outlet_id` INT(11) NOT NULL DEFAULT 0 AFTER `stock_take_id`;
