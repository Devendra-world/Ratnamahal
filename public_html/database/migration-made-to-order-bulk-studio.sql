-- ============================================================================
-- RatnaMahal Jewellery — Safe Upgrade Migration SQL
-- Feature: Made-to-Order Real Gold + Design Enquiries + Bulk Design Studio
-- Compatible with InfinityFree MySQL 5.7/8.0 & MariaDB 10+
-- SAFE TO RUN ON EXISTING DATABASES:
--   - Does NOT drop or truncate any tables.
--   - Preserves all existing customers, admins, products, categories & orders.
--   - Re-runnable (checks INFORMATION_SCHEMA before altering columns/indexes).
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET NAMES utf8mb4;

-- 1. Allow Real Gold Made-to-Order products to be saved without a public price or physical stock
ALTER TABLE `products`
  MODIFY COLUMN `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  MODIFY COLUMN `stock_qty` INT NOT NULL DEFAULT 0;

-- 2. Add pricing_mode column to products if missing
SET @has_pricing_mode := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'pricing_mode'
);
SET @sql := IF(@has_pricing_mode = 0,
  "ALTER TABLE `products` ADD COLUMN `pricing_mode` ENUM('fixed','price_on_request') NOT NULL DEFAULT 'fixed' AFTER `department`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Add track_stock column to products if missing
SET @has_track_stock := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'track_stock'
);
SET @sql := IF(@has_track_stock = 0,
  "ALTER TABLE `products` ADD COLUMN `track_stock` TINYINT(1) NOT NULL DEFAULT 1 AFTER `stock_qty`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Add design_style column to products if missing
SET @has_design_style := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'design_style'
);
SET @sql := IF(@has_design_style = 0,
  "ALTER TABLE `products` ADD COLUMN `design_style` VARCHAR(120) DEFAULT NULL AFTER `collection_tag`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Add keywords column to products if missing
SET @has_keywords := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'keywords'
);
SET @sql := IF(@has_keywords = 0,
  "ALTER TABLE `products` ADD COLUMN `keywords` VARCHAR(500) DEFAULT NULL AFTER `design_style`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. Add weight_notes column to products if missing (stores approximate weight text when provided)
SET @has_weight_notes := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'weight_notes'
);
SET @sql := IF(@has_weight_notes = 0,
  "ALTER TABLE `products` ADD COLUMN `weight_notes` VARCHAR(120) DEFAULT NULL AFTER `net_gold_weight_grams`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7. Transition existing Real Gold (original_gold) products cleanly to Made-to-Order / Price on Request
--    Preserves all existing product titles, SKUs, descriptions, images and categories.
UPDATE `products`
SET `pricing_mode` = 'price_on_request',
    `availability_status` = 'made_to_order',
    `track_stock` = 0
WHERE `department` = 'original_gold';

UPDATE `products`
SET `pricing_mode` = 'fixed',
    `track_stock` = 1
WHERE `department` = 'imitation_gold';

-- 8. Disable public gold-rate bar in site_settings (admin gold rates remain available internally)
INSERT INTO `site_settings` (`setting_key`, `setting_value`)
VALUES ('show_gold_rates_public', '0')
ON DUPLICATE KEY UPDATE `setting_value` = '0';

-- 9. Add file_hash column and index to product_images for SHA-256 duplicate image detection
SET @has_img_hash := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_images' AND COLUMN_NAME = 'file_hash'
);
SET @sql := IF(@has_img_hash = 0,
  "ALTER TABLE `product_images` ADD COLUMN `file_hash` CHAR(64) DEFAULT NULL AFTER `image_path`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_img_hash_idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_images' AND INDEX_NAME = 'idx_pimg_hash'
);
SET @sql := IF(@has_img_hash_idx = 0,
  "ALTER TABLE `product_images` ADD KEY `idx_pimg_hash` (`file_hash`)",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 10. Create design_enquiries table for Made-to-Order Real Gold Quote & Design Enquiries
CREATE TABLE IF NOT EXISTS `design_enquiries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enquiry_number` VARCHAR(40) NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `product_name_snapshot` VARCHAR(200) NOT NULL,
  `sku_snapshot` VARCHAR(64) DEFAULT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `contact_number` VARCHAR(25) NOT NULL,
  `email` VARCHAR(190) DEFAULT NULL,
  `preferred_purity` VARCHAR(30) DEFAULT NULL,
  `approx_weight` VARCHAR(80) DEFAULT NULL,
  `customization_notes` TEXT DEFAULT NULL,
  `message` TEXT DEFAULT NULL,
  `status` ENUM('new','contacted','quoted','confirmed','completed','closed') NOT NULL DEFAULT 'new',
  `admin_notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_design_enquiries_number` (`enquiry_number`),
  KEY `idx_design_enquiries_status` (`status`,`created_at`),
  KEY `idx_design_enquiries_product` (`product_id`),
  KEY `idx_design_enquiries_customer` (`customer_id`),
  CONSTRAINT `fk_enq_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_enq_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Create bulk_design_batches table for Bulk Design Studio batch tracking & import reporting
CREATE TABLE IF NOT EXISTS `bulk_design_batches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_code` VARCHAR(40) NOT NULL,
  `admin_id` INT UNSIGNED DEFAULT NULL,
  `total_uploaded` INT UNSIGNED NOT NULL DEFAULT 0,
  `processed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `duplicate_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `imported_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `draft_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('open','completed') NOT NULL DEFAULT 'open',
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bulk_batch_code` (`batch_code`),
  KEY `idx_bulk_batch_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Create bulk_design_items table for Bulk Design Studio staging, editing, duplicate detection & publishing
CREATE TABLE IF NOT EXISTS `bulk_design_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `stored_image_path` VARCHAR(255) NOT NULL,
  `file_hash` CHAR(64) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_duplicate` TINYINT(1) NOT NULL DEFAULT 0,
  `duplicate_reason` VARCHAR(255) DEFAULT NULL,
  `product_name` VARCHAR(200) NOT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `suggested_category_name` VARCHAR(120) DEFAULT NULL,
  `product_type` ENUM('unassigned','original_gold','imitation_gold') NOT NULL DEFAULT 'unassigned',
  `design_style` VARCHAR(120) DEFAULT NULL,
  `short_description` VARCHAR(350) DEFAULT NULL,
  `full_description` TEXT DEFAULT NULL,
  `keywords` VARCHAR(500) DEFAULT NULL,
  `purity` VARCHAR(20) DEFAULT NULL,
  `weight_text` VARCHAR(80) DEFAULT NULL,
  `imitation_price` DECIMAL(12,2) DEFAULT NULL,
  `imitation_stock_qty` INT NOT NULL DEFAULT 5,
  `metadata_source` ENUM('manual','csv','json') NOT NULL DEFAULT 'manual',
  `import_status` ENUM('awaiting_review','draft_saved','published','skipped_duplicate','failed','removed') NOT NULL DEFAULT 'awaiting_review',
  `error_message` VARCHAR(255) DEFAULT NULL,
  `published_product_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bdi_batch_status` (`batch_id`,`import_status`),
  KEY `idx_bdi_hash` (`file_hash`),
  KEY `idx_bdi_category` (`category_id`),
  CONSTRAINT `fk_bdi_batch` FOREIGN KEY (`batch_id`) REFERENCES `bulk_design_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bdi_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bdi_product` FOREIGN KEY (`published_product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
