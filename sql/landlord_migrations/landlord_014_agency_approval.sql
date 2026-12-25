-- ============================================================================
-- landlord_014_agency_approval.sql
--
-- 10 §5 — the delivery agency's 14-day trial starts the day it is ENDORSED,
-- not the day it signed up.
--
-- Signing up only creates the agency (it needs its portal to upload papers and
-- collect endorsements). The moment the trust gate completes — papers accepted
-- by the platform AND two endorsements from two different shops — the registry
-- records that approval and starts the trial clock from that date.
--
-- ADDITIVE ONLY: one nullable column on `tenants`.
-- Applied live 2026-12-25.
-- ============================================================================

ALTER TABLE `tenants`
  ADD COLUMN IF NOT EXISTS `agency_approved_at` DATETIME NULL AFTER `trial_ends`;
