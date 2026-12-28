-- ============================================================================
-- landlord_017_domain_ssl_checked.sql
--
-- 08 §6 (D2) — when the certificate was last looked at.
--
-- `ssl_status` says what we know ('none' | 'pending' | 'issued' | 'failed');
-- this timestamp says when we learned it, so the console can tell "failed an
-- hour ago, the operator is on it" from "failed since yesterday, nobody is".
--
-- ADDITIVE ONLY: one column on the registry's `tenant_domains`.
-- Applied live 2026-12-25.
-- ============================================================================

ALTER TABLE `tenant_domains`
  ADD COLUMN IF NOT EXISTS `ssl_checked_at` DATETIME NULL AFTER `ssl_status`;
