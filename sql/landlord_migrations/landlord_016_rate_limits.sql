-- ============================================================================
-- landlord_016_rate_limits.sql
--
-- 10 §7 A4 — the public agency doors are the only ones without a session, so
-- they are the only ones a script can hammer: the agency signup, the rider's
-- six-digit code, and the partner delivery API.
--
-- One row per bucket per window: `bucket` names what is being counted (an IP, a
-- rider link, a partner link), `window_started_at` is the window's own start, so
-- the counter resets by simply moving on. Old rows are pruned opportunistically.
--
-- ADDITIVE ONLY: one new table in the registry.
-- Applied live 2026-12-25.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `rate_hits` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bucket`            VARCHAR(120) NOT NULL,
  `window_started_at` DATETIME     NOT NULL,
  `hits`              INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bucket_window` (`bucket`, `window_started_at`),
  KEY `ix_window` (`window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
