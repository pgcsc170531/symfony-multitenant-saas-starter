-- KYA-HI POS — Currency symbols (additive only).
-- Run ONCE against the DEFAULT database (kyahi).
-- Non-ASCII symbols are written as HEX literals to avoid any charset mangling.

ALTER TABLE `currency`
  ADD COLUMN `symbol` VARCHAR(10) DEFAULT NULL AFTER `iso`;

UPDATE `currency` SET `symbol` = 0xE282A6 WHERE `iso` = 'NGN'; -- ₦
UPDATE `currency` SET `symbol` = '$' WHERE `iso` = 'USD';
UPDATE `currency` SET `symbol` = 0xE282AC WHERE `iso` = 'EUR'; -- €
UPDATE `currency` SET `symbol` = 0xC2A3 WHERE `iso` = 'GBP'; -- £
UPDATE `currency` SET `symbol` = 0xC2A5 WHERE `iso` IN ('JPY', 'CNY'); -- ¥
UPDATE `currency` SET `symbol` = 0xE282B9 WHERE `iso` = 'INR'; -- ₹
UPDATE `currency` SET `symbol` = 0xE282A9 WHERE `iso` = 'KRW'; -- ₩
UPDATE `currency` SET `symbol` = 0xE282BD WHERE `iso` = 'RUB'; -- ₽
UPDATE `currency` SET `symbol` = 'R$' WHERE `iso` = 'BRL';
UPDATE `currency` SET `symbol` = 0x4748E282B5 WHERE `iso` = 'GHS'; -- GH₵
UPDATE `currency` SET `symbol` = 'KSh' WHERE `iso` = 'KES';
UPDATE `currency` SET `symbol` = 'R' WHERE `iso` = 'ZAR';
UPDATE `currency` SET `symbol` = 'CFA' WHERE `iso` IN ('XOF', 'XAF');
UPDATE `currency` SET `symbol` = 'E£' WHERE `iso` = 'EGP';
UPDATE `currency` SET `symbol` = 0xE0B8BF WHERE `iso` = 'THB'; -- ฿
UPDATE `currency` SET `symbol` = 0xE282B1 WHERE `iso` = 'PHP'; -- ₱
UPDATE `currency` SET `symbol` = 'Rp' WHERE `iso` = 'IDR';
UPDATE `currency` SET `symbol` = 'RM' WHERE `iso` = 'MYR';
UPDATE `currency` SET `symbol` = 'S$' WHERE `iso` = 'SGD';
UPDATE `currency` SET `symbol` = 'HK$' WHERE `iso` = 'HKD';
UPDATE `currency` SET `symbol` = 0xE282BA WHERE `iso` = 'TRY'; -- ₺
UPDATE `currency` SET `symbol` = 0xEFB7BC WHERE `iso` = 'SAR'; -- ﷼
UPDATE `currency` SET `symbol` = 0xD8AF2ED8A5 WHERE `iso` = 'AED'; -- د.إ

-- Fallback: anything still unmapped shows its ISO code.
UPDATE `currency` SET `symbol` = `iso` WHERE `symbol` IS NULL OR `symbol` = '';

-- ---------------------------------------------------------------------------
-- The site_setting section that used to live here was pasted from a developer's
-- dump: it DROPped the table and re-inserted THEIR business (name, phone, bank
-- details). Running it against a live shop wiped that shop's identity.
--
-- The column additions it carried are delivered by db_upgrade_001 and 015-019,
-- and every install already has the table, so nothing is lost by removing it.
-- Keep this file additive: currency symbols only.
-- ---------------------------------------------------------------------------
