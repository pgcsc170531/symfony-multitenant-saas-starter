-- KYA-HI POS — Business Profile upgrade (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- Safe to re-run manually only if you remove already-added columns first;
-- the application code also checks column existence, so it will not break.

ALTER TABLE `site_setting`
  ADD COLUMN `business_type` VARCHAR(50) NOT NULL DEFAULT 'general_merchant',
  ADD COLUMN `default_language` VARCHAR(20) NOT NULL DEFAULT 'english',
  ADD COLUMN `setup_completed` TINYINT(1) NOT NULL DEFAULT '0',
  ADD COLUMN `owner_name` VARCHAR(255) NOT NULL DEFAULT '',
  ADD COLUMN `business_phone` VARCHAR(50) NOT NULL DEFAULT '',
  ADD COLUMN `business_address` VARCHAR(255) NOT NULL DEFAULT '',
  ADD COLUMN `price_model` VARCHAR(50) NOT NULL DEFAULT 'purchase_retail';

ALTER TABLE `products`
  ADD COLUMN `wholesale_price` DECIMAL(10,2) NOT NULL DEFAULT '0.00';
