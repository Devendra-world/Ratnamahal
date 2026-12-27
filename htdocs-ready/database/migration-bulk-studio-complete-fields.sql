-- ============================================================================
-- RatnaMahal Jewellery — Safe Idempotent Migration
-- Upgrade: Complete Dynamic Product Specifications, Pricing & Inventory Fields
--          inside Bulk Design Studio Cards (Real Gold MTO + Imitation Gold)
-- Compatible with MySQL 5.7+ / 8.0+ & MariaDB (InfinityFree / phpMyAdmin)
-- Safe to run multiple times; preserves all existing tables, products,
-- customers, admins, orders, enquiries, and staged bulk batches.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Common catalog fields (sku, collection_tag, return_policy)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'sku'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `sku` VARCHAR(64) DEFAULT NULL AFTER `product_name`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'collection_tag'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `collection_tag` ENUM(''none'',''bridal'',''royal'',''festive'',''daily_wear'',''limited_edition'',''party_wear'') NOT NULL DEFAULT ''none'' AFTER `product_type`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'return_policy'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `return_policy` TEXT DEFAULT NULL AFTER `image_alt_text`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Real Gold (Made-to-Order) specification fields
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'gross_weight_grams'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `gross_weight_grams` DECIMAL(8,3) DEFAULT NULL AFTER `weight_text`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'net_gold_weight_grams'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `net_gold_weight_grams` DECIMAL(8,3) DEFAULT NULL AFTER `gross_weight_grams`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'stone_weight_grams'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `stone_weight_grams` DECIMAL(8,3) DEFAULT NULL AFTER `net_gold_weight_grams`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'making_charges'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `making_charges` DECIMAL(10,2) DEFAULT NULL AFTER `stone_weight_grams`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'hallmark_huid'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `hallmark_huid` VARCHAR(64) DEFAULT NULL AFTER `making_charges`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'certification_info'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `certification_info` VARCHAR(255) DEFAULT NULL AFTER `hallmark_huid`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Imitation Gold specification, pricing & inventory fields
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'imitation_compare_price'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `imitation_compare_price` DECIMAL(12,2) DEFAULT NULL AFTER `imitation_price`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'gst_percent'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `gst_percent` DECIMAL(5,2) NOT NULL DEFAULT 3.00 AFTER `imitation_compare_price`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'imitation_availability'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `imitation_availability` ENUM(''in_stock'',''out_of_stock'',''made_to_order'') NOT NULL DEFAULT ''in_stock'' AFTER `imitation_stock_qty`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'imitation_material'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `imitation_material` VARCHAR(120) DEFAULT NULL AFTER `imitation_availability`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'plating_type'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `plating_type` VARCHAR(120) DEFAULT NULL AFTER `imitation_material`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'colour'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `colour` VARCHAR(80) DEFAULT NULL AFTER `plating_type`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'size_info'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `size_info` VARCHAR(80) DEFAULT NULL AFTER `colour`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'imitation_weight_grams'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `imitation_weight_grams` DECIMAL(8,2) DEFAULT NULL AFTER `size_info`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'stone_details'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `stone_details` VARCHAR(255) DEFAULT NULL AFTER `imitation_weight_grams`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'care_instructions'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `care_instructions` TEXT DEFAULT NULL AFTER `stone_details`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Enable automatic AI scanning immediately after upload by default (still requires admin to configure key + enable scanner)
INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES ('ai_auto_scan_uploads', '1')
ON DUPLICATE KEY UPDATE `setting_value` = IF(`setting_value` IS NULL OR `setting_value` = '', '1', `setting_value`);
