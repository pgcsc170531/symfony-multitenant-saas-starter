-- -----------------------------------------------------------------------------
-- landlord_006 — the support desk: one thread between a business and the
-- platform, so a question does not have to travel by phone call.
--
-- ADDITIVE ONLY. Two tables: the ticket (who, subject, state) and its messages
-- (who wrote it, which side they are on, what they said).
-- `status`: open (the platform owes an answer) · answered (the business does) ·
-- closed (the platform closed it; the business can still open a new one).
-- -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `support_tickets` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `tenant_key`       VARCHAR(60) NOT NULL DEFAULT '',
  `subject`          VARCHAR(190) NOT NULL DEFAULT '',
  `status`           ENUM('open','answered','closed') NOT NULL DEFAULT 'open',
  `opened_email`     VARCHAR(190) NOT NULL DEFAULT '',
  `messages`         INT UNSIGNED NOT NULL DEFAULT 0,
  `created_datetime` DATETIME NOT NULL,
  `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `ix_tenant` (`tenant_id`, `status`),
  KEY `ix_status` (`status`, `updated_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_messages` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id`        INT UNSIGNED NOT NULL,
  `side`             ENUM('tenant','console') NOT NULL DEFAULT 'tenant',
  `author_email`     VARCHAR(190) NOT NULL DEFAULT '',
  `body`             TEXT NOT NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_ticket` (`ticket_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
