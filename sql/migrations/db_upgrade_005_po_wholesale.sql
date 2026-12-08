-- KYA-HI POS — Upgrade 005
-- Additive only. Adds wholesale_price to purchase order line items so the
-- Receive-PO step can capture BOTH selling prices (retail + wholesale) and
-- push them to the product for POS price selection.
-- Safe to run multiple times (guarded column add).

ALTER TABLE purchase_order_items
    ADD COLUMN wholesale_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER price;
