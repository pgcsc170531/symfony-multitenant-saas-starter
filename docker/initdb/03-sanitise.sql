-- =============================================================================
-- 04 — make the demo data safe to ship in the repository.
--
-- Runs against sp_demo after the seed import, before 05 clones it for acme.
-- Removes the original business identity, keeps the reference data the app
-- needs to boot (currency, payment methods, roles, timezones, settings).
-- =============================================================================

UPDATE `site_setting`
SET `site_name`          = 'Demo Store',
    `site_logo`          = 'logo.jpg',
    `business_type`      = 'general_merchant',
    `default_language`   = 'english',
    `setup_completed`    = 1,
    `owner_name`         = 'Demo Owner',
    `business_phone`     = '08000000000',
    `business_address`   = '1 Market Road',
    `multi_outlet`       = 0,
    `ecommerce_enabled`  = 0,
    `default_customer_id` = 0
WHERE `id` = 1;

-- One shop, no client names on receipts.
DELETE FROM `outlets`;
INSERT INTO `outlets`
  (`id`,`name`,`address`,`contact_number`,`receipt_header`,`receipt_footer`,
   `created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`)
VALUES
  (1,'Main Shop','1 Market Road','08000000000','','<p>Thank you for your patronage</p>',
   1,NOW(),1,NOW(),1);

-- One administrator, known development password (md5 of "admin123").
DELETE FROM `users`;
INSERT INTO `users`
  (`id`,`fullname`,`email`,`password`,`role_id`,`outlet_id`,
   `created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`)
VALUES
  (1,'Demo Admin','admin@salepoint.local',MD5('admin123'),1,1,1,NOW(),1,NOW(),1);

-- Start with an empty but usable catalogue.
DELETE FROM `category`;
INSERT INTO `category`
  (`id`,`name`,`created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`,`track_inventory`)
VALUES (1,'General',1,NOW(),1,NOW(),1,1);

DELETE FROM `products`;
INSERT INTO `products`
  (`id`,`code`,`name`,`category`,`purchase_price`,`retail_price`,`wholesale_price`,
   `thumbnail`,`created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,
   `status`,`required_qty`,`suppliers`,`percentage`)
VALUES
  (1,'DEMO001','Demo Product',1,1000.00,1500.00,1400.00,'no_image.jpg',1,NOW(),1,NOW(),
   1,0,'',0.00);

DELETE FROM `inventory`;
INSERT INTO `inventory`
  (`product_code`,`outlet_id`,`qty`,`new_qty`,`new_qty_date`,`updatetime`)
VALUES ('DEMO001',1,100,100,CURDATE(),NOW());

-- Primary colour chosen by the business (db_upgrade_044). The app falls back to
-- the brand green #0F766E when the column is absent (db_upgrade_047), so this
-- keeps a fresh dev volume identical to a migrated install.
ALTER TABLE `site_setting`
  ADD COLUMN IF NOT EXISTS `primary_color` CHAR(7) NOT NULL DEFAULT '#0F766E' AFTER `site_logo`;

-- The walk-in account (POS rules, db_upgrade_047 era).
-- A till needs a customer id on every sale, and a shop's most common buyer is
-- someone standing at the counter with no account. This row is that buyer:
-- anonymous, never offered in the picker, and the one `default_customer_id`
-- must point at so the till opens on "Walk-in customer". Credit can never be
-- parked on it — `Pos::insertSale()` refuses a debit sale against this id.
DELETE FROM `customers`;
INSERT INTO `customers`
  (`id`,`fullname`,`email`,`mobile`,`created_user_id`,`created_datetime`,
   `current_balance`,`branch`,`shop_access_status`,`shop_password_is_temp`)
VALUES (1,'Walk-in Customer','','',1,NOW(),0,0,'none',0);

UPDATE `site_setting` SET `default_customer_id` = 1 WHERE `id` = 1;
