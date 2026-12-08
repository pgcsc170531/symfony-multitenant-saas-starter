-- KYA-HI POS — Daily Report extra sections (additive only).
-- Run ONCE against the DEFAULT database (kyahi).

ALTER TABLE `daily_reports`
  ADD COLUMN `total_returns` DECIMAL(14,2) NOT NULL DEFAULT 0,
  ADD COLUMN `total_tax` DECIMAL(14,2) NOT NULL DEFAULT 0,
  ADD COLUMN `payment_methods` LONGTEXT NULL,
  ADD COLUMN `return_items` LONGTEXT NULL,
  ADD COLUMN `po_created_items` LONGTEXT NULL,
  ADD COLUMN `top_customers` LONGTEXT NULL;



CREATE TABLE IF NOT EXISTS `stock_takes` (
  `id` int(10) UNSIGNED NOT NULL,
  `reference_no` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `outlet_id` int(10) UNSIGNED NOT NULL,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT '0=In Progress, 1=Completed',
  `created_user_id` int(10) UNSIGNED NOT NULL,
  `created_datetime` datetime NOT NULL,
  `closed_datetime` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_take_items`
--



CREATE TABLE IF NOT EXISTS `stock_take_items`  (
  `id` int(10) UNSIGNED NOT NULL,
  `stock_take_id` int(10) UNSIGNED NOT NULL,
  `outlet_id` int(11) NOT NULL DEFAULT 0,
  `product_code` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `system_qty` decimal(15,3) NOT NULL DEFAULT 0.000,
  `counted_qty` decimal(15,3) NOT NULL DEFAULT 0.000,
  `variance` decimal(15,3) NOT NULL DEFAULT 0.000,
  `cost_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `variance_value` decimal(15,2) NOT NULL DEFAULT 0.00,
  `counted_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `counted_datetime` datetime DEFAULT NULL,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT '0=Pending, 1=Stock Taken, 2=Inventory Updated'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
