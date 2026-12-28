-- 010 — `pending_activation`: provisioned, not yet trading.
--
-- Until now a business had two ways to be "on the platform": `active` (it may
-- sell) or `suspended` (it may not). There was no honest state for a shop that
-- exists — database built, owner can sign in and read the Subscription desk —
-- but has never paid and was never granted a trial. Faking it as `active` meant
-- the console could not answer "who is live", and the billing ladder had
-- nothing to enforce (no agreement, no trial date → nothing to measure).
--
-- `trial_days` is what makes the state reachable: NULL = the platform default
-- (14 days), 0 = no trial, so provisioning finishes in `pending_activation`
-- and the first paid period (`billing.activate`) flips it to `active`.
--
-- Additive only: one enum value, one nullable column, no data rewrite. Every
-- existing row keeps its status.
-- Applied live 2026-12-24.

ALTER TABLE `tenants`
  MODIFY COLUMN `status`
    ENUM('requested','provisioning','pending_activation','active','suspended','closed','failed')
    NOT NULL DEFAULT 'requested',
  ADD COLUMN IF NOT EXISTS `trial_days` INT UNSIGNED NULL AFTER `trial_ends`;
