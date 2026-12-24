-- =============================================================================
-- Salepoint ONLINE — platform registry schema (landlord tier)
--
-- This file is the single source of truth for the `sp_landlord` database.
-- It is applied:
--   * first boot of the Docker dev stack (mounted as 00-landlord-schema.sql)
--   * once against an existing install: mysql sp_landlord < sql/landlord_schema.sql
--
-- Every statement is idempotent (CREATE ... IF NOT EXISTS / ADD COLUMN IF NOT
-- EXISTS), so re-running it is safe. No business data lives here: tenants keep
-- their records in their own database (sp_{key}).
--
-- Money is DECIMAL(15,2) — rule P5 in docs/online/BUSINESS_SUITE.md §1.
-- Stages: S4 (console). See docs/online/MULTITENANT.md §7 and §20.
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `sp_landlord`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `sp_landlord`;

-- -----------------------------------------------------------------------------
-- Tenants (one row per business; the database itself is the isolation boundary)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tenants` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_key`       VARCHAR(40)  NOT NULL,
  `name`             VARCHAR(190) NOT NULL,
  `db_name`          VARCHAR(64)  NOT NULL,
  `status`           ENUM('requested','provisioning','active','suspended','closed','failed')
                     NOT NULL DEFAULT 'requested',
  `plan_id`          INT UNSIGNED NULL,
  `trial_ends`       DATE NULL,
  `contact_name`     VARCHAR(190) NULL,
  `contact_email`    VARCHAR(190) NULL,
  `contact_phone`    VARCHAR(60)  NULL,
  `notes`            TEXT NULL,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tenant_key` (`tenant_key`),
  UNIQUE KEY `uq_db_name` (`db_name`),
  KEY `ix_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing installs created before S4 get the contact columns additively.
ALTER TABLE `tenants`
  ADD COLUMN IF NOT EXISTS `contact_name`  VARCHAR(190) NULL AFTER `trial_ends`,
  ADD COLUMN IF NOT EXISTS `contact_email` VARCHAR(190) NULL AFTER `contact_name`,
  ADD COLUMN IF NOT EXISTS `contact_phone` VARCHAR(60)  NULL AFTER `contact_email`,
  ADD COLUMN IF NOT EXISTS `notes`         TEXT NULL AFTER `contact_phone`;

-- -----------------------------------------------------------------------------
-- Domains and console hosts
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tenant_domains` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `host`             VARCHAR(190) NOT NULL,
  `is_primary`       TINYINT(1)   NOT NULL DEFAULT 0,
  `created_datetime` DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_host` (`host`),
  KEY `ix_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_hosts` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `host`             VARCHAR(190) NOT NULL,
  `created_datetime` DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_host` (`host`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Console operators (separate login, separate session cookie — never a tenant user)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `landlord_users` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `fullname`         VARCHAR(120) NOT NULL,
  `email`            VARCHAR(190) NOT NULL,
  `password_hash`    VARCHAR(255) NOT NULL,
  `role`             ENUM('owner','operator','billing','support') NOT NULL DEFAULT 'operator',
  `status`           TINYINT(1)   NOT NULL DEFAULT 1,
  `last_login`       DATETIME NULL,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Console permissions — one key per thing an operator may do, per role.
-- The keys are `App\Security\ConsolePermissionCatalogue::KEYS`. `owner` is
-- implicit (every key) and needs no rows here; a role with no rows gets
-- nothing. `operator` is the column default, kept as read-only so an account
-- created before roles existed does not keep full access by accident.
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Plans — price and limits are copied onto the subscription when it is sold.
-- Changing a plan never rewrites history (MULTITENANT.md §7).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `plans` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`             VARCHAR(40)  NOT NULL,
  `name`             VARCHAR(120) NOT NULL,
  `description`      VARCHAR(255) NULL,
  `price_monthly`    DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `price_yearly`     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `currency`         CHAR(3)      NOT NULL DEFAULT 'NGN',
  `max_users`        INT UNSIGNED NOT NULL DEFAULT 5,
  `max_outlets`      INT UNSIGNED NOT NULL DEFAULT 1,
  `max_products`     INT UNSIGNED NOT NULL DEFAULT 500,
  `features`         TEXT NULL,              -- comma separated feature keys
  `status`           TINYINT(1)   NOT NULL DEFAULT 1,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Subscriptions — one row per sold period. A plan change or renewal inserts a
-- new row so the old price snapshot survives.
--
-- The STATUS is the COMMERCIAL state and is deliberately separate from
-- tenants.status (operational). A tenant can be active and overdue, or
-- provisioned and never billed; collapsing the two is how "why is this
-- business suspended?" becomes unanswerable.
--
-- An unpaid period has NO dates. The clock starts when the payment is recorded
-- (Invoices::mark_paid), because a period dated from an unpaid invoice sells
-- the customer less than the term they are about to buy.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `plan_id`          INT UNSIGNED NOT NULL,
  `plan_code`        VARCHAR(40)  NOT NULL,
  `plan_name`        VARCHAR(120) NOT NULL,
  `price_snapshot`   DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `currency`         CHAR(3)      NOT NULL DEFAULT 'NGN',
  `billing_cycle`    ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
  `period_start`     DATE NULL,
  `period_end`       DATE NULL,
  `grace_days`       INT UNSIGNED NOT NULL DEFAULT 7,
  `status`           ENUM('trialing','active','past_due','suspended','closed')
                     NOT NULL DEFAULT 'past_due',
  `cancelled_at`     DATETIME NULL,
  `note`             TEXT NULL,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `ix_tenant_status` (`tenant_id`,`status`),
  KEY `ix_period_end` (`period_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Invoices — never deleted. A mistake is voided, which keeps the number used.
-- Recording a bank transfer requires a payment reference (§7).
--
-- An issued invoice is a DOCUMENT, so the amounts are stored, not derived:
-- `subtotal` + `vat` = `total`, each DECIMAL(15,2). A later VAT-rate change
-- must not rewrite an invoice that was already sent. `period_start/end` state
-- what the payment buys (copied onto the subscription when it is settled).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoices` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`         INT UNSIGNED NOT NULL,
  `subscription_id`   INT UNSIGNED NULL,
  `invoice_no`        VARCHAR(40) NOT NULL,
  `subtotal`          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `vat`               DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total`             DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `currency`          CHAR(3) NOT NULL DEFAULT 'NGN',
  `issued_date`       DATE NOT NULL,
  `due_date`          DATE NOT NULL,
  `period_start`      DATE NULL,
  `period_end`        DATE NULL,
  `status`            ENUM('draft','issued','paid','void') NOT NULL DEFAULT 'issued',
  `paid_date`         DATE NULL,
  `payment_method`    VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  `payment_reference` VARCHAR(120) NULL,
  `note`              TEXT NULL,
  `created_user_id`   INT UNSIGNED NOT NULL DEFAULT 0,
  `created_datetime`  DATETIME NOT NULL,
  `updated_datetime`  DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoice_no` (`invoice_no`),
  KEY `ix_tenant` (`tenant_id`),
  KEY `ix_status_due` (`status`,`due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Audit — append only. The application user is granted INSERT/SELECT only
-- (docker/initdb/05-grants.sh), so a bug or a bad operator cannot rewrite it.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `landlord_audit` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id`         INT UNSIGNED NOT NULL DEFAULT 0,
  `actor_email`      VARCHAR(190) NOT NULL DEFAULT '',
  `action`           VARCHAR(60)  NOT NULL,
  `target_type`      VARCHAR(40)  NOT NULL DEFAULT '',
  `target_id`        INT UNSIGNED NOT NULL DEFAULT 0,
  `detail`           TEXT NULL,
  `ip`               VARCHAR(45)  NOT NULL DEFAULT '',
  `user_agent`       VARCHAR(255) NOT NULL DEFAULT '',
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_created` (`created_datetime`),
  KEY `ix_target` (`target_type`,`target_id`),
  KEY `ix_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Provisioning log — filled by the S5 worker; the tenant detail page already
-- shows the timeline (and its empty state) so failure is visible when it exists.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `provisioning_log` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `step`             VARCHAR(80) NOT NULL,
  `status`           ENUM('started','succeeded','failed') NOT NULL,
  `message`          VARCHAR(255) NULL,
  `actor`            VARCHAR(100) NULL,   -- operator id, or 'system' for the queued job
  `duration_ms`      INT UNSIGNED NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_tenant` (`tenant_id`,`created_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Provisioning queue — one row per provisioning attempt (S5 worker).
--
-- Provisioning is the one operation that can half-succeed, so a request must be
-- claimable, retryable and visibly failed rather than "the console says it never
-- finished". The claim index is (status, available_at).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `provisioning_queue` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `status`           ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued',
  `attempts`         INT UNSIGNED NOT NULL DEFAULT 0,
  `available_at`     DATETIME NULL,
  `last_error`       VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `ix_claim` (`status`,`available_at`),
  KEY `ix_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- Upgrade path for a registry created by the first S4 build
-- (2026-12-05, before the PaySync reconciliation). Every statement is safe to
-- re-run on a fresh install, where it changes nothing.
-- =============================================================================

ALTER TABLE `plans`
  ADD COLUMN IF NOT EXISTS `description` VARCHAR(255) NULL AFTER `name`,
  ADD COLUMN IF NOT EXISTS `currency` CHAR(3) NOT NULL DEFAULT 'NGN' AFTER `price_yearly`;

-- -----------------------------------------------------------------------------
-- Stage S5/S6 — what the worker and the signup form need.
--
-- `payload` carries the little the queue cannot derive from the tenant row:
-- the owner's chosen password hash (moved into the business database and then
-- cleared), the business type and the language. Keeping it HERE means a
-- credential is never stored on the long-lived `tenants` row, and a job that is
-- deleted takes its secret with it.
--
-- `provisioned_at` and `status_reason` answer two questions the console must be
-- able to state plainly: when did this business go live, and why is it not
-- serving right now (suspension/billing)?
-- -----------------------------------------------------------------------------
ALTER TABLE `provisioning_queue`
  ADD COLUMN IF NOT EXISTS `payload` TEXT NULL AFTER `last_error`;

ALTER TABLE `tenants`
  ADD COLUMN IF NOT EXISTS `provisioned_at`  DATETIME NULL AFTER `notes`,
  ADD COLUMN IF NOT EXISTS `status_reason`   VARCHAR(190) NULL AFTER `provisioned_at`;

-- Commercial states replaced the first-build vocabulary (active/expired/cancelled).
UPDATE `subscriptions` SET `status` = 'past_due' WHERE `status` = 'expired';
UPDATE `subscriptions` SET `status` = 'closed'   WHERE `status` = 'cancelled';

ALTER TABLE `subscriptions`
  MODIFY COLUMN `period_start` DATE NULL,
  MODIFY COLUMN `period_end` DATE NULL,
  MODIFY COLUMN `status` ENUM('trialing','active','past_due','suspended','closed')
           NOT NULL DEFAULT 'past_due',
  ADD COLUMN IF NOT EXISTS `currency` CHAR(3) NOT NULL DEFAULT 'NGN' AFTER `price_snapshot`,
  ADD COLUMN IF NOT EXISTS `cancelled_at` DATETIME NULL AFTER `status`;

ALTER TABLE `invoices`
  ADD COLUMN IF NOT EXISTS `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `invoice_no`,
  ADD COLUMN IF NOT EXISTS `vat` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`,
  ADD COLUMN IF NOT EXISTS `total` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `vat`,
  ADD COLUMN IF NOT EXISTS `currency` CHAR(3) NOT NULL DEFAULT 'NGN' AFTER `total`,
  ADD COLUMN IF NOT EXISTS `period_start` DATE NULL AFTER `due_date`,
  ADD COLUMN IF NOT EXISTS `period_end` DATE NULL AFTER `period_start`;

-- Carry the first build's single `amount` into subtotal/total before dropping it.
SET @has_amount := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'sp_landlord' AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'amount');
SET @backfill := IF(@has_amount > 0,
  'UPDATE `invoices` SET `subtotal` = `amount`, `total` = `amount` WHERE `total` = 0',
  'DO 0');
PREPARE backfill_stmt FROM @backfill;
EXECUTE backfill_stmt;
DEALLOCATE PREPARE backfill_stmt;
ALTER TABLE `invoices` DROP COLUMN IF EXISTS `amount`;

UPDATE `invoices` SET `status` = 'issued' WHERE `status` = 'unpaid';
ALTER TABLE `invoices`
  MODIFY COLUMN `status` ENUM('draft','issued','paid','void') NOT NULL DEFAULT 'issued';

ALTER TABLE `landlord_audit`
  ADD COLUMN IF NOT EXISTS `user_agent` VARCHAR(255) NOT NULL DEFAULT '' AFTER `ip`;

ALTER TABLE `provisioning_log`
  MODIFY COLUMN `message` VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `actor` VARCHAR(100) NULL AFTER `message`,
  ADD COLUMN IF NOT EXISTS `duration_ms` INT UNSIGNED NULL AFTER `actor`;

-- =============================================================================
-- Stage S9 — the customer-facing side of billing.
--
-- The references (PaySync's Landlord\Billing, edus's SubscriptionPayment +
-- renderers + reminders) all treat billing as a two-sided conversation:
-- invoice → pay → prove → verify → remind → reissue. S4 built the operator's
-- half. These tables add the shop's half and the paper trail.
--
-- `overdue` stays a DERIVED state (status = issued AND due_date < today), as
-- S4 decided: one truth per row. What is stored is what cannot be derived —
-- how much was actually paid, what credit was applied, which reminder went out.
-- =============================================================================

ALTER TABLE `invoices`
  ADD COLUMN IF NOT EXISTS `public_token`      VARCHAR(40)  NULL AFTER `invoice_no`,
  ADD COLUMN IF NOT EXISTS `tax_rate`          DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `vat`,
  ADD COLUMN IF NOT EXISTS `amount_paid`       DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `total`,
  ADD COLUMN IF NOT EXISTS `credit_applied`    DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `amount_paid`,
  ADD COLUMN IF NOT EXISTS `verification_code` VARCHAR(24)  NULL AFTER `payment_reference`,
  ADD COLUMN IF NOT EXISTS `reminder_stage`    TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `note`,
  ADD COLUMN IF NOT EXISTS `last_reminder_at`  DATETIME     NULL AFTER `reminder_stage`,
  ADD COLUMN IF NOT EXISTS `bank_details`      TEXT         NULL AFTER `note`;

-- What the provider charged us for taking the card payment. It is the platform's
-- cost, not the shop's: the invoice total never moves, the figure is printed on
-- the document so "why did we receive less than they paid" has an answer.
ALTER TABLE `invoices`
  ADD COLUMN IF NOT EXISTS `gateway_fee` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `credit_applied`;

CREATE TABLE IF NOT EXISTS `invoice_lines` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id`  INT UNSIGNED NOT NULL,
  `description` VARCHAR(190) NOT NULL,
  `quantity`    DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `unit_price`  DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `amount`      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `position`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `ix_invoice` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every movement of money against one invoice, including partial payments and
-- refunds. An invoice is paid when `amount_paid >= total`, not when somebody
-- says so; this ledger is what `amount_paid` is summed from.
CREATE TABLE IF NOT EXISTS `invoice_payments` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id`       INT UNSIGNED NOT NULL,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `kind`             ENUM('payment','refund') NOT NULL DEFAULT 'payment',
  `amount`           DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `method`           VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  `reference`        VARCHAR(120) NULL,
  `note`             VARCHAR(255) NULL,
  `recorded_by`      VARCHAR(190) NOT NULL DEFAULT '',
  `claim_id`         INT UNSIGNED NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_invoice` (`invoice_id`),
  KEY `ix_tenant` (`tenant_id`),
  KEY `ix_reference` (`reference`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A NUMBERED credit note: the only way to reduce what an issued invoice asks
-- for without editing the document that was sent. The money side is recorded in
-- `invoice_payments` (method `credit_note`, reference = the note number), so the
-- ledger stays the single truth and `amount_paid` still equals it.
CREATE TABLE IF NOT EXISTS `credit_notes` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `invoice_id`       INT UNSIGNED NOT NULL,
  `note_no`          VARCHAR(30) NOT NULL,
  `amount`           DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `currency`         CHAR(3) NOT NULL DEFAULT 'NGN',
  `reason`           VARCHAR(255) NOT NULL DEFAULT '',
  `created_user_id`  INT UNSIGNED NOT NULL DEFAULT 0,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ux_note_no` (`note_no`),
  KEY `ix_invoice` (`invoice_id`),
  KEY `ix_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A shop saying "I have paid" with the evidence, and the operator's answer.
-- The edus pattern: never settle from a customer's word, but give them a place
-- to say it that does not involve a phone call.
CREATE TABLE IF NOT EXISTS `billing_claims` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `invoice_id`       INT UNSIGNED NOT NULL,
  `amount`           DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `method`           ENUM('transfer','cash','card','other') NOT NULL DEFAULT 'transfer',
  `reference`        VARCHAR(120) NULL,
  `proof_path`       VARCHAR(255) NULL,
  `note`             VARCHAR(255) NULL,
  `status`           ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
  `reviewed_by`      VARCHAR(190) NOT NULL DEFAULT '',
  `reviewed_at`      DATETIME NULL,
  `review_note`      VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_status` (`status`, `created_datetime`),
  KEY `ix_tenant` (`tenant_id`),
  KEY `ix_invoice` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every notice we tried to send. Two jobs: an audit trail, and idempotency so a
-- second cron run cannot email the same shop twice (edus stamps a date on the
-- row for the same reason).
CREATE TABLE IF NOT EXISTS `billing_notices` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `invoice_id`       INT UNSIGNED NULL,
  `notice`           VARCHAR(60) NOT NULL,
  `channel`          VARCHAR(20) NOT NULL DEFAULT 'email',
  `sent_to`          VARCHAR(190) NOT NULL DEFAULT '',
  `status`           ENUM('sent','skipped','failed') NOT NULL DEFAULT 'skipped',
  `detail`           VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_tenant_notice` (`tenant_id`, `notice`),
  KEY `ix_invoice` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Commercial settings an operator may change without a deploy: due days, grace,
-- VAT rate, the bank details printed on every invoice, and whether online
-- payment is offered. Secrets do NOT live here (see BillingSettings).
CREATE TABLE IF NOT EXISTS `landlord_settings` (
  `skey`             VARCHAR(64) NOT NULL,
  `svalue`           TEXT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- S11 — the supply network (docs/online/INTER_TENANT_TRADE.md §4.4)
--
-- One row per pair: a superior tenant allowed to sell to a buyer tenant. The
-- registry holds only the commercial relationship; neither tenant's business
-- data is ever read from here (§6 isolation matrix).
--
--   invited  the buyer asked (or an operator created the pair); nothing happens
--            at either till yet
--   active   the supplier approved: the buyer appears at the supplier's till and
--            deliveries may arrive as purchase orders
--   paused   history and balances stay; no new supply sales
--   revoked  ended on purpose; rows are never deleted, so old deliveries remain
--            explainable
--
-- `match_mode` decides how a delivered line finds its local product — 'code'
-- keeps the old rule (identical product codes), 'map' tolerates different
-- catalogues through link_product_map in the buyer's database.
-- ---------------------------------------------------------------------------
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
  -- Branch API (docs/online/BRANCH_NETWORK.md).  A group link (grade='group')
  -- carries report:read; a network link (grade='network') is documents-only.
  `api_base_url`       VARCHAR(255) NULL,
  `api_token_cipher`   VARCHAR(255) NULL,   -- AES-256-GCM, key from APP_SECRET
  `api_token_hash`     CHAR(64) NULL,       -- sha256, the branch-side lookup
  `api_token_rotated_at` DATETIME NULL,
  `api_scopes`         VARCHAR(255) NOT NULL DEFAULT 'report:read,documents:read,status:read',
  `last_ok_at`         DATETIME NULL,
  `last_error`         VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_link_pair` (`supplier_tenant_id`, `buyer_tenant_id`),
  UNIQUE KEY `uq_api_token_hash` (`api_token_hash`),
  KEY `ix_buyer_status` (`buyer_tenant_id`, `status`),
  KEY `ix_supplier_status` (`supplier_tenant_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
