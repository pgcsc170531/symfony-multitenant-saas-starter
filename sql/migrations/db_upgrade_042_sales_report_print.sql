-- KYA-HI POS — Sales report print for the owner (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
--
--   pos_total    : POS-terminal payments today (a subset of other_payment_total,
--                  split out so the owner's slip can show Cash / Transfer / POS).
--   item_ledger  : JSON snapshot of the per-product stock ledger for the day
--                  (opening / add / sold / closing / days left / value / variance),
--                  computed once at compile time so the printed paper is immutable.
--
-- The controller/model guard these writes with field_exists(), so the app keeps
-- working even if this file has not been run yet (the slip just shows no POS split
-- and no item ledger until it is).

ALTER TABLE `daily_reports`
  ADD COLUMN `pos_total` DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER `transfer_total`,
  ADD COLUMN `item_ledger` LONGTEXT NULL AFTER `top_customers`;
