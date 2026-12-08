-- KYA-HI POS — Product percentage (additive only).
-- Run ONCE against the DEFAULT database (kyahidb).
-- Safe to re-run only if you remove already-added columns first; the
-- application code also checks column existence, so it will not break.

ALTER TABLE `products`
  ADD COLUMN `percentage` DECIMAL(5,2) NOT NULL DEFAULT '0.00' AFTER `wholesale_price`;

ALTER TABLE `site_setting`
  ADD COLUMN `show_percentage` TINYINT(1) NOT NULL DEFAULT '1' AFTER `auto_product_code`;
