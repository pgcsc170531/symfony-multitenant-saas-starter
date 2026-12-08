-- ============================================================================
-- KYA-HI POS — db_upgrade_041_inventory_unique_product_outlet.sql
-- ============================================================================
-- Purpose : 1. Merge duplicated `inventory` rows into ONE row per
--              (product_code, outlet_id), keeping the oldest id and the SUMMED qty.
--            2. Add a UNIQUE key on (product_code, outlet_id) so a duplicated
--              row can never be created again — an accidental repeat INSERT now
--              fails loudly instead of quietly adding a second row.
--
-- Supersedes db_upgrade_040 (run THIS one; 040 is not needed).
--
-- SAFETY
--   • Copies the whole table to `inventory_backup_041` first (drop it yourself
--     once you are happy with the result).
--   • The merge is driven by a fixed snapshot table (`inventory_merge_tmp_041`),
--     so re-running the script cannot double-count.
--   • `inventory` is MyISAM, which IGNORES transactions — the snapshot + backup
--     tables are what make this safe, not a BEGIN/COMMIT block.
--
-- ORDER OF OPERATIONS (important)
--   1. Upload the fixed controllers FIRST (Pos.php, Sales.php, Returnorder.php,
--      Expenseorder.php, Purchase_order.php). The old code still INSERTs a row
--      when it finds duplicates; once the UNIQUE key exists that INSERT becomes
--      an SQL error on the returns/receive screens.
--   2. Then run this script.
--   3. Then run the verification queries at the bottom.
--
-- WHEN TO RUN
--   In a quiet moment (no cashier completing a sale while it runs). It touches
--   only rows that are already duplicated, so a sale in flight is not at risk,
--   but a quiet window is still the right time for a schema change.
--
-- WHAT IT WILL / WILL NOT TOUCH
--   • Rows for DIFFERENT outlets are never merged — the key is
--     (product_code, outlet_id), so outlet 2 and outlet 3 keep their own stock.
--   • The surviving row is the OLDEST id (the one every screen updates).
--   • qty is summed; new_qty / updatetime / new_qty_date are left alone.
--   • NOTE: the collation is utf8_unicode_ci, so codes that differ only by
--     letter CASE ("Sku1" / "sku1") count as the same product. Barcodes and
--     numeric SKUs are unaffected.
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 0) BACKUP (kept for you; drop when satisfied)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_backup_041` AS SELECT * FROM `inventory`;

-- ---------------------------------------------------------------------------
-- 1) SNAPSHOT of what has to be merged.
--    CREATE ... IF NOT EXISTS + INSERT IGNORE: if the script is re-run after a
--    partial failure, the ORIGINAL totals are reused instead of being summed a
--    second time, so the merge can never double-count.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_merge_tmp_041` (
  `keep_id`     INT(11)      NOT NULL,
  `product_code` VARCHAR(499) NOT NULL,
  `outlet_id`   INT(11)      NOT NULL,
  `total_qty`   DOUBLE       NOT NULL,
  `row_count`   INT(11)      NOT NULL,
  PRIMARY KEY (`keep_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

INSERT IGNORE INTO `inventory_merge_tmp_041` (`keep_id`, `product_code`, `outlet_id`, `total_qty`, `row_count`)
SELECT MIN(`id`), `product_code`, `outlet_id`, SUM(`qty`), COUNT(*)
FROM `inventory`
GROUP BY `product_code`, `outlet_id`;

-- ---------------------------------------------------------------------------
-- 2) Put the OUTLET TOTAL on the surviving (oldest) row.
-- ---------------------------------------------------------------------------
UPDATE `inventory` i
JOIN `inventory_merge_tmp_041` m ON m.`keep_id` = i.`id`
SET i.`qty` = m.`total_qty`
WHERE m.`row_count` > 1;

-- ---------------------------------------------------------------------------
-- 3) Delete the extra rows.
-- ---------------------------------------------------------------------------
DELETE i
FROM `inventory` i
JOIN `inventory_merge_tmp_041` m
  ON m.`product_code` = i.`product_code`
 AND m.`outlet_id`   = i.`outlet_id`
 AND m.`row_count`   > 1
WHERE i.`id` <> m.`keep_id`;

DROP TABLE `inventory_merge_tmp_041`;

-- ---------------------------------------------------------------------------
-- 4) UNIQUE key — skipped automatically if it already exists.
--    Prefix 200: safe under both utf8 (600 bytes) and utf8mb4 (800 bytes),
--    well inside MyISAM's 1000-byte key limit, and far longer than any real
--    barcode / SKU, so uniqueness is effectively on the whole code.
-- ---------------------------------------------------------------------------
SET @has_idx := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'inventory'
    AND INDEX_NAME   = 'uniq_product_outlet'
);

SET @ddl := IF(@has_idx = 0,
  'ALTER TABLE `inventory` ADD UNIQUE KEY `uniq_product_outlet` (`product_code`(200), `outlet_id`)',
  'DO 0'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- VERIFICATION — run these after the migration
-- ============================================================================
-- 1) Must return ZERO rows (no product/outlet still duplicated):
--
--    SELECT product_code, outlet_id, COUNT(*) AS rows_now
--      FROM inventory
--     GROUP BY product_code, outlet_id
--    HAVING COUNT(*) > 1;
--
-- 2) Must show the unique index:
--
--    SHOW INDEX FROM inventory WHERE Key_name = 'uniq_product_outlet';
--
-- 3) Sanity: the outlet totals must be unchanged by the merge. Compare the
--    backup against the live table:
--
--    SELECT (SELECT SUM(qty) FROM inventory)                AS now_total,
--           (SELECT SUM(qty) FROM inventory_backup_041)     AS before_total;
--
--    The two figures must be EQUAL. If they are not, STOP and restore:
--      TRUNCATE TABLE inventory;
--      INSERT INTO inventory SELECT * FROM inventory_backup_041;
--
-- 4) When satisfied:
--    DROP TABLE inventory_backup_041;
--
-- TROUBLESHOOTING
--   Error 1071 "Specified key was too long"  -> your table is utf8mb4 on MyISAM;
--     raise nothing, just lower the prefix: change `product_code`(200) to (120).
--   Error 1062 "Duplicate entry" on the ALTER -> step 3 did not finish; re-run
--     this whole script (it is idempotent), then check verification query 1.
-- ============================================================================
