-- MariaDB dump 10.19  Distrib 10.4.25-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: sp_seed
-- ------------------------------------------------------
-- Server version	10.4.25-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `category`
--

DROP TABLE IF EXISTS `category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `category` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `track_inventory` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=21 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `category`
--

LOCK TABLES `category` WRITE;
/*!40000 ALTER TABLE `category` DISABLE KEYS */;
/*!40000 ALTER TABLE `category` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ci_sessions`
--

DROP TABLE IF EXISTS `ci_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ci_sessions` (
  `id` varchar(40) COLLATE utf8_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8_unicode_ci NOT NULL,
  `timestamp` int(10) unsigned NOT NULL DEFAULT 0,
  `data` blob NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ci_sessions_timestamp` (`timestamp`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ci_sessions`
--

LOCK TABLES `ci_sessions` WRITE;
/*!40000 ALTER TABLE `ci_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `ci_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `currency`
--

DROP TABLE IF EXISTS `currency`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `currency` (
  `iso` char(3) CHARACTER SET utf8 NOT NULL DEFAULT '',
  `symbol` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `name` varchar(200) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`iso`),
  UNIQUE KEY `name` (`name`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `currency`
--

LOCK TABLES `currency` WRITE;
/*!40000 ALTER TABLE `currency` DISABLE KEYS */;
INSERT INTO `currency` VALUES ('KRW','₩','(South) Korean Won'),('AFA','AFA','Afghanistan Afghani'),('ALL','ALL','Albanian Lek'),('DZD','DZD','Algerian Dinar'),('ADP','ADP','Andorran Peseta'),('AOK','AOK','Angolan Kwanza'),('ARS','ARS','Argentine Peso'),('AMD','AMD','Armenian Dram'),('AWG','AWG','Aruban Florin'),('AUD','AUD','Australian Dollar'),('BSD','BSD','Bahamian Dollar'),('BHD','BHD','Bahraini Dinar'),('BDT','BDT','Bangladeshi Taka'),('BBD','BBD','Barbados Dollar'),('BZD','BZD','Belize Dollar'),('BMD','BMD','Bermudian Dollar'),('BTN','BTN','Bhutan Ngultrum'),('BOB','BOB','Bolivian Boliviano'),('BWP','BWP','Botswanian Pula'),('BRL','R$','Brazilian Real'),('GBP','£','British Pound'),('BND','BND','Brunei Dollar'),('BGN','BGN','Bulgarian Lev'),('BUK','BUK','Burma Kyat'),('BIF','BIF','Burundi Franc'),('CAD','CAD','Canadian Dollar'),('CVE','CVE','Cape Verde Escudo'),('KYD','KYD','Cayman Islands Dollar'),('CLP','CLP','Chilean Peso'),('CLF','CLF','Chilean Unidades de Fomento'),('COP','COP','Colombian Peso'),('XOF','CFA','Communauté Financière Africaine BCEAO - Francs'),('XAF','CFA','Communauté Financière Africaine BEAC, Francs'),('KMF','KMF','Comoros Franc'),('XPF','XPF','Comptoirs Français du Pacifique Francs'),('CRC','CRC','Costa Rican Colon'),('CUP','CUP','Cuban Peso'),('CYP','CYP','Cyprus Pound'),('CZK','CZK','Czech Republic Koruna'),('DKK','DKK','Danish Krone'),('YDD','YDD','Democratic Yemeni Dinar'),('DOP','DOP','Dominican Peso'),('XCD','XCD','East Caribbean Dollar'),('TPE','TPE','East Timor Escudo'),('ECS','ECS','Ecuador Sucre'),('EGP','E?','Egyptian Pound'),('SVC','SVC','El Salvador Colon'),('EEK','EEK','Estonian Kroon (EEK)'),('ETB','ETB','Ethiopian Birr'),('EUR','€','Euro'),('FKP','FKP','Falkland Islands Pound'),('FJD','FJD','Fiji Dollar'),('GMD','GMD','Gambian Dalasi'),('GHC','GHC','Ghanaian Cedi'),('GIP','GIP','Gibraltar Pound'),('XAU','XAU','Gold, Ounces'),('GTQ','GTQ','Guatemalan Quetzal'),('GNF','GNF','Guinea Franc'),('GWP','GWP','Guinea-Bissau Peso'),('GYD','GYD','Guyanan Dollar'),('HTG','HTG','Haitian Gourde'),('HNL','HNL','Honduran Lempira'),('HKD','HK$','Hong Kong Dollar'),('HUF','HUF','Hungarian Forint'),('INR','₹','Indian Rupee'),('IDR','Rp','Indonesian Rupiah'),('XDR','XDR','International Monetary Fund (IMF) Special Drawing Rights'),('IRR','IRR','Iranian Rial'),('IQD','IQD','Iraqi Dinar'),('IEP','IEP','Irish Punt'),('ILS','ILS','Israeli Shekel'),('JMD','JMD','Jamaican Dollar'),('JPY','¥','Japanese Yen'),('JOD','JOD','Jordanian Dinar'),('KHR','KHR','Kampuchean (Cambodian) Riel'),('KES','KSh','Kenyan Schilling'),('KWD','KWD','Kuwaiti Dinar'),('LAK','LAK','Lao Kip'),('LBP','LBP','Lebanese Pound'),('LSL','LSL','Lesotho Loti'),('LRD','LRD','Liberian Dollar'),('LYD','LYD','Libyan Dinar'),('MOP','MOP','Macau Pataca'),('MGF','MGF','Malagasy Franc'),('MWK','MWK','Malawi Kwacha'),('MYR','RM','Malaysian Ringgit'),('MVR','MVR','Maldive Rufiyaa'),('MTL','MTL','Maltese Lira'),('MRO','MRO','Mauritanian Ouguiya'),('MUR','MUR','Mauritius Rupee'),('MXP','MXP','Mexican Peso'),('MNT','MNT','Mongolian Tugrik'),('MAD','MAD','Moroccan Dirham'),('MZM','MZM','Mozambique Metical'),('NAD','NAD','Namibian Dollar'),('NPR','NPR','Nepalese Rupee'),('ANG','ANG','Netherlands Antillian Guilder'),('YUD','YUD','New Yugoslavia Dinar'),('NZD','NZD','New Zealand Dollar'),('NIO','NIO','Nicaraguan Cordoba'),('NGN','₦','Nigerian Naira'),('KPW','KPW','North Korean Won'),('NOK','NOK','Norwegian Kroner'),('OMR','OMR','Omani Rial'),('PKR','PKR','Pakistan Rupee'),('XPD','XPD','Palladium Ounces'),('PAB','PAB','Panamanian Balboa'),('PGK','PGK','Papua New Guinea Kina'),('PYG','PYG','Paraguay Guarani'),('PEN','PEN','Peruvian Nuevo Sol'),('PHP','₱','Philippine Peso'),('XPT','XPT','Platinum, Ounces'),('PLN','PLN','Polish Zloty'),('QAR','QAR','Qatari Rial'),('RON','RON','Romanian Leu'),('RUB','₽','Russian Ruble'),('RWF','RWF','Rwanda Franc'),('WST','WST','Samoan Tala'),('STD','STD','Sao Tome and Principe Dobra'),('SAR','﷼','Saudi Arabian Riyal'),('SCR','SCR','Seychelles Rupee'),('SLL','SLL','Sierra Leone Leone'),('XAG','XAG','Silver, Ounces'),('SGD','S$','Singapore Dollar'),('SKK','SKK','Slovak Koruna'),('SBD','SBD','Solomon Islands Dollar'),('SOS','SOS','Somali Schilling'),('ZAR','R','South African Rand'),('LKR','LKR','Sri Lanka Rupee'),('SHP','SHP','St. Helena Pound'),('SDP','SDP','Sudanese Pound'),('SRG','SRG','Suriname Guilder'),('SZL','SZL','Swaziland Lilangeni'),('SEK','SEK','Swedish Krona'),('CHF','CHF','Swiss Franc'),('SYP','SYP','Syrian Potmd'),('TWD','TWD','Taiwan Dollar'),('TZS','TZS','Tanzanian Schilling'),('THB','฿','Thai Baht'),('TOP','TOP','Tongan Paanga'),('TTD','TTD','Trinidad and Tobago Dollar'),('TND','TND','Tunisian Dinar'),('TRY','₺','Turkish Lira'),('UGX','UGX','Uganda Shilling'),('AED','د.إ','United Arab Emirates Dirham'),('UYU','UYU','Uruguayan Peso'),('USD','$','US Dollar'),('VUV','VUV','Vanuatu Vatu'),('VEF','VEF','Venezualan Bolivar'),('VND','VND','Vietnamese Dong'),('YER','YER','Yemeni Rial'),('CNY','¥','Yuan (Chinese) Renminbi'),('ZRZ','ZRZ','Zaire Zaire'),('ZMK','ZMK','Zambian Kwacha'),('ZWD','ZWD','Zimbabwe Dollar');
/*!40000 ALTER TABLE `currency` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_balance_carry`
--

DROP TABLE IF EXISTS `customer_balance_carry`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customer_balance_carry` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `carry_amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'vt_status balance recorded at the first deposit',
  `order_id_mark` int(11) NOT NULL DEFAULT 0 COMMENT 'orders with a greater id are post-carry',
  `carried_datetime` datetime DEFAULT NULL,
  `ledger_entry_id` int(11) DEFAULT NULL COMMENT 'the first deposit that triggered the carry',
  `note` varchar(255) DEFAULT NULL,
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `updated_user_id` int(11) DEFAULT NULL,
  `updated_datetime` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_balance_carry`
--

LOCK TABLES `customer_balance_carry` WRITE;
/*!40000 ALTER TABLE `customer_balance_carry` DISABLE KEYS */;
INSERT INTO `customer_balance_carry` VALUES (5,23,450.00,2,'2026-11-29 14:50:42',NULL,'Balance brought over from the previous software (recorded on first deposit)',NULL,'2026-11-29 14:50:42',NULL,NULL,NULL),(6,8,0.00,4,'2026-11-29 15:07:02',NULL,'Balance brought over from the previous software (recorded on first deposit)',NULL,'2026-11-29 15:07:02',NULL,NULL,NULL);
/*!40000 ALTER TABLE `customer_balance_carry` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_ledger`
--

DROP TABLE IF EXISTS `customer_ledger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customer_ledger` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `entry_type` enum('debit','credit') NOT NULL DEFAULT 'debit',
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method_id` int(11) DEFAULT NULL,
  `payment_method_name` varchar(100) DEFAULT NULL,
  `reference_id` varchar(100) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `updated_user_id` int(11) DEFAULT NULL,
  `updated_datetime` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `balance_after` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_ledger`
--

LOCK TABLES `customer_ledger` WRITE;
/*!40000 ALTER TABLE `customer_ledger` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_ledger` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customers`
--

DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fullname` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `email` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `mobile` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `current_balance` float NOT NULL,
  `branch` tinyint(4) NOT NULL DEFAULT 0,
  `shop_password_hash` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `shop_access_status` enum('none','pending','active','disabled') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'none',
  `shop_password_is_temp` tinyint(1) NOT NULL DEFAULT 0,
  `shop_price_mode` enum('retail','wholesale') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'retail',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customers`
--

LOCK TABLES `customers` WRITE;
/*!40000 ALTER TABLE `customers` DISABLE KEYS */;
/*!40000 ALTER TABLE `customers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `daily_inventory`
--

DROP TABLE IF EXISTS `daily_inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_inventory` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `count_date` datetime NOT NULL,
  `quantity` decimal(11,3) NOT NULL DEFAULT 0.000
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `daily_inventory`
--

LOCK TABLES `daily_inventory` WRITE;
/*!40000 ALTER TABLE `daily_inventory` DISABLE KEYS */;
/*!40000 ALTER TABLE `daily_inventory` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `daily_reports`
--

DROP TABLE IF EXISTS `daily_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `report_date` date NOT NULL,
  `outlet_id` int(11) NOT NULL DEFAULT 0,
  `total_sales` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_stock_in` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_expenses` decimal(14,2) NOT NULL DEFAULT 0.00,
  `cash_total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `transfer_total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `pos_total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `other_payment_total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_repayments` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_debits` decimal(14,2) NOT NULL DEFAULT 0.00,
  `outstanding_balance` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sales_items` longtext DEFAULT NULL,
  `stock_in_items` longtext DEFAULT NULL,
  `expense_items` longtext DEFAULT NULL,
  `repayment_items` longtext DEFAULT NULL,
  `cashier_data` text DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `total_returns` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_tax` decimal(14,2) NOT NULL DEFAULT 0.00,
  `payment_methods` longtext DEFAULT NULL,
  `return_items` longtext DEFAULT NULL,
  `po_created_items` longtext DEFAULT NULL,
  `top_customers` longtext DEFAULT NULL,
  `item_ledger` longtext DEFAULT NULL,
  `running_cost` decimal(14,2) NOT NULL DEFAULT 0.00,
  `gross_margin` decimal(14,2) NOT NULL DEFAULT 0.00,
  `margin_pct` decimal(6,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_date_outlet` (`report_date`,`outlet_id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `daily_reports`
--

LOCK TABLES `daily_reports` WRITE;
/*!40000 ALTER TABLE `daily_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `daily_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expense_categories`
--

DROP TABLE IF EXISTS `expense_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expense_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `kind` enum('running','overhead') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'overhead',
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL COMMENT '0: Inactive, 1: Active',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=83 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expense_categories`
--

LOCK TABLES `expense_categories` WRITE;
/*!40000 ALTER TABLE `expense_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `expense_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expenses`
--

DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `expenses_number` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `expense_category` int(11) NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `outlet_name` varchar(4999) COLLATE utf8_unicode_ci NOT NULL,
  `date` date NOT NULL,
  `amount` double(11,2) NOT NULL,
  `reason` longtext COLLATE utf8_unicode_ci NOT NULL,
  `file_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=24 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expenses`
--

LOCK TABLES `expenses` WRITE;
/*!40000 ALTER TABLE `expenses` DISABLE KEYS */;
/*!40000 ALTER TABLE `expenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `gift_card`
--

DROP TABLE IF EXISTS `gift_card`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gift_card` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `card_number` varchar(90) COLLATE utf8_unicode_ci NOT NULL,
  `value` double(11,2) NOT NULL,
  `expiry_date` date NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL COMMENT '0: haven''t use, 1: used',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=21 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `gift_card`
--

LOCK TABLES `gift_card` WRITE;
/*!40000 ALTER TABLE `gift_card` DISABLE KEYS */;
/*!40000 ALTER TABLE `gift_card` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory`
--

DROP TABLE IF EXISTS `inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `qty` float NOT NULL,
  `new_qty` int(11) NOT NULL,
  `new_qty_date` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updatetime` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_code` (`product_code`(333)),
  KEY `outlet_id` (`outlet_id`,`new_qty_date`)
) ENGINE=MyISAM AUTO_INCREMENT=37 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory`
--

LOCK TABLES `inventory` WRITE;
/*!40000 ALTER TABLE `inventory` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_logs`
--

DROP TABLE IF EXISTS `login_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `fullname` varchar(255) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `login_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `login_datetime` (`login_datetime`)
) ENGINE=InnoDB AUTO_INCREMENT=105 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_logs`
--

LOCK TABLES `login_logs` WRITE;
/*!40000 ALTER TABLE `login_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `type` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `is_read` (`is_read`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `offline_conflicts`
--

DROP TABLE IF EXISTS `offline_conflicts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `offline_conflicts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `offline_ref` varchar(64) COLLATE utf8_unicode_ci NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `product_code` varchar(64) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL DEFAULT 0,
  `qty_after` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `device_label` varchar(64) COLLATE utf8_unicode_ci DEFAULT NULL,
  `created_datetime` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `offline_ref` (`offline_ref`),
  KEY `product_code` (`product_code`),
  KEY `outlet_id` (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `offline_conflicts`
--

LOCK TABLES `offline_conflicts` WRITE;
/*!40000 ALTER TABLE `offline_conflicts` DISABLE KEYS */;
/*!40000 ALTER TABLE `offline_conflicts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `offline_sync_log`
--

DROP TABLE IF EXISTS `offline_sync_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `offline_sync_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `offline_ref` varchar(64) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL DEFAULT 0,
  `device_uuid` varchar(64) COLLATE utf8_unicode_ci DEFAULT NULL,
  `device_label` varchar(64) COLLATE utf8_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8_unicode_ci NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `message` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `conflict_flags` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `payload_json` longtext COLLATE utf8_unicode_ci DEFAULT NULL,
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `offline_ref` (`offline_ref`),
  KEY `created_datetime` (`created_datetime`),
  KEY `status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `offline_sync_log`
--

LOCK TABLES `offline_sync_log` WRITE;
/*!40000 ALTER TABLE `offline_sync_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `offline_sync_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `product_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `product_category` int(11) NOT NULL,
  `cost` double(11,2) NOT NULL,
  `price` double(11,2) NOT NULL,
  `qty` decimal(11,3) NOT NULL DEFAULT 0.000,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `set_code` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`,`created_user_id`,`created_datetime`),
  KEY `product_code` (`product_code`(333)),
  KEY `cost` (`cost`,`price`,`qty`)
) ENGINE=MyISAM AUTO_INCREMENT=23 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `order_payment_outlet`
--

DROP TABLE IF EXISTS `order_payment_outlet`;
/*!50001 DROP VIEW IF EXISTS `order_payment_outlet`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `order_payment_outlet` (
  `id` tinyint NOT NULL,
  `order_id` tinyint NOT NULL,
  `payment_method_id` tinyint NOT NULL,
  `payment_method_name` tinyint NOT NULL,
  `payment_amount` tinyint NOT NULL,
  `number` tinyint NOT NULL,
  `created_user_id` tinyint NOT NULL,
  `created_datetime` tinyint NOT NULL,
  `updated_user_id` tinyint NOT NULL,
  `updated_datetime` tinyint NOT NULL,
  `status` tinyint NOT NULL,
  `outlet_id` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `order_payments`
--

DROP TABLE IF EXISTS `order_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `payment_method_id` int(11) NOT NULL,
  `payment_method_name` varchar(500) COLLATE utf8_unicode_ci NOT NULL,
  `payment_amount` double(11,2) NOT NULL,
  `number` varchar(500) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `unpaid_amt` double(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`,`payment_method_id`,`created_datetime`),
  KEY `payment_method_id` (`payment_method_id`),
  KEY `status` (`status`)
) ENGINE=MyISAM AUTO_INCREMENT=10 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_payments`
--

LOCK TABLES `order_payments` WRITE;
/*!40000 ALTER TABLE `order_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `orderpayment_list`
--

DROP TABLE IF EXISTS `orderpayment_list`;
/*!50001 DROP VIEW IF EXISTS `orderpayment_list`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `orderpayment_list` (
  `id` tinyint NOT NULL,
  `customer_name` tinyint NOT NULL,
  `current_balance` tinyint NOT NULL,
  `customer_id` tinyint NOT NULL,
  `payment_amount` tinyint NOT NULL,
  `created_datetime` tinyint NOT NULL,
  `created_user_id` tinyint NOT NULL,
  `order_id` tinyint NOT NULL,
  `payment_method_name` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) DEFAULT NULL,
  `customer_name` varchar(499) COLLATE utf8_unicode_ci DEFAULT NULL,
  `customer_email` varchar(499) COLLATE utf8_unicode_ci DEFAULT NULL,
  `customer_mobile` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ordered_datetime` datetime NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `outlet_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `outlet_contact` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_receipt_footer` longtext COLLATE utf8_unicode_ci NOT NULL,
  `gift_card` varchar(90) COLLATE utf8_unicode_ci NOT NULL,
  `subtotal` double(11,2) NOT NULL,
  `discount_total` double(11,2) NOT NULL,
  `discount_percentage` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `tax` double(11,2) NOT NULL,
  `grandtotal` double(11,2) NOT NULL,
  `total_items` double(11,2) NOT NULL,
  `payment_method` int(11) NOT NULL,
  `payment_method_name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `cheque_number` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `paid_amt` double(11,2) NOT NULL,
  `return_change` double(11,2) NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `fullname` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `vt_status` int(11) NOT NULL COMMENT '0: Debit Payment, 1: Completed',
  `status` int(11) NOT NULL COMMENT '1: Sales, 2: Return',
  `refund_status` int(11) NOT NULL COMMENT '1: Full Refund, 2: Partial Refund',
  `remark` longtext COLLATE utf8_unicode_ci NOT NULL,
  `card_number` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `current_balance` text COLLATE utf8_unicode_ci NOT NULL,
  `offline_ref` varchar(64) COLLATE utf8_unicode_ci DEFAULT NULL,
  `offline_credit` tinyint(1) NOT NULL DEFAULT 0,
  `device_label` varchar(64) COLLATE utf8_unicode_ci DEFAULT NULL,
  `offline_created_datetime` datetime DEFAULT NULL,
  `synced_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `offline_ref` (`offline_ref`),
  KEY `customer_id` (`customer_id`,`ordered_datetime`,`outlet_id`,`payment_method`,`created_datetime`,`vt_status`,`status`)
) ENGINE=MyISAM AUTO_INCREMENT=15 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `outlets`
--

DROP TABLE IF EXISTS `outlets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `outlets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `contact_number` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `receipt_header` longtext COLLATE utf8_unicode_ci NOT NULL,
  `receipt_footer` longtext COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL COMMENT '1: Active, 0: Inactive',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=32 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `outlets`
--

LOCK TABLES `outlets` WRITE;
/*!40000 ALTER TABLE `outlets` DISABLE KEYS */;
/*!40000 ALTER TABLE `outlets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_method`
--

DROP TABLE IF EXISTS `payment_method`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_method` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=32 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_method`
--

LOCK TABLES `payment_method` WRITE;
/*!40000 ALTER TABLE `payment_method` DISABLE KEYS */;
INSERT INTO `payment_method` VALUES (1,'Cash',1,'2016-09-25 01:43:41',0,'0000-00-00 00:00:00',1),(8,'Transfer',1,'2021-08-09 11:45:02',1,'2024-01-18 11:38:22',1),(6,'Debit',1,'2026-05-24 11:40:01',0,'0000-00-00 00:00:00',1),(10,'POS',1,'2026-05-24 20:26:27',0,'0000-00-00 00:00:00',1);
/*!40000 ALTER TABLE `payment_method` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `pos`
--

DROP TABLE IF EXISTS `pos`;
/*!50001 DROP VIEW IF EXISTS `pos`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `pos` (
  `code` tinyint NOT NULL,
  `name` tinyint NOT NULL,
  `qty` tinyint NOT NULL,
  `product_code` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `pos_devices`
--

DROP TABLE IF EXISTS `pos_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pos_devices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `device_uuid` varchar(64) COLLATE utf8_unicode_ci NOT NULL,
  `device_label` varchar(64) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `pending_count` int(11) NOT NULL DEFAULT 0,
  `last_seen_datetime` datetime DEFAULT NULL,
  `last_sync_datetime` datetime DEFAULT NULL,
  `app_version` varchar(20) COLLATE utf8_unicode_ci DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `retired_note` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `created_datetime` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_uuid` (`device_uuid`),
  KEY `outlet_id` (`outlet_id`),
  KEY `last_seen_datetime` (`last_seen_datetime`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pos_devices`
--

LOCK TABLES `pos_devices` WRITE;
/*!40000 ALTER TABLE `pos_devices` DISABLE KEYS */;
INSERT INTO `pos_devices` VALUES (13,'68d82a49-9811-4204-9549-b3f751ebfd68','Till 2',2,1,0,'2026-12-04 00:02:31',NULL,'1.1',1,NULL,'2026-10-14 13:01:48'),(14,'886feaa1-e690-41e7-80f2-650afee47bbd','Till 2',2,76,0,'2026-12-01 11:14:30',NULL,'1.1',1,NULL,'2026-11-29 12:34:59'),(15,'61a49edd-098d-433f-81c0-c4e75a3baf7c','Till 1',2,76,0,'2026-12-03 17:05:49',NULL,'1.1',1,NULL,'2026-12-03 17:01:20');
/*!40000 ALTER TABLE `pos_devices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `pos_item`
--

DROP TABLE IF EXISTS `pos_item`;
/*!50001 DROP VIEW IF EXISTS `pos_item`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `pos_item` (
  `code` tinyint NOT NULL,
  `name` tinyint NOT NULL,
  `retail_price` tinyint NOT NULL,
  `qty` tinyint NOT NULL,
  `outlet_id` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `pos_list`
--

DROP TABLE IF EXISTS `pos_list`;
/*!50001 DROP VIEW IF EXISTS `pos_list`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `pos_list` (
  `code` tinyint NOT NULL,
  `name` tinyint NOT NULL,
  `retail_price` tinyint NOT NULL,
  `qty` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `product_cat`
--

DROP TABLE IF EXISTS `product_cat`;
/*!50001 DROP VIEW IF EXISTS `product_cat`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `product_cat` (
  `code` tinyint NOT NULL,
  `product_name` tinyint NOT NULL,
  `retail_price` tinyint NOT NULL,
  `category_name` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `product_set_items`
--

DROP TABLE IF EXISTS `product_set_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_set_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `set_id` int(11) NOT NULL,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL COMMENT 'must be an existing products.code',
  `qty` int(11) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `set_product` (`set_id`,`product_code`),
  KEY `set_id` (`set_id`),
  KEY `product_code` (`product_code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_set_items`
--

LOCK TABLES `product_set_items` WRITE;
/*!40000 ALTER TABLE `product_set_items` DISABLE KEYS */;
INSERT INTO `product_set_items` VALUES (1,1,'1',1,0),(2,1,'2',2,1);
/*!40000 ALTER TABLE `product_set_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_sets`
--

DROP TABLE IF EXISTS `product_sets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_sets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8_unicode_ci NOT NULL COMMENT 'scannable / typable, e.g. SET-JSS1',
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `category` int(11) DEFAULT NULL COMMENT 'category.id, optional (groups tiles)',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 = disabled (kept, not sold)',
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `updated_user_id` int(11) DEFAULT NULL,
  `updated_datetime` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `status` (`status`),
  KEY `deleted_at` (`deleted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_sets`
--

LOCK TABLES `product_sets` WRITE;
/*!40000 ALTER TABLE `product_sets` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_sets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `product_view`
--

DROP TABLE IF EXISTS `product_view`;
/*!50001 DROP VIEW IF EXISTS `product_view`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `product_view` (
  `id` tinyint NOT NULL,
  `code` tinyint NOT NULL,
  `name` tinyint NOT NULL,
  `category` tinyint NOT NULL,
  `purchase_price` tinyint NOT NULL,
  `retail_price` tinyint NOT NULL,
  `stock_qty` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `category` int(11) NOT NULL,
  `purchase_price` double(11,2) NOT NULL,
  `retail_price` double(11,2) NOT NULL,
  `thumbnail` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `exp_date` date DEFAULT NULL,
  `required_qty` int(11) NOT NULL,
  `suppliers` varchar(360) COLLATE utf8_unicode_ci NOT NULL,
  `wholesale_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `code` (`code`(333)),
  KEY `category` (`category`),
  KEY `purchase_price` (`purchase_price`,`retail_price`)
) ENGINE=MyISAM AUTO_INCREMENT=32 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `purchase_items_report`
--

DROP TABLE IF EXISTS `purchase_items_report`;
/*!50001 DROP VIEW IF EXISTS `purchase_items_report`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `purchase_items_report` (
  `created_datetime` tinyint NOT NULL,
  `product_code` tinyint NOT NULL,
  `name` tinyint NOT NULL,
  `received_qty` tinyint NOT NULL,
  `cost` tinyint NOT NULL,
  `price` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `purchase_order`
--

DROP TABLE IF EXISTS `purchase_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `po_number` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `discount_amount` double(11,2) NOT NULL,
  `discount_percentage` varchar(30) COLLATE utf8_unicode_ci NOT NULL,
  `subTotal` double(11,2) NOT NULL,
  `tax` double(11,2) NOT NULL,
  `grandTotal` double(11,2) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `supplier_tax` double(11,2) NOT NULL,
  `supplier_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `supplier_email` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `supplier_address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `supplier_tel` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `supplier_fax` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `outlet_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `outlet_contact` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `po_date` date NOT NULL,
  `attachment_file` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `note` longtext COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `received_user_id` int(11) NOT NULL,
  `received_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `is_edited` tinyint(1) NOT NULL DEFAULT 0,
  `return_change` decimal(10,2) NOT NULL,
  `sale_value` decimal(11,2) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=23 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_order`
--

LOCK TABLES `purchase_order` WRITE;
/*!40000 ALTER TABLE `purchase_order` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_order` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `purchase_order_full_view`
--

DROP TABLE IF EXISTS `purchase_order_full_view`;
/*!50001 DROP VIEW IF EXISTS `purchase_order_full_view`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `purchase_order_full_view` (
  `id` tinyint NOT NULL,
  `po_number` tinyint NOT NULL,
  `discount_amount` tinyint NOT NULL,
  `discount_percentage` tinyint NOT NULL,
  `subTotal` tinyint NOT NULL,
  `tax` tinyint NOT NULL,
  `grandTotal` tinyint NOT NULL,
  `supplier_id` tinyint NOT NULL,
  `supplier_tax` tinyint NOT NULL,
  `supplier_name` tinyint NOT NULL,
  `supplier_email` tinyint NOT NULL,
  `supplier_address` tinyint NOT NULL,
  `supplier_tel` tinyint NOT NULL,
  `supplier_fax` tinyint NOT NULL,
  `outlet_id` tinyint NOT NULL,
  `outlet_name` tinyint NOT NULL,
  `outlet_address` tinyint NOT NULL,
  `outlet_contact` tinyint NOT NULL,
  `po_date` tinyint NOT NULL,
  `attachment_file` tinyint NOT NULL,
  `note` tinyint NOT NULL,
  `created_user_id` tinyint NOT NULL,
  `created_datetime` tinyint NOT NULL,
  `updated_user_id` tinyint NOT NULL,
  `updated_datetime` tinyint NOT NULL,
  `received_user_id` tinyint NOT NULL,
  `received_datetime` tinyint NOT NULL,
  `status` tinyint NOT NULL,
  `return_change` tinyint NOT NULL,
  `sale_value` tinyint NOT NULL,
  `total_ordered_qty` tinyint NOT NULL,
  `total_received_qty` tinyint NOT NULL,
  `balance_qty` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `purchase_order_items`
--

DROP TABLE IF EXISTS `purchase_order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `po_id` int(11) NOT NULL,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `ordered_qty` int(11) NOT NULL,
  `received_qty` int(11) NOT NULL,
  `cost` double(11,2) NOT NULL,
  `price` double(11,2) NOT NULL,
  `wholesale_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `exp_date` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=26 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_order_items`
--

LOCK TABLES `purchase_order_items` WRITE;
/*!40000 ALTER TABLE `purchase_order_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchase_order_status`
--

DROP TABLE IF EXISTS `purchase_order_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_order_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=3 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_order_status`
--

LOCK TABLES `purchase_order_status` WRITE;
/*!40000 ALTER TABLE `purchase_order_status` DISABLE KEYS */;
INSERT INTO `purchase_order_status` VALUES (1,'created',0,'0000-00-00 00:00:00',0,'0000-00-00 00:00:00',0),(2,'Checked by Audit',0,'0000-00-00 00:00:00',0,'0000-00-00 00:00:00',0);
/*!40000 ALTER TABLE `purchase_order_status` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `purchase_order_summary`
--

DROP TABLE IF EXISTS `purchase_order_summary`;
/*!50001 DROP VIEW IF EXISTS `purchase_order_summary`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE TABLE `purchase_order_summary` (
  `po_id` tinyint NOT NULL,
  `total_ordered_qty` tinyint NOT NULL,
  `total_received_qty` tinyint NOT NULL
) ENGINE=MyISAM */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `restaurant_running_cost_items`
--

DROP TABLE IF EXISTS `restaurant_running_cost_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `restaurant_running_cost_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `running_cost_id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `note` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `running_cost_id` (`running_cost_id`),
  KEY `category_id` (`category_id`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_running_cost_items`
--

LOCK TABLES `restaurant_running_cost_items` WRITE;
/*!40000 ALTER TABLE `restaurant_running_cost_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `restaurant_running_cost_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `restaurant_running_costs`
--

DROP TABLE IF EXISTS `restaurant_running_costs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `restaurant_running_costs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `outlet_id` int(11) NOT NULL,
  `cost_date` date NOT NULL,
  `note` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `updated_user_id` int(11) DEFAULT NULL,
  `updated_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `outlet_date` (`outlet_id`,`cost_date`),
  KEY `cost_date` (`cost_date`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_running_costs`
--

LOCK TABLES `restaurant_running_costs` WRITE;
/*!40000 ALTER TABLE `restaurant_running_costs` DISABLE KEYS */;
/*!40000 ALTER TABLE `restaurant_running_costs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `return_items`
--

DROP TABLE IF EXISTS `return_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `return_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `price` double(11,2) NOT NULL,
  `qty` double(11,2) NOT NULL,
  `item_condition` int(11) NOT NULL COMMENT '1: Good, 2: Not Good',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=25 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `return_items`
--

LOCK TABLES `return_items` WRITE;
/*!40000 ALTER TABLE `return_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `return_purchase_order_items`
--

DROP TABLE IF EXISTS `return_purchase_order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `return_purchase_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `po_id` int(11) NOT NULL,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `ordered_qty` int(11) NOT NULL,
  `received_qty` int(11) NOT NULL,
  `cost` double(11,2) NOT NULL,
  `price` double(11,2) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `return_purchase_order_items`
--

LOCK TABLES `return_purchase_order_items` WRITE;
/*!40000 ALTER TABLE `return_purchase_order_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_purchase_order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `return_purchases`
--

DROP TABLE IF EXISTS `return_purchases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `return_purchases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `po_number` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `discount_amount` double(11,2) NOT NULL,
  `discount_percentage` varchar(30) COLLATE utf8_unicode_ci NOT NULL,
  `subTotal` double(11,2) NOT NULL,
  `tax` double(11,2) NOT NULL,
  `grandTotal` double(11,2) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `supplier_tax` double(11,2) NOT NULL,
  `supplier_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `supplier_email` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `supplier_address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `supplier_tel` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `supplier_fax` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `outlet_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `outlet_contact` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `po_date` date NOT NULL,
  `attachment_file` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `note` longtext COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `received_user_id` int(11) NOT NULL,
  `received_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `return_change` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `return_purchases`
--

LOCK TABLES `return_purchases` WRITE;
/*!40000 ALTER TABLE `return_purchases` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_purchases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `permission` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_perm` (`role_id`,`permission`),
  KEY `role_id` (`role_id`)
) ENGINE=InnoDB AUTO_INCREMENT=310 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES (271,1,'settings.roles'),(3,2,'add_customer'),(27,2,'business_profile'),(70,2,'collection_sale'),(83,2,'collection_sale.manage'),(82,2,'collection_sale.use'),(73,2,'collection_sale_manage'),(2,2,'customers'),(81,2,'customers.add'),(87,2,'customers.delete'),(88,2,'customers.edit'),(84,2,'customers.history'),(146,2,'customers.statement'),(145,2,'customers.view'),(6,2,'customer_history'),(1,2,'dashboard'),(85,2,'dashboard.view'),(92,2,'debit.deposit_list'),(91,2,'debit.receive_payment'),(86,2,'debit.view'),(9,2,'debit_transaction'),(5,2,'delete_customer'),(4,2,'edit_customer'),(16,2,'expenses'),(148,2,'expenses.add'),(150,2,'expenses.delete'),(149,2,'expenses.edit'),(147,2,'expenses.view'),(29,2,'expense_order'),(152,2,'expense_order.add'),(151,2,'expense_order.view'),(28,2,'gift_card'),(154,2,'gift_card.add'),(153,2,'gift_card.view'),(17,2,'inventory'),(156,2,'inventory.adjust'),(96,2,'inventory.stock_take'),(155,2,'inventory.view'),(11,2,'opened_bill'),(22,2,'outlets'),(26,2,'payment_methods'),(13,2,'pnl'),(159,2,'pnl.view'),(14,2,'pos'),(161,2,'pos.discount'),(163,2,'pos.hold'),(162,2,'pos.price_adjust'),(160,2,'pos.use'),(19,2,'products'),(165,2,'products.add'),(90,2,'products.category'),(167,2,'products.delete'),(166,2,'products.edit'),(164,2,'products.view'),(20,2,'product_category'),(21,2,'purchase_order'),(169,2,'purchase_order.add'),(170,2,'purchase_order.edit'),(171,2,'purchase_order.receive'),(93,2,'purchase_order.return'),(168,2,'purchase_order.view'),(7,2,'receive_payment'),(8,2,'repayment_list'),(12,2,'reports'),(172,2,'reports.view'),(74,2,'restaurant'),(95,2,'restaurant.manage'),(94,2,'restaurant.view'),(15,2,'return_order'),(174,2,'return_order.create'),(173,2,'return_order.view'),(58,2,'return_purchase_order'),(77,2,'running_cost'),(80,2,'running_cost_manage'),(10,2,'sales'),(176,2,'sales.edit'),(89,2,'sales.opened_bill'),(175,2,'sales.view'),(144,2,'settings.business_profile'),(157,2,'settings.outlets'),(158,2,'settings.payment_methods'),(177,2,'settings.suppliers'),(178,2,'settings.system'),(179,2,'settings.users'),(64,2,'shop_access_requests'),(61,2,'shop_orders'),(62,2,'shop_orders_confirm'),(63,2,'shop_shipping'),(18,2,'stock_take'),(24,2,'suppliers'),(25,2,'system_setting'),(23,2,'users'),(32,3,'add_customer'),(71,3,'collection_sale'),(98,3,'collection_sale.use'),(31,3,'customers'),(97,3,'customers.add'),(102,3,'customers.edit'),(99,3,'customers.history'),(181,3,'customers.statement'),(180,3,'customers.view'),(34,3,'customer_history'),(30,3,'dashboard'),(100,3,'dashboard.view'),(106,3,'debit.deposit_list'),(105,3,'debit.receive_payment'),(101,3,'debit.view'),(37,3,'debit_transaction'),(33,3,'edit_customer'),(44,3,'expenses'),(183,3,'expenses.add'),(185,3,'expenses.delete'),(184,3,'expenses.edit'),(182,3,'expenses.view'),(51,3,'gift_card'),(187,3,'gift_card.add'),(186,3,'gift_card.view'),(45,3,'inventory'),(189,3,'inventory.adjust'),(109,3,'inventory.stock_take'),(188,3,'inventory.view'),(39,3,'opened_bill'),(41,3,'pnl'),(190,3,'pnl.view'),(42,3,'pos'),(192,3,'pos.discount'),(194,3,'pos.hold'),(193,3,'pos.price_adjust'),(191,3,'pos.use'),(47,3,'products'),(196,3,'products.add'),(104,3,'products.category'),(198,3,'products.delete'),(197,3,'products.edit'),(195,3,'products.view'),(48,3,'product_category'),(49,3,'purchase_order'),(200,3,'purchase_order.add'),(201,3,'purchase_order.edit'),(202,3,'purchase_order.receive'),(107,3,'purchase_order.return'),(199,3,'purchase_order.view'),(35,3,'receive_payment'),(36,3,'repayment_list'),(40,3,'reports'),(203,3,'reports.view'),(75,3,'restaurant'),(108,3,'restaurant.view'),(43,3,'return_order'),(205,3,'return_order.create'),(204,3,'return_order.view'),(59,3,'return_purchase_order'),(78,3,'running_cost'),(38,3,'sales'),(207,3,'sales.edit'),(103,3,'sales.opened_bill'),(206,3,'sales.view'),(208,3,'settings.suppliers'),(68,3,'shop_access_requests'),(65,3,'shop_orders'),(66,3,'shop_orders_confirm'),(67,3,'shop_shipping'),(46,3,'stock_take'),(50,3,'suppliers'),(54,6,'customers'),(210,6,'customers.statement'),(209,6,'customers.view'),(52,6,'dashboard'),(110,6,'dashboard.view'),(112,6,'debit.receive_payment'),(57,6,'opened_bill'),(53,6,'pos'),(212,6,'pos.discount'),(214,6,'pos.hold'),(213,6,'pos.price_adjust'),(211,6,'pos.use'),(55,6,'receive_payment'),(56,6,'sales'),(216,6,'sales.edit'),(111,6,'sales.opened_bill'),(215,6,'sales.view'),(69,7,'shop_shipping'),(274,9,'dashboard.view'),(275,10,'dashboard.view');
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,'Super Admin','Full access to everything',1,NULL,NULL),(2,'Admin','All features except roles & permissions',1,NULL,NULL),(3,'Manager','Operations without settings',1,NULL,NULL),(6,'Staff','Basic sales & payments',1,NULL,NULL),(7,'Shipper / Delivery','Assigned delivery orders only',1,NULL,NULL);
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shop_access_requests`
--

DROP TABLE IF EXISTS `shop_access_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shop_access_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) DEFAULT NULL,
  `fullname` varchar(499) NOT NULL,
  `mobile` varchar(255) NOT NULL,
  `mobile_normalized` varchar(20) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_user_id` int(11) DEFAULT NULL,
  `reviewed_datetime` datetime DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `mobile_normalized` (`mobile_normalized`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shop_access_requests`
--

LOCK TABLES `shop_access_requests` WRITE;
/*!40000 ALTER TABLE `shop_access_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `shop_access_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shop_login_attempts`
--

DROP TABLE IF EXISTS `shop_login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shop_login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `mobile_normalized` varchar(20) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `attempt_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mobile_normalized` (`mobile_normalized`),
  KEY `attempt_datetime` (`attempt_datetime`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shop_login_attempts`
--

LOCK TABLES `shop_login_attempts` WRITE;
/*!40000 ALTER TABLE `shop_login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `shop_login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shop_notifications`
--

DROP TABLE IF EXISTS `shop_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shop_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL DEFAULT 0,
  `order_id` int(11) NOT NULL DEFAULT 0,
  `order_number` varchar(40) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `stage` varchar(40) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `message` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `read_at` datetime DEFAULT NULL,
  `created_datetime` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shop_notifications`
--

LOCK TABLES `shop_notifications` WRITE;
/*!40000 ALTER TABLE `shop_notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `shop_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shop_order_items`
--

DROP TABLE IF EXISTS `shop_order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shop_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `product_code` varchar(499) NOT NULL,
  `product_name` varchar(499) NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `qty` int(11) NOT NULL DEFAULT 1,
  `line_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `stock_status` enum('available','partial','out_of_stock') NOT NULL DEFAULT 'available',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shop_order_items`
--

LOCK TABLES `shop_order_items` WRITE;
/*!40000 ALTER TABLE `shop_order_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `shop_order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shop_order_payments`
--

DROP TABLE IF EXISTS `shop_order_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shop_order_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `payment_method_id` int(11) DEFAULT NULL,
  `payment_method_name` varchar(255) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `proof_file` varchar(255) DEFAULT NULL,
  `status` enum('pending_confirmation','paid','declined') NOT NULL DEFAULT 'pending_confirmation',
  `confirmed_user_id` int(11) DEFAULT NULL,
  `confirmed_datetime` datetime DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shop_order_payments`
--

LOCK TABLES `shop_order_payments` WRITE;
/*!40000 ALTER TABLE `shop_order_payments` DISABLE KEYS */;
INSERT INTO `shop_order_payments` VALUES (1,8,NULL,'Bank Transfer',1300.00,'proof_8_1789095191.png','paid',1,'2026-09-11 03:53:55',NULL,'2026-09-11 03:53:11');
/*!40000 ALTER TABLE `shop_order_payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shop_orders`
--

DROP TABLE IF EXISTS `shop_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shop_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(30) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `customer_name` varchar(499) NOT NULL,
  `customer_mobile` varchar(255) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `delivery_fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `grandtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `fulfillment` enum('pickup','delivery') NOT NULL DEFAULT 'pickup',
  `pickup_outlet_id` int(11) DEFAULT NULL,
  `delivery_address` text DEFAULT NULL,
  `delivery_city` varchar(255) DEFAULT NULL,
  `payment_mode` enum('cod','bank_transfer') NOT NULL DEFAULT 'cod',
  `payment_status` enum('unpaid','pending_confirmation','paid','declined') NOT NULL DEFAULT 'unpaid',
  `status` enum('pending','confirmed','processing','ready_for_pickup','shipped','delivered','picked_up','cancelled') NOT NULL DEFAULT 'pending',
  `note` text DEFAULT NULL,
  `pos_order_id` int(11) DEFAULT NULL,
  `assigned_shipper_id` int(11) DEFAULT NULL,
  `shipped_datetime` datetime DEFAULT NULL,
  `delivered_datetime` datetime DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `updated_user_id` int(11) DEFAULT NULL,
  `updated_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  KEY `status` (`status`),
  KEY `payment_status` (`payment_status`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shop_orders`
--

LOCK TABLES `shop_orders` WRITE;
/*!40000 ALTER TABLE `shop_orders` DISABLE KEYS */;
/*!40000 ALTER TABLE `shop_orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_setting`
--

DROP TABLE IF EXISTS `site_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `site_setting` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `site_logo` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `timezone` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `pagination` int(11) NOT NULL,
  `tax` double(11,2) NOT NULL,
  `currency` char(3) COLLATE utf8_unicode_ci NOT NULL,
  `datetime_format` varchar(30) COLLATE utf8_unicode_ci NOT NULL,
  `display_product` int(11) NOT NULL,
  `display_keyboard` int(11) NOT NULL,
  `default_customer_id` int(11) NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `business_type` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'general_merchant',
  `default_language` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'english',
  `setup_completed` tinyint(1) NOT NULL DEFAULT 0,
  `owner_name` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `business_phone` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `business_address` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `price_model` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'purchase_retail',
  `expiry_tracking` tinyint(1) NOT NULL DEFAULT 0,
  `auto_product_code` tinyint(1) NOT NULL DEFAULT 0,
  `show_percentage` tinyint(1) NOT NULL DEFAULT 1,
  `low_stock_threshold` int(11) NOT NULL DEFAULT 5,
  `multi_outlet` tinyint(1) NOT NULL DEFAULT 0,
  `collection_sale` tinyint(1) NOT NULL DEFAULT 0,
  `ecommerce_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `ecommerce_delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `ecommerce_free_delivery_threshold` decimal(10,2) NOT NULL DEFAULT 0.00,
  `ecommerce_low_stock_threshold` int(11) NOT NULL DEFAULT 5,
  `ecommerce_outlet_id` int(11) NOT NULL DEFAULT 0,
  `ecommerce_checkout_stock_policy` enum('block','allow_backorder') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'block',
  `ecommerce_welcome_title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ecommerce_welcome_message` text COLLATE utf8_unicode_ci DEFAULT NULL,
  `ecommerce_show_images` tinyint(1) NOT NULL DEFAULT 0,
  `ecommerce_landing_page` enum('shop','customer_login','admin_login') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'shop',
  `ecommerce_price_mode` enum('retail','wholesale') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'retail',
  `payment_whatsapp_number` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `payment_bank_name` varchar(120) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `payment_account_name` varchar(120) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `payment_account_number` varchar(40) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `offline_pos_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `offline_stale_minutes` int(11) NOT NULL DEFAULT 15,
  `restaurant_mode` tinyint(1) NOT NULL DEFAULT 0,
  `discount_enabled` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_setting`
--

LOCK TABLES `site_setting` WRITE;
/*!40000 ALTER TABLE `site_setting` DISABLE KEYS */;
INSERT INTO `site_setting` VALUES (1,'AHLAN GLOBAL','logo.jpg','Africa/Lagos',100,0.00,'NGN','d-m-Y',1,0,8,76,'2026-11-29 18:58:43','general_merchant','english',1,'ibrahim','08066620283','katsina state','purchase_retail',1,0,1,5,1,1,1,0.00,0.00,5,0,'block','','',0,'customer_login','retail','+2348066620283','GT','KAtsina','0909990000',1,15,0,1);
/*!40000 ALTER TABLE `site_setting` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_take_items`
--

DROP TABLE IF EXISTS `stock_take_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_take_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `stock_take_id` int(10) unsigned NOT NULL,
  `outlet_id` int(11) NOT NULL DEFAULT 0,
  `product_code` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `system_qty` decimal(15,3) NOT NULL DEFAULT 0.000,
  `counted_qty` decimal(15,3) NOT NULL DEFAULT 0.000,
  `variance` decimal(15,3) NOT NULL DEFAULT 0.000,
  `cost_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `variance_value` decimal(15,2) NOT NULL DEFAULT 0.00,
  `counted_by_user_id` int(10) unsigned DEFAULT NULL,
  `counted_datetime` datetime DEFAULT NULL,
  `status` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '0=Pending, 1=Stock Taken, 2=Inventory Updated',
  PRIMARY KEY (`id`),
  KEY `idx_stock_take_id` (`stock_take_id`),
  KEY `idx_product_code` (`product_code`),
  KEY `idx_counted_by_user_id` (`counted_by_user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_take_items`
--

LOCK TABLES `stock_take_items` WRITE;
/*!40000 ALTER TABLE `stock_take_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_take_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_takes`
--

DROP TABLE IF EXISTS `stock_takes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_takes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `outlet_id` int(10) unsigned NOT NULL,
  `status` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '0=In Progress, 1=Completed',
  `created_user_id` int(10) unsigned NOT NULL,
  `created_datetime` datetime NOT NULL,
  `closed_datetime` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reference_no` (`reference_no`),
  KEY `idx_outlet_id` (`outlet_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_user_id` (`created_user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_takes`
--

LOCK TABLES `stock_takes` WRITE;
/*!40000 ALTER TABLE `stock_takes` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_takes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `supplier_ledger`
--

DROP TABLE IF EXISTS `supplier_ledger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supplier_ledger` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` int(11) NOT NULL,
  `entry_type` enum('debit','credit') NOT NULL DEFAULT 'debit',
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method_id` int(11) DEFAULT NULL,
  `payment_method_name` varchar(100) DEFAULT NULL,
  `reference_id` varchar(100) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `balance_after` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_user_id` int(11) DEFAULT NULL,
  `created_datetime` datetime DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `supplier_id` (`supplier_id`),
  KEY `reference_id` (`reference_id`)
) ENGINE=InnoDB AUTO_INCREMENT=60 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `supplier_ledger`
--

LOCK TABLES `supplier_ledger` WRITE;
/*!40000 ALTER TABLE `supplier_ledger` DISABLE KEYS */;
INSERT INTO `supplier_ledger` VALUES (7,8,'debit',75000.00,NULL,'','PO-4','Goods received - PO 579517394',75000.00,1,'2026-10-15 14:46:20',NULL),(8,8,'credit',75000.00,8,'Transfer','PO-4','Paid on receipt - PO 579517394',0.00,1,'2026-10-15 14:46:35','2026-10-15');
/*!40000 ALTER TABLE `supplier_ledger` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `suppliers`
--

DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(4999) COLLATE utf8_unicode_ci NOT NULL,
  `tax` double(11,2) NOT NULL,
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `address` longtext COLLATE utf8_unicode_ci NOT NULL,
  `tel` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `fax` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=61 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `suppliers`
--

LOCK TABLES `suppliers` WRITE;
/*!40000 ALTER TABLE `suppliers` DISABLE KEYS */;
/*!40000 ALTER TABLE `suppliers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `suspend`
--

DROP TABLE IF EXISTS `suspend`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `suspend` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `fullname` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `email` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `mobile` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `ref_number` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `subtotal` double(11,2) NOT NULL,
  `discount_total` double(11,2) NOT NULL,
  `tax` double(11,2) NOT NULL,
  `grandtotal` double(11,2) NOT NULL,
  `total_items` decimal(11,2) NOT NULL DEFAULT 0.00,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `des_text` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `suspend`
--

LOCK TABLES `suspend` WRITE;
/*!40000 ALTER TABLE `suspend` DISABLE KEYS */;
/*!40000 ALTER TABLE `suspend` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `suspend_items`
--

DROP TABLE IF EXISTS `suspend_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `suspend_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `suspend_id` int(11) NOT NULL,
  `product_code` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `product_name` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `product_category` int(11) NOT NULL,
  `product_cost` double(11,2) NOT NULL,
  `qty` decimal(11,3) NOT NULL DEFAULT 0.000,
  `product_price` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `set_code` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=5 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `suspend_items`
--

LOCK TABLES `suspend_items` WRITE;
/*!40000 ALTER TABLE `suspend_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `suspend_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `timezones`
--

DROP TABLE IF EXISTS `timezones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `timezones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8_unicode_ci NOT NULL,
  `timezone` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=422 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `timezones`
--

LOCK TABLES `timezones` WRITE;
/*!40000 ALTER TABLE `timezones` DISABLE KEYS */;
INSERT INTO `timezones` VALUES (1,'AD','Europe/Andorra'),(2,'AE','Asia/Dubai'),(3,'AF','Asia/Kabul'),(4,'AG','America/Antigua'),(5,'AI','America/Anguilla'),(6,'AL','Europe/Tirane'),(7,'AM','Asia/Yerevan'),(8,'AO','Africa/Luanda'),(9,'AQ','Antarctica/McMurdo'),(10,'AQ','Antarctica/Casey'),(11,'AQ','Antarctica/Davis'),(12,'AQ','Antarctica/DumontDUrville'),(13,'AQ','Antarctica/Mawson'),(14,'AQ','Antarctica/Palmer'),(15,'AQ','Antarctica/Rothera'),(16,'AQ','Antarctica/Syowa'),(17,'AQ','Antarctica/Troll'),(18,'AQ','Antarctica/Vostok'),(19,'AR','America/Argentina/Buenos_Aires'),(20,'AR','America/Argentina/Cordoba'),(21,'AR','America/Argentina/Salta'),(22,'AR','America/Argentina/Jujuy'),(23,'AR','America/Argentina/Tucuman'),(24,'AR','America/Argentina/Catamarca'),(25,'AR','America/Argentina/La_Rioja'),(26,'AR','America/Argentina/San_Juan'),(27,'AR','America/Argentina/Mendoza'),(28,'AR','America/Argentina/San_Luis'),(29,'AR','America/Argentina/Rio_Gallegos'),(30,'AR','America/Argentina/Ushuaia'),(31,'AS','Pacific/Pago_Pago'),(32,'AT','Europe/Vienna'),(33,'AU','Australia/Lord_Howe'),(34,'AU','Antarctica/Macquarie'),(35,'AU','Australia/Hobart'),(36,'AU','Australia/Currie'),(37,'AU','Australia/Melbourne'),(38,'AU','Australia/Sydney'),(39,'AU','Australia/Broken_Hill'),(40,'AU','Australia/Brisbane'),(41,'AU','Australia/Lindeman'),(42,'AU','Australia/Adelaide'),(43,'AU','Australia/Darwin'),(44,'AU','Australia/Perth'),(45,'AU','Australia/Eucla'),(46,'AW','America/Aruba'),(47,'AX','Europe/Mariehamn'),(48,'AZ','Asia/Baku'),(49,'BA','Europe/Sarajevo'),(50,'BB','America/Barbados'),(51,'BD','Asia/Dhaka'),(52,'BE','Europe/Brussels'),(53,'BF','Africa/Ouagadougou'),(54,'BG','Europe/Sofia'),(55,'BH','Asia/Bahrain'),(56,'BI','Africa/Bujumbura'),(57,'BJ','Africa/Porto-Novo'),(58,'BL','America/St_Barthelemy'),(59,'BM','Atlantic/Bermuda'),(60,'BN','Asia/Brunei'),(61,'BO','America/La_Paz'),(62,'BQ','America/Kralendijk'),(63,'BR','America/Noronha'),(64,'BR','America/Belem'),(65,'BR','America/Fortaleza'),(66,'BR','America/Recife'),(67,'BR','America/Araguaina'),(68,'BR','America/Maceio'),(69,'BR','America/Bahia'),(70,'BR','America/Sao_Paulo'),(71,'BR','America/Campo_Grande'),(72,'BR','America/Cuiaba'),(73,'BR','America/Santarem'),(74,'BR','America/Porto_Velho'),(75,'BR','America/Boa_Vista'),(76,'BR','America/Manaus'),(77,'BR','America/Eirunepe'),(78,'BR','America/Rio_Branco'),(79,'BS','America/Nassau'),(80,'BT','Asia/Thimphu'),(81,'BW','Africa/Gaborone'),(82,'BY','Europe/Minsk'),(83,'BZ','America/Belize'),(84,'CA','America/St_Johns'),(85,'CA','America/Halifax'),(86,'CA','America/Glace_Bay'),(87,'CA','America/Moncton'),(88,'CA','America/Goose_Bay'),(89,'CA','America/Blanc-Sablon'),(90,'CA','America/Toronto'),(91,'CA','America/Nipigon'),(92,'CA','America/Thunder_Bay'),(93,'CA','America/Iqaluit'),(94,'CA','America/Pangnirtung'),(95,'CA','America/Atikokan'),(96,'CA','America/Winnipeg'),(97,'CA','America/Rainy_River'),(98,'CA','America/Resolute'),(99,'CA','America/Rankin_Inlet'),(100,'CA','America/Regina'),(101,'CA','America/Swift_Current'),(102,'CA','America/Edmonton'),(103,'CA','America/Cambridge_Bay'),(104,'CA','America/Yellowknife'),(105,'CA','America/Inuvik'),(106,'CA','America/Creston'),(107,'CA','America/Dawson_Creek'),(108,'CA','America/Fort_Nelson'),(109,'CA','America/Vancouver'),(110,'CA','America/Whitehorse'),(111,'CA','America/Dawson'),(112,'CC','Indian/Cocos'),(113,'CD','Africa/Kinshasa'),(114,'CD','Africa/Lubumbashi'),(115,'CF','Africa/Bangui'),(116,'CG','Africa/Brazzaville'),(117,'CH','Europe/Zurich'),(118,'CI','Africa/Abidjan'),(119,'CK','Pacific/Rarotonga'),(120,'CL','America/Santiago'),(121,'CL','Pacific/Easter'),(122,'CM','Africa/Douala'),(123,'CN','Asia/Shanghai'),(124,'CN','Asia/Urumqi'),(125,'CO','America/Bogota'),(126,'CR','America/Costa_Rica'),(127,'CU','America/Havana'),(128,'CV','Atlantic/Cape_Verde'),(129,'CW','America/Curacao'),(130,'CX','Indian/Christmas'),(131,'CY','Asia/Nicosia'),(132,'CZ','Europe/Prague'),(133,'DE','Europe/Berlin'),(134,'DE','Europe/Busingen'),(135,'DJ','Africa/Djibouti'),(136,'DK','Europe/Copenhagen'),(137,'DM','America/Dominica'),(138,'DO','America/Santo_Domingo'),(139,'DZ','Africa/Algiers'),(140,'EC','America/Guayaquil'),(141,'EC','Pacific/Galapagos'),(142,'EE','Europe/Tallinn'),(143,'EG','Africa/Cairo'),(144,'EH','Africa/El_Aaiun'),(145,'ER','Africa/Asmara'),(146,'ES','Europe/Madrid'),(147,'ES','Africa/Ceuta'),(148,'ES','Atlantic/Canary'),(149,'ET','Africa/Addis_Ababa'),(150,'FI','Europe/Helsinki'),(151,'FJ','Pacific/Fiji'),(152,'FK','Atlantic/Stanley'),(153,'FM','Pacific/Chuuk'),(154,'FM','Pacific/Pohnpei'),(155,'FM','Pacific/Kosrae'),(156,'FO','Atlantic/Faroe'),(157,'FR','Europe/Paris'),(158,'GA','Africa/Libreville'),(159,'GB','Europe/London'),(160,'GD','America/Grenada'),(161,'GE','Asia/Tbilisi'),(162,'GF','America/Cayenne'),(163,'GG','Europe/Guernsey'),(164,'GH','Africa/Accra'),(165,'GI','Europe/Gibraltar'),(166,'GL','America/Godthab'),(167,'GL','America/Danmarkshavn'),(168,'GL','America/Scoresbysund'),(169,'GL','America/Thule'),(170,'GM','Africa/Banjul'),(171,'GN','Africa/Conakry'),(172,'GP','America/Guadeloupe'),(173,'GQ','Africa/Malabo'),(174,'GR','Europe/Athens'),(175,'GS','Atlantic/South_Georgia'),(176,'GT','America/Guatemala'),(177,'GU','Pacific/Guam'),(178,'GW','Africa/Bissau'),(179,'GY','America/Guyana'),(180,'HK','Asia/Hong_Kong'),(181,'HN','America/Tegucigalpa'),(182,'HR','Europe/Zagreb'),(183,'HT','America/Port-au-Prince'),(184,'HU','Europe/Budapest'),(185,'ID','Asia/Jakarta'),(186,'ID','Asia/Pontianak'),(187,'ID','Asia/Makassar'),(188,'ID','Asia/Jayapura'),(189,'IE','Europe/Dublin'),(190,'IL','Asia/Jerusalem'),(191,'IM','Europe/Isle_of_Man'),(192,'IN','Asia/Kolkata'),(193,'IO','Indian/Chagos'),(194,'IQ','Asia/Baghdad'),(195,'IR','Asia/Tehran'),(196,'IS','Atlantic/Reykjavik'),(197,'IT','Europe/Rome'),(198,'JE','Europe/Jersey'),(199,'JM','America/Jamaica'),(200,'JO','Asia/Amman'),(201,'JP','Asia/Tokyo'),(202,'KE','Africa/Nairobi'),(203,'KG','Asia/Bishkek'),(204,'KH','Asia/Phnom_Penh'),(205,'KI','Pacific/Tarawa'),(206,'KI','Pacific/Enderbury'),(207,'KI','Pacific/Kiritimati'),(208,'KM','Indian/Comoro'),(209,'KN','America/St_Kitts'),(210,'KP','Asia/Pyongyang'),(211,'KR','Asia/Seoul'),(212,'KW','Asia/Kuwait'),(213,'KY','America/Cayman'),(214,'KZ','Asia/Almaty'),(215,'KZ','Asia/Qyzylorda'),(216,'KZ','Asia/Aqtobe'),(217,'KZ','Asia/Aqtau'),(218,'KZ','Asia/Oral'),(219,'LA','Asia/Vientiane'),(220,'LB','Asia/Beirut'),(221,'LC','America/St_Lucia'),(222,'LI','Europe/Vaduz'),(223,'LK','Asia/Colombo'),(224,'LR','Africa/Monrovia'),(225,'LS','Africa/Maseru'),(226,'LT','Europe/Vilnius'),(227,'LU','Europe/Luxembourg'),(228,'LV','Europe/Riga'),(229,'LY','Africa/Tripoli'),(230,'MA','Africa/Casablanca'),(231,'MC','Europe/Monaco'),(232,'MD','Europe/Chisinau'),(233,'ME','Europe/Podgorica'),(234,'MF','America/Marigot'),(235,'MG','Indian/Antananarivo'),(236,'MH','Pacific/Majuro'),(237,'MH','Pacific/Kwajalein'),(238,'MK','Europe/Skopje'),(239,'ML','Africa/Bamako'),(240,'MM','Asia/Rangoon'),(241,'MN','Asia/Ulaanbaatar'),(242,'MN','Asia/Hovd'),(243,'MN','Asia/Choibalsan'),(244,'MO','Asia/Macau'),(245,'MP','Pacific/Saipan'),(246,'MQ','America/Martinique'),(247,'MR','Africa/Nouakchott'),(248,'MS','America/Montserrat'),(249,'MT','Europe/Malta'),(250,'MU','Indian/Mauritius'),(251,'MV','Indian/Maldives'),(252,'MW','Africa/Blantyre'),(253,'MX','America/Mexico_City'),(254,'MX','America/Cancun'),(255,'MX','America/Merida'),(256,'MX','America/Monterrey'),(257,'MX','America/Matamoros'),(258,'MX','America/Mazatlan'),(259,'MX','America/Chihuahua'),(260,'MX','America/Ojinaga'),(261,'MX','America/Hermosillo'),(262,'MX','America/Tijuana'),(263,'MX','America/Bahia_Banderas'),(264,'MY','Asia/Kuala_Lumpur'),(265,'MY','Asia/Kuching'),(266,'MZ','Africa/Maputo'),(267,'NA','Africa/Windhoek'),(268,'NC','Pacific/Noumea'),(269,'NE','Africa/Niamey'),(270,'NF','Pacific/Norfolk'),(271,'NG','Africa/Lagos'),(272,'NI','America/Managua'),(273,'NL','Europe/Amsterdam'),(274,'NO','Europe/Oslo'),(275,'NP','Asia/Kathmandu'),(276,'NR','Pacific/Nauru'),(277,'NU','Pacific/Niue'),(278,'NZ','Pacific/Auckland'),(279,'NZ','Pacific/Chatham'),(280,'OM','Asia/Muscat'),(281,'PA','America/Panama'),(282,'PE','America/Lima'),(283,'PF','Pacific/Tahiti'),(284,'PF','Pacific/Marquesas'),(285,'PF','Pacific/Gambier'),(286,'PG','Pacific/Port_Moresby'),(287,'PG','Pacific/Bougainville'),(288,'PH','Asia/Manila'),(289,'PK','Asia/Karachi'),(290,'PL','Europe/Warsaw'),(291,'PM','America/Miquelon'),(292,'PN','Pacific/Pitcairn'),(293,'PR','America/Puerto_Rico'),(294,'PS','Asia/Gaza'),(295,'PS','Asia/Hebron'),(296,'PT','Europe/Lisbon'),(297,'PT','Atlantic/Madeira'),(298,'PT','Atlantic/Azores'),(299,'PW','Pacific/Palau'),(300,'PY','America/Asuncion'),(301,'QA','Asia/Qatar'),(302,'RE','Indian/Reunion'),(303,'RO','Europe/Bucharest'),(304,'RS','Europe/Belgrade'),(305,'RU','Europe/Kaliningrad'),(306,'RU','Europe/Moscow'),(307,'RU','Europe/Simferopol'),(308,'RU','Europe/Volgograd'),(309,'RU','Europe/Kirov'),(310,'RU','Europe/Astrakhan'),(311,'RU','Europe/Samara'),(312,'RU','Europe/Ulyanovsk'),(313,'RU','Asia/Yekaterinburg'),(314,'RU','Asia/Omsk'),(315,'RU','Asia/Novosibirsk'),(316,'RU','Asia/Barnaul'),(317,'RU','Asia/Tomsk'),(318,'RU','Asia/Novokuznetsk'),(319,'RU','Asia/Krasnoyarsk'),(320,'RU','Asia/Irkutsk'),(321,'RU','Asia/Chita'),(322,'RU','Asia/Yakutsk'),(323,'RU','Asia/Khandyga'),(324,'RU','Asia/Vladivostok'),(325,'RU','Asia/Ust-Nera'),(326,'RU','Asia/Magadan'),(327,'RU','Asia/Sakhalin'),(328,'RU','Asia/Srednekolymsk'),(329,'RU','Asia/Kamchatka'),(330,'RU','Asia/Anadyr'),(331,'RW','Africa/Kigali'),(332,'SA','Asia/Riyadh'),(333,'SB','Pacific/Guadalcanal'),(334,'SC','Indian/Mahe'),(335,'SD','Africa/Khartoum'),(336,'SE','Europe/Stockholm'),(337,'SG','Asia/Singapore'),(338,'SH','Atlantic/St_Helena'),(339,'SI','Europe/Ljubljana'),(340,'SJ','Arctic/Longyearbyen'),(341,'SK','Europe/Bratislava'),(342,'SL','Africa/Freetown'),(343,'SM','Europe/San_Marino'),(344,'SN','Africa/Dakar'),(345,'SO','Africa/Mogadishu'),(346,'SR','America/Paramaribo'),(347,'SS','Africa/Juba'),(348,'ST','Africa/Sao_Tome'),(349,'SV','America/El_Salvador'),(350,'SX','America/Lower_Princes'),(351,'SY','Asia/Damascus'),(352,'SZ','Africa/Mbabane'),(353,'TC','America/Grand_Turk'),(354,'TD','Africa/Ndjamena'),(355,'TF','Indian/Kerguelen'),(356,'TG','Africa/Lome'),(357,'TH','Asia/Bangkok'),(358,'TJ','Asia/Dushanbe'),(359,'TK','Pacific/Fakaofo'),(360,'TL','Asia/Dili'),(361,'TM','Asia/Ashgabat'),(362,'TN','Africa/Tunis'),(363,'TO','Pacific/Tongatapu'),(364,'TR','Europe/Istanbul'),(365,'TT','America/Port_of_Spain'),(366,'TV','Pacific/Funafuti'),(367,'TW','Asia/Taipei'),(368,'TZ','Africa/Dar_es_Salaam'),(369,'UA','Europe/Kiev'),(370,'UA','Europe/Uzhgorod'),(371,'UA','Europe/Zaporozhye'),(372,'UG','Africa/Kampala'),(373,'UM','Pacific/Johnston'),(374,'UM','Pacific/Midway'),(375,'UM','Pacific/Wake'),(376,'US','America/New_York'),(377,'US','America/Detroit'),(378,'US','America/Kentucky/Louisville'),(379,'US','America/Kentucky/Monticello'),(380,'US','America/Indiana/Indianapolis'),(381,'US','America/Indiana/Vincennes'),(382,'US','America/Indiana/Winamac'),(383,'US','America/Indiana/Marengo'),(384,'US','America/Indiana/Petersburg'),(385,'US','America/Indiana/Vevay'),(386,'US','America/Chicago'),(387,'US','America/Indiana/Tell_City'),(388,'US','America/Indiana/Knox'),(389,'US','America/Menominee'),(390,'US','America/North_Dakota/Center'),(391,'US','America/North_Dakota/New_Salem'),(392,'US','America/North_Dakota/Beulah'),(393,'US','America/Denver'),(394,'US','America/Boise'),(395,'US','America/Phoenix'),(396,'US','America/Los_Angeles'),(397,'US','America/Anchorage'),(398,'US','America/Juneau'),(399,'US','America/Sitka'),(400,'US','America/Metlakatla'),(401,'US','America/Yakutat'),(402,'US','America/Nome'),(403,'US','America/Adak'),(404,'US','Pacific/Honolulu'),(405,'UY','America/Montevideo'),(406,'UZ','Asia/Samarkand'),(407,'UZ','Asia/Tashkent'),(408,'VA','Europe/Vatican'),(409,'VC','America/St_Vincent'),(410,'VE','America/Caracas'),(411,'VG','America/Tortola'),(412,'VI','America/St_Thomas'),(413,'VN','Asia/Ho_Chi_Minh'),(414,'VU','Pacific/Efate'),(415,'WF','Pacific/Wallis'),(416,'WS','Pacific/Apia'),(417,'YE','Asia/Aden'),(418,'YT','Indian/Mayotte'),(419,'ZA','Africa/Johannesburg'),(420,'ZM','Africa/Lusaka'),(421,'ZW','Africa/Harare');
/*!40000 ALTER TABLE `timezones` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=7 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_roles`
--

LOCK TABLES `user_roles` WRITE;
/*!40000 ALTER TABLE `user_roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fullname` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `password` varchar(499) COLLATE utf8_unicode_ci NOT NULL,
  `role_id` int(11) NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `created_user_id` int(11) NOT NULL,
  `created_datetime` datetime NOT NULL,
  `updated_user_id` int(11) NOT NULL,
  `updated_datetime` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=96 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'sp_seed'
--

--
-- Final view structure for view `order_payment_outlet`
--

/*!50001 DROP TABLE IF EXISTS `order_payment_outlet`*/;
/*!50001 DROP VIEW IF EXISTS `order_payment_outlet`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `order_payment_outlet` AS select `order_payments`.`id` AS `id`,`order_payments`.`order_id` AS `order_id`,`order_payments`.`payment_method_id` AS `payment_method_id`,`order_payments`.`payment_method_name` AS `payment_method_name`,`order_payments`.`payment_amount` AS `payment_amount`,`order_payments`.`number` AS `number`,`order_payments`.`created_user_id` AS `created_user_id`,`order_payments`.`created_datetime` AS `created_datetime`,`order_payments`.`updated_user_id` AS `updated_user_id`,`order_payments`.`updated_datetime` AS `updated_datetime`,`order_payments`.`status` AS `status`,`orders`.`outlet_id` AS `outlet_id` from (`order_payments` join `orders` on(`order_payments`.`order_id` = `orders`.`id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `orderpayment_list`
--

/*!50001 DROP TABLE IF EXISTS `orderpayment_list`*/;
/*!50001 DROP VIEW IF EXISTS `orderpayment_list`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `orderpayment_list` AS select `orders`.`id` AS `id`,`orders`.`customer_name` AS `customer_name`,`orders`.`current_balance` AS `current_balance`,`orders`.`customer_id` AS `customer_id`,`order_payments`.`payment_amount` AS `payment_amount`,`order_payments`.`created_datetime` AS `created_datetime`,`order_payments`.`created_user_id` AS `created_user_id`,`order_payments`.`order_id` AS `order_id`,`order_payments`.`payment_method_name` AS `payment_method_name` from (`orders` join `order_payments` on(`orders`.`id` = `order_payments`.`order_id`)) where `order_payments`.`status` = '2' order by `order_payments`.`created_datetime` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `pos`
--

/*!50001 DROP TABLE IF EXISTS `pos`*/;
/*!50001 DROP VIEW IF EXISTS `pos`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `pos` AS select `products`.`code` AS `code`,`products`.`name` AS `name`,`inventory`.`qty` AS `qty`,`inventory`.`product_code` AS `product_code` from (`products` join `inventory`) where `products`.`code` = `inventory`.`product_code` and `inventory`.`qty` > 0 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `pos_item`
--

/*!50001 DROP TABLE IF EXISTS `pos_item`*/;
/*!50001 DROP VIEW IF EXISTS `pos_item`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `pos_item` AS select `products`.`code` AS `code`,`products`.`name` AS `name`,`products`.`retail_price` AS `retail_price`,`inventory`.`qty` AS `qty`,`inventory`.`outlet_id` AS `outlet_id` from (`products` join `inventory`) where `products`.`code` = `inventory`.`product_code` and `products`.`status` = '1' and `inventory`.`qty` >= 0 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `pos_list`
--

/*!50001 DROP TABLE IF EXISTS `pos_list`*/;
/*!50001 DROP VIEW IF EXISTS `pos_list`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `pos_list` AS select `products`.`code` AS `code`,`products`.`name` AS `name`,`products`.`retail_price` AS `retail_price`,`inventory`.`qty` AS `qty` from (`products` join `inventory`) where `products`.`code` = `inventory`.`product_code` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `product_cat`
--

/*!50001 DROP TABLE IF EXISTS `product_cat`*/;
/*!50001 DROP VIEW IF EXISTS `product_cat`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `product_cat` AS select `products`.`code` AS `code`,`products`.`name` AS `product_name`,`products`.`retail_price` AS `retail_price`,`category`.`name` AS `category_name` from (`products` join `category`) where `products`.`category` = `category`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `product_view`
--

/*!50001 DROP TABLE IF EXISTS `product_view`*/;
/*!50001 DROP VIEW IF EXISTS `product_view`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `product_view` AS select `products`.`id` AS `id`,`products`.`code` AS `code`,`products`.`name` AS `name`,`products`.`category` AS `category`,`products`.`purchase_price` AS `purchase_price`,`products`.`retail_price` AS `retail_price`,`inventory`.`qty` AS `stock_qty` from (`products` join `inventory`) where `inventory`.`product_code` = `products`.`code` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `purchase_items_report`
--

/*!50001 DROP TABLE IF EXISTS `purchase_items_report`*/;
/*!50001 DROP VIEW IF EXISTS `purchase_items_report`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `purchase_items_report` AS select `purchase_order`.`created_datetime` AS `created_datetime`,`purchase_order_items`.`product_code` AS `product_code`,`products`.`name` AS `name`,`purchase_order_items`.`received_qty` AS `received_qty`,`purchase_order_items`.`cost` AS `cost`,`purchase_order_items`.`price` AS `price` from ((`purchase_order` join `purchase_order_items` on(`purchase_order`.`id` = `purchase_order_items`.`po_id`)) join `products` on(`purchase_order_items`.`product_code` = `products`.`code`)) order by `purchase_order`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `purchase_order_full_view`
--

/*!50001 DROP TABLE IF EXISTS `purchase_order_full_view`*/;
/*!50001 DROP VIEW IF EXISTS `purchase_order_full_view`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `purchase_order_full_view` AS select `po`.`id` AS `id`,`po`.`po_number` AS `po_number`,`po`.`discount_amount` AS `discount_amount`,`po`.`discount_percentage` AS `discount_percentage`,`po`.`subTotal` AS `subTotal`,`po`.`tax` AS `tax`,`po`.`grandTotal` AS `grandTotal`,`po`.`supplier_id` AS `supplier_id`,`po`.`supplier_tax` AS `supplier_tax`,`po`.`supplier_name` AS `supplier_name`,`po`.`supplier_email` AS `supplier_email`,`po`.`supplier_address` AS `supplier_address`,`po`.`supplier_tel` AS `supplier_tel`,`po`.`supplier_fax` AS `supplier_fax`,`po`.`outlet_id` AS `outlet_id`,`po`.`outlet_name` AS `outlet_name`,`po`.`outlet_address` AS `outlet_address`,`po`.`outlet_contact` AS `outlet_contact`,`po`.`po_date` AS `po_date`,`po`.`attachment_file` AS `attachment_file`,`po`.`note` AS `note`,`po`.`created_user_id` AS `created_user_id`,`po`.`created_datetime` AS `created_datetime`,`po`.`updated_user_id` AS `updated_user_id`,`po`.`updated_datetime` AS `updated_datetime`,`po`.`received_user_id` AS `received_user_id`,`po`.`received_datetime` AS `received_datetime`,`po`.`status` AS `status`,`po`.`return_change` AS `return_change`,`po`.`sale_value` AS `sale_value`,ifnull(sum(`poi`.`ordered_qty`),0) AS `total_ordered_qty`,ifnull(sum(`poi`.`received_qty`),0) AS `total_received_qty`,ifnull(sum(`poi`.`ordered_qty`),0) - ifnull(sum(`poi`.`received_qty`),0) AS `balance_qty` from (`purchase_order` `po` left join `purchase_order_items` `poi` on(`po`.`id` = `poi`.`po_id`)) group by `po`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `purchase_order_summary`
--

/*!50001 DROP TABLE IF EXISTS `purchase_order_summary`*/;
/*!50001 DROP VIEW IF EXISTS `purchase_order_summary`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `purchase_order_summary` AS select `purchase_order_items`.`po_id` AS `po_id`,sum(`purchase_order_items`.`ordered_qty`) AS `total_ordered_qty`,sum(`purchase_order_items`.`received_qty`) AS `total_received_qty` from `purchase_order_items` group by `purchase_order_items`.`po_id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-05  2:26:10
