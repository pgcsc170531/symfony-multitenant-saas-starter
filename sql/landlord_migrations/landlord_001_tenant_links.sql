-- ============================================================================
-- SALEPOINT — landlord_001_tenant_links.sql
-- ============================================================================
-- Applies the S11 supply-network table to an ALREADY PROVISIONED registry.
--
-- Why this folder exists: `sql/migrations/` is the *tenant* migration history —
-- `Tenancy\TenantSchema::migrationFiles()` globs `db_upgrade_*.sql` and runs each
-- file against every tenant database. The registry is a different database with
-- a different lifecycle, so its one-off changes live here and are run by hand
-- (or by the operator before a deploy):
--
--   mysql -u root -p sp_landlord < sql/landlord_migrations/landlord_001_tenant_links.sql
--
-- `sql/landlord_schema.sql` is still the single source of truth for a FRESH
-- registry; this file only exists so a live one can be brought up to date.
--
-- Idempotent: safe to run more than once.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `tenant_links` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_tenant_id` INT UNSIGNED NOT NULL,
  `buyer_tenant_id`    INT UNSIGNED NOT NULL,
  `status`             ENUM('invited','active','paused','revoked','rejected') NOT NULL DEFAULT 'invited',
  `match_mode`         ENUM('code','map') NOT NULL DEFAULT 'code',
  `price_source`       ENUM('retail','wholesale','supplier') NOT NULL DEFAULT 'wholesale',
  `grade`              ENUM('group','network') NOT NULL DEFAULT 'group',
  `credit_limit`       DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `auto_deliver`       TINYINT(1) NOT NULL DEFAULT 1,
  `notes`              VARCHAR(255) NULL,
  `requested_by`       INT UNSIGNED NULL,
  `approved_by`        INT UNSIGNED NULL,
  `approved_datetime`  DATETIME NULL,
  `created_datetime`   DATETIME NOT NULL,
  `updated_datetime`   DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_link_pair` (`supplier_tenant_id`, `buyer_tenant_id`),
  KEY `ix_buyer_status` (`buyer_tenant_id`, `status`),
  KEY `ix_supplier_status` (`supplier_tenant_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verified:
-- SELECT l.id, s.tenant_key AS supplier, b.tenant_key AS buyer, l.status
--   FROM tenant_links l
--   JOIN tenants s ON s.id = l.supplier_tenant_id
--   JOIN tenants b ON b.id = l.buyer_tenant_id;
