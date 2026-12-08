-- ============================================================================
-- KYA-HI POS — 030 · Collection (Set) Sale  (ADDITIVE ONLY)
-- ----------------------------------------------------------------------------
-- A SET IS A MEMBERSHIP LIST, NEVER A PRODUCT.
--   * `product_sets` + `product_set_items` hold the definition and the members.
--   * A set owns NO stock and NO price of its own — it always sells at the sum of
--     its members' own prices, and the members' own inventory is what gets deducted.
--   * Never create a product (or an inventory row) for a set: two records claiming
--     the same physical stock is exactly the inconsistency this feature avoids.
--
-- RUN: against the DEFAULT database (kyahidb), once per branch database.
--      Safe to re-run (every statement is guarded).
-- ============================================================================

-- 1. Business-profile switch. Off = no menu item, no POS tiles, nothing rendered.
ALTER TABLE `site_setting`
  ADD COLUMN IF NOT EXISTS `collection_sale` TINYINT(1) NOT NULL DEFAULT 0 AFTER `multi_outlet`;

-- 2. The set definition. No price column on purpose (see the header).
CREATE TABLE IF NOT EXISTS `product_sets` (
  `id`               INT(11) NOT NULL AUTO_INCREMENT,
  `code`             VARCHAR(50)  NOT NULL COMMENT 'scannable / typable, e.g. SET-JSS1',
  `name`             VARCHAR(255) NOT NULL,
  `description`      VARCHAR(255) DEFAULT NULL,
  `category`         INT(11) DEFAULT NULL COMMENT 'category.id, optional (groups tiles)',
  `sort_order`       INT(11) NOT NULL DEFAULT 0,
  `status`           TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = disabled (kept, not sold)',
  `created_user_id`  INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  `updated_user_id`  INT(11) DEFAULT NULL,
  `updated_datetime` DATETIME DEFAULT NULL,
  `deleted_at`       DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `status` (`status`),
  KEY `deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- 3. The membership list. `qty` = how many of that product one set requires.
CREATE TABLE IF NOT EXISTS `product_set_items` (
  `id`           INT(11) NOT NULL AUTO_INCREMENT,
  `set_id`       INT(11) NOT NULL,
  `product_code` VARCHAR(499) NOT NULL COMMENT 'must be an existing products.code',
  `qty`          INT(11) NOT NULL DEFAULT 1,
  `sort_order`   INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `set_product` (`set_id`, `product_code`),
  KEY `set_id` (`set_id`),
  KEY `product_code` (`product_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- NOTE: the collation above (utf8_unicode_ci) is NOT optional — it has to match
-- `products.code`, otherwise every join on a product code fails at runtime with
-- "Illegal mix of collations".

-- 4. Attribution only — which set a sold line came from. Money, cost and stock keep
--    using the existing columns, so nothing downstream changes.
ALTER TABLE `order_items`
  ADD COLUMN IF NOT EXISTS `set_code` VARCHAR(50) DEFAULT NULL;

-- 5. So a held bill restores the set grouping instead of looking like loose items.
ALTER TABLE `suspend_items`
  ADD COLUMN IF NOT EXISTS `set_code` VARCHAR(50) DEFAULT NULL;

-- 6. Permissions.
--    collection_sale        -> may SELL a set (everyone who can see Products today)
--    collection_sale_manage -> may DEFINE / edit / delete sets (admin levels)
--    Only missing rows are inserted, so re-running never duplicates a grant.
INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT t.`role_id`, 'collection_sale' FROM (
  SELECT DISTINCT rp.`role_id`
    FROM `role_permissions` rp
   WHERE rp.`permission` = 'products'
     AND NOT EXISTS (SELECT 1 FROM `role_permissions` x
                      WHERE x.`role_id` = rp.`role_id` AND x.`permission` = 'collection_sale')
) t;

INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT t.`role_id`, 'collection_sale_manage' FROM (
  SELECT DISTINCT rp.`role_id`
    FROM `role_permissions` rp
   WHERE rp.`permission` = 'products'
     AND rp.`role_id` <= 2
     AND NOT EXISTS (SELECT 1 FROM `role_permissions` x
                      WHERE x.`role_id` = rp.`role_id` AND x.`permission` = 'collection_sale_manage')
) t;

-- 7. Audit (read-only) — sets, members, and whether the toggle is on.
-- SELECT s.code, s.name, s.status, COUNT(i.id) AS members
--   FROM product_sets s LEFT JOIN product_set_items i ON i.set_id = s.id
--  WHERE s.deleted_at IS NULL GROUP BY s.id ORDER BY s.name;
