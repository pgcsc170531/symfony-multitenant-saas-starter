-- ============================================================================
-- KYA-HI POS — db_upgrade_040_merge_inventory_rows.sql
-- ============================================================================
-- Purpose : Collapse duplicated `inventory` rows into ONE row per
--           (product_code, outlet_id).
--
-- Background
--   `inventory` has a plain KEY on product_code — never UNIQUE — because the
--   legacy screens insert a NEW row per stock movement instead of updating the
--   balance. Every reader must therefore treat a product's stock as the SUM of
--   its rows. The POS code now does that (Pos, Pos1, pos_tw grid, offline
--   bootstrap/snapshot, stock take, inventory adjust), but the duplicates make
--   every screen slower and any single-row reader wrong.
--
-- What this script does (data only, no schema change)
--   1. Sums qty per (product_code, outlet_id).
--   2. Writes the total onto the OLDEST row (MIN(id)) — the row every screen
--      and deduction writes to.
--   3. Deletes the remaining duplicate rows.
--
-- Safe to run more than once (a second run finds nothing to merge).
-- BACK UP the inventory table before running this.
--
-- NOTE: this does NOT add a UNIQUE index on purpose — a duplicate INSERT would
-- then fail at runtime on any legacy path that still inserts a stock row.
-- ============================================================================

START TRANSACTION;

-- 1) Snapshot the totals before touching the table.
CREATE TEMPORARY TABLE `inventory_merge_tmp` AS
SELECT
    MIN(id)      AS keep_id,
    product_code,
    outlet_id,
    SUM(qty)     AS total_qty,
    COUNT(*)     AS row_count
FROM inventory
GROUP BY product_code, outlet_id;

-- 2) Put the outlet total on the surviving (oldest) row.
UPDATE inventory i
JOIN inventory_merge_tmp m ON m.keep_id = i.id
SET i.qty = m.total_qty
WHERE m.row_count > 1;

-- 3) Remove the extra rows.
DELETE i
FROM inventory i
JOIN inventory_merge_tmp m
  ON m.product_code = i.product_code
 AND m.outlet_id   = i.outlet_id
 AND m.row_count   > 1
WHERE i.id <> m.keep_id;

DROP TEMPORARY TABLE `inventory_merge_tmp`;

COMMIT;

-- ----------------------------------------------------------------------------
-- Verification — run this after the migration; it must return an empty set.
-- ----------------------------------------------------------------------------
-- SELECT product_code, outlet_id, COUNT(*) AS rows_now
--   FROM inventory
--  GROUP BY product_code, outlet_id
-- HAVING COUNT(*) > 1;
