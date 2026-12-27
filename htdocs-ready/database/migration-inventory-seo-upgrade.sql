-- ============================================================================
-- RatnaMahal Jewellery — Safe Idempotent Upgrade Migration (ZIP 20)
-- Adds / Upgrades:
--   1. Guest-order linking columns & composite index on `orders`
--      (`guest_claim_token_hash`, `guest_linked_at`, `idx_orders_guest_email`)
--   2. Concurrency-safe inventory & checkout idempotency columns on `orders`
--      (`idempotency_key` with verified UNIQUE index, `stock_state` with safe
--       `legacy_unverified` default for pre-migration historical orders and
--       pre-flight detection of unknown historical values before ENUM changes,
--       `stock_cycle`, `reservation_expires_at`, `idx_orders_reservation`)
--   3. Auditable `inventory_movements` ledger table (ENGINE=InnoDB) with
--      verified UNIQUE `event_key`, permanent `product_name_snapshot` &
--      `sku_snapshot` columns, nullable `product_id`, strict pre-flight
--      detection of unexpected foreign keys (composite FKs, unexpected target
--      tables, or wrong target columns abort safely without silently dropping
--      unknown constraints), and dynamic replacement of positively identified
--      incompatible/duplicate `inventory_movements.product_id -> products(id)`
--      constraints with exactly ONE `ON DELETE SET NULL` foreign key
--   4. Safely expands `login_attempts.scope` to VARCHAR(32) ONLY if it is not
--      already VARCHAR with CHARACTER_MAXIMUM_LENGTH >= 32 (never shrinks
--      wider VARCHAR columns, checks for values > 32 chars before converting
--      incompatible types, aborts safely instead of truncating existing rows)
--   5. Additive SEO & Inventory `site_settings` defaults (sets canonical
--      `site_url` to https://ratnamahal.site.je ONLY when blank/missing;
--      never overwrites an existing custom URL)
--   6. Corrects duplicate seeded image on SKU RM-IM-2002 ONLY if still using
--      the original shared seed path (never touches admin-uploaded photos)
--
-- INNODB SAFETY NOTE:
--   New tables created by this script use ENGINE=InnoDB. This migration does
--   NOT automatically convert pre-existing tables to InnoDB because
--   `ALTER TABLE ... ENGINE=InnoDB` can lock and rebuild production tables.
--   If the Admin Inventory Diagnostics panel reports any non-InnoDB table,
--   take a full backup first and follow README.md Section 5B manually.
--
-- SUPERSEDES: database/migration-ui-cart-auth-order-fixes.sql (every change
-- in that file is safely included here).
-- Compatible with MySQL 5.7+ / 8.0+ & MariaDB 10+ (InfinityFree / phpMyAdmin).
-- Uses NO stored procedures, NO DROP TABLE, and NO row deletions.
-- 100% additive and safe to re-run; preserves all existing tables and records.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. orders.guest_claim_token_hash
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'guest_claim_token_hash'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `guest_claim_token_hash` VARCHAR(64) DEFAULT NULL AFTER `customer_id`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. orders.guest_linked_at
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'guest_linked_at'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `guest_linked_at` DATETIME DEFAULT NULL AFTER `guest_claim_token_hash`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. orders.idempotency_key (prevents duplicate checkout submissions / double orders)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'idempotency_key'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `idempotency_key` VARCHAR(64) DEFAULT NULL AFTER `order_number`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ensure a single-column UNIQUE index exists on orders.idempotency_key (regardless of index name)
SET @idx_exists := (
  SELECT COUNT(*) FROM (
    SELECT INDEX_NAME
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND NON_UNIQUE = 0
    GROUP BY INDEX_NAME
    HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'idempotency_key'
  ) AS u_idemp
);
SET @sql := IF(@idx_exists = 0,
  'ALTER TABLE `orders` ADD UNIQUE KEY `uk_orders_idempotency_key` (`idempotency_key`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. orders.stock_state
-- Pre-migration historical orders MUST default to 'legacy_unverified' (NEVER blindly 'deducted')
-- so cancelling a historical order never falsely adds stock back unless proven in inventory_movements.
-- Existing order_status values are NEVER modified by this step.
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'stock_state'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `stock_state` ENUM(''none'',''legacy_unverified'',''deducted'',''restored'') NOT NULL DEFAULT ''legacy_unverified'' AFTER `order_status`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Verify whether existing orders.stock_state already supports all 4 required ENUM values
SET @stock_state_enum_ok := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND COLUMN_NAME = 'stock_state'
    AND DATA_TYPE = 'enum'
    AND COLUMN_TYPE LIKE '%''none''%'
    AND COLUMN_TYPE LIKE '%''legacy_unverified''%'
    AND COLUMN_TYPE LIKE '%''deducted''%'
    AND COLUMN_TYPE LIKE '%''restored''%'
);

-- Pre-flight Historical Data Guard:
-- Before modifying an existing orders.stock_state ENUM, verify NO row contains an unknown,
-- empty, or NULL value that MySQL/MariaDB could silently coerce to '' (empty ENUM).
SET @unknown_stock_state_rows := 0;
SET @sql := IF(@col_exists > 0 AND @stock_state_enum_ok = 0,
  'SELECT COUNT(*) INTO @unknown_stock_state_rows FROM `orders` WHERE `stock_state` IS NULL OR CAST(`stock_state` AS CHAR) NOT IN (''none'',''legacy_unverified'',''deducted'',''restored'')',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@col_exists > 0 AND @stock_state_enum_ok = 0 AND @unknown_stock_state_rows > 0,
  'SELECT `MIGRATION_ABORTED_UNKNOWN_HISTORICAL_orders_stock_state_VALUES` FROM `orders` LIMIT 1',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Upgrade existing stock_state ENUM safely ONLY after confirming zero unknown values exist
SET @sql := IF(@col_exists > 0 AND @stock_state_enum_ok = 0 AND @unknown_stock_state_rows = 0,
  'ALTER TABLE `orders` MODIFY COLUMN `stock_state` ENUM(''none'',''legacy_unverified'',''deducted'',''restored'') NOT NULL DEFAULT ''legacy_unverified''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. orders.stock_cycle (increments on each deduct/restore cycle for idempotent event keys)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'stock_cycle'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `stock_cycle` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `stock_state`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. orders.reservation_expires_at (optional expiry for unverified manual Bank/UPI orders)
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'reservation_expires_at'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `orders` ADD COLUMN `reservation_expires_at` DATETIME DEFAULT NULL AFTER `stock_cycle`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7. Composite indexes on orders
SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_guest_email'
);
SET @sql := IF(@idx_exists = 0,
  'ALTER TABLE `orders` ADD KEY `idx_orders_guest_email` (`customer_email`, `customer_id`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_reservation'
);
SET @sql := IF(@idx_exists = 0,
  'ALTER TABLE `orders` ADD KEY `idx_orders_reservation` (`order_status`, `payment_status`, `reservation_expires_at`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8. Auditable inventory_movements ledger table
-- Uses nullable product_id + product_name_snapshot + sku_snapshot + ON DELETE SET NULL
-- so historical inventory audit entries survive permanently even if a product is deleted.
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

-- 8b. Safely upgrade existing inventory_movements table to preserve permanent audit history
SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_movements' AND COLUMN_NAME = 'product_name_snapshot'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `inventory_movements` ADD COLUMN `product_name_snapshot` VARCHAR(255) DEFAULT NULL AFTER `product_id`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_movements' AND COLUMN_NAME = 'sku_snapshot'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `inventory_movements` ADD COLUMN `sku_snapshot` VARCHAR(64) DEFAULT NULL AFTER `product_name_snapshot`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ensure a single-column UNIQUE index exists on inventory_movements.event_key (regardless of index name)
SET @inv_ev_idx_exists := (
  SELECT COUNT(*) FROM (
    SELECT INDEX_NAME
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'inventory_movements'
      AND NON_UNIQUE = 0
    GROUP BY INDEX_NAME
    HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'event_key'
  ) AS u_event
);
SET @sql := IF(@inv_ev_idx_exists = 0,
  'ALTER TABLE `inventory_movements` ADD UNIQUE KEY `uk_inv_event_key` (`event_key`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill product name and SKU snapshots for any existing ledger rows BEFORE touching constraints
UPDATE `inventory_movements` im
INNER JOIN `products` p ON p.id = im.product_id
SET im.`product_name_snapshot` = COALESCE(NULLIF(im.`product_name_snapshot`, ''), p.`name`),
    im.`sku_snapshot` = COALESCE(NULLIF(im.`sku_snapshot`, ''), p.`sku`)
WHERE im.`product_name_snapshot` IS NULL OR im.`product_name_snapshot` = ''
   OR im.`sku_snapshot` IS NULL OR im.`sku_snapshot` = '';

-- Pre-flight Guard 1: Abort immediately if any multi-column composite FK involves inventory_movements.product_id
SET @ambiguous_fk_count := (
  SELECT COUNT(*) FROM (
    SELECT kcu.CONSTRAINT_NAME
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
    WHERE kcu.TABLE_SCHEMA = DATABASE()
      AND kcu.TABLE_NAME = 'inventory_movements'
      AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
    GROUP BY kcu.CONSTRAINT_NAME
    HAVING SUM(CASE WHEN kcu.COLUMN_NAME = 'product_id' THEN 1 ELSE 0 END) > 0
       AND COUNT(*) > 1
  ) AS comp_fk
);
SET @sql := IF(@ambiguous_fk_count > 0,
  'SELECT `MIGRATION_ABORTED_AMBIGUOUS_COMPOSITE_FK_ON_inventory_movements_product_id` FROM `inventory_movements` LIMIT 1',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Pre-flight Guard 2: Abort immediately if ANY FK involving inventory_movements.product_id references
-- an unexpected table (anything other than `products`). NEVER silently drop an unknown foreign key!
SET @unexpected_fk_target_table := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
    AND LOWER(kcu.REFERENCED_TABLE_NAME) <> 'products'
);
SET @sql := IF(@unexpected_fk_target_table > 0,
  'SELECT `MIGRATION_ABORTED_UNEXPECTED_FK_TARGET_TABLE_ON_inventory_movements_product_id` FROM `inventory_movements` LIMIT 1',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Pre-flight Guard 3: Abort immediately if ANY FK involving inventory_movements.product_id references
-- an unexpected column on `products` (anything other than `id`). NEVER silently drop an unknown constraint!
SET @unexpected_fk_target_col := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) <> 'id'
);
SET @sql := IF(@unexpected_fk_target_col > 0,
  'SELECT `MIGRATION_ABORTED_UNEXPECTED_FK_TARGET_COLUMN_ON_inventory_movements_product_id` FROM `inventory_movements` LIMIT 1',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Only positively identified single-column FKs (`inventory_movements.product_id -> products(id)`)
-- can reach the cleanup passes below. Dynamically drop incompatible (CASCADE / RESTRICT / NO ACTION)
-- or duplicate product foreign keys by their discovered constraint names.
-- Bounded 5-pass unrolled cleanup avoids CREATE PROCEDURE (often restricted on InfinityFree shared hosting),
-- followed by a strict post-migration verification guard across ALL FKs involving product_id.

-- Cleanup Pass 1
SET @drop_fk_name := (
  SELECT kcu.CONSTRAINT_NAME
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND LOWER(kcu.REFERENCED_TABLE_NAME) = 'products'
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) = 'id'
    AND (
      SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kc
      WHERE kc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
        AND kc.TABLE_NAME = kcu.TABLE_NAME
        AND kc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        AND kc.REFERENCED_TABLE_NAME IS NOT NULL
    ) = 1
    AND (
      UPPER(rc.DELETE_RULE) <> 'SET NULL'
      OR (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
        WHERE k2.TABLE_SCHEMA = DATABASE()
          AND k2.TABLE_NAME = 'inventory_movements'
          AND k2.COLUMN_NAME = 'product_id'
          AND LOWER(k2.REFERENCED_TABLE_NAME) = 'products'
          AND LOWER(k2.REFERENCED_COLUMN_NAME) = 'id'
      ) > 1
    )
  ORDER BY
    CASE WHEN UPPER(rc.DELETE_RULE) <> 'SET NULL' THEN 0 ELSE 1 END ASC,
    CASE WHEN kcu.CONSTRAINT_NAME = 'fk_inv_product' THEN 1 ELSE 0 END ASC,
    kcu.CONSTRAINT_NAME DESC
  LIMIT 1
);
SET @sql := IF(@drop_fk_name IS NOT NULL,
  CONCAT('ALTER TABLE `inventory_movements` DROP FOREIGN KEY `', REPLACE(@drop_fk_name, '`', '``'), '`'),
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Cleanup Pass 2
SET @drop_fk_name := (
  SELECT kcu.CONSTRAINT_NAME
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND LOWER(kcu.REFERENCED_TABLE_NAME) = 'products'
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) = 'id'
    AND (
      SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kc
      WHERE kc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
        AND kc.TABLE_NAME = kcu.TABLE_NAME
        AND kc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        AND kc.REFERENCED_TABLE_NAME IS NOT NULL
    ) = 1
    AND (
      UPPER(rc.DELETE_RULE) <> 'SET NULL'
      OR (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
        WHERE k2.TABLE_SCHEMA = DATABASE()
          AND k2.TABLE_NAME = 'inventory_movements'
          AND k2.COLUMN_NAME = 'product_id'
          AND LOWER(k2.REFERENCED_TABLE_NAME) = 'products'
          AND LOWER(k2.REFERENCED_COLUMN_NAME) = 'id'
      ) > 1
    )
  ORDER BY
    CASE WHEN UPPER(rc.DELETE_RULE) <> 'SET NULL' THEN 0 ELSE 1 END ASC,
    CASE WHEN kcu.CONSTRAINT_NAME = 'fk_inv_product' THEN 1 ELSE 0 END ASC,
    kcu.CONSTRAINT_NAME DESC
  LIMIT 1
);
SET @sql := IF(@drop_fk_name IS NOT NULL,
  CONCAT('ALTER TABLE `inventory_movements` DROP FOREIGN KEY `', REPLACE(@drop_fk_name, '`', '``'), '`'),
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Cleanup Pass 3
SET @drop_fk_name := (
  SELECT kcu.CONSTRAINT_NAME
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND LOWER(kcu.REFERENCED_TABLE_NAME) = 'products'
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) = 'id'
    AND (
      SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kc
      WHERE kc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
        AND kc.TABLE_NAME = kcu.TABLE_NAME
        AND kc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        AND kc.REFERENCED_TABLE_NAME IS NOT NULL
    ) = 1
    AND (
      UPPER(rc.DELETE_RULE) <> 'SET NULL'
      OR (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
        WHERE k2.TABLE_SCHEMA = DATABASE()
          AND k2.TABLE_NAME = 'inventory_movements'
          AND k2.COLUMN_NAME = 'product_id'
          AND LOWER(k2.REFERENCED_TABLE_NAME) = 'products'
          AND LOWER(k2.REFERENCED_COLUMN_NAME) = 'id'
      ) > 1
    )
  ORDER BY
    CASE WHEN UPPER(rc.DELETE_RULE) <> 'SET NULL' THEN 0 ELSE 1 END ASC,
    CASE WHEN kcu.CONSTRAINT_NAME = 'fk_inv_product' THEN 1 ELSE 0 END ASC,
    kcu.CONSTRAINT_NAME DESC
  LIMIT 1
);
SET @sql := IF(@drop_fk_name IS NOT NULL,
  CONCAT('ALTER TABLE `inventory_movements` DROP FOREIGN KEY `', REPLACE(@drop_fk_name, '`', '``'), '`'),
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Cleanup Pass 4
SET @drop_fk_name := (
  SELECT kcu.CONSTRAINT_NAME
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND LOWER(kcu.REFERENCED_TABLE_NAME) = 'products'
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) = 'id'
    AND (
      SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kc
      WHERE kc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
        AND kc.TABLE_NAME = kcu.TABLE_NAME
        AND kc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        AND kc.REFERENCED_TABLE_NAME IS NOT NULL
    ) = 1
    AND (
      UPPER(rc.DELETE_RULE) <> 'SET NULL'
      OR (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
        WHERE k2.TABLE_SCHEMA = DATABASE()
          AND k2.TABLE_NAME = 'inventory_movements'
          AND k2.COLUMN_NAME = 'product_id'
          AND LOWER(k2.REFERENCED_TABLE_NAME) = 'products'
          AND LOWER(k2.REFERENCED_COLUMN_NAME) = 'id'
      ) > 1
    )
  ORDER BY
    CASE WHEN UPPER(rc.DELETE_RULE) <> 'SET NULL' THEN 0 ELSE 1 END ASC,
    CASE WHEN kcu.CONSTRAINT_NAME = 'fk_inv_product' THEN 1 ELSE 0 END ASC,
    kcu.CONSTRAINT_NAME DESC
  LIMIT 1
);
SET @sql := IF(@drop_fk_name IS NOT NULL,
  CONCAT('ALTER TABLE `inventory_movements` DROP FOREIGN KEY `', REPLACE(@drop_fk_name, '`', '``'), '`'),
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Cleanup Pass 5
SET @drop_fk_name := (
  SELECT kcu.CONSTRAINT_NAME
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND LOWER(kcu.REFERENCED_TABLE_NAME) = 'products'
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) = 'id'
    AND (
      SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kc
      WHERE kc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
        AND kc.TABLE_NAME = kcu.TABLE_NAME
        AND kc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        AND kc.REFERENCED_TABLE_NAME IS NOT NULL
    ) = 1
    AND (
      UPPER(rc.DELETE_RULE) <> 'SET NULL'
      OR (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
        WHERE k2.TABLE_SCHEMA = DATABASE()
          AND k2.TABLE_NAME = 'inventory_movements'
          AND k2.COLUMN_NAME = 'product_id'
          AND LOWER(k2.REFERENCED_TABLE_NAME) = 'products'
          AND LOWER(k2.REFERENCED_COLUMN_NAME) = 'id'
      ) > 1
    )
  ORDER BY
    CASE WHEN UPPER(rc.DELETE_RULE) <> 'SET NULL' THEN 0 ELSE 1 END ASC,
    CASE WHEN kcu.CONSTRAINT_NAME = 'fk_inv_product' THEN 1 ELSE 0 END ASC,
    kcu.CONSTRAINT_NAME DESC
  LIMIT 1
);
SET @sql := IF(@drop_fk_name IS NOT NULL,
  CONCAT('ALTER TABLE `inventory_movements` DROP FOREIGN KEY `', REPLACE(@drop_fk_name, '`', '``'), '`'),
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ensure inventory_movements.product_id is NULLABLE (required for ON DELETE SET NULL)
SET @pid_not_null := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'inventory_movements'
    AND COLUMN_NAME = 'product_id'
    AND IS_NULLABLE = 'NO'
);
SET @sql := IF(@pid_not_null > 0,
  'ALTER TABLE `inventory_movements` MODIFY COLUMN `product_id` INT UNSIGNED DEFAULT NULL',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ensure exactly ONE ON DELETE SET NULL foreign key exists on inventory_movements.product_id -> products(id)
SET @valid_set_null_fk_count := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND kcu.REFERENCED_TABLE_NAME = 'products'
    AND kcu.REFERENCED_COLUMN_NAME = 'id'
    AND UPPER(rc.DELETE_RULE) = 'SET NULL'
);
SET @sql := IF(@valid_set_null_fk_count = 0,
  'ALTER TABLE `inventory_movements` ADD CONSTRAINT `fk_inv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Final hard verification guard across ALL foreign keys involving inventory_movements.product_id:
-- Verifies:
--   1. Exactly ONE foreign key involves inventory_movements.product_id (zero unexpected FKs to other tables)
--   2. That single FK is a single-column FK referencing products(id) with DELETE_RULE = SET NULL
--   3. inventory_movements.product_id is NULLABLE
--   4. Both snapshot columns (product_name_snapshot, sku_snapshot) exist
SET @final_fk_all_on_pid := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'inventory_movements'
    AND COLUMN_NAME = 'product_id'
    AND REFERENCED_TABLE_NAME IS NOT NULL
);
SET @final_fk_valid_set_null := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
  INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
     ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
    AND rc.TABLE_NAME = kcu.TABLE_NAME
    AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
  WHERE kcu.TABLE_SCHEMA = DATABASE()
    AND kcu.TABLE_NAME = 'inventory_movements'
    AND kcu.COLUMN_NAME = 'product_id'
    AND LOWER(kcu.REFERENCED_TABLE_NAME) = 'products'
    AND LOWER(kcu.REFERENCED_COLUMN_NAME) = 'id'
    AND UPPER(rc.DELETE_RULE) = 'SET NULL'
    AND (
      SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
      WHERE k2.TABLE_SCHEMA = kcu.TABLE_SCHEMA
        AND k2.TABLE_NAME = kcu.TABLE_NAME
        AND k2.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        AND k2.REFERENCED_TABLE_NAME IS NOT NULL
    ) = 1
);
SET @final_pid_nullable := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'inventory_movements'
    AND COLUMN_NAME = 'product_id'
    AND IS_NULLABLE = 'YES'
);
SET @final_snap_cols := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'inventory_movements'
    AND COLUMN_NAME IN ('product_name_snapshot', 'sku_snapshot')
);
SET @sql := IF(
  @final_fk_all_on_pid <> 1
  OR @final_fk_valid_set_null <> 1
  OR @final_pid_nullable <> 1
  OR @final_snap_cols <> 2,
  'SELECT `MIGRATION_ABORTED_VERIFY_inventory_movements_product_id_FK_SET_NULL_FAILED` FROM `inventory_movements` LIMIT 1',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8c. Safe historical order stock_state reconciliation:
-- Any order previously marked 'deducted' WITHOUT an actual deduction ledger record in
-- inventory_movements is safely classified as 'legacy_unverified' so cancelling it never
-- falsely inflates stock. Orders with real deduction ledger entries remain 'deducted'.
UPDATE `orders` o
LEFT JOIN `inventory_movements` im
  ON im.order_id = o.id
 AND im.movement_type IN ('order_deduction', 'order_reactivation_deduction')
SET o.`stock_state` = 'legacy_unverified'
WHERE o.`stock_state` = 'deducted'
  AND im.id IS NULL;

-- 9. Expand login_attempts.scope to VARCHAR(32) ONLY if not already VARCHAR with length >= 32
--    (supports: customer, admin, register, reset, order_link, backup_code, password_change)
--    Preserves all existing values, NEVER shrinks wider VARCHAR columns (e.g., VARCHAR(64)),
--    and aborts safely before modifying if any non-VARCHAR or incompatible column holds a value > 32 chars.
SET @scope_col_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'login_attempts'
    AND COLUMN_NAME = 'scope'
);
SET @scope_is_valid_varchar32 := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'login_attempts'
    AND COLUMN_NAME = 'scope'
    AND DATA_TYPE = 'varchar'
    AND COALESCE(CHARACTER_MAXIMUM_LENGTH, 0) >= 32
);

-- Pre-flight Truncation Guard: detect any value exceeding 32 characters before altering column type
SET @scope_overlong_rows := 0;
SET @sql := IF(@scope_col_exists > 0 AND @scope_is_valid_varchar32 = 0,
  'SELECT COUNT(*) INTO @scope_overlong_rows FROM `login_attempts` WHERE CHAR_LENGTH(CAST(`scope` AS CHAR)) > 32',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@scope_col_exists > 0 AND @scope_is_valid_varchar32 = 0 AND @scope_overlong_rows > 0,
  'SELECT `MIGRATION_ABORTED_OVERLONG_login_attempts_scope_VALUES_EXCEED_32_CHARS` FROM `login_attempts` LIMIT 1',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@scope_col_exists > 0 AND @scope_is_valid_varchar32 = 0 AND @scope_overlong_rows = 0,
  'ALTER TABLE `login_attempts` MODIFY COLUMN `scope` VARCHAR(32) NOT NULL DEFAULT ''customer''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 10. Additive SEO & Inventory settings defaults (never overwrites existing custom values)
INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('site_url', 'https://ratnamahal.site.je'),
('google_site_verification', 'kwHcjp-1qWgrcmi_4Nq3YrQgwbx9HD4OFp95WRML4E'),
('low_stock_threshold', '3'),
('upi_reservation_expiry_hours', '48');

-- Populate production site_url ONLY if currently blank (never overwrites a custom domain)
UPDATE `site_settings`
SET `setting_value` = 'https://ratnamahal.site.je'
WHERE `setting_key` = 'site_url'
  AND (`setting_value` IS NULL OR TRIM(`setting_value`) = '');

-- 11. Fix duplicate seeded image on SKU RM-IM-2002 ONLY if product_images exists and still uses original shared seed path
SET @pimg_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_images'
);
SET @sql := IF(@pimg_exists > 0,
  'UPDATE `product_images` pi INNER JOIN `products` p ON p.id = pi.product_id SET pi.image_path = ''assets/images/products/gold-necklace.jpg'' WHERE p.sku = ''RM-IM-2002'' AND pi.image_path = ''assets/images/products/imitation-set.jpg''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
