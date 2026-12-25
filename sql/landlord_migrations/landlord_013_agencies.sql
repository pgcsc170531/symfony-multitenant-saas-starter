-- -----------------------------------------------------------------------------
-- landlord_013 — delivery agencies: a second kind of tenant, its trust gate and
-- its board of pending deliveries.
--
-- WHY. A delivery agency is not a shop: it has no till, no stock and no ledger.
-- It signs up on the website like a shop, pays a monthly subscription like a
-- shop, and gets its own database — because it must see the delivery jobs of the
-- shops that ask for a rider, and those jobs carry a CUSTOMER's address. One
-- registry, one provisioner, one billing engine: the tier only decides which
-- surface the tenant gets (10 §1).
--
-- Three new objects, none of which holds a customer's personal data:
--   `delivery_requests`     a paid delivery order waiting for a rider. City and
--                           quarter only — the full address is fetched from the
--                           shop's own API by the agency that accepted the job.
--   `agency_documents`      the agency's legal documents (CAC, ID, address
--                           proof) and the console's verdict on each.
--   `agency_endorsements`   the shops that vouched for the agency. An agency the
--                           shops have not endorsed never sees a single order.
--
-- `tenant_links.grade` gains `delivery`: the same token, scopes and rotation as
-- the branch/supply links, for the agency ⇄ shop API.
-- `plans.tier` separates the agency plan from the shop plans.
--
-- ADDITIVE ONLY: two new enums, three new tables, no existing column rewritten.
-- `tenants.kind` came with landlord_011.
-- Applied live 2026-12-25.
-- -----------------------------------------------------------------------------

ALTER TABLE `plans`
  ADD COLUMN IF NOT EXISTS `tier` ENUM('business','agency') NOT NULL DEFAULT 'business' AFTER `currency`;

ALTER TABLE `tenant_links`
  MODIFY COLUMN `grade` ENUM('group','network','delivery') NOT NULL DEFAULT 'group';

CREATE TABLE IF NOT EXISTS `delivery_requests` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `shop_tenant_id`   INT UNSIGNED NOT NULL,
  `order_id`         INT UNSIGNED NOT NULL,          -- shop_orders.id in the shop's own database
  `order_number`     VARCHAR(30)  NOT NULL,
  `city`             VARCHAR(120) NOT NULL,
  `drop_area`        VARCHAR(160) NOT NULL,          -- quarter / street only, never the full address
  `fee`              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `cash_on_delivery` TINYINT(1)   NOT NULL DEFAULT 0,
  `status`           ENUM('open','accepted','picked','delivered','failed','cancelled','expired')
                     NOT NULL DEFAULT 'open',
  `agency_tenant_id` INT UNSIGNED NULL,
  `rider_name`       VARCHAR(120) NULL,
  `rider_phone`      VARCHAR(40)  NULL,
  `note`             VARCHAR(255) NULL,              -- why it failed, or the shop's instruction
  `expires_at`       DATETIME NOT NULL,              -- the board closes an unclaimed job after 24h
  `accepted_at`      DATETIME NULL,
  `picked_at`        DATETIME NULL,
  `delivered_at`     DATETIME NULL,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `ix_board` (`status`,`city`,`expires_at`),
  KEY `ix_shop` (`shop_tenant_id`,`order_id`),
  KEY `ix_agency` (`agency_tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agency_documents` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `kind`             VARCHAR(40)  NOT NULL,          -- cac, id, address_proof, vehicle_list
  `path`             VARCHAR(255) NOT NULL,          -- stored outside the web root
  `status`           ENUM('uploaded','accepted','rejected') NOT NULL DEFAULT 'uploaded',
  `note`             VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `ix_tenant` (`tenant_id`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agency_endorsements` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `agency_tenant_id` INT UNSIGNED NOT NULL,
  `shop_tenant_id`   INT UNSIGNED NOT NULL,
  `note`             VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pair` (`agency_tenant_id`,`shop_tenant_id`),
  KEY `ix_shop` (`shop_tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
