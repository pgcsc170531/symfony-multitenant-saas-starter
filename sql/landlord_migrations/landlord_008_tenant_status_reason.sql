-- -----------------------------------------------------------------------------
-- landlord_008 — why a business is in the state it is in.
--
-- The billing ladder (F7.3, `app:tenant:enforce`) runs daily: inside the grace
-- window it warns, once the grace is over it makes the shop read-only. The
-- legacy registry carried `tenants.status_reason` for exactly this and the
-- Symfony registry did not, so the ladder had nowhere to say "payment overdue
-- since 2026-12-01; grace until 2026-12-08" — and no way to tell a second run
-- from the first (it would have written the same audit row every night).
--
-- ADDITIVE ONLY.
-- -----------------------------------------------------------------------------

ALTER TABLE `tenants`
  ADD COLUMN IF NOT EXISTS `status_reason` VARCHAR(190) NULL DEFAULT NULL AFTER `status`;
