-- =============================================================================
-- KYA-HI POS — Online Store payment guidelines (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- The application also checks column existence, so it will not break.
-- =============================================================================

ALTER TABLE `site_setting`
  ADD COLUMN `payment_whatsapp_number` VARCHAR(30) NOT NULL DEFAULT '',
  ADD COLUMN `payment_bank_name` VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN `payment_account_name` VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN `payment_account_number` VARCHAR(40) NOT NULL DEFAULT '';
