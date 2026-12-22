-- ============================================================================
-- KYA-HI POS — db_upgrade_053_shop_frictionless.sql
-- ============================================================================
-- Purpose : Online Store — take the friction out of the first order.
--
--   ecommerce_open_signup     1 = a new customer becomes ACTIVE the moment they
--                                 type their name on the storefront and can
--                                 order straight away (a 4-digit PIN is issued
--                                 for their other devices).
--                             0 = the old flow: the request waits for the shop
--                                 to activate it and hand over the PIN.
--                             Default 1.
--
--   ecommerce_show_prices     1 = visitors (not signed in) see the prices.
--                             0 = visitors see the catalogue, prices appear
--                                 after they sign in.
--                             Default 1.
--
--   ecommerce_discount_percent  storefront-wide promo, 0 = none. Applied to
--                               every price the online store quotes (and so to
--                               the order it writes). Clamped 0..90 in code.
--                               Default 0.
--
--   ecommerce_show_images     Product photos are now ON by default: a shop that
--                             never touched the switch (still on the old default
--                             0) gets photos; an owner who wants text-only cards
--                             turns it off again in one click.
--
-- Additive + idempotent. Safe to run more than once.
-- ============================================================================

-- 1. The three new switches.
ALTER TABLE `site_setting`
    ADD COLUMN IF NOT EXISTS `ecommerce_open_signup` TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS `ecommerce_show_prices` TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS `ecommerce_discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00;

-- 2. Existing rows still on the old "photos off" default.
UPDATE `site_setting`
   SET `ecommerce_show_images` = 1
 WHERE `ecommerce_show_images` = 0;
