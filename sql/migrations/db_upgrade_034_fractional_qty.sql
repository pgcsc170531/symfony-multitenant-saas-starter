-- KYA-HI POS — fractional sale quantities (½, ¼, ⅓ ...).
-- Run ONCE against the DEFAULT database (kyahidbs) and against every branch
-- database that shares these tables.
-- Idempotent: each column is guarded with information_schema, so a second run is
-- a no-op and a column that is already DECIMAL is left untouched.
--
-- Why: inventory.qty has always been a float, so the till could deduct half a
-- unit — but order_items.qty, suspend_items.qty and daily_inventory.quantity were
-- INT, so the half was silently stored as 0 and the receipt printed "0".
--
-- Widening INT -> DECIMAL(11,3) is lossless: every whole number keeps exactly the
-- value it had, and a fractional sale finally survives the round trip
-- (cart -> order_items -> inventory -> receipt -> reports).
--
-- Verified afterwards with:
--   SHOW COLUMNS FROM order_items LIKE 'qty';            -- decimal(11,3)
--   SHOW COLUMNS FROM suspend_items LIKE 'qty';          -- decimal(11,3)
--   SHOW COLUMNS FROM daily_inventory LIKE 'quantity';   -- decimal(11,3)

-- order_items.qty -----------------------------------------------------------
SET @needs := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'order_items'
      AND COLUMN_NAME = 'qty'
      AND DATA_TYPE IN ('int', 'smallint', 'mediumint', 'bigint', 'tinyint')
);

SET @sql := IF(@needs > 0,
    'ALTER TABLE `order_items` MODIFY `qty` DECIMAL(11,3) NOT NULL DEFAULT 0',
    'SELECT ''order_items.qty already holds fractions'' AS result'
);

PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- suspend_items.qty (held bills print the same fractions) -------------------
SET @needs := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'suspend_items'
      AND COLUMN_NAME = 'qty'
      AND DATA_TYPE IN ('int', 'smallint', 'mediumint', 'bigint', 'tinyint')
);

SET @sql := IF(@needs > 0,
    'ALTER TABLE `suspend_items` MODIFY `qty` DECIMAL(11,3) NOT NULL DEFAULT 0',
    'SELECT ''suspend_items.qty already holds fractions'' AS result'
);

PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- daily_inventory.quantity (the running stock level for the day) ------------
SET @needs := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'daily_inventory'
      AND COLUMN_NAME = 'quantity'
      AND DATA_TYPE IN ('int', 'smallint', 'mediumint', 'bigint', 'tinyint')
);

SET @sql := IF(@needs > 0,
    'ALTER TABLE `daily_inventory` MODIFY `quantity` DECIMAL(11,3) NOT NULL DEFAULT 0',
    'SELECT ''daily_inventory.quantity already holds fractions'' AS result'
);

PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- suspend.total_items (a held bill's item count, 2.5 items is a real bill) ---
SET @needs := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'suspend'
      AND COLUMN_NAME = 'total_items'
      AND DATA_TYPE IN ('int', 'smallint', 'mediumint', 'bigint', 'tinyint')
);

SET @sql := IF(@needs > 0,
    'ALTER TABLE `suspend` MODIFY `total_items` DECIMAL(11,2) NOT NULL DEFAULT 0',
    'SELECT ''suspend.total_items already holds fractions'' AS result'
);

PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
