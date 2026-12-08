-- =============================================================================
-- KYA-HI POS — Online Store price mode (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- The application also checks column existence, so it will not break.
-- =============================================================================

ALTER TABLE `site_setting`
  ADD COLUMN `ecommerce_price_mode` ENUM('retail','wholesale') NOT NULL DEFAULT 'retail';
