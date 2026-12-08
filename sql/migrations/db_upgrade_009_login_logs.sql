-- KYA-HI POS — Login activity log (additive only).
-- Run ONCE against the DEFAULT database (kyahi). Safe to re-run.

CREATE TABLE IF NOT EXISTS `login_logs` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `fullname` VARCHAR(255) DEFAULT NULL,
  `role_id` INT(11) DEFAULT NULL,
  `login_datetime` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `login_datetime` (`login_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
