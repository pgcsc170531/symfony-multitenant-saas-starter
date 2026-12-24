-- ============================================================================
-- SALEPOINT — landlord_003_console_permissions.sql
-- ============================================================================
-- Console permissions for an ALREADY PROVISIONED registry (F7.2).
-- `sql/landlord_schema.sql` is the single source of truth for a FRESH registry.
--
--   mysql -u root -p sp_landlord < sql/landlord_migrations/landlord_003_console_permissions.sql
--
-- Idempotent: CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and a MODIFY ENUM that
-- only widens the column (no row is rewritten).
--
-- WHAT THIS CHANGES
--   • `landlord_users.role` gains `billing` and `support` (the enum keeps
--     `owner` and `operator`; no existing value is touched).
--   • `landlord_role_permissions` holds one key per thing an operator may do.
--     The keys are `App\Security\ConsolePermissionCatalogue::KEYS`.
--     `owner` is implicit (every key) and has no rows; a role with no rows is
--     refused. `operator` (the column default) is read-only, so an account
--     created before roles existed does not keep full access by accident.
-- ============================================================================

ALTER TABLE `landlord_users`
  MODIFY COLUMN `role` ENUM('owner','operator','billing','support')
    NOT NULL DEFAULT 'operator';

CREATE TABLE IF NOT EXISTS `landlord_role_permissions` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role`       VARCHAR(20)  NOT NULL,
  `permission` VARCHAR(60)  NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_permission` (`role`, `permission`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `landlord_role_permissions` (`role`, `permission`) VALUES
  ('billing','console.view'),('billing','console.tenant.view'),('billing','console.billing.view'),
  ('billing','console.billing.manage'),('billing','console.audit.view'),
  ('support','console.view'),('support','console.tenant.view'),('support','console.billing.view'),
  ('support','console.audit.view'),
  ('operator','console.view'),('operator','console.tenant.view'),('operator','console.billing.view'),
  ('operator','console.audit.view');
