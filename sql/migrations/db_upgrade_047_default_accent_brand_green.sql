-- ============================================================================
-- KYA-HI POS — db_upgrade_047_default_accent_brand_green.sql
-- ============================================================================
-- Purpose : Make the Salepoint brand green (#0F766E) the DEFAULT accent instead
--           of the PaySync-era blue (#2563EB). The accent is still per business
--           and still edited in Settings -> Business Profile; this only changes
--           what a business gets before it chooses.
--
--           Why green: the app mark (favicon, PWA icons, the "Powered by
--           Salepoint.ng" footer line) is a capital S on #0F766E. A blue accent
--           next to a green mark reads as two products.
--
--           Rows still holding the old default are moved to the new one in the
--           same step. A business that deliberately re-picked #2563EB in the
--           colour picker is indistinguishable from one that never opened the
--           setting, so the rebrand wins and the business can change it back in
--           one click. Nothing else on the row is read or written.
--
-- Additive + idempotent. Safe to run more than once.
-- ============================================================================

-- 1. The column default (new installs / any insert that omits the column).
ALTER TABLE `site_setting`
    ALTER COLUMN `primary_color` SET DEFAULT '#0F766E';

-- 2. Existing rows that never left the old default.
UPDATE `site_setting`
   SET `primary_color` = '#0F766E'
 WHERE `primary_color` IS NULL
    OR `primary_color` = ''
    OR UPPER(`primary_color`) = '#2563EB';

-- Verified:
-- SELECT id, primary_color FROM site_setting;
