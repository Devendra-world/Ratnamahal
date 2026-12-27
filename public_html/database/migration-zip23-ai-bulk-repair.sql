-- ============================================================================
-- RatnaMahal Jewellery House — ZIP 23 AI Diagnostics, Bulk Design Studio &
-- Admin System Repair Migration (Additive, Idempotent, InfinityFree-Safe)
-- ============================================================================
-- Purpose:
--   1. Ensures `bulk_design_batches` and `bulk_design_items` exist with the
--      complete InnoDB schema required by Bulk Design Studio (ZIP 23).
--   2. Initializes safe AI settings keys including optional `ai_vision_model`
--      using INSERT IGNORE so existing live admin settings (provider, API key,
--      configured model such as gemini-4-hydrogen) are NEVER overwritten.
--
-- Production Safety & InfinityFree Shared-Hosting Guarantees:
--   - 100% additive and idempotent (safe to import repeatedly).
--   - ZERO DROP TABLE, ZERO TRUNCATE, ZERO DELETE, ZERO destructive ALTER.
--   - Preserves all existing customers, orders, products, jewellery images,
--     enquiries, admin accounts, and all staged bulk design records (including
--     records whose disk images are awaiting admin re-upload or relink).
--   - ZERO `INFORMATION_SCHEMA` queries, ZERO stored procedures, and ZERO
--     dynamic PREPARE/EXECUTE statements — fully compatible with restricted
--     InfinityFree phpMyAdmin accounts.
--   - Uses InnoDB FK between `bulk_design_items` and `bulk_design_batches`
--     and indexed reference columns (`category_id`, `published_product_id`)
--     to avoid errno 150 failures against legacy tables.
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. bulk_design_batches (Bulk Design Studio batch tracking)
-- ----------------------------------------------------------------------------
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
  KEY `idx_bulk_batch_admin` (`admin_id`),
  KEY `idx_bulk_batch_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. bulk_design_items (Staged jewellery images, AI metadata & full specs)
-- ----------------------------------------------------------------------------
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
  `sku` VARCHAR(64) DEFAULT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `suggested_category_name` VARCHAR(120) DEFAULT NULL,
  `product_type` ENUM('unassigned','original_gold','imitation_gold') NOT NULL DEFAULT 'unassigned',
  `collection_tag` ENUM('none','bridal','royal','festive','daily_wear','limited_edition','party_wear') NOT NULL DEFAULT 'none',
  `design_style` VARCHAR(120) DEFAULT NULL,
  `short_description` VARCHAR(350) DEFAULT NULL,
  `full_description` TEXT DEFAULT NULL,
  `keywords` VARCHAR(500) DEFAULT NULL,
  `image_alt_text` VARCHAR(255) DEFAULT NULL,
  `return_policy` TEXT DEFAULT NULL,
  `purity` VARCHAR(20) DEFAULT NULL,
  `weight_text` VARCHAR(80) DEFAULT NULL,
  `gross_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `net_gold_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `stone_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `making_charges` DECIMAL(10,2) DEFAULT NULL,
  `hallmark_huid` VARCHAR(64) DEFAULT NULL,
  `certification_info` VARCHAR(255) DEFAULT NULL,
  `imitation_price` DECIMAL(12,2) DEFAULT NULL,
  `imitation_compare_price` DECIMAL(12,2) DEFAULT NULL,
  `gst_percent` DECIMAL(5,2) NOT NULL DEFAULT 3.00,
  `imitation_stock_qty` INT NOT NULL DEFAULT 5,
  `imitation_availability` ENUM('in_stock','out_of_stock','made_to_order') NOT NULL DEFAULT 'in_stock',
  `imitation_material` VARCHAR(120) DEFAULT NULL,
  `plating_type` VARCHAR(120) DEFAULT NULL,
  `colour` VARCHAR(80) DEFAULT NULL,
  `size_info` VARCHAR(80) DEFAULT NULL,
  `imitation_weight_grams` DECIMAL(8,2) DEFAULT NULL,
  `stone_details` VARCHAR(255) DEFAULT NULL,
  `care_instructions` TEXT DEFAULT NULL,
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
  KEY `idx_bdi_batch_status` (`batch_id`, `import_status`),
  KEY `idx_bdi_batch_ai` (`batch_id`, `ai_status`),
  KEY `idx_bdi_hash` (`file_hash`),
  KEY `idx_bdi_category` (`category_id`),
  KEY `idx_bdi_published_product` (`published_product_id`),
  CONSTRAINT `fk_bdi_batch` FOREIGN KEY (`batch_id`) REFERENCES `bulk_design_batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Initialize safe default AI settings keys (never overwrites saved values)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('ai_scanning_enabled', '0'),
('ai_auto_scan_uploads', '1'),
('ai_provider', 'gemini'),
('ai_model', 'gemini-2.5-flash'),
('ai_vision_model', ''),
('ai_key_source_mode', 'auto');

-- ----------------------------------------------------------------------------
-- 4. InfinityFree-safe verification (no INFORMATION_SCHEMA dependency)
-- ----------------------------------------------------------------------------
SHOW TABLE STATUS WHERE Name IN ('bulk_design_batches', 'bulk_design_items');

-- ============================================================================
-- ROLLBACK NOTES (MANUAL ONLY — DO NOT RUN AUTOMATICALLY ON PRODUCTION)
-- ============================================================================
-- This migration is strictly additive. To revert only the new optional vision
-- model setting without touching any products, orders, or staged designs:
--
--   DELETE FROM `site_settings` WHERE `setting_key` = 'ai_vision_model';
--
-- Never drop `bulk_design_batches` or `bulk_design_items` on a live store
-- because they hold staged jewellery designs and publish audit references.
-- ============================================================================
