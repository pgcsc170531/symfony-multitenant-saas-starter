-- =============================================================================
-- KYA-HI POS — Online Store options (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- Safe to re-run only if you remove already-added columns first; the
-- application code also checks column existence, so it will not break.
-- =============================================================================

ALTER TABLE `site_setting`
  ADD COLUMN `ecommerce_show_images` TINYINT(1) NOT NULL DEFAULT '0',
  ADD COLUMN `ecommerce_landing_page` ENUM('shop','customer_login','admin_login') NOT NULL DEFAULT 'shop';
