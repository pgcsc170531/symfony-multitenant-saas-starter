-- 009 — the queue row carries the signup's identity until the worker runs.
--
-- A self-service signup provisions inline, so the common case never needs this.
-- When that inline run fails (database server busy, a migration error) the
-- visitor's chosen password and shop type must survive in the queue row —
-- otherwise the worker that finishes the job an hour later would invent a
-- temporary password nobody can read, and the owner would be locked out of the
-- shop they just created.
--
-- Additive only: one nullable JSON column, no rewrite of existing rows.
-- Applied live 2026-12-24.

ALTER TABLE `provisioning_queue`
  ADD COLUMN IF NOT EXISTS `payload` JSON NULL AFTER `last_error`;
