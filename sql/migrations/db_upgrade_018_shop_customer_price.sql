-- =============================================================================
-- KYA-HI POS — per-customer storefront price override (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- A customer with shop_price_mode = 'wholesale' sees wholesale prices on the
-- online store instead of the site-wide default. The application also checks
-- column existence, so it will not break.
-- =============================================================================

ALTER TABLE `customers`
  ADD COLUMN `shop_price_mode` ENUM('retail','wholesale') NOT NULL DEFAULT 'retail';
