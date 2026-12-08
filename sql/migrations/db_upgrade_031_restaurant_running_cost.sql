-- ============================================================================
-- KYA-HI POS — 031 · Restaurant Mode: RUNNING COST  (ADDITIVE ONLY)
-- ----------------------------------------------------------------------------
-- THE MODEL
--     Margin (day)  = Sales − Running Cost
--     Net    (month)= Sales − Running Cost − Overheads
--
--   RUNNING COST = the total expenditure made to put that day's food on the table.
--   It is recorded per OUTLET per DAY, as category lines: the CATEGORY IS THE ITEM
--   ("Chicken 20,000" means the day's chicken spend was 20,000) — no deeper detail,
--   no quantities, no per-plate cost.
--
--   Overheads (rent, salaries, NEPA, licences…) stay in the existing Expenses
--   module. In restaurant mode the Expenses screen offers OVERHEAD categories only,
--   so the same money can never be counted twice.
--
-- RUN: against the DEFAULT database (kyahidb), once per branch database.
--      Safe to re-run (guarded statements, seeds skipped when the name exists).
-- ============================================================================

-- 1. Which categories count as running cost, and which are overheads.
--    DEFAULT 'overhead' = every existing installation behaves exactly as before
--    until somebody marks a category as running.
ALTER TABLE `expense_categories`
  ADD COLUMN IF NOT EXISTS `kind` ENUM('running','overhead') NOT NULL DEFAULT 'overhead' AFTER `name`;

-- 2. Phase 2 uses this: drinks are counted, food/plates are not.
--    DEFAULT 1 = today's behaviour (everything tracked). Inert until Phase 2.
ALTER TABLE `category`
  ADD COLUMN IF NOT EXISTS `track_inventory` TINYINT(1) NOT NULL DEFAULT 1;

-- 3. The switch (a restaurant gets it from the business profile; anyone else can
--    turn it on deliberately). get_restaurant_mode() also honours business_type.
ALTER TABLE `site_setting`
  ADD COLUMN IF NOT EXISTS `restaurant_mode` TINYINT(1) NOT NULL DEFAULT 0;

-- 4. The day's sheet. ONE per outlet per day: re-opening the day edits it and can
--    never create a second, competing figure.
CREATE TABLE IF NOT EXISTS `restaurant_running_costs` (
  `id`               INT(11) NOT NULL AUTO_INCREMENT,
  `outlet_id`        INT(11) NOT NULL,
  `cost_date`        DATE NOT NULL,
  `note`             VARCHAR(255) DEFAULT NULL,
  `created_user_id`  INT(11) DEFAULT NULL,
  `created_datetime` DATETIME DEFAULT NULL,
  `updated_user_id`  INT(11) DEFAULT NULL,
  `updated_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `outlet_date` (`outlet_id`, `cost_date`),
  KEY `cost_date` (`cost_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- 5. The lines. `category_id` NULL means the owner chose NOT to itemise that day —
--    it is reported as "Unitemised" rather than being blended into a real category.
CREATE TABLE IF NOT EXISTS `restaurant_running_cost_items` (
  `id`             INT(11) NOT NULL AUTO_INCREMENT,
  `running_cost_id` INT(11) NOT NULL,
  `category_id`    INT(11) DEFAULT NULL,
  `amount`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `note`           VARCHAR(255) DEFAULT NULL,
  `sort_order`     INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `running_cost_id` (`running_cost_id`),
  KEY `category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- 6. Reporting hooks: the daily report gains the restaurant figures.
ALTER TABLE `daily_reports`
  ADD COLUMN IF NOT EXISTS `running_cost`  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `gross_margin`  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `margin_pct`    DECIMAL(6,2)  NOT NULL DEFAULT 0.00;

-- ============================================================================
-- 7. SEED the suggested categories, so an owner opens the sheet and sees a menu of
--    real items instead of an empty dropdown. Anything already there by name is
--    skipped, so an existing install keeps its own list untouched.
--    They are DATA: rename, add, disable or re-classify them freely.
-- ============================================================================

-- 7a. RUNNING categories — "went into the pot"
INSERT INTO `expense_categories` (`name`, `kind`, `status`, `created_user_id`, `created_datetime`, `updated_user_id`, `updated_datetime`)
SELECT s.`name`, 'running', 1, 1, NOW(), 1, NOW() FROM (
            SELECT 'Chicken' AS name
  UNION ALL SELECT 'Beef / Goat meat'
  UNION ALL SELECT 'Fish'
  UNION ALL SELECT 'Rice'
  UNION ALL SELECT 'Beans'
  UNION ALL SELECT 'Garri / Semovita / Flour'
  UNION ALL SELECT 'Cooking oil'
  UNION ALL SELECT 'Tomatoes'
  UNION ALL SELECT 'Pepper & Onions'
  UNION ALL SELECT 'Spices & Seasoning'
  UNION ALL SELECT 'Vegetables'
  UNION ALL SELECT 'Eggs'
  UNION ALL SELECT 'Bread'
  UNION ALL SELECT 'Yam / Potato'
  UNION ALL SELECT 'Milk & Dairy'
  UNION ALL SELECT 'Sugar'
  UNION ALL SELECT 'Frozen items'
  UNION ALL SELECT 'Cooking gas'
  UNION ALL SELECT 'Firewood / Charcoal'
  UNION ALL SELECT 'Take-away packs & serviettes'
  UNION ALL SELECT 'Water (for cooking)'
  UNION ALL SELECT 'Ice'
  UNION ALL SELECT 'Other kitchen'
) s
WHERE NOT EXISTS (SELECT 1 FROM `expense_categories` x WHERE x.`name` = s.`name`);

-- 7b. OVERHEAD categories — "keeps the doors open"
INSERT INTO `expense_categories` (`name`, `kind`, `status`, `created_user_id`, `created_datetime`, `updated_user_id`, `updated_datetime`)
SELECT s.`name`, 'overhead', 1, 1, NOW(), 1, NOW() FROM (
            SELECT 'Rent' AS name
  UNION ALL SELECT 'Salaries & wages'
  UNION ALL SELECT 'Casual / daily staff'
  UNION ALL SELECT 'Electricity (NEPA)'
  UNION ALL SELECT 'Generator fuel / Diesel'
  UNION ALL SELECT 'Water bill'
  UNION ALL SELECT 'Cleaning & hygiene'
  UNION ALL SELECT 'Licences & levies'
  UNION ALL SELECT 'Waste disposal'
  UNION ALL SELECT 'Repairs & maintenance'
  UNION ALL SELECT 'Kitchen utensils & replacements'
  UNION ALL SELECT 'Uniforms'
  UNION ALL SELECT 'Marketing & signage'
  UNION ALL SELECT 'Delivery / logistics'
  UNION ALL SELECT 'Bank & POS charges'
  UNION ALL SELECT 'Insurance'
  UNION ALL SELECT 'Training'
) s
WHERE NOT EXISTS (SELECT 1 FROM `expense_categories` x WHERE x.`name` = s.`name`);

-- ============================================================================
-- 8. Permissions.
--    restaurant             -> sees the Restaurant menu group
--    running_cost           -> may open the sheet and the reports (expenses-level staff)
--    running_cost_manage    -> may re-classify categories (admin levels)
-- ============================================================================
INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT t.`role_id`, 'restaurant' FROM (
  SELECT DISTINCT rp.`role_id` FROM `role_permissions` rp
   WHERE rp.`permission` = 'expenses'
     AND NOT EXISTS (SELECT 1 FROM `role_permissions` x
                      WHERE x.`role_id` = rp.`role_id` AND x.`permission` = 'restaurant')
) t;

INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT t.`role_id`, 'running_cost' FROM (
  SELECT DISTINCT rp.`role_id` FROM `role_permissions` rp
   WHERE rp.`permission` = 'expenses'
     AND NOT EXISTS (SELECT 1 FROM `role_permissions` x
                      WHERE x.`role_id` = rp.`role_id` AND x.`permission` = 'running_cost')
) t;

INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT t.`role_id`, 'running_cost_manage' FROM (
  SELECT DISTINCT rp.`role_id` FROM `role_permissions` rp
   WHERE rp.`permission` = 'expenses' AND rp.`role_id` <= 2
     AND NOT EXISTS (SELECT 1 FROM `role_permissions` x
                      WHERE x.`role_id` = rp.`role_id` AND x.`permission` = 'running_cost_manage')
) t;

-- 9. Audit (read-only).
-- SELECT kind, COUNT(*) FROM expense_categories GROUP BY kind;
-- SELECT outlet_id, cost_date, SUM(i.amount) AS running_cost
--   FROM restaurant_running_costs rc
--   JOIN restaurant_running_cost_items i ON i.running_cost_id = rc.id
--  GROUP BY rc.outlet_id, rc.cost_date ORDER BY rc.cost_date DESC;
