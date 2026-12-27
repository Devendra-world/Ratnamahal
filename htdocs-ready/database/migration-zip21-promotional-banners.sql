-- ============================================================================
-- RatnaMahal Jewellery House — ZIP 21 Promotional Banner Manager Migration
-- ============================================================================
-- 100% additive and idempotent for InfinityFree (MySQL 5.7+ / 8.0 / MariaDB 10+).
-- Preserves all existing tables, customers, orders, products, banners, and uploads.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `promotional_banners` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `subtitle` VARCHAR(260) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `desktop_image` VARCHAR(255) NOT NULL,
  `mobile_image` VARCHAR(255) DEFAULT NULL,
  `image_alt` VARCHAR(255) DEFAULT NULL,
  `cta_text` VARCHAR(80) DEFAULT NULL,
  `cta_url` VARCHAR(255) DEFAULT NULL,
  `banner_category` VARCHAR(80) NOT NULL DEFAULT 'New Offers',
  `banner_type` ENUM('hero_campaign','featured_strip','collection_highlight','compact_promo') NOT NULL DEFAULT 'featured_strip',
  `display_position` ENUM('homepage_hero','homepage_top','homepage_mid','homepage_bottom','shop_top') NOT NULL DEFAULT 'homepage_top',
  `theme_style` ENUM('royal_gold','bridal_crimson','festive_amber','gift_champagne','obsidian_luxury') NOT NULL DEFAULT 'royal_gold',
  `start_datetime` DATETIME DEFAULT NULL,
  `end_datetime` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
  `display_priority` INT NOT NULL DEFAULT 10,
  `created_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pb_active_pos_sched` (`is_active`, `is_archived`, `display_position`, `start_datetime`, `end_datetime`, `display_priority`),
  KEY `idx_pb_category` (`banner_category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verification summary
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'promotional_banners';
