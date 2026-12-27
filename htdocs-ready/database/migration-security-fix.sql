-- ============================================================================
-- RatnaMahal Jewellery — Security Upgrade Migration SQL
-- Run only if upgrading an older database that was imported prior to this release.
-- Fresh installs using database.sql already include all tables and columns.
-- ============================================================================

-- Ensure login_attempts supports customer, admin, and password reset rate limiting
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `scope` ENUM('customer','admin','reset') NOT NULL DEFAULT 'customer',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
  `last_attempt_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ip_scope` (`ip_address`,`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `login_attempts`
  MODIFY COLUMN `scope` ENUM('customer','admin','reset') NOT NULL DEFAULT 'customer';

-- Ensure showroom_address seed is cleared if present
UPDATE `site_settings`
SET `setting_value` = ''
WHERE `setting_key` = 'showroom_address';

-- Ensure product_videos table exists for product video showcases
CREATE TABLE IF NOT EXISTS `product_videos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `video_path` VARCHAR(255) NOT NULL,
  `title` VARCHAR(200) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pvid_product` (`product_id`,`sort_order`),
  CONSTRAINT `fk_pvid_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
