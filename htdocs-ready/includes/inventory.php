<?php
/**
 * RatnaMahal Jewellery — Concurrency-Safe Inventory & Stock Ledger Service
 *
 * Enforces:
 * - Imitation Jewellery only: Real Gold remains Made to Order without stock tracking.
 * - Consistent product_id ASC lock ordering (SELECT ... FOR UPDATE) to prevent deadlocks.
 * - Conditional atomic stock deductions (WHERE id = ? AND department = 'imitation_gold' AND stock_qty >= ?).
 * - Mandatory auditable inventory_movements ledger with UNIQUE event_key preventing duplicate deduct/restore.
 *   Ledger writes NEVER silently succeed when inventory_movements is missing.
 * - Permanent audit history preservation via product_name_snapshot & sku_snapshot (ON DELETE SET NULL).
 * - Safe, InfinityFree-compatible PHP expiry for unverified manual Bank/UPI reservations.
 */

declare(strict_types=1);

/**
 * Thrown when an audited stock operation is attempted before the inventory_movements
 * ledger table has been installed via migration-inventory-seo-upgrade.sql.
 * Customer-facing endpoints must catch this and display only a generic error message.
 */
class InventoryLedgerUnavailableException extends RuntimeException
{
}

/**
 * Returns every table written or row-locked inside atomic checkout, cancellation,
 * reservation-expiry, and audited inventory transactions.
 *
 * Verified against:
 * - actions/checkout-actions.php (carts, cart_items, products, coupons, coupon_usage, orders, order_items, payments, inventory_movements)
 * - actions/order-actions.php & admin/order-detail.php (orders, order_items, products, payments, inventory_movements)
 * - includes/inventory.php & admin/inventory.php (products, orders, order_items, payments, inventory_movements)
 *
 * @return string[]
 */
function getRequiredTransactionalTables(): array
{
    return [
        'products',
        'orders',
        'inventory_movements',
        'order_items',
        'payments',
        'coupons',
        'coupon_usage',
        'carts',
        'cart_items',
    ];
}

/**
 * Verifies via INFORMATION_SCHEMA.TABLES that every specified table exists and uses ENGINE = 'InnoDB'.
 * Never creates, alters, or converts tables at runtime; always fails closed on missing/non-InnoDB tables
 * or metadata query errors.
 *
 * @param string[] $tables
 * @return array{
 *   ready:bool,
 *   tables:string[],
 *   table_engines:array<string,string>,
 *   table_engine_status:array<string,array{exists:bool,engine:string,is_innodb:bool}>,
 *   non_innodb_tables:array<int,array{table:string,engine:string}>,
 *   issues:string[]
 * }
 */
function checkTablesInnoDBReadiness(PDO $pdo, array $tables): array
{
    $normalized = [];
    foreach ($tables as $t) {
        $name = strtolower(trim((string) $t));
        if ($name !== '' && !in_array($name, $normalized, true)) {
            $normalized[] = $name;
        }
    }

    $tableEngines      = [];
    $tableEngineStatus = [];
    $nonInnoTables     = [];
    $issues            = [];

    foreach ($normalized as $reqTbl) {
        $tableEngines[$reqTbl]      = 'UNKNOWN';
        $tableEngineStatus[$reqTbl] = [
            'exists'    => false,
            'engine'    => 'UNKNOWN',
            'is_innodb' => false,
        ];
    }

    if (empty($normalized)) {
        return [
            'ready'               => true,
            'tables'              => [],
            'table_engines'       => [],
            'table_engine_status' => [],
            'non_innodb_tables'   => [],
            'issues'              => [],
        ];
    }

    try {
        $placeholders = implode(', ', array_fill(0, count($normalized), '?'));
        $engStmt      = $pdo->prepare(
            "SELECT TABLE_NAME, ENGINE
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_TYPE = 'BASE TABLE'
               AND TABLE_NAME IN ({$placeholders})"
        );
        $engStmt->execute($normalized);

        $foundEngines = [];
        foreach ($engStmt->fetchAll() as $tRow) {
            $tName = strtolower((string) ($tRow['TABLE_NAME'] ?? ''));
            if ($tName !== '') {
                $foundEngines[$tName] = trim((string) ($tRow['ENGINE'] ?? ''));
            }
        }

        foreach ($normalized as $reqTbl) {
            if (!array_key_exists($reqTbl, $foundEngines)) {
                $tableEngines[$reqTbl]      = 'MISSING';
                $tableEngineStatus[$reqTbl] = [
                    'exists'    => false,
                    'engine'    => 'MISSING',
                    'is_innodb' => false,
                ];
                $nonInnoTables[] = ['table' => $reqTbl, 'engine' => 'MISSING'];
                $issues[]        = "table \"{$reqTbl}\" is missing (InnoDB required)";
            } else {
                $engRaw = $foundEngines[$reqTbl] !== '' ? $foundEngines[$reqTbl] : 'UNKNOWN';
                $isInno = strcasecmp($engRaw, 'InnoDB') === 0;
                $tableEngines[$reqTbl]      = $engRaw;
                $tableEngineStatus[$reqTbl] = [
                    'exists'    => true,
                    'engine'    => $engRaw,
                    'is_innodb' => $isInno,
                ];
                if (!$isInno) {
                    $nonInnoTables[] = ['table' => $reqTbl, 'engine' => $engRaw];
                    $issues[]        = "table \"{$reqTbl}\" uses {$engRaw} engine instead of InnoDB";
                }
            }
        }

        return [
            'ready'               => empty($nonInnoTables),
            'tables'              => $normalized,
            'table_engines'       => $tableEngines,
            'table_engine_status' => $tableEngineStatus,
            'non_innodb_tables'   => $nonInnoTables,
            'issues'              => $issues,
        ];
    } catch (Throwable $engEx) {
        error_log('Transactional storage engine inspection failed: ' . $engEx->getMessage());
        $issues[] = 'storage engine verification failed (INFORMATION_SCHEMA.TABLES unavailable)';
        return [
            'ready'               => false,
            'tables'              => $normalized,
            'table_engines'       => $tableEngines,
            'table_engine_status' => $tableEngineStatus,
            'non_innodb_tables'   => $nonInnoTables,
            'issues'              => $issues,
        ];
    }
}

/**
 * Builds a safe administrator-facing message when required tables are missing or non-InnoDB.
 * Never display this message directly to storefront customers.
 *
 * @param array{ready:bool,issues:string[]} $engineCheck
 */
function formatTableEngineReadinessError(array $engineCheck, string $operationLabel = 'This operation'): string
{
    if (!empty($engineCheck['ready'])) {
        return '';
    }
    $detail = !empty($engineCheck['issues'])
        ? ' Issues: ' . implode('; ', $engineCheck['issues']) . '.'
        : '';
    return $operationLabel . ' is blocked because one or more required transactional tables are missing or not using InnoDB.'
        . $detail
        . ' Take a full database backup first and convert affected tables to InnoDB using README.md (Section 5B).';
}

/**
 * Inspects and caches (per PHP request) the complete inventory & transaction schema readiness
 * without ever modifying or converting database tables at runtime. Fails closed on any partial
 * migration or non-transactional storage engine (e.g., MyISAM).
 *
 * Separately evaluates:
 * 1. engines_ready (innodb_ready):
 *    - Verifies via INFORMATION_SCHEMA.TABLES that EVERY table participating in atomic checkout
 *      and inventory transactions exists and uses ENGINE = 'InnoDB'.
 *    - Exposes per-table engine diagnostics (table_engines, table_engine_status, non_innodb_tables).
 * 2. orders_inventory_ready (orders_ready):
 *    - orders.stock_state exists with all required enum states ('none', 'legacy_unverified', 'deducted', 'restored')
 *    - orders.stock_cycle exists
 *    - orders.reservation_expires_at exists
 * 3. idempotency_ready (has_idempotency_key):
 *    - orders.idempotency_key exists
 *    - Single-column UNIQUE index exists on orders.idempotency_key
 * 4. ledger_ready:
 *    - inventory_movements table exists
 *    - All 12 required ledger columns exist
 *    - Single-column UNIQUE index exists on inventory_movements.event_key
 * 5. delete_safe (is_delete_safe):
 *    - inventory_movements.product_name_snapshot and sku_snapshot exist
 *    - inventory_movements.product_id is NULLABLE
 *    - INFORMATION_SCHEMA confirms EXACTLY ONE foreign key on inventory_movements.product_id
 *      referencing products(id) with DELETE_RULE = 'SET NULL' (never relies on constraint name alone;
 *      fails closed on CASCADE, RESTRICT, NO ACTION, missing FK, composite FK, or duplicate FKs)
 * 6. ready (overall_ready):
 *    - TRUE only when ALL FIVE categories above pass simultaneously.
 *
 * @return array{
 *   ready:bool,
 *   overall_ready:bool,
 *   engines_ready:bool,
 *   innodb_ready:bool,
 *   required_innodb_tables:string[],
 *   table_engines:array<string,string>,
 *   table_engine_status:array<string,array{exists:bool,engine:string,is_innodb:bool}>,
 *   non_innodb_tables:array<int,array{table:string,engine:string}>,
 *   engine_issues:string[],
 *   orders_ready:bool,
 *   orders_inventory_ready:bool,
 *   idempotency_ready:bool,
 *   has_idempotency_column:bool,
 *   has_unique_idempotency_index:bool,
 *   has_idempotency_key:bool,
 *   ledger_ready:bool,
 *   has_ledger_table:bool,
 *   has_unique_event_key:bool,
 *   has_snapshot_columns:bool,
 *   product_id_nullable:bool,
 *   product_fk_valid:bool,
 *   product_fk_count:int,
 *   product_fk_rules:string[],
 *   product_fk_names:string[],
 *   delete_safe:bool,
 *   is_delete_safe:bool,
 *   delete_safety_issues:string[],
 *   missing:string[]
 * }
 */
function getInventorySchemaReadiness(bool $refresh = false): array
{
    static $cached = null;
    if ($cached !== null && !$refresh) {
        return $cached;
    }

    $requiredInnoTables       = getRequiredTransactionalTables();
    $missing                  = [];
    $deleteSafetyIssues       = [];
    $engineIssues             = [];
    $tableEngines             = [];
    $tableEngineStatus        = [];
    $nonInnoTables            = [];
    $enginesReady             = false;
    $ordersInventoryReady     = false;
    $hasIdempotencyColumn     = false;
    $hasUniqueIdempotencyIdx  = false;
    $idempotencyReady         = false;
    $hasLedgerTable           = false;
    $ledgerReady              = false;
    $hasUniqueEventKey        = false;
    $hasSnapshotCols          = false;
    $productIdNullable        = false;
    $productFkValid           = false;
    $productFkCount           = 0;
    $productFkRules           = [];
    $productFkNames           = [];
    $deleteSafe               = false;

    foreach ($requiredInnoTables as $reqTbl) {
        $tableEngines[$reqTbl]      = 'UNKNOWN';
        $tableEngineStatus[$reqTbl] = [
            'exists'    => false,
            'engine'    => 'UNKNOWN',
            'is_innodb' => false,
        ];
    }

    try {
        $pdo = getDB();

        // 0. Inspect storage engine of EVERY transactional table via INFORMATION_SCHEMA.TABLES
        //    (never converts tables at runtime; fails closed if any required table is missing or non-InnoDB)
        $engCheck          = checkTablesInnoDBReadiness($pdo, $requiredInnoTables);
        $tableEngines      = $engCheck['table_engines'];
        $tableEngineStatus = $engCheck['table_engine_status'];
        $nonInnoTables     = $engCheck['non_innodb_tables'];
        $engineIssues      = $engCheck['issues'];
        $enginesReady      = $engCheck['ready'];
        foreach ($engineIssues as $engMsg) {
            $missing[] = $engMsg;
        }

        // 1. Inspect `orders` inventory columns individually
        $orderColsRaw = $pdo->query('SHOW COLUMNS FROM `orders`')->fetchAll();
        $orderCols    = [];
        foreach ($orderColsRaw as $col) {
            if (!empty($col['Field'])) {
                $orderCols[strtolower((string) $col['Field'])] = $col;
            }
        }

        $ordersInvMissing = [];
        if (!isset($orderCols['stock_state'])) {
            $ordersInvMissing[] = 'orders.stock_state';
        } else {
            $typeStr = strtolower((string) ($orderCols['stock_state']['Type'] ?? ''));
            $requiredStates = ["'none'", "'legacy_unverified'", "'deducted'", "'restored'"];
            $missingStates  = [];
            foreach ($requiredStates as $st) {
                if (!str_contains($typeStr, $st)) {
                    $missingStates[] = trim($st, "'");
                }
            }
            if (!empty($missingStates)) {
                $ordersInvMissing[] = 'orders.stock_state (missing enum values: ' . implode(', ', $missingStates) . ')';
            }
        }
        if (!isset($orderCols['stock_cycle'])) {
            $ordersInvMissing[] = 'orders.stock_cycle';
        }
        if (!isset($orderCols['reservation_expires_at'])) {
            $ordersInvMissing[] = 'orders.reservation_expires_at';
        }

        $ordersInventoryReady = empty($ordersInvMissing);
        foreach ($ordersInvMissing as $item) {
            $missing[] = $item;
        }

        // 2. Inspect `orders.idempotency_key` column AND single-column UNIQUE index
        $hasIdempotencyColumn = isset($orderCols['idempotency_key']);
        if (!$hasIdempotencyColumn) {
            $missing[] = 'orders.idempotency_key';
        } else {
            try {
                $ordIdxRows    = $pdo->query('SHOW INDEX FROM `orders`')->fetchAll();
                $uniqueKeyCols = [];
                foreach ($ordIdxRows as $idx) {
                    if ((int) ($idx['Non_unique'] ?? 1) === 0 && !empty($idx['Key_name']) && !empty($idx['Column_name'])) {
                        $uniqueKeyCols[(string) $idx['Key_name']][] = strtolower((string) $idx['Column_name']);
                    }
                }
                foreach ($uniqueKeyCols as $cols) {
                    if ($cols === ['idempotency_key']) {
                        $hasUniqueIdempotencyIdx = true;
                        break;
                    }
                }
            } catch (Throwable $e) {
                $hasUniqueIdempotencyIdx = false;
            }
            if (!$hasUniqueIdempotencyIdx) {
                $missing[] = 'orders.idempotency_key (UNIQUE index)';
            }
        }
        $idempotencyReady = $hasIdempotencyColumn && $hasUniqueIdempotencyIdx;

        // 3. Inspect `inventory_movements` table, all 12 core columns, and UNIQUE event_key index
        $tblRows        = $pdo->query("SHOW TABLES LIKE 'inventory_movements'")->fetchAll();
        $hasLedgerTable = !empty($tblRows);

        if (!$hasLedgerTable) {
            $missing[]            = 'inventory_movements table';
            $deleteSafetyIssues[] = 'inventory_movements table is missing';
        } else {
            $ledgerColsRaw = $pdo->query('SHOW COLUMNS FROM `inventory_movements`')->fetchAll();
            $ledgerCols    = [];
            foreach ($ledgerColsRaw as $col) {
                if (!empty($col['Field'])) {
                    $ledgerCols[strtolower((string) $col['Field'])] = $col;
                }
            }

            $requiredLedgerCols = [
                'id',
                'product_id',
                'order_id',
                'movement_type',
                'quantity_change',
                'previous_stock',
                'new_stock',
                'reason',
                'admin_id',
                'customer_id',
                'event_key',
                'created_at',
            ];

            $ledgerMissing = [];
            foreach ($requiredLedgerCols as $reqCol) {
                if (!isset($ledgerCols[$reqCol])) {
                    $ledgerMissing[] = 'inventory_movements.' . $reqCol;
                }
            }

            $idxRows       = $pdo->query('SHOW INDEX FROM `inventory_movements`')->fetchAll();
            $invUniqueKeys = [];
            foreach ($idxRows as $idx) {
                if ((int) ($idx['Non_unique'] ?? 1) === 0 && !empty($idx['Key_name']) && !empty($idx['Column_name'])) {
                    $invUniqueKeys[(string) $idx['Key_name']][] = strtolower((string) $idx['Column_name']);
                }
            }
            foreach ($invUniqueKeys as $cols) {
                if ($cols === ['event_key']) {
                    $hasUniqueEventKey = true;
                    break;
                }
            }
            if (!$hasUniqueEventKey) {
                $ledgerMissing[] = 'inventory_movements.event_key (UNIQUE index)';
            }

            $ledgerReady = empty($ledgerMissing);
            foreach ($ledgerMissing as $item) {
                $missing[] = $item;
            }

            // 4. Historical deletion safety: snapshot columns + nullable product_id + ACTUAL FK DELETE_RULE = SET NULL
            $hasProductNameSnap = isset($ledgerCols['product_name_snapshot']);
            $hasSkuSnap         = isset($ledgerCols['sku_snapshot']);
            $hasSnapshotCols    = $hasProductNameSnap && $hasSkuSnap;
            if (!$hasProductNameSnap) {
                $msg = 'inventory_movements.product_name_snapshot';
                $missing[]            = $msg;
                $deleteSafetyIssues[] = $msg;
            }
            if (!$hasSkuSnap) {
                $msg = 'inventory_movements.sku_snapshot';
                $missing[]            = $msg;
                $deleteSafetyIssues[] = $msg;
            }

            $productIdNullable = isset($ledgerCols['product_id'])
                && strtoupper((string) ($ledgerCols['product_id']['Null'] ?? 'NO')) === 'YES';
            if (!$productIdNullable) {
                $msg = 'inventory_movements.product_id (must be NULLABLE)';
                $missing[]            = $msg;
                $deleteSafetyIssues[] = $msg;
            }

            // Verify EVERY foreign key involving inventory_movements.product_id via INFORMATION_SCHEMA
            // (never filters only to products, never assumes constraint name alone).
            // Expected final state: EXACTLY ONE single-column FK: inventory_movements.product_id -> products(id) ON DELETE SET NULL.
            try {
                $fkStmt = $pdo->query(
                    "SELECT kcu.CONSTRAINT_NAME,
                            kcu.COLUMN_NAME,
                            kcu.REFERENCED_TABLE_NAME,
                            kcu.REFERENCED_COLUMN_NAME,
                            rc.DELETE_RULE,
                            (SELECT COUNT(*)
                             FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k2
                             WHERE k2.TABLE_SCHEMA = kcu.TABLE_SCHEMA
                               AND k2.TABLE_NAME = kcu.TABLE_NAME
                               AND k2.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                               AND k2.REFERENCED_TABLE_NAME IS NOT NULL) AS constraint_col_count
                     FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
                     INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
                        ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
                       AND rc.TABLE_NAME = kcu.TABLE_NAME
                       AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                     WHERE kcu.TABLE_SCHEMA = DATABASE()
                       AND kcu.TABLE_NAME = 'inventory_movements'
                       AND kcu.COLUMN_NAME = 'product_id'
                       AND kcu.REFERENCED_TABLE_NAME IS NOT NULL"
                );
                $fkRows = $fkStmt ? $fkStmt->fetchAll() : [];

                $productFkCount   = count($fkRows);
                $fkIssuesDetected = [];

                foreach ($fkRows as $fk) {
                    $cName    = (string) ($fk['CONSTRAINT_NAME'] ?? 'unnamed');
                    $refTable = strtolower((string) ($fk['REFERENCED_TABLE_NAME'] ?? ''));
                    $refCol   = strtolower((string) ($fk['REFERENCED_COLUMN_NAME'] ?? ''));
                    $dRule    = strtoupper((string) ($fk['DELETE_RULE'] ?? 'UNKNOWN'));
                    $colCount = (int) ($fk['constraint_col_count'] ?? 0);

                    $productFkNames[] = $cName;
                    $productFkRules[] = $dRule;

                    if ($colCount !== 1) {
                        $fkIssuesDetected[] = "inventory_movements.product_id foreign key ({$cName}) is a composite constraint ({$colCount} columns)";
                    }
                    if ($refTable !== 'products') {
                        $fkIssuesDetected[] = "inventory_movements.product_id foreign key ({$cName}) references unexpected table {$refTable}({$refCol}) instead of products(id)";
                    } elseif ($refCol !== 'id') {
                        $fkIssuesDetected[] = "inventory_movements.product_id foreign key ({$cName}) references wrong column products({$refCol}) instead of products(id)";
                    }
                    if ($dRule !== 'SET NULL') {
                        $fkIssuesDetected[] = "inventory_movements.product_id foreign key ({$cName}) uses DELETE_RULE={$dRule} instead of SET NULL";
                    }
                }

                if ($productFkCount === 0) {
                    $fkIssuesDetected[] = 'inventory_movements.product_id foreign key -> products(id) ON DELETE SET NULL (missing)';
                } elseif ($productFkCount > 1) {
                    $fkIssuesDetected[] = 'inventory_movements.product_id has multiple foreign keys (' . implode(', ', $productFkNames) . ')';
                }

                if (!empty($fkIssuesDetected)) {
                    foreach ($fkIssuesDetected as $msg) {
                        $missing[]            = $msg;
                        $deleteSafetyIssues[] = $msg;
                    }
                    $productFkValid = false;
                } else {
                    $productFkValid = true;
                }
            } catch (Throwable $fkEx) {
                error_log('Inventory foreign key metadata verification failed: ' . $fkEx->getMessage());
                $msg = 'inventory_movements.product_id foreign key metadata verification failed';
                $missing[]            = $msg;
                $deleteSafetyIssues[] = $msg;
                $productFkValid       = false;
            }

            $deleteSafe = $hasSnapshotCols && $productIdNullable && $productFkValid;
        }
    } catch (Throwable $e) {
        error_log('Inventory schema readiness inspection failed: ' . $e->getMessage());
        $missing[]                = 'database schema inspection failed';
        $deleteSafetyIssues[]     = 'database schema inspection failed';
        $engineIssues[]           = 'database schema inspection failed';
        $enginesReady             = false;
        $ordersInventoryReady     = false;
        $hasIdempotencyColumn     = false;
        $hasUniqueIdempotencyIdx  = false;
        $idempotencyReady         = false;
        $hasLedgerTable           = false;
        $ledgerReady              = false;
        $hasUniqueEventKey        = false;
        $hasSnapshotCols          = false;
        $productIdNullable        = false;
        $productFkValid           = false;
        $productFkCount           = 0;
        $productFkRules           = [];
        $productFkNames           = [];
        $deleteSafe               = false;
    }

    // Overall production readiness requires EVERY mandatory requirement (including InnoDB engines) to pass
    $overallReady = $enginesReady && $ordersInventoryReady && $idempotencyReady && $ledgerReady && $deleteSafe;

    $cached = [
        'ready'                        => $overallReady,
        'overall_ready'                => $overallReady,
        'engines_ready'                => $enginesReady,
        'innodb_ready'                 => $enginesReady,
        'required_innodb_tables'       => $requiredInnoTables,
        'table_engines'                => $tableEngines,
        'table_engine_status'          => $tableEngineStatus,
        'non_innodb_tables'            => $nonInnoTables,
        'engine_issues'                => $engineIssues,
        'orders_ready'                 => $ordersInventoryReady,
        'orders_inventory_ready'       => $ordersInventoryReady,
        'idempotency_ready'            => $idempotencyReady,
        'has_idempotency_column'       => $hasIdempotencyColumn,
        'has_unique_idempotency_index' => $hasUniqueIdempotencyIdx,
        'has_idempotency_key'          => $idempotencyReady,
        'ledger_ready'                 => $ledgerReady,
        'has_ledger_table'             => $hasLedgerTable,
        'has_unique_event_key'         => $hasUniqueEventKey,
        'has_snapshot_columns'         => $hasSnapshotCols,
        'product_id_nullable'          => $productIdNullable,
        'product_fk_valid'             => $productFkValid,
        'product_fk_count'             => $productFkCount,
        'product_fk_rules'             => $productFkRules,
        'product_fk_names'             => $productFkNames,
        'delete_safe'                  => $deleteSafe,
        'is_delete_safe'               => $deleteSafe,
        'delete_safety_issues'         => $deleteSafetyIssues,
        'missing'                      => $missing,
    ];

    return $cached;
}

function areTransactionalTablesInnoDB(): bool
{
    return getInventorySchemaReadiness()['engines_ready'];
}

function hasInventoryMovementsTable(): bool
{
    return getInventorySchemaReadiness()['has_ledger_table'];
}

function isInventoryLedgerReady(): bool
{
    return getInventorySchemaReadiness()['ledger_ready'];
}

function hasInventorySnapshotColumns(): bool
{
    return getInventorySchemaReadiness()['has_snapshot_columns'];
}

function isInventoryDeleteSafe(): bool
{
    return getInventorySchemaReadiness()['is_delete_safe'];
}

function hasOrderInventoryColumns(): bool
{
    return getInventorySchemaReadiness()['orders_inventory_ready'];
}

function hasOrderIdempotencyColumn(): bool
{
    return getInventorySchemaReadiness()['idempotency_ready'];
}

function isCheckoutIdempotencyReady(): bool
{
    return getInventorySchemaReadiness()['idempotency_ready'];
}

function isInventoryAuditReady(): bool
{
    return getInventorySchemaReadiness()['overall_ready'];
}

/**
 * Returns an administrator-facing migration/engine warning naming exact missing or non-InnoDB elements.
 * NEVER display this message directly to storefront customers.
 */
function getInventoryReadinessWarningMessage(): string
{
    $status = getInventorySchemaReadiness();
    if ($status['overall_ready']) {
        return '';
    }
    $detail = !empty($status['missing'])
        ? ' Issues: ' . implode('; ', $status['missing']) . '.'
        : '';
    if (!$status['engines_ready']) {
        return 'Transactional database safety check failed — one or more required checkout/inventory tables are missing or not using InnoDB.'
            . $detail
            . ' Take a full database backup first, convert affected tables to InnoDB using the manual SQL procedure in README.md (Section 5B), and ensure database/migration-inventory-seo-upgrade.sql has been imported before processing orders or stock changes.';
    }
    return 'Inventory database migration is incomplete.' . $detail
        . ' Import the latest database/migration-inventory-seo-upgrade.sql in phpMyAdmin before processing orders or stock changes.';
}

/**
 * Returns an administrator-facing explanation when product deletion with inventory history is blocked.
 */
function getInventoryDeleteSafetyWarningMessage(): string
{
    $status = getInventorySchemaReadiness();
    if ($status['delete_safe']) {
        return '';
    }
    $detail = !empty($status['delete_safety_issues'])
        ? ' Unresolved: ' . implode('; ', $status['delete_safety_issues']) . '.'
        : '';
    return 'Product deletion is blocked to protect historical inventory audit records.' . $detail
        . ' Hide/deactivate the product instead, or import the latest database/migration-inventory-seo-upgrade.sql in phpMyAdmin first.';
}

function isRetryableDeadlockException(Throwable $e): bool
{
    if (!($e instanceof PDOException)) {
        return false;
    }
    $sqlState   = (string) $e->getCode();
    $driverCode = is_array($e->errorInfo) ? (int) ($e->errorInfo[1] ?? 0) : 0;
    return $sqlState === '40001' || $driverCode === 1213 || $driverCode === 1205;
}

function isDuplicateKeyException(Throwable $e): bool
{
    if (!($e instanceof PDOException)) {
        return false;
    }
    $sqlState   = (string) $e->getCode();
    $driverCode = is_array($e->errorInfo) ? (int) ($e->errorInfo[1] ?? 0) : 0;
    return $sqlState === '23000' && $driverCode === 1062;
}

/**
 * Inserts an auditable inventory_movements record inside the caller's active transaction.
 * NEVER silently skips when inventory_movements or its required columns/UNIQUE event_key are missing.
 * Throws InventoryLedgerUnavailableException on incomplete schema.
 * Returns false (without throwing) ONLY if an identical event_key already exists (idempotency guard).
 */
function recordInventoryMovement(PDO $pdo, array $entry): bool
{
    if (!isInventoryLedgerReady() || !areTransactionalTablesInnoDB()) {
        throw new InventoryLedgerUnavailableException(getInventoryReadinessWarningMessage());
    }

    $eventKey = isset($entry['event_key']) && $entry['event_key'] !== ''
        ? mb_substr((string) $entry['event_key'], 0, 120)
        : null;

    $prodId   = isset($entry['product_id']) && $entry['product_id'] !== null ? (int) $entry['product_id'] : null;
    $orderId  = isset($entry['order_id']) && $entry['order_id'] !== null ? (int) $entry['order_id'] : null;
    $adminId  = isset($entry['admin_id']) && $entry['admin_id'] !== null ? (int) $entry['admin_id'] : null;
    $custId   = isset($entry['customer_id']) && $entry['customer_id'] !== null ? (int) $entry['customer_id'] : null;
    $reason   = mb_substr(trim((string) ($entry['reason'] ?? 'Inventory update')), 0, 255);
    $snapName = isset($entry['product_name_snapshot']) && trim((string) $entry['product_name_snapshot']) !== ''
        ? mb_substr(trim((string) $entry['product_name_snapshot']), 0, 255)
        : null;
    $snapSku  = isset($entry['sku_snapshot']) && trim((string) $entry['sku_snapshot']) !== ''
        ? mb_substr(trim((string) $entry['sku_snapshot']), 0, 64)
        : null;

    try {
        if (hasInventorySnapshotColumns()) {
            $stmt = $pdo->prepare(
                'INSERT INTO inventory_movements (
                    product_id, product_name_snapshot, sku_snapshot, order_id, movement_type,
                    quantity_change, previous_stock, new_stock, reason, admin_id, customer_id, event_key
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $prodId,
                $snapName,
                $snapSku,
                $orderId,
                (string) $entry['movement_type'],
                (int) $entry['quantity_change'],
                (int) $entry['previous_stock'],
                (int) $entry['new_stock'],
                $reason,
                $adminId,
                $custId,
                $eventKey,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO inventory_movements (
                    product_id, order_id, movement_type, quantity_change,
                    previous_stock, new_stock, reason, admin_id, customer_id, event_key
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $prodId,
                $orderId,
                (string) $entry['movement_type'],
                (int) $entry['quantity_change'],
                (int) $entry['previous_stock'],
                (int) $entry['new_stock'],
                $reason,
                $adminId,
                $custId,
                $eventKey,
            ]);
        }
        return true;
    } catch (PDOException $e) {
        if ($eventKey !== null && isDuplicateKeyException($e)) {
            return false;
        }
        throw $e;
    }
}

/**
 * Atomically deducts stock for an order's Imitation Jewellery items inside an active DB transaction.
 * Expects caller to have begun a transaction. Locks rows in deterministic product_id ASC order.
 * Requires the inventory_movements ledger table so every deduction is audited and idempotent.
 *
 * @param array<int, array{product_id:int, quantity:int, name?:string}> $items
 */
function deductOrderStockInTransaction(
    PDO $pdo,
    int $orderId,
    array $items,
    int $cycle = 1,
    string $movementType = 'order_deduction',
    string $reason = 'Order checkout stock deduction',
    ?int $adminId = null,
    ?int $customerId = null
): int {
    if (!isInventoryAuditReady()) {
        throw new InventoryLedgerUnavailableException(getInventoryReadinessWarningMessage());
    }

    // Aggregate quantities per product_id and sort ascending to prevent deadlocks
    $qtyByProduct  = [];
    $nameByProduct = [];
    foreach ($items as $it) {
        $pid = (int) ($it['product_id'] ?? $it['id'] ?? 0);
        $qty = (int) ($it['quantity'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $qty;
        if (!empty($it['name'])) {
            $nameByProduct[$pid] = (string) $it['name'];
        }
    }
    ksort($qtyByProduct, SORT_NUMERIC);

    $lockStmt = $pdo->prepare(
        'SELECT id, name, sku, department, stock_qty, availability_status
         FROM products
         WHERE id = ?
         FOR UPDATE'
    );
    $updStmt = $pdo->prepare(
        'UPDATE products
         SET stock_qty = stock_qty - ?,
             availability_status = CASE
                 WHEN (stock_qty - ?) <= 0 AND availability_status != "made_to_order" THEN "out_of_stock"
                 ELSE availability_status
             END
         WHERE id = ? AND department = "imitation_gold" AND stock_qty >= ?'
    );
    $checkEventStmt = $pdo->prepare('SELECT id FROM inventory_movements WHERE event_key = ? LIMIT 1');

    $deductedLines = 0;

    foreach ($qtyByProduct as $pid => $qty) {
        $eventKey = "order:{$orderId}:prod:{$pid}:deduct:{$cycle}";
        $checkEventStmt->execute([$eventKey]);
        if ($checkEventStmt->fetchColumn()) {
            continue; // Idempotent guard: already deducted for this order & cycle
        }

        $lockStmt->execute([$pid]);
        $prod = $lockStmt->fetch();
        if (!$prod) {
            $label = $nameByProduct[$pid] ?? ('Product #' . $pid);
            throw new RuntimeException($label . ' is no longer available.');
        }
        if ((string) $prod['department'] !== 'imitation_gold') {
            // Real Gold is Made to Order and never uses inventory deductions
            continue;
        }

        $prevStock = (int) $prod['stock_qty'];
        if ($prevStock < $qty) {
            $availMsg = $prevStock <= 0
                ? 'is now out of stock.'
                : 'has only ' . $prevStock . ' piece(s) remaining in stock.';
            throw new RuntimeException('Insufficient stock: "' . $prod['name'] . '" ' . $availMsg);
        }

        $updStmt->execute([$qty, $qty, $pid, $qty]);
        if ($updStmt->rowCount() !== 1) {
            throw new RuntimeException('Stock for "' . $prod['name'] . '" was just claimed by another customer. Please review your bag.');
        }

        $newStock = $prevStock - $qty;
        $recorded = recordInventoryMovement($pdo, [
            'product_id'            => $pid,
            'product_name_snapshot' => (string) $prod['name'],
            'sku_snapshot'          => (string) ($prod['sku'] ?? ''),
            'order_id'              => $orderId,
            'movement_type'         => $movementType,
            'quantity_change'       => -$qty,
            'previous_stock'        => $prevStock,
            'new_stock'             => $newStock,
            'reason'                => $reason,
            'admin_id'              => $adminId,
            'customer_id'           => $customerId,
            'event_key'             => $eventKey,
        ]);
        if (!$recorded) {
            throw new RuntimeException('Duplicate stock deduction blocked for order #' . $orderId . '.');
        }
        $deductedLines++;
    }

    return $deductedLines;
}

/**
 * Atomically and idempotently restores stock for an order's Imitation Jewellery items
 * inside an active DB transaction. Never restores Real Gold or already-restored cycles.
 * Requires inventory_movements ledger so every restoration is audited and guarded by UNIQUE event_key.
 */
function restoreOrderStockInTransaction(
    PDO $pdo,
    int $orderId,
    int $cycle = 1,
    string $movementType = 'order_cancellation_restore',
    string $reason = 'Order cancelled — stock restored',
    ?int $adminId = null,
    ?int $customerId = null
): int {
    if (!isInventoryAuditReady()) {
        throw new InventoryLedgerUnavailableException(getInventoryReadinessWarningMessage());
    }

    $itemsStmt = $pdo->prepare(
        'SELECT product_id, SUM(quantity) AS total_qty
         FROM order_items
         WHERE order_id = ? AND product_id IS NOT NULL AND department_snapshot = "imitation_gold"
         GROUP BY product_id
         ORDER BY product_id ASC'
    );
    $itemsStmt->execute([$orderId]);
    $rows = $itemsStmt->fetchAll();
    if (empty($rows)) {
        return 0;
    }

    $lockStmt = $pdo->prepare(
        'SELECT id, name, sku, department, stock_qty, availability_status
         FROM products
         WHERE id = ?
         FOR UPDATE'
    );
    $updStmt = $pdo->prepare(
        'UPDATE products
         SET stock_qty = stock_qty + ?,
             availability_status = CASE
                 WHEN availability_status = "out_of_stock" THEN "in_stock"
                 ELSE availability_status
             END
         WHERE id = ? AND department = "imitation_gold"'
    );
    $checkEventStmt = $pdo->prepare('SELECT id FROM inventory_movements WHERE event_key = ? LIMIT 1');

    $restoredLines = 0;

    foreach ($rows as $row) {
        $pid = (int) $row['product_id'];
        $qty = (int) $row['total_qty'];
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }

        $eventKey = "order:{$orderId}:prod:{$pid}:restore:{$cycle}";
        $checkEventStmt->execute([$eventKey]);
        if ($checkEventStmt->fetchColumn()) {
            continue; // Idempotent guard: already restored for this order & cycle
        }

        $lockStmt->execute([$pid]);
        $prod = $lockStmt->fetch();
        if (!$prod || (string) $prod['department'] !== 'imitation_gold') {
            continue;
        }

        $prevStock = (int) $prod['stock_qty'];
        $updStmt->execute([$qty, $pid]);
        if ($updStmt->rowCount() === 1) {
            $newStock = $prevStock + $qty;
            $recorded = recordInventoryMovement($pdo, [
                'product_id'            => $pid,
                'product_name_snapshot' => (string) $prod['name'],
                'sku_snapshot'          => (string) ($prod['sku'] ?? ''),
                'order_id'              => $orderId,
                'movement_type'         => $movementType,
                'quantity_change'       => $qty,
                'previous_stock'        => $prevStock,
                'new_stock'             => $newStock,
                'reason'                => $reason,
                'admin_id'              => $adminId,
                'customer_id'           => $customerId,
                'event_key'             => $eventKey,
            ]);
            if (!$recorded) {
                throw new RuntimeException('Duplicate stock restoration prevented for order #' . $orderId . '.');
            }
            $restoredLines++;
        }
    }

    return $restoredLines;
}

/**
 * Performs an audited manual stock adjustment (add / reduce / set) for an Imitation Jewellery product.
 * Blocks unaudited changes if inventory_movements is missing.
 * Supports optional $idempotencyToken to prevent accidental double-click duplicate adjustments.
 *
 * @return array{ok:bool, duplicate?:bool, error?:string, product_name?:string, sku?:string, previous_stock?:int, new_stock?:int, delta?:int}
 */
function adjustProductStockWithAudit(
    PDO $pdo,
    int $productId,
    string $mode,
    int $amount,
    string $reason,
    int $adminId,
    ?string $idempotencyToken = null
): array {
    if (!isInventoryAuditReady()) {
        return [
            'ok'    => false,
            'error' => getInventoryReadinessWarningMessage(),
        ];
    }

    $reason = mb_substr(trim($reason), 0, 255);
    if ($productId <= 0) {
        return ['ok' => false, 'error' => 'Invalid product selected.'];
    }
    if (!in_array($mode, ['add', 'reduce', 'set'], true)) {
        return ['ok' => false, 'error' => 'Invalid stock adjustment type.'];
    }
    if (($mode === 'add' || $mode === 'reduce') && $amount <= 0) {
        return ['ok' => false, 'error' => 'Adjustment quantity must be a positive whole number.'];
    }
    if ($mode === 'set' && $amount < 0) {
        return ['ok' => false, 'error' => 'Stock quantity cannot be negative.'];
    }
    if (mb_strlen($reason) < 3) {
        return ['ok' => false, 'error' => 'Please enter a brief reason (at least 3 characters) for this stock adjustment.'];
    }

    $eventKey = null;
    if ($idempotencyToken !== null && trim($idempotencyToken) !== '') {
        $cleanTok = preg_replace('/[^a-f0-9]/i', '', trim($idempotencyToken)) ?? '';
        if (strlen($cleanTok) >= 16) {
            $eventKey = 'manual:' . $adminId . ':' . $productId . ':' . strtolower(substr($cleanTok, 0, 64));
        }
    }

    try {
        $pdo->beginTransaction();

        if ($eventKey !== null) {
            $dupChk = $pdo->prepare('SELECT id FROM inventory_movements WHERE event_key = ? LIMIT 1');
            $dupChk->execute([$eventKey]);
            if ($dupChk->fetchColumn()) {
                $pdo->rollBack();
                return [
                    'ok'        => false,
                    'duplicate' => true,
                    'error'     => 'This stock adjustment was already processed. Duplicate submission ignored.',
                ];
            }
        }

        $lock = $pdo->prepare(
            'SELECT id, name, sku, department, stock_qty, availability_status
             FROM products
             WHERE id = ?
             FOR UPDATE'
        );
        $lock->execute([$productId]);
        $prod = $lock->fetch();
        if (!$prod) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Product not found.'];
        }
        if ((string) $prod['department'] !== 'imitation_gold') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Original Gold designs are Made to Order and do not use stock tracking.'];
        }

        $prevStock = max(0, (int) $prod['stock_qty']);
        if ($mode === 'add') {
            $newStock = $prevStock + $amount;
            $movType  = 'manual_add';
        } elseif ($mode === 'reduce') {
            if ($amount > $prevStock) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => "Cannot reduce by {$amount} units: only {$prevStock} unit(s) currently in stock."];
            }
            $newStock = $prevStock - $amount;
            $movType  = 'manual_reduce';
        } else {
            $newStock = $amount;
            $movType  = 'manual_set';
        }

        $delta = $newStock - $prevStock;
        $newAvail = (string) $prod['availability_status'];
        if ($newStock <= 0) {
            $newAvail = 'out_of_stock';
        } elseif ($newAvail === 'out_of_stock') {
            $newAvail = 'in_stock';
        }

        $pdo->prepare('UPDATE products SET stock_qty = ?, availability_status = ? WHERE id = ? AND department = "imitation_gold"')
            ->execute([$newStock, $newAvail, $productId]);

        $recorded = recordInventoryMovement($pdo, [
            'product_id'            => $productId,
            'product_name_snapshot' => (string) $prod['name'],
            'sku_snapshot'          => (string) ($prod['sku'] ?? ''),
            'order_id'              => null,
            'movement_type'         => $movType,
            'quantity_change'       => $delta,
            'previous_stock'        => $prevStock,
            'new_stock'             => $newStock,
            'reason'                => $reason,
            'admin_id'              => $adminId,
            'customer_id'           => null,
            'event_key'             => $eventKey,
        ]);

        if (!$recorded) {
            $pdo->rollBack();
            return [
                'ok'        => false,
                'duplicate' => true,
                'error'     => 'This stock adjustment was already processed. Duplicate submission ignored.',
            ];
        }

        $pdo->commit();

        return [
            'ok'             => true,
            'product_name'   => (string) $prod['name'],
            'sku'            => (string) $prod['sku'],
            'previous_stock' => $prevStock,
            'new_stock'      => $newStock,
            'delta'          => $delta,
        ];
    } catch (InventoryLedgerUnavailableException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Manual stock adjustment failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update inventory right now. Please try again.'];
    }
}

/**
 * InfinityFree-compatible PHP-based expiry sweep for unverified manual Bank/UPI reservations.
 * Never depends on cron. Throttled per session so overhead is negligible.
 * Strictly releases ONLY pending, unverified bank_upi orders whose stock_state = 'deducted'
 * and whose reservation_expires_at has passed.
 * NEVER touches legacy_unverified, paid/verified, confirmed, processing, shipped, delivered, or COD orders.
 */
function releaseExpiredUnverifiedReservations(bool $force = false): int
{
    if (!isInventoryAuditReady()) {
        return 0;
    }

    $expiryHours = (int) getSetting('upi_reservation_expiry_hours', '48');
    if ($expiryHours <= 0) {
        return 0;
    }

    if (!$force) {
        startSecureSession();
        $lastRun = (int) ($_SESSION['_inv_expiry_sweep_at'] ?? 0);
        if (time() - $lastRun < 120) {
            return 0;
        }
        $_SESSION['_inv_expiry_sweep_at'] = time();
    }

    $pdo = getDB();
    $released = 0;

    try {
        $candStmt = $pdo->query(
            "SELECT id
             FROM orders
             WHERE payment_method = 'bank_upi'
               AND order_status = 'pending'
               AND payment_status IN ('pending', 'verification_pending')
               AND stock_state = 'deducted'
               AND reservation_expires_at IS NOT NULL
               AND reservation_expires_at <= NOW()
             ORDER BY id ASC
             LIMIT 10"
        );
        $candidateIds = array_map('intval', $candStmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return 0;
    }

    foreach ($candidateIds as $orderId) {
        try {
            $pdo->beginTransaction();

            $oLock = $pdo->prepare(
                "SELECT id, order_number, order_status, payment_status, payment_method,
                        stock_state, stock_cycle, reservation_expires_at
                 FROM orders
                 WHERE id = ?
                 FOR UPDATE"
            );
            $oLock->execute([$orderId]);
            $ord = $oLock->fetch();

            if (
                !$ord ||
                (string) $ord['payment_method'] !== 'bank_upi' ||
                (string) $ord['order_status'] !== 'pending' ||
                !in_array((string) $ord['payment_status'], ['pending', 'verification_pending'], true) ||
                (string) $ord['stock_state'] !== 'deducted' ||
                empty($ord['reservation_expires_at']) ||
                strtotime((string) $ord['reservation_expires_at']) > time()
            ) {
                $pdo->rollBack();
                continue;
            }

            $cycle = max(1, (int) ($ord['stock_cycle'] ?? 1));
            restoreOrderStockInTransaction(
                $pdo,
                $orderId,
                $cycle,
                'reservation_expired_restore',
                'Unverified Bank/UPI payment reservation expired — stock released automatically'
            );

            $pdo->prepare(
                "UPDATE orders
                 SET order_status = 'cancelled',
                     payment_status = 'failed',
                     stock_state = 'restored',
                     reservation_expires_at = NULL,
                     admin_notes = TRIM(CONCAT(COALESCE(admin_notes, ''), IF(COALESCE(admin_notes, '') = '', '', '\n'), 'Auto-cancelled: unverified Bank/UPI reservation expired.'))
                 WHERE id = ? AND order_status = 'pending' AND stock_state = 'deducted'"
            )->execute([$orderId]);

            $pdo->prepare(
                "UPDATE payments
                 SET verification_status = 'rejected',
                     remarks = COALESCE(remarks, 'Reservation expired before payment verification')
                 WHERE order_id = ? AND verification_status = 'pending'"
            )->execute([$orderId]);

            $pdo->commit();
            $released++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Reservation expiry release failed for order #' . $orderId . ': ' . $e->getMessage());
        }
    }

    return $released;
}
