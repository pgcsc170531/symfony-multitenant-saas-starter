-- -----------------------------------------------------------------------------
-- landlord_007 — re-checking a recorded failure.
--
-- The health screen can send a failure again (GET only) to answer the one
-- question an operator actually has after a deploy: "is it still broken?".
-- That needs three things app_errors did not carry:
--
--   host               the hostname the request came in on, so the replay lands
--                      on the same business;
--   last_checked_at    when the row was last re-checked;
--   last_check_status  what the replay answered (HTTP status).
--
-- ADDITIVE ONLY. Two columns remember a diagnosis; the failure itself is never
-- edited by a check — only a deliberate "clear" removes a row, and that is
-- written to the audit trail.
-- -----------------------------------------------------------------------------

ALTER TABLE `app_errors`
  ADD COLUMN IF NOT EXISTS `host`              VARCHAR(120) NULL DEFAULT NULL AFTER `tenant_key`,
  ADD COLUMN IF NOT EXISTS `last_checked_at`   DATETIME     NULL DEFAULT NULL AFTER `hits`,
  ADD COLUMN IF NOT EXISTS `last_check_status` SMALLINT     NULL DEFAULT NULL AFTER `last_checked_at`;

-- Rows written before the column existed carry the hostname in tenant_key: the
-- writer falls back to the request host when no tenant key is in the request,
-- so the replay works on the rows already on disk too.
UPDATE `app_errors`
   SET `host` = `tenant_key`
 WHERE `host` IS NULL
   AND `tenant_key` LIKE '%.%';
