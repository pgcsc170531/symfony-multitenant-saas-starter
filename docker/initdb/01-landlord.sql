-- =============================================================================
-- Salepoint ONLINE — first-boot database setup (Docker)
-- 01 — DEVELOPMENT SEED for the landlord registry
--
-- The tables themselves come from sql/landlord_schema.sql, which docker-compose
-- mounts as 00-landlord-schema.sql so there is only one copy of the DDL.
-- This file only puts demo data in: two tenants, three plans, one console
-- operator and a current subscription for each demo tenant.
--
-- Nothing here ships to a client. Real tenants are created by the S5 worker.
-- =============================================================================

USE `sp_landlord`;

-- -----------------------------------------------------------------------------
-- Plans
-- -----------------------------------------------------------------------------
INSERT INTO `plans`
  (`code`,`name`,`price_monthly`,`price_yearly`,`max_users`,`max_outlets`,`max_products`,
   `features`,`status`,`created_datetime`)
VALUES
  ('starter',  'Starter',  5000.00,  50000.00,  2,  1,  500,
   'pos,inventory,customers,reports', 1, NOW()),
  ('standard', 'Standard', 10000.00, 100000.00, 5,  2,  5000,
   'pos,inventory,customers,reports,purchase_order,expenses,shop', 1, NOW()),
  ('pro',      'Pro',      20000.00, 200000.00, 20, 9,  0,
   'pos,inventory,customers,reports,purchase_order,expenses,shop,restaurant,multi_outlet',
   1, NOW())
ON DUPLICATE KEY UPDATE `code` = VALUES(`code`);

-- -----------------------------------------------------------------------------
-- Console operator (DEVELOPMENT ONLY — change the password in production)
--   app.localhost:8090  ->  admin@salepoint.local / admin123
-- -----------------------------------------------------------------------------
INSERT INTO `landlord_users`
  (`fullname`,`email`,`password_hash`,`role`,`status`,`created_datetime`)
VALUES
  ('Salepoint Admin','admin@salepoint.local',
   '$2y$10$gk2JCyzTudXax5SbDAMv0.7FmbY/sL6fFIlzLYw10O1wh3BBCJEBq',
   'owner',1,NOW())
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

-- -----------------------------------------------------------------------------
-- Demo tenants (Stage S2 evidence: two hosts, two databases)
-- -----------------------------------------------------------------------------
INSERT INTO `tenants` (`tenant_key`,`name`,`db_name`,`status`,`created_datetime`)
VALUES
  ('demo','Demo Store','sp_demo','active',NOW()),
  ('acme','Acme Demo','sp_acme','active',NOW())
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `db_name`=VALUES(`db_name`), `status`=VALUES(`status`);

INSERT INTO `tenant_domains` (`tenant_id`,`host`,`is_primary`,`created_datetime`)
SELECT `id`, CONCAT(`tenant_key`, '.localhost'), 1, NOW() FROM `tenants`
WHERE `tenant_key` IN ('demo','acme')
ON DUPLICATE KEY UPDATE `tenant_id`=VALUES(`tenant_id`);

INSERT INTO `platform_hosts` (`host`,`created_datetime`)
VALUES ('app.localhost', NOW())
ON DUPLICATE KEY UPDATE `host`=VALUES(`host`);

-- -----------------------------------------------------------------------------
-- One current subscription per demo tenant (idempotent: only when none exists)
-- -----------------------------------------------------------------------------
UPDATE `tenants` t
JOIN `plans` p ON p.`code` = 'standard'
SET t.`plan_id` = p.`id`
WHERE t.`tenant_key` IN ('demo','acme') AND t.`plan_id` IS NULL;

INSERT INTO `subscriptions`
  (`tenant_id`,`plan_id`,`plan_code`,`plan_name`,`price_snapshot`,`billing_cycle`,
   `period_start`,`period_end`,`grace_days`,`status`,`created_datetime`)
SELECT t.`id`, p.`id`, p.`code`, p.`name`, p.`price_monthly`, 'monthly',
       CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 7, 'active', NOW()
FROM `tenants` t
JOIN `plans` p ON p.`code` = 'standard'
WHERE t.`tenant_key` IN ('demo','acme')
  AND (SELECT COUNT(*) FROM `subscriptions`) = 0;

-- -----------------------------------------------------------------------------
-- Audit the fact that this database was seeded by the dev stack, so the audit
-- page is never empty and its append-only behaviour can be seen immediately.
-- -----------------------------------------------------------------------------
INSERT INTO `landlord_audit`
  (`actor_id`,`actor_email`,`action`,`target_type`,`target_id`,`detail`,`ip`,`created_datetime`)
SELECT 0, 'system@dev', 'registry.seeded', 'database', 0,
       'Docker dev seed: plans, demo tenants and subscriptions created.', '127.0.0.1', NOW()
FROM DUAL
WHERE (SELECT COUNT(*) FROM `landlord_audit`) = 0;
