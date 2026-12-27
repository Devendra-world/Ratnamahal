-- ============================================================================
-- RatnaMahal Jewellery — Safe Idempotent Migration
-- Upgrade: Automatic AI Jewellery Image Scanning inside Bulk Design Studio
-- Compatible with MySQL 5.7+ / 8.0+ & MariaDB (InfinityFree / phpMyAdmin)
-- Safe to run multiple times; preserves all existing tables, customers,
-- admins, products, categories, enquiries, orders, and staged batches.
-- ============================================================================

SET NAMES utf8mb4;

-- Ensure bulk_design_batches exists if upgrading from an older schema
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

-- Ensure bulk_design_items exists if upgrading from an older schema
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
  `image_alt_text` VARCHAR(255) DEFAULT NULL,
  `purity` VARCHAR(20) DEFAULT NULL,
  `weight_text` VARCHAR(80) DEFAULT NULL,
  `imitation_price` DECIMAL(12,2) DEFAULT NULL,
  `imitation_stock_qty` INT NOT NULL DEFAULT 5,
  `metadata_source` ENUM('manual','csv','json','ai_vision') NOT NULL DEFAULT 'manual',
  `ai_status` ENUM('waiting_ai','analysing','generated','needs_review','failed','manually_approved') NOT NULL DEFAULT 'waiting_ai',
  `ai_observations` TEXT DEFAULT NULL,
  `ai_confidence` ENUM('high','medium','low') DEFAULT NULL,
  `ai_needs_review` TINYINT(1) NOT NULL DEFAULT 0,
  `ai_error` VARCHAR(255) DEFAULT NULL,
  `ai_scanned_at` DATETIME DEFAULT NULL,
  `ai_provider` VARCHAR(40) DEFAULT NULL,
  `ai_model` VARCHAR(80) DEFAULT NULL,
  `ai_scanned_hash` CHAR(64) DEFAULT NULL,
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

-- 1. Add image_alt_text
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'image_alt_text'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `image_alt_text` VARCHAR(255) DEFAULT NULL AFTER `keywords`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Expand metadata_source enum to include ai_vision
ALTER TABLE `bulk_design_items`
  MODIFY COLUMN `metadata_source` ENUM('manual','csv','json','ai_vision') NOT NULL DEFAULT 'manual';

-- 3. Add ai_status
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_status'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_status` ENUM(''waiting_ai'',''analysing'',''generated'',''needs_review'',''failed'',''manually_approved'') NOT NULL DEFAULT ''waiting_ai'' AFTER `metadata_source`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Add ai_observations (JSON array of visual findings)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_observations'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_observations` TEXT DEFAULT NULL AFTER `ai_status`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Add ai_confidence
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_confidence'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_confidence` ENUM(''high'',''medium'',''low'') DEFAULT NULL AFTER `ai_observations`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. Add ai_needs_review
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_needs_review'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_needs_review` TINYINT(1) NOT NULL DEFAULT 0 AFTER `ai_confidence`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7. Add ai_error
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_error'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_error` VARCHAR(255) DEFAULT NULL AFTER `ai_needs_review`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8. Add ai_scanned_at
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_scanned_at'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_scanned_at` DATETIME DEFAULT NULL AFTER `ai_error`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 9. Add ai_provider
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_provider'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_provider` VARCHAR(40) DEFAULT NULL AFTER `ai_scanned_at`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 10. Add ai_model
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_model'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_model` VARCHAR(80) DEFAULT NULL AFTER `ai_provider`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 11. Add ai_scanned_hash (prevents redundant API calls on unchanged images)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND COLUMN_NAME = 'ai_scanned_hash'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD COLUMN `ai_scanned_hash` CHAR(64) DEFAULT NULL AFTER `ai_model`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 12. Index on batch_id + ai_status for fast progress counters
SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bulk_design_items' AND INDEX_NAME = 'idx_bdi_batch_ai'
);
SET @sql := IF(@idx_exists = 0,
  'ALTER TABLE `bulk_design_items` ADD KEY `idx_bdi_batch_ai` (`batch_id`, `ai_status`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 13. Safe default AI Vision site settings (disabled until admin configures API key)
INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('ai_scanning_enabled', '0'),
('ai_auto_scan_uploads', '1'),
('ai_provider', 'gemini'),
('ai_model', 'gemini-4-hydrogen');
