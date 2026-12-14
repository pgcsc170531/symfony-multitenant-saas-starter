-- ============================================================================
-- SALEPOINT — landlord_002_branch_api.sql
-- ============================================================================
-- Adds the branch-API fields to an ALREADY PROVISIONED registry.
-- `sql/landlord_schema.sql` is the single source of truth for a FRESH registry.
--
--   mysql -u root -p sp_landlord < sql/landlord_migrations/landlord_002_branch_api.sql
--
-- Idempotent: MariaDB supports ADD COLUMN IF NOT EXISTS.
-- ============================================================================

ALTER TABLE `tenant_links`
  ADD COLUMN IF NOT EXISTS `api_base_url`       VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `api_token_cipher`   VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `api_token_hash`     CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS `api_token_rotated_at` DATETIME NULL,
  ADD COLUMN IF NOT EXISTS `api_scopes`         VARCHAR(255) NOT NULL DEFAULT 'report:read,documents:read,status:read',
  ADD COLUMN IF NOT EXISTS `last_ok_at`         DATETIME NULL,
  ADD COLUMN IF NOT EXISTS `last_error`         VARCHAR(255) NULL;

-- A supply request can be declined explicitly (B2).
ALTER TABLE `tenant_links`
  MODIFY COLUMN `status` ENUM('invited','active','paused','revoked','rejected')
    NOT NULL DEFAULT 'invited';

-- A hash is looked up (branch side), so it must be unique; NULLs are exempt.
ALTER TABLE `tenant_links`
  ADD UNIQUE KEY IF NOT EXISTS `uq_api_token_hash` (`api_token_hash`);
