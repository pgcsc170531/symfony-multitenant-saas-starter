-- KYA-HI POS — Purchase Order "edited" flag (additive only).
-- Run ONCE against the DEFAULT database (kyahi).

ALTER TABLE `purchase_order`
  ADD COLUMN `is_edited` TINYINT(1) NOT NULL DEFAULT '0' AFTER `status`;
