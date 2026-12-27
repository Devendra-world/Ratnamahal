-- ============================================================================
-- RatnaMahal Jewellery House — Complete Normalized MySQL/MariaDB Schema
-- Compatible with InfinityFree Shared Hosting (MySQL 5.7+ / 8.0 / MariaDB 10+)
-- Engine: InnoDB | Charset: utf8mb4_unicode_ci
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- ----------------------------------------------------------------------------
-- 1. admins
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `username` VARCHAR(80) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('super_admin','manager','editor') NOT NULL DEFAULT 'super_admin',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admins_email` (`email`),
  UNIQUE KEY `uk_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. customers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `security_question` VARCHAR(255) DEFAULT NULL,
  `security_answer_hash` VARCHAR(255) DEFAULT NULL,
  `recovery_code_hash` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_customers_email` (`email`),
  KEY `idx_customers_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. customer_addresses
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_addresses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(50) NOT NULL DEFAULT 'Home',
  `recipient_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `address_line1` VARCHAR(255) NOT NULL,
  `address_line2` VARCHAR(255) DEFAULT NULL,
  `city` VARCHAR(100) NOT NULL,
  `state` VARCHAR(100) NOT NULL,
  `pincode` VARCHAR(12) NOT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_addr_customer` (`customer_id`),
  CONSTRAINT `fk_addr_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. categories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(140) NOT NULL,
  `department` ENUM('original_gold','imitation_gold','both') NOT NULL DEFAULT 'both',
  `description` TEXT DEFAULT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `display_order` INT NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_categories_slug` (`slug`),
  KEY `idx_categories_order` (`display_order`,`is_visible`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. products
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `department` ENUM('original_gold','imitation_gold') NOT NULL,
  `pricing_mode` ENUM('fixed','price_on_request') NOT NULL DEFAULT 'fixed',
  `name` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(220) NOT NULL,
  `sku` VARCHAR(64) NOT NULL,
  `short_description` VARCHAR(350) DEFAULT NULL,
  `description` TEXT NOT NULL,
  `collection_tag` ENUM('none','bridal','royal','festive','daily_wear','limited_edition','party_wear') NOT NULL DEFAULT 'none',
  `design_style` VARCHAR(120) DEFAULT NULL,
  `keywords` VARCHAR(500) DEFAULT NULL,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `compare_at_price` DECIMAL(12,2) DEFAULT NULL,
  `stock_qty` INT NOT NULL DEFAULT 0,
  `track_stock` TINYINT(1) NOT NULL DEFAULT 1,
  `availability_status` ENUM('in_stock','made_to_order','out_of_stock') NOT NULL DEFAULT 'in_stock',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_bestseller` TINYINT(1) NOT NULL DEFAULT 0,
  `is_new_arrival` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,

  -- Original Gold Specifications (NULL for imitation; optional for Made-to-Order)
  `gold_purity` ENUM('18K','20K','22K','24K') DEFAULT NULL,
  `gross_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `net_gold_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `weight_notes` VARCHAR(120) DEFAULT NULL,
  `stone_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `making_charges` DECIMAL(10,2) DEFAULT NULL,
  `gst_percent` DECIMAL(5,2) NOT NULL DEFAULT 3.00,
  `hallmark_huid` VARCHAR(64) DEFAULT NULL,
  `certification_info` VARCHAR(255) DEFAULT NULL,

  -- Imitation Gold Specifications (NULL for original gold)
  `imitation_material` VARCHAR(120) DEFAULT NULL,
  `plating_type` VARCHAR(120) DEFAULT NULL,
  `colour` VARCHAR(80) DEFAULT NULL,
  `size_info` VARCHAR(80) DEFAULT NULL,
  `imitation_weight_grams` DECIMAL(8,2) DEFAULT NULL,
  `stone_details` VARCHAR(255) DEFAULT NULL,
  `care_instructions` TEXT DEFAULT NULL,

  `return_policy` TEXT DEFAULT NULL,
  `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_products_slug` (`slug`),
  UNIQUE KEY `uk_products_sku` (`sku`),
  KEY `idx_products_dept_active` (`department`,`is_active`),
  KEY `idx_products_dept_price` (`department`,`is_active`,`price`),
  KEY `idx_products_active_created` (`is_active`,`created_at`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_cat_active` (`category_id`,`is_active`),
  KEY `idx_products_flags` (`is_featured`,`is_bestseller`,`is_new_arrival`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. product_images
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `file_hash` CHAR(64) DEFAULT NULL,
  `alt_text` VARCHAR(200) DEFAULT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pimg_product` (`product_id`,`is_primary`),
  KEY `idx_pimg_hash` (`file_hash`),
  CONSTRAINT `fk_pimg_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6b. product_videos
-- ----------------------------------------------------------------------------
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

-- ----------------------------------------------------------------------------
-- 7. product_variants
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_variants` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `variant_name` VARCHAR(100) NOT NULL,
  `variant_value` VARCHAR(100) NOT NULL,
  `price_adjustment` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `stock_qty` INT NOT NULL DEFAULT 5,
  PRIMARY KEY (`id`),
  KEY `idx_pvar_product` (`product_id`),
  CONSTRAINT `fk_pvar_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. gold_rates
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `gold_rates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purity` ENUM('18K','20K','22K','24K') NOT NULL,
  `rate_per_gram` DECIMAL(10,2) NOT NULL,
  `effective_at` DATETIME NOT NULL,
  `updated_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gold_rates_purity_time` (`purity`,`effective_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. carts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `carts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `session_token` VARCHAR(128) DEFAULT NULL,
  `coupon_code` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_carts_customer` (`customer_id`),
  KEY `idx_carts_session` (`session_token`),
  CONSTRAINT `fk_carts_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. cart_items
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cart_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `variant_label` VARCHAR(100) DEFAULT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cart_product_variant` (`cart_id`,`product_id`,`variant_label`),
  KEY `idx_citems_product` (`product_id`),
  CONSTRAINT `fk_citems_cart` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_citems_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. wishlists
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wishlists` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wishlist_cust_prod` (`customer_id`,`product_id`),
  CONSTRAINT `fk_wish_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wish_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. orders
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(40) NOT NULL,
  `idempotency_key` VARCHAR(64) DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `guest_claim_token_hash` VARCHAR(64) DEFAULT NULL,
  `guest_linked_at` DATETIME DEFAULT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_email` VARCHAR(190) NOT NULL,
  `customer_phone` VARCHAR(20) NOT NULL,
  `shipping_address` TEXT NOT NULL,
  `shipping_city` VARCHAR(100) NOT NULL,
  `shipping_state` VARCHAR(100) NOT NULL,
  `shipping_pincode` VARCHAR(12) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `coupon_code` VARCHAR(50) DEFAULT NULL,
  `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `shipping_charge` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL,
  `payment_method` ENUM('cod','bank_upi') NOT NULL DEFAULT 'cod',
  `payment_status` ENUM('pending','verification_pending','verified','failed','refunded') NOT NULL DEFAULT 'pending',
  `order_status` ENUM('pending','confirmed','processing','shipped','delivered','cancelled','returned') NOT NULL DEFAULT 'pending',
  `stock_state` ENUM('none','legacy_unverified','deducted','restored') NOT NULL DEFAULT 'none',
  `stock_cycle` INT UNSIGNED NOT NULL DEFAULT 1,
  `reservation_expires_at` DATETIME DEFAULT NULL,
  `customer_notes` TEXT DEFAULT NULL,
  `admin_notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orders_number` (`order_number`),
  UNIQUE KEY `uk_orders_idempotency_key` (`idempotency_key`),
  KEY `idx_orders_customer` (`customer_id`),
  KEY `idx_orders_guest_email` (`customer_email`, `customer_id`),
  KEY `idx_orders_status` (`order_status`,`created_at`),
  KEY `idx_orders_reservation` (`order_status`, `payment_status`, `reservation_expires_at`),
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12b. inventory_movements (Auditable stock ledger with idempotent event_key)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_movements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `product_name_snapshot` VARCHAR(255) DEFAULT NULL,
  `sku_snapshot` VARCHAR(64) DEFAULT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `movement_type` ENUM(
    'order_deduction',
    'order_cancellation_restore',
    'order_reactivation_deduction',
    'reservation_expired_restore',
    'manual_add',
    'manual_reduce',
    'manual_set',
    'initial_stock'
  ) NOT NULL,
  `quantity_change` INT NOT NULL,
  `previous_stock` INT NOT NULL,
  `new_stock` INT NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `admin_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `event_key` VARCHAR(120) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_inv_event_key` (`event_key`),
  KEY `idx_inv_product_created` (`product_id`, `created_at`),
  KEY `idx_inv_order` (`order_id`),
  KEY `idx_inv_type_created` (`movement_type`, `created_at`),
  CONSTRAINT `fk_inv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_inv_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. order_items (Immutable snapshot of product state at purchase time)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `product_name_snapshot` VARCHAR(200) NOT NULL,
  `sku_snapshot` VARCHAR(64) NOT NULL,
  `department_snapshot` ENUM('original_gold','imitation_gold') NOT NULL,
  `purity_or_material_snapshot` VARCHAR(120) DEFAULT NULL,
  `weight_snapshot` VARCHAR(64) DEFAULT NULL,
  `image_snapshot` VARCHAR(255) DEFAULT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `gst_percent` DECIMAL(5,2) NOT NULL DEFAULT 3.00,
  `tax_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `line_total` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_oitems_order` (`order_id`),
  CONSTRAINT `fk_oitems_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oitems_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. payments
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `payment_method` ENUM('cod','bank_upi') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `transaction_reference` VARCHAR(120) DEFAULT NULL,
  `payer_name` VARCHAR(120) DEFAULT NULL,
  `verification_status` ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `verified_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `remarks` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_order` (`order_id`),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. coupons
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `coupons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `discount_type` ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `discount_value` DECIMAL(10,2) NOT NULL,
  `min_order_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `max_discount_amount` DECIMAL(12,2) DEFAULT NULL,
  `applicable_department` ENUM('all','original_gold','imitation_gold') NOT NULL DEFAULT 'all',
  `usage_limit` INT UNSIGNED DEFAULT NULL,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `valid_from` DATE DEFAULT NULL,
  `valid_until` DATE DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_coupons_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. coupon_usage
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `coupon_usage` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `coupon_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `discount_applied` DECIMAL(10,2) NOT NULL,
  `used_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cusage_coupon` (`coupon_id`),
  CONSTRAINT `fk_cusage_coupon` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cusage_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. reviews
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `reviewer_name` VARCHAR(120) NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `title` VARCHAR(160) DEFAULT NULL,
  `comment` TEXT NOT NULL,
  `is_approved` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reviews_product` (`product_id`,`is_approved`),
  KEY `idx_reviews_approved_created` (`is_approved`,`created_at`),
  CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. banners
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `banners` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `placement` ENUM('hero','promo_wedding','promo_festive','promo_limited','promo_offer') NOT NULL DEFAULT 'hero',
  `kicker` VARCHAR(100) DEFAULT NULL,
  `title` VARCHAR(200) NOT NULL,
  `subtitle` TEXT DEFAULT NULL,
  `cta_label` VARCHAR(80) DEFAULT NULL,
  `cta_url` VARCHAR(255) DEFAULT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_banners_placement_active` (`placement`,`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18b. promotional_banners (Scheduled Luxury Campaign Banner Manager — ZIP 21)
-- ----------------------------------------------------------------------------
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
  KEY `idx_pb_active_pos_sched` (`is_active`,`is_archived`,`display_position`,`start_datetime`,`end_datetime`,`display_priority`),
  KEY `idx_pb_category` (`banner_category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. testimonials
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `testimonials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_name` VARCHAR(120) NOT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `occasion` VARCHAR(120) DEFAULT NULL,
  `quote` TEXT NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. contact_messages (also stores local newsletter signups if type='newsletter')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_type` ENUM('enquiry','newsletter') NOT NULL DEFAULT 'enquiry',
  `name` VARCHAR(120) DEFAULT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(25) DEFAULT NULL,
  `subject` VARCHAR(200) DEFAULT NULL,
  `message` TEXT DEFAULT NULL,
  `status` ENUM('unread','read','replied') NOT NULL DEFAULT 'unread',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contact_type_status` (`message_type`,`status`),
  KEY `idx_contact_type_created` (`message_type`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 21. site_settings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. admin_activity_logs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED DEFAULT NULL,
  `action_type` VARCHAR(80) NOT NULL,
  `description` VARCHAR(500) NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_admin_time` (`admin_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Login Rate Limiting Table (Database-backed for InfinityFree reliability)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `scope` VARCHAR(32) NOT NULL DEFAULT 'customer',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
  `last_attempt_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ip_scope` (`ip_address`,`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. design_enquiries (Made-to-Order Real Gold Quote & Design Enquiries)
-- ----------------------------------------------------------------------------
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

-- ----------------------------------------------------------------------------
-- 23. bulk_design_batches (Bulk Design Studio batch tracking)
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
  KEY `idx_bulk_batch_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 24. bulk_design_items (Bulk Design Studio staged images & metadata)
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

-- ============================================================================
-- SEED DATA (Non-sensitive storefront catalog, rates & settings)
-- NOTE: Admin account is created securely via /admin/setup-admin.php on first run.
-- NOTE: Sample designs below intentionally omit unverified purity, weight,
-- hallmark, and certification figures. Testimonials and reviews start empty
-- so only genuine customer feedback appears on the storefront.
-- ============================================================================

INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('brand_name', 'RATNAMAHAL'),
('brand_descriptor', 'ROYAL JEWELLERY HOUSE'),
('brand_tagline', 'The Art of Timeless Elegance.'),
('online_store_notice', 'RATNAMAHAL currently operates as an online jewellery store.'),
('contact_email', ''),
('contact_phone', '9737988789'),
('real_gold_division_name', 'RATNAMAHAL – REAL GOLD JEWELLERY'),
('real_gold_phone', '9737988789'),
('real_gold_location', 'Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India'),
('real_gold_description', 'Discover timeless gold jewellery designs crafted to reflect your individuality. Our real gold jewellery is available on a made-to-order basis. Contact us to enquire about a design, discuss customization and receive a personalized quotation.'),
('imitation_division_name', 'RATNAMAHAL – IMITATION JEWELLERY'),
('imitation_description', 'Explore our curated collection of elegant imitation jewellery, featuring beautiful designs for everyday styling, celebrations and special occasions. Discover your favourite designs through our online store.'),
('imitation_contact_1_name', 'Devendra Patadiya'),
('imitation_contact_1_phone', '9106187776'),
('imitation_contact_2_name', 'Devashish Modi'),
('imitation_contact_2_phone', '9265643180'),
('showroom_address', ''),
('show_gold_rates_public', '0'),
('gold_rate_mode', 'live_online'),
('gold_rate_premium_percent', '0'),
('free_shipping_threshold', '15000'),
('standard_shipping_charge', '250'),
('bank_account_name', 'RATNAMAHAL'),
('bank_name', 'Configure in Admin > Settings'),
('bank_account_number', 'Configure in Admin > Settings'),
('bank_ifsc', 'Configure in Admin > Settings'),
('upi_id', 'Configure in Admin > Settings'),
('upi_instructions', 'Transfer the exact order total via UPI or NEFT/IMPS and submit your 12-digit UTR reference number at checkout for verification.'),
('brand_story_title', 'The Art of Timeless Elegance.'),
('brand_story_body', 'RATNAMAHAL is a Royal Jewellery House operating as a dedicated online store—presenting timeless genuine gold jewellery designs on a made-to-order basis alongside a curated online collection of imitation jewellery for everyday styling, celebrations, and special occasions.'),
('instagram_url', '#'),
('facebook_url', '#'),
('youtube_url', '#'),
('whatsapp_number', '+919737988789'),
('site_url', 'https://ratnamahal.site.je'),
('google_site_verification', 'kwHcjp-1qWgrcmi_4Nq3YrQgwbx9HD4OFp95WRML4E'),
('low_stock_threshold', '3'),
('upi_reservation_expiry_hours', '48');

INSERT INTO `gold_rates` (`purity`, `rate_per_gram`, `effective_at`, `notes`) VALUES
('24K', 7840.00, NOW(), 'Initial internal reference rate (update manually in Admin)'),
('22K', 7190.00, NOW(), 'Internal 916 reference rate (update manually in Admin)'),
('20K', 6540.00, NOW(), 'Internal 833 reference rate (update manually in Admin)'),
('18K', 5880.00, NOW(), 'Internal 750 reference rate (update manually in Admin)');

INSERT INTO `categories` (`id`, `name`, `slug`, `department`, `description`, `image_path`, `display_order`, `is_visible`) VALUES
(1, 'Gold Necklaces', 'gold-necklaces', 'original_gold', 'Made-to-order Kundan, Polki, and heritage gold necklace designs.', 'assets/images/categories/gold-necklace.jpg', 1, 1),
(2, 'Gold Earrings', 'gold-earrings', 'original_gold', 'Hand-carved jhumkas, chandbalis, and timeless gold earring designs.', 'assets/images/categories/gold-earrings.jpg', 2, 1),
(3, 'Gold Rings', 'gold-rings', 'original_gold', 'Statement Polki cocktail rings and classic gold ring designs.', 'assets/images/categories/gold-ring.jpg', 3, 1),
(4, 'Gold Bangles', 'gold-bangles', 'original_gold', 'Traditional Nakshi temple kadas and sculpted heritage gold bangles.', 'assets/images/categories/gold-bangles.jpg', 4, 1),
(5, 'Bridal Jewellery', 'bridal-jewellery', 'both', 'Wedding ensembles across made-to-order real gold and online imitation collections.', 'assets/images/categories/gold-necklace.jpg', 5, 1),
(6, 'Gold Chains', 'gold-chains', 'original_gold', 'Heritage rope chains and temple pendant designs crafted to order.', 'assets/images/categories/gold-chain.jpg', 6, 1),
(7, 'Traditional Jewellery', 'traditional-jewellery', 'both', 'Cultural Nakshi, Kemp, and royal heritage designs.', 'assets/images/categories/gold-bangles.jpg', 7, 1),
(8, 'Imitation Jewellery', 'imitation-jewellery', 'imitation_gold', 'Curated imitation jewellery ensembles for celebrations and special occasions.', 'assets/images/categories/imitation-set.jpg', 8, 1),
(9, 'Party Wear Jewellery', 'party-wear-jewellery', 'imitation_gold', 'Lightweight chokers, chandbalis, and festive imitation sets available online.', 'assets/images/categories/imitation-set.jpg', 9, 1);

INSERT INTO `products` (`id`, `category_id`, `department`, `pricing_mode`, `name`, `slug`, `sku`, `short_description`, `description`, `collection_tag`, `design_style`, `price`, `compare_at_price`, `stock_qty`, `track_stock`, `availability_status`, `is_featured`, `is_bestseller`, `is_new_arrival`, `is_active`, `gold_purity`, `gross_weight_grams`, `net_gold_weight_grams`, `stone_weight_grams`, `making_charges`, `gst_percent`, `hallmark_huid`, `certification_info`, `imitation_material`, `plating_type`, `colour`, `size_info`, `imitation_weight_grams`, `stone_details`, `care_instructions`, `return_policy`) VALUES
(1, 1, 'original_gold', 'price_on_request', 'Rajwada Kundan Emerald Bridal Choker', 'rajwada-kundan-emerald-choker', 'RM-OG-1001', 'Sample bridal gold choker design with uncut kundan-style stonework and emerald-tone drops, available made to order.', 'Sample made-to-order design showcase: pairs intricate gold filigree with emerald-tone bead drops and bridal collar styling. Specifications such as purity, weight, and sizing are confirmed individually when you request a personalized quotation.', 'bridal', 'Rajwada Kundan Polki', 0.00, NULL, 0, 0, 'made_to_order', 1, 1, 0, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Made to order — contact our Real Gold Jewellery team for customization and quotation.'),
(2, 4, 'original_gold', 'price_on_request', 'Maharani Nakshi Temple Kada Pair', 'maharani-nakshi-temple-kada', 'RM-OG-1002', 'Sample temple-inspired gold bangle pair featuring lotus and peacock motifs, crafted on a made-to-order basis.', 'Sample made-to-order design showcase: matched pair of heritage temple kadas with sculptural relief work and clasp styling. Purity, weight, and wrist sizing are tailored upon consultation.', 'royal', 'Temple Nakshi', 0.00, NULL, 0, 0, 'made_to_order', 1, 1, 1, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Made to order — contact our Real Gold Jewellery team for bespoke wrist sizing.'),
(3, 2, 'original_gold', 'price_on_request', 'Surya Ruby & Pearl Gold Jhumkas', 'surya-ruby-pearl-jhumkas', 'RM-OG-1003', 'Sample dome jhumka design accented with crimson tones and pearl drops, crafted to order.', 'Sample made-to-order design showcase: classic dome jhumka silhouette featuring filigree granulation and pearl bead drops. Exact purity, weight, and finish are finalized during your quotation consultation.', 'festive', 'Heritage Dome Jhumka', 0.00, NULL, 0, 0, 'made_to_order', 1, 0, 1, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Made to order with personalized drop length and clasp preference.'),
(4, 3, 'original_gold', 'price_on_request', 'Noor Polki Statement Cocktail Ring', 'noor-polki-cocktail-ring', 'RM-OG-1004', 'Sample statement gold cocktail ring design with ornate stone border, made to order.', 'Sample made-to-order design showcase: bold festive and reception ring silhouette crafted to your requested ring size and preferred specifications upon consultation.', 'royal', 'Polki Statement', 0.00, NULL, 0, 0, 'made_to_order', 1, 1, 0, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Made to order to your requested ring size.'),
(5, 6, 'original_gold', 'price_on_request', 'Vanshi Heritage Rope Chain & Temple Pendant', 'vanshi-rope-chain-pendant', 'RM-OG-1005', 'Sample heritage braided chain paired with a temple-inspired pendant, crafted to order.', 'Sample made-to-order design showcase: versatile daily-to-festive chain and detachable temple medallion styling. Exact length, purity, and weight are confirmed during consultation.', 'daily_wear', 'Heritage Rope & Temple', 0.00, NULL, 0, 0, 'made_to_order', 0, 1, 1, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Crafted to your requested chain length and weight preference.'),
(6, 8, 'imitation_gold', 'fixed', 'Kaveri Kemp & AD Royal Bridal Set', 'kaveri-kemp-ad-bridal-set', 'RM-IM-2001', 'Sample imitation bridal necklace set with matte antique gold-tone finish and matching pearl-drop chandbalis.', 'Sample catalog imitation jewellery design featuring antique gold-tone plating, Kemp-style crimson accents, and pearl drops for weddings and celebrations. Update pricing, stock, and specifications in Admin before going live.', 'bridal', 'Kemp Bridal Suite', 6850.00, 8400.00, 18, 1, 'in_stock', 1, 1, 1, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, 'Brass-Alloy Imitation Base', 'Matte Antique Gold-Tone Plating', 'Antique Champagne Gold / Ruby Kemp', 'Adjustable Dori + Matching Earrings', NULL, 'Imitation Kemp-Style Stones, Cubic Zirconia & Faux Pearls', 'Store flat in a dry velvet pouch away from perfume, hairspray, and direct moisture. Wipe gently with a soft dry cloth after wear.', 'Contact our Imitation Jewellery team for order assistance.'),
(7, 9, 'imitation_gold', 'fixed', 'Zoya Polki Finish Party Choker Suite', 'zoya-polki-party-choker', 'RM-IM-2002', 'Sample lightweight champagne gold-tone imitation choker with polki-style stones and matching studs.', 'Sample catalog imitation jewellery design suited for sangeets and celebratory evenings. Update pricing, stock, and specifications in Admin before going live.', 'party_wear', 'Mirror Polki Party Choker', 4490.00, 5600.00, 24, 1, 'in_stock', 1, 0, 1, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, 'Brass-Alloy Imitation Base', 'Champagne Gold-Tone Plating', 'Warm Champagne Gold', 'Adjustable Choker with Tassel Tie', NULL, 'Imitation Polki-Style Glass & Green Bead Drops', 'Keep away from water and aerosol sprays; store sealed in a dry pouch.', 'Contact our Imitation Jewellery team for order assistance.'),
(8, 8, 'imitation_gold', 'fixed', 'Devika Matte Gold Temple Bangle Set (Set of 4)', 'devika-matte-temple-bangles', 'RM-IM-2003', 'Sample four-piece temple-inspired matte gold-tone imitation bangle stack.', 'Sample catalog imitation bangle design inspired by traditional temple relief work. Update pricing, stock, and specifications in Admin before going live.', 'festive', 'Temple Matte Bangle Stack', 3290.00, 3990.00, 30, 1, 'in_stock', 0, 1, 0, 1, NULL, NULL, NULL, NULL, NULL, 3.00, NULL, NULL, 'Brass-Alloy Imitation Base', 'Temple Matte Gold-Tone Plating', 'Heritage Antique Gold', 'Sizes 2.4 / 2.6 / 2.8', NULL, 'Synthetic Ruby & Emerald-Tone Accents', 'Wipe dry after wear and avoid harsh detergents or moisture.', 'Contact our Imitation Jewellery team for order assistance.');

INSERT INTO `product_images` (`product_id`, `image_path`, `alt_text`, `is_primary`, `sort_order`) VALUES
(1, 'assets/images/products/gold-necklace.jpg', 'Rajwada Kundan Emerald Bridal Choker front view', 1, 1),
(1, 'assets/images/banners/hero-royal-bride.jpg', 'Rajwada Kundan Bridal Choker styled on model', 0, 2),
(2, 'assets/images/products/gold-bangles.jpg', 'Maharani Nakshi Temple Kada Pair', 1, 1),
(3, 'assets/images/products/gold-earrings.jpg', 'Surya Ruby and Pearl Gold Jhumkas', 1, 1),
(4, 'assets/images/products/gold-ring.jpg', 'Noor Polki Statement Cocktail Ring', 1, 1),
(5, 'assets/images/products/gold-chain.jpg', 'Vanshi Heritage Rope Chain and Temple Pendant', 1, 1),
(6, 'assets/images/products/imitation-set.jpg', 'Kaveri Kemp and AD Royal Bridal Set', 1, 1),
(7, 'assets/images/products/gold-necklace.jpg', 'Zoya Polki Finish Party Choker Suite', 1, 1),
(8, 'assets/images/products/gold-bangles.jpg', 'Devika Matte Gold Temple Bangle Set', 1, 1);

INSERT INTO `coupons` (`code`, `description`, `discount_type`, `discount_value`, `min_order_amount`, `max_discount_amount`, `applicable_department`, `usage_limit`, `valid_from`, `valid_until`, `is_active`) VALUES
('ROYAL10', '10% off on Imitation Jewellery orders above ₹3,000', 'percentage', 10.00, 3000.00, 2500.00, 'imitation_gold', 500, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 180 DAY), 1),
('UTSAV2500', 'Flat ₹2,500 privilege on qualifying orders above ₹1,00,000', 'fixed', 2500.00, 100000.00, 2500.00, 'original_gold', 200, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 180 DAY), 1);

INSERT INTO `banners` (`placement`, `kicker`, `title`, `subtitle`, `cta_label`, `cta_url`, `image_path`, `sort_order`, `is_active`) VALUES
('hero', 'ROYAL JEWELLERY HOUSE · ONLINE STORE', 'The Art of Timeless Elegance.', 'Discover made-to-order genuine gold jewellery designs alongside our curated online collection of elegant imitation jewellery.', 'Explore Real Gold', 'shop.php?department=original_gold', 'assets/images/banners/hero-royal-bride.jpg', 1, 1),
('promo_wedding', 'Bridal Trousseau', 'The Rajwada Wedding Edit', 'Made-to-order Kundan Polki chokers and multi-layered temple harams for the bride and her family.', 'Explore Bridal Designs', 'shop.php?collection=bridal', 'assets/images/products/gold-necklace.jpg', 2, 1),
('promo_festive', 'Online Imitation Collection', 'Artisan Imitation Jewellery', 'Elegant Kemp, Polki, and AD suites crafted for everyday styling, celebrations, and special occasions.', 'Shop Imitation Online', 'shop.php?department=imitation_gold', 'assets/images/products/imitation-set.jpg', 3, 1);

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

