-- ============================================================================
-- KYA-HI POS — db_upgrade_025_sale_edit_settle_mode.sql
-- ============================================================================
-- Purpose : Record HOW the difference of a sale edit was settled, so the
--           re-issued receipt (print_invoice.php) can tell the cashier and the
--           customer exactly what happened to the money.
--
-- Values  : 'collect' = difference collected at the counter (increase)
--           'account' = difference added to the customer's outstanding (increase)
--           'credit'  = surplus kept as a customer credit (decrease)
--           'refund'  = surplus refunded to the customer in cash (decrease)
--           NULL      = not an edit, or an edit that changed nothing
--
-- Safe to run more than once (idempotent).
-- Requires db_upgrade_024_sale_edits.sql to have been run first.
-- ============================================================================

SET @has_table := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sale_edits'
);

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sale_edits' AND COLUMN_NAME = 'settle_mode'
);

SET @sql := IF(@has_table = 1 AND @has_col = 0,
    'ALTER TABLE `sale_edits` ADD COLUMN `settle_mode` VARCHAR(20) NULL DEFAULT NULL AFTER `note`',
    'SELECT ''sale_edits.settle_mode already present (or sale_edits missing)'' AS result'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verified:
-- SELECT id, order_id, old_grandtotal, new_grandtotal, settle_mode, note
-- FROM sale_edits ORDER BY id DESC LIMIT 20;
