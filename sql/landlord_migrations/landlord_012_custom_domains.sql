-- -----------------------------------------------------------------------------
-- landlord_012 — a custom domain the customer can drive themselves.
--
-- WHY. A hostname can already be attached to a business by the console
-- (`tenant_domains.host`), and it starts resolving the moment it is inserted.
-- Nothing records whether the customer actually pointed their DNS at us, nothing
-- proves the domain is theirs, and there is nowhere to say what the certificate
-- is doing. So a self-serve screen could not exist: it would either publish a
-- hostname that is not set up (a half-working shop) or need an operator for
-- every step.
--
-- The columns below add the missing three facts — the verification state, the
-- token/method used to verify, and the TLS state:
--
--   `status`          pending  → the customer typed it; nothing resolves yet
--                     verified → the DNS record answered; waiting for TLS
--                     active   → answers the app (this is the only state
--                                Registry::byHost will resolve)
--                     failed   → the record disappeared (or was wrong too long)
--   `verify_token`    proof string per domain (for the file method / support)
--   `verify_method`   cname | a | file
--   `verified_at`     when it last answered correctly
--   `last_checked_at` the verifier's last look (shown on the screen)
--   `last_error`      the plain-language reason the owner reads
--   `ssl_status`      none | pending | issued | failed
--
-- ADDITIVE ONLY. Every row that exists today gets `status='active'` (it is
-- already resolving) and `ssl_status='none'`. `host` stays UNIQUE: one host
-- belongs to exactly one business, forever (D-Q1).
-- Applied live 2026-12-25.
-- -----------------------------------------------------------------------------

ALTER TABLE `tenant_domains`
  ADD COLUMN IF NOT EXISTS `status`          ENUM('pending','verified','active','failed') NOT NULL DEFAULT 'active' AFTER `is_primary`,
  ADD COLUMN IF NOT EXISTS `verify_token`    CHAR(32) NULL AFTER `status`,
  ADD COLUMN IF NOT EXISTS `verify_method`   ENUM('cname','a','file') NOT NULL DEFAULT 'cname' AFTER `verify_token`,
  ADD COLUMN IF NOT EXISTS `verified_at`     DATETIME NULL AFTER `verify_method`,
  ADD COLUMN IF NOT EXISTS `last_checked_at` DATETIME NULL AFTER `verified_at`,
  ADD COLUMN IF NOT EXISTS `last_error`      VARCHAR(255) NULL AFTER `last_checked_at`,
  ADD COLUMN IF NOT EXISTS `ssl_status`      ENUM('none','pending','issued','failed') NOT NULL DEFAULT 'none' AFTER `last_error`,
  -- How many checks in a row failed. A host that stops answering three times is
  -- `failed` (and the shop falls back to its platform subdomain); one blip is
  -- never enough, and a single good answer resets the count.
  ADD COLUMN IF NOT EXISTS `fail_count`      TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `ssl_status`,
  ADD KEY IF NOT EXISTS `ix_status` (`status`, `last_checked_at`);
