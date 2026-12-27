-- ============================================================================
-- RatnaMahal Jewellery — Safe Idempotent Migration
-- Fixes:
--   1. Secure Guest-Order Linking (guest_claim_token_hash, guest_linked_at,
--      and composite index on orders(customer_email, customer_id)).
--   2. Rate-limiting scope extension for guest-order verification ('order_link').
--   3. Correct duplicate seeded image on SKU RM-IM-2002 ONLY if still using
--      the original shared seed path (never touches admin-uploaded photos).
--
-- Compatible with MySQL 5.7+ / 8.0+ & MariaDB (InfinityFree / phpMyAdmin).
-- 100% additive and safe to re-run; preserves all existing data, accounts,
-- products, orders, and relationships.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Add orders.guest_claim_token_hash (SHA-256 hash of guest session claim proof)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'guest_claim_token_hash'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `guest_claim_token_hash` VARCHAR(64) DEFAULT NULL AFTER `customer_id`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Add orders.guest_linked_at (audit timestamp when a guest order was securely linked)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'guest_linked_at'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `guest_linked_at` DATETIME DEFAULT NULL AFTER `guest_claim_token_hash`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Add composite index for fast, safe lookup of unlinked guest orders by email
SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_guest_email'
);
SET @sql := IF(@idx_exists = 0,
  'ALTER TABLE `orders` ADD KEY `idx_orders_guest_email` (`customer_email`, `customer_id`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Extend login_attempts.scope ENUM to include 'order_link' rate-limiting scope
SET @enum_has_scope := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'login_attempts'
    AND COLUMN_NAME = 'scope'
    AND COLUMN_TYPE LIKE '%order_link%'
);
SET @sql := IF(@enum_has_scope = 0,
  'ALTER TABLE `login_attempts` MODIFY COLUMN `scope` ENUM(''customer'',''admin'',''reset'',''order_link'') NOT NULL DEFAULT ''customer''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Fix duplicate seed image on Zoya Polki Finish Party Choker Suite (SKU RM-IM-2002)
--    ONLY when it is still pointing to the duplicate seed path 'assets/images/products/imitation-set.jpg'
UPDATE `product_images` pi
INNER JOIN `products` p ON p.id = pi.product_id
SET pi.image_path = 'assets/images/products/gold-necklace.jpg'
WHERE p.sku = 'RM-IM-2002'
  AND pi.image_path = 'assets/images/products/imitation-set.jpg';
