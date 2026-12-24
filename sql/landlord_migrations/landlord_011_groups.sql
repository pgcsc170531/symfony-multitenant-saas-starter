-- -----------------------------------------------------------------------------
-- landlord_011 — groups of companies: a parent pointer, one payer, one bill.
--
-- WHY. A group of companies already exists as a set of `tenant_links` rows
-- (`grade='group'`), but nothing names the group: there is no parent pointer,
-- so the console cannot list a group as a thing, a tenant that already trades
-- cannot be adopted into one after the fact, and every child is invoiced on its
-- own. This migration makes the group a first-class object of the registry:
--
--   `tenants.kind`             business or agency — one registry, one
--                              provisioner, one billing engine (06 §4);
--   `tenants.parent_tenant_id` the HQ; NULL = not in a group (an HQ is NULL);
--   `tenants.billing_mode`     `self` = invoiced on its own, `group` = its line
--                              appears on the HQ's invoice and it is never
--                              invoiced directly;
--   `invoices.payer_tenant_id` who pays; NULL = `tenant_id` (today's rule);
--   `invoice_lines.tenant_id`  which child a line buys a period for.
--
-- ADDITIVE ONLY: no column is dropped or renamed, no row is rewritten. Every
-- existing tenant keeps `kind='business'`, `parent_tenant_id=NULL`,
-- `billing_mode='self'` — exactly today's behaviour.
-- Applied live 2026-12-25.
-- -----------------------------------------------------------------------------

ALTER TABLE `tenants`
  ADD COLUMN IF NOT EXISTS `kind`             ENUM('business','agency') NOT NULL DEFAULT 'business' AFTER `status`,
  ADD COLUMN IF NOT EXISTS `parent_tenant_id` INT UNSIGNED NULL AFTER `kind`,
  ADD COLUMN IF NOT EXISTS `billing_mode`     ENUM('self','group') NOT NULL DEFAULT 'self' AFTER `parent_tenant_id`,
  ADD KEY IF NOT EXISTS `ix_parent` (`parent_tenant_id`);

ALTER TABLE `invoices`
  ADD COLUMN IF NOT EXISTS `payer_tenant_id` INT UNSIGNED NULL AFTER `tenant_id`,
  ADD KEY IF NOT EXISTS `ix_payer` (`payer_tenant_id`);

ALTER TABLE `invoice_lines`
  ADD COLUMN IF NOT EXISTS `tenant_id` INT UNSIGNED NULL AFTER `invoice_id`,
  ADD KEY IF NOT EXISTS `ix_line_tenant` (`tenant_id`);
