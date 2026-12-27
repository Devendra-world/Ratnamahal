<?php
/**
 * RatnaMahal Jewellery — Optional Local Database Credentials Template
 *
 * Copy this file to `config/database.local.php` and fill in your InfinityFree
 * MySQL credentials from vPanel -> MySQL Databases. Keeping credentials inside
 * `database.local.php` allows you to overwrite `config/database.php` during
 * future code updates without losing your database connection settings.
 *
 * Alternatively, edit the constants directly inside `config/database.php`.
 */

declare(strict_types=1);

define('DB_HOST', 'sqlXXX.infinityfree.com');      // Example: sql205.infinityfree.com
define('DB_NAME', 'if0_XXXXXXXX_ratnamahal');    // Your InfinityFree Database Name
define('DB_USER', 'if0_XXXXXXXX');               // Your InfinityFree MySQL Username
define('DB_PASS', 'YOUR_DB_PASSWORD_HERE');      // Your InfinityFree MySQL Password
define('DB_CHARSET', 'utf8mb4');
