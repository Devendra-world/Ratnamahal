-- ============================================================================
-- RatnaMahal Jewellery House — ZIP 21 Additive Performance & AI Settings Migration
-- ============================================================================
-- Safe for existing production databases on InfinityFree (MySQL 5.7+ / 8.0 / MariaDB 10+).
-- 100% additive and idempotent:
--   - Never drops, resets, or truncates tables.
--   - Never deletes customers, orders, products, reviews, images, or inventory history.
--   - Uses INFORMATION_SCHEMA.STATISTICS guards so re-running produces zero errors.
--   - Initializes ai_key_source_mode = 'auto' if missing, and upgrades the legacy
--     default 'gemini-4-hydrogen' model name (only if still set to that exact legacy value)
--     to 'gemini-2.5-flash'.
-- ============================================================================

SET @db_name := DATABASE();

-- 1. products: idx_products_active_created (is_active, created_at)
SET @sql_stmt := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_active_created'
    ),
    'SELECT "idx_products_active_created already exists" AS status',
    'ALTER TABLE `products` ADD KEY `idx_products_active_created` (`is_active`, `created_at`)'
  )
);
PREPARE stmt FROM @sql_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. products: idx_products_dept_price (department, is_active, price)
SET @sql_stmt := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_dept_price'
    ),
    'SELECT "idx_products_dept_price already exists" AS status',
    'ALTER TABLE `products` ADD KEY `idx_products_dept_price` (`department`, `is_active`, `price`)'
  )
);
PREPARE stmt FROM @sql_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. products: idx_products_cat_active (category_id, is_active)
SET @sql_stmt := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_cat_active'
    ),
    'SELECT "idx_products_cat_active already exists" AS status',
    'ALTER TABLE `products` ADD KEY `idx_products_cat_active` (`category_id`, `is_active`)'
  )
);
PREPARE stmt FROM @sql_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4. banners: idx_banners_placement_active (placement, is_active, sort_order)
SET @sql_stmt := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'banners' AND INDEX_NAME = 'idx_banners_placement_active'
    ),
    'SELECT "idx_banners_placement_active already exists" AS status',
    'ALTER TABLE `banners` ADD KEY `idx_banners_placement_active` (`placement`, `is_active`, `sort_order`)'
  )
);
PREPARE stmt FROM @sql_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. reviews: idx_reviews_approved_created (is_approved, created_at)
SET @sql_stmt := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'reviews' AND INDEX_NAME = 'idx_reviews_approved_created'
    ),
    'SELECT "idx_reviews_approved_created already exists" AS status',
    'ALTER TABLE `reviews` ADD KEY `idx_reviews_approved_created` (`is_approved`, `created_at`)'
  )
);
PREPARE stmt FROM @sql_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 6. contact_messages: idx_contact_type_created (message_type, created_at)
SET @sql_stmt := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
      WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'contact_messages' AND INDEX_NAME = 'idx_contact_type_created'
    ),
    'SELECT "idx_contact_type_created already exists" AS status',
    'ALTER TABLE `contact_messages` ADD KEY `idx_contact_type_created` (`message_type`, `created_at`)'
  )
);
PREPARE stmt FROM @sql_stmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 7. Additive AI configuration defaults (preserves any existing custom admin settings)
INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('ai_key_source_mode', 'auto');

-- Upgrade legacy placeholder default model name only if untouched
UPDATE `site_settings`
SET `setting_value` = 'gemini-2.5-flash'
WHERE `setting_key` = 'ai_model'
  AND `setting_value` = 'gemini-4-hydrogen';

-- Post-migration verification summary
SELECT TABLE_NAME, INDEX_NAME
FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA = @db_name
  AND INDEX_NAME IN (
    'idx_products_active_created',
    'idx_products_dept_price',
    'idx_products_cat_active',
    'idx_banners_placement_active',
    'idx_reviews_approved_created',
    'idx_contact_type_created'
  )
GROUP BY TABLE_NAME, INDEX_NAME
ORDER BY TABLE_NAME, INDEX_NAME;
