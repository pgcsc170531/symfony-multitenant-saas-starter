-- ============================================================================
-- landlord_015_agency_rider_link.sql
--
-- 10 §7 A3 — the rider's own phone page: one magic link per job, one code.
--
-- A rider has no login on the platform (A-Q7). The agency issues a link for ONE
-- job; the rider opens it on a phone and types the six-digit code the
-- dispatcher reads out (the second factor, so a forwarded link is not enough).
-- After that the page shows the job and the three moves the rider can make:
-- picked up, delivered, failed — each pushed to the shop exactly as the portal
-- does it.
--
-- The token and the code are stored hashed: this table is read by the operator,
-- never by whoever finds a printout.
--
-- ADDITIVE ONLY: five nullable columns and one index on `delivery_requests`.
-- Applied live 2026-12-25.
-- ============================================================================

ALTER TABLE `delivery_requests`
  ADD COLUMN IF NOT EXISTS `rider_token_hash`  CHAR(64) NULL AFTER `rider_phone`,
  ADD COLUMN IF NOT EXISTS `rider_token_at`    DATETIME NULL AFTER `rider_token_hash`,
  ADD COLUMN IF NOT EXISTS `rider_otp_hash`    CHAR(64) NULL AFTER `rider_token_at`,
  ADD COLUMN IF NOT EXISTS `rider_otp_expires` DATETIME NULL AFTER `rider_otp_hash`,
  ADD COLUMN IF NOT EXISTS `rider_verified_at` DATETIME NULL AFTER `rider_otp_expires`;

ALTER TABLE `delivery_requests`
  ADD INDEX IF NOT EXISTS `ix_rider_token` (`rider_token_hash`);
