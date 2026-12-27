-- ============================================================================
-- RatnaMahal — Safe, Idempotent Production Migration (ZIP 25)
-- Target: Existing live production databases (InfinityFree MySQL / MariaDB)
--
-- What this migration changes:
--   1. Removes ONLY obsolete AI configuration keys from `site_settings`.
--   2. Ensures `bulk_design_batches` and `bulk_design_items` exist as InnoDB
--      tables if upgrading from an older pre-Bulk-Studio installation.
--
-- Production safety guarantees:
--   - Does NOT drop any tables or columns automatically.
--   - Does NOT truncate or reset any table.
--   - Does NOT modify or delete products, categories, customers, orders,
--     enquiries, admin accounts, non-AI site_settings, uploaded images,
--     or existing staged `bulk_design_items` rows.
--   - ZERO INFORMATION_SCHEMA queries, ZERO stored procedures (100% compatible
--     with restricted InfinityFree phpMyAdmin accounts).
--   - 100% idempotent (safe to execute more than once).
-- ============================================================================

-- 1. Remove obsolete legacy AI settings keys ONLY (leaves all store settings untouched)
DELETE FROM `site_settings`
WHERE `setting_key` IN (
    'ai_scanning_enabled',
    'ai_auto_scan_uploads',
    'ai_provider',
    'ai_model',
    'ai_vision_model',
    'ai_api_key',
    'ai_key_source_mode',
    'ai_last_test_at',
    'ai_last_test_status'
);

-- 2. Ensure manual Bulk Design Studio tables exist (no-op on existing ZIP 20+ stores)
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
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_batch_code` (`batch_code`),
  KEY `idx_bulk_batches_created` (`created_at`),
  CONSTRAINT `fk_bulk_batches_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  KEY `idx_bdi_published_product` (`published_product_id`),
  CONSTRAINT `fk_bdi_batch` FOREIGN KEY (`batch_id`) REFERENCES `bulk_design_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bdi_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bdi_product` FOREIGN KEY (`published_product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Note: Existing production databases created under ZIP 20-23 may still contain
-- historical unused `ai_*` columns on `bulk_design_items`. They are intentionally
-- NOT dropped here to avoid table locks or destructive schema changes on live
-- InfinityFree hosting. RatnaMahal ZIP 25 ignores them completely.
