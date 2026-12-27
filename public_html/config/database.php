<?php
/**
 * RatnaMahal Jewellery — Database, Environment & Production Error Handling
 * Compatible with InfinityFree Shared Hosting (PHP 8.2 + MySQL/MariaDB)
 */

declare(strict_types=1);

// Buffer output so redirects, session regeneration, and friendly error pages never suffer partial output leaks
if (PHP_SAPI !== 'cli' && ob_get_level() === 0) {
    ob_start();
}

// Production mode: hide all PHP errors, warnings, notices, and SQL exceptions from visitors
define('APP_ENV', 'production'); // Switch to 'development' only during private local debugging
ini_set('log_errors', '1');

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// ---------------------------------------------------------------------------
// InfinityFree Database Credentials
// Update these 4 values from your InfinityFree Control Panel -> MySQL Databases
// (Or place overrides in config/database.local.php so upgrades never overwrite them.)
// ---------------------------------------------------------------------------
if (is_file(__DIR__ . '/database.local.php')) {
    require_once __DIR__ . '/database.local.php';
}

if (!defined('DB_HOST')) {
    define('DB_HOST', 'sqlXXX.infinityfree.com'); // InfinityFree MySQL Hostname (e.g., sql205.infinityfree.com)
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'if0_XXXXXXXX_ratnamahal'); // InfinityFree Database Name
}
if (!defined('DB_USER')) {
    define('DB_USER', 'if0_XXXXXXXX');            // InfinityFree MySQL Username
}
if (!defined('DB_PASS')) {
    define('DB_PASS', 'YOUR_DB_PASSWORD_HERE');   // InfinityFree vPanel / MySQL Password
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

// Optional canonical base URL override (recommended to configure in Admin -> Site Settings
// or inside config/database.local.php for custom domains / subdirectory installs).
if (!defined('SITE_BASE_URL')) {
    define('SITE_BASE_URL', '');
}
// Trusted fixed fallback canonical domain used ONLY if both site_settings.site_url and SITE_BASE_URL
// are unset/invalid. Never trusts arbitrary HTTP_HOST or X-Forwarded-Host headers.
if (!defined('SITE_FALLBACK_URL')) {
    define('SITE_FALLBACK_URL', 'https://ratnamahal.site.je');
}
define('UPLOAD_MAX_BYTES', 3 * 1024 * 1024); // 3 MB limit per image
define('VIDEO_UPLOAD_MAX_BYTES', 25 * 1024 * 1024); // 25 MB limit per video

/**
 * Renders a styled luxury error page without exposing paths, SQL, stack traces, or internal error codes.
 */
function renderFriendlyErrorPage(
    int $statusCode,
    string $heading,
    string $message,
    string $ctaHref = 'index.php',
    string $ctaLabel = 'Return to Boutique'
): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $safeHeading  = htmlspecialchars($heading, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeMessage  = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCtaHref  = htmlspecialchars($ctaHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCtaLabel = htmlspecialchars($ctaLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeHeading} — RatnaMahal</title>
  <style>
    body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:#FAF7F2; color:#231410; font-family:'Plus Jakarta Sans',system-ui,-apple-system,sans-serif; }
    .card { max-width:520px; width:100%; background:#FFFDF9; border:1px solid #C89B3C; border-radius:10px; padding:36px 32px; text-align:center; box-shadow:0 12px 32px rgba(35,20,16,0.08); }
    .brand { font-family:'Cormorant Garamond',Georgia,serif; font-size:28px; font-weight:700; color:#4A0E1B; margin-bottom:14px; letter-spacing:0.03em; }
    h1 { font-family:'Cormorant Garamond',Georgia,serif; font-size:30px; margin:0 0 10px; color:#231410; }
    p { font-size:15px; line-height:1.6; color:#4A3E39; margin:0 0 24px; }
    .btn { display:inline-block; background:#4A0E1B; color:#FFFDF9; text-decoration:none; padding:11px 22px; border-radius:6px; font-size:14px; font-weight:600; }
    .btn:hover { background:#320811; }
  </style>
</head>
<body>
  <div class="card">
    <div class="brand">RatnaMahal</div>
    <h1>{$safeHeading}</h1>
    <p>{$safeMessage}</p>
    <a href="{$safeCtaHref}" class="btn">{$safeCtaLabel}</a>
  </div>
</body>
</html>
HTML;
    exit;
}

if (APP_ENV === 'production' && PHP_SAPI !== 'cli') {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        error_log(sprintf('[RatnaMahal PHP Notice/Warning] %s in %s:%d', $message, $file, $line));
        return true;
    });

    set_exception_handler(static function (Throwable $e): void {
        error_log(sprintf('[RatnaMahal Uncaught Exception] %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
        $isDbIssue = $e instanceof PDOException;
        $uri       = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $isAdmin   = str_contains($uri, '/admin/');
        $isActions = str_contains($uri, '/actions/');
        $ctaHref   = $isAdmin ? 'index.php' : ($isActions ? '../index.php' : 'index.php');
        $ctaLabel  = $isAdmin ? 'Return to Console' : 'Return to Boutique';

        if ($isDbIssue) {
            renderFriendlyErrorPage(
                503,
                'Boutique Temporarily Unavailable',
                'Our jewellery boutique is temporarily unavailable. Please try again shortly.',
                $ctaHref,
                $ctaLabel
            );
        }

        renderFriendlyErrorPage(
            500,
            'Something Went Wrong',
            'Something went wrong. Please try again.',
            $ctaHref,
            $ctaLabel
        );
    });

    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            error_log(sprintf('[RatnaMahal Fatal Error] %s in %s:%d', $err['message'], $err['file'], $err['line']));
            $uri       = (string) ($_SERVER['REQUEST_URI'] ?? '');
            $isAdmin   = str_contains($uri, '/admin/');
            $isActions = str_contains($uri, '/actions/');
            $ctaHref   = $isAdmin ? 'index.php' : ($isActions ? '../index.php' : 'index.php');
            renderFriendlyErrorPage(
                500,
                'Something Went Wrong',
                'Something went wrong. Please try again.',
                $ctaHref,
                $isAdmin ? 'Return to Console' : 'Return to Boutique'
            );
        }
    });
}

/**
 * Returns a singleton PDO instance using strict prepared statements.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (
        DB_HOST === '' ||
        DB_NAME === '' ||
        DB_USER === '' ||
        DB_HOST === 'sqlXXX.infinityfree.com' ||
        DB_NAME === 'if0_XXXXXXXX_ratnamahal' ||
        DB_PASS === 'YOUR_DB_PASSWORD_HERE'
    ) {
        error_log('Database configuration incomplete in config/database.php.');
        renderFriendlyErrorPage(
            503,
            'Boutique Temporarily Unavailable',
            'Our jewellery boutique is temporarily unavailable. Please try again shortly.'
        );
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
        $options[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        renderFriendlyErrorPage(
            503,
            'Boutique Temporarily Unavailable',
            'Our jewellery boutique is temporarily unavailable. Please try again shortly.'
        );
    }
}
