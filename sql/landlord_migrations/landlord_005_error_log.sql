-- -----------------------------------------------------------------------------
-- landlord_005 — what failed, and how often.
--
-- The console keeps no server log of its own (Docker owns that), so the one
-- thing an operator cannot see is "what is breaking, for whom, since when".
-- This table is that answer: one row per distinct failure (fingerprint), with
-- a hit counter and the first/last seen.
--
-- ADDITIVE ONLY. Not the audit trail: audit is who did what on purpose, this is
-- what went wrong without anybody asking. Never shown to a business.
-- -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `app_errors` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `fingerprint`      CHAR(40) NOT NULL,
  `kind`             VARCHAR(120) NOT NULL DEFAULT '',
  `message`          VARCHAR(500) NOT NULL DEFAULT '',
  `route`            VARCHAR(190) NOT NULL DEFAULT '',
  `method`           VARCHAR(10) NOT NULL DEFAULT '',
  `status`           SMALLINT UNSIGNED NOT NULL DEFAULT 500,
  `tenant_key`       VARCHAR(60) NOT NULL DEFAULT '',
  `hits`             INT UNSIGNED NOT NULL DEFAULT 1,
  `first_seen`       DATETIME NOT NULL,
  `last_seen`        DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fingerprint` (`fingerprint`),
  KEY `ix_last_seen` (`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
