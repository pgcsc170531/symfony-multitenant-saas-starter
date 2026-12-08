-- =============================================================================
-- KYA-HI POS — Online Store "proof sent via WhatsApp" flag (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- When a customer taps "I've sent my payment proof" on their order page, we
-- stamp proof_sent_datetime so the admin can trace it. The application also
-- checks column existence, so it will not break.
-- =============================================================================

ALTER TABLE `shop_orders`
  ADD COLUMN `proof_sent_datetime` DATETIME NULL DEFAULT NULL;
