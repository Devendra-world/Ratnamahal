<?php
/**
 * RatnaMahal Jewellery — Security, CSRF, No-Cache Headers, Rate Limiting & Upload Validation
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Prevents browser/proxy caching on authenticated or sensitive pages (prevents Back-button exposure).
 */
function sendNoCacheHeaders(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
}

/**
 * Starts a hardened PHP session compatible with HTTPS & HTTP local testing.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent()) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.gc_maxlifetime', '7200');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('RATNAMAHAL_SID');
    session_start();
}

/**
 * Escapes output safely for HTML contexts.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generates or retrieves the session CSRF token.
 */
function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden CSRF input field.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Verifies submitted CSRF token using timing-safe comparison.
 */
function verifyCsrfToken(?string $token = null): bool
{
    startSecureSession();
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !is_string($submitted)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Halts request cleanly on invalid form verification without exposing technical details.
 */
function requireValidCsrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
        $uri       = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $isAdmin   = str_contains($uri, '/admin/');
        $isActions = str_contains($uri, '/actions/');
        $ctaHref   = $isAdmin ? 'login.php' : ($isActions ? '../index.php' : 'index.php');
        renderFriendlyErrorPage(
            403,
            'Session Expired',
            'For your security, please return, refresh the page, and submit your request again.',
            $ctaHref,
            $isAdmin ? 'Return to Admin Console' : 'Return to Boutique'
        );
    }
}

/**
 * Retrieves client IP safely.
 */
function getClientIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/**
 * Returns a short fingerprint of the browser user agent to mitigate session hijacking.
 */
function getUserAgentHash(): string
{
    return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
}

/**
 * Generates a cryptographically random 16-character personal recovery code (RM-XXXX-XXXX-XXXX).
 */
function generateRecoveryCode(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $raw = '';
    for ($i = 0; $i < 12; $i++) {
        $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'RM-' . substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
}

/**
 * Allowed rate-limiting scopes across authentication and sensitive account actions.
 */
function getAllowedRateLimitScopes(): array
{
    return ['customer', 'admin', 'register', 'reset', 'order_link', 'backup_code', 'password_change'];
}

/**
 * Checks brute-force / abuse rate limiting (default max 5 attempts per 15 minutes per IP + scope).
 */
function isLoginRateLimited(string $scope = 'customer', int $maxAttempts = 5, int $windowSeconds = 900): bool
{
    if (!in_array($scope, getAllowedRateLimitScopes(), true)) {
        $scope = 'customer';
    }

    $pdo   = getDB();
    $ip    = getClientIp();
    $usedScope = $scope;
    $row   = false;

    try {
        $stmt = $pdo->prepare(
            'SELECT attempts, last_attempt_at FROM login_attempts WHERE ip_address = ? AND scope = ? LIMIT 1'
        );
        $stmt->execute([$ip, $scope]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        if (!in_array($scope, ['customer', 'admin', 'reset'], true)) {
            $usedScope = 'reset';
            $stmt = $pdo->prepare(
                'SELECT attempts, last_attempt_at FROM login_attempts WHERE ip_address = ? AND scope = ? LIMIT 1'
            );
            $stmt->execute([$ip, $usedScope]);
            $row = $stmt->fetch();
        } else {
            throw $e;
        }
    }

    if (!$row) {
        return false;
    }

    $lastTs = strtotime((string) $row['last_attempt_at']);
    if ($lastTs !== false && (time() - $lastTs) > $windowSeconds) {
        try {
            $del = $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? AND scope = ?');
            $del->execute([$ip, $usedScope]);
        } catch (PDOException $e) {
            // Safe ignore on un-migrated ENUM
        }
        return false;
    }

    return ((int) $row['attempts']) >= max(1, $maxAttempts);
}

/**
 * Records a failed/rate-limited attempt or clears the counter on success.
 */
function recordLoginAttempt(string $scope, bool $success, int $windowSeconds = 900): void
{
    if (!in_array($scope, getAllowedRateLimitScopes(), true)) {
        $scope = 'customer';
    }

    $pdo = getDB();
    $ip  = getClientIp();
    $win = max(60, $windowSeconds);

    $execWrite = static function (string $targetScope) use ($pdo, $ip, $success, $win): void {
        if ($success) {
            $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? AND scope = ?');
            $stmt->execute([$ip, $targetScope]);
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (ip_address, scope, attempts, last_attempt_at)
             VALUES (?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE
               attempts = IF(TIMESTAMPDIFF(SECOND, last_attempt_at, NOW()) > ?, 1, attempts + 1),
               last_attempt_at = NOW()'
        );
        $stmt->execute([$ip, $targetScope, $win]);
    };

    try {
        $execWrite($scope);
    } catch (PDOException $e) {
        if (!in_array($scope, ['customer', 'admin', 'reset'], true)) {
            $execWrite('reset');
        } else {
            throw $e;
        }
    }
}

/**
 * Sets a one-time flash message.
 */
function setFlash(string $type, string $message): void
{
    startSecureSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieves and clears flash message.
 */
function getFlash(): ?array
{
    startSecureSession();
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Safely validates and stores an uploaded image file.
 * Checks PHP upload error, max size, extension allowlist, finfo MIME type, and getimagesize().
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function handleSecureImageUpload(array $file, string $subFolder = 'products'): array
{
    $allowedSubFolders = ['products', 'categories', 'banners'];
    if (!in_array($subFolder, $allowedSubFolders, true)) {
        return ['ok' => false, 'error' => 'Invalid upload destination.'];
    }

    $errCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'Image exceeds the server upload size limit (max 3 MB).'];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed or no file was selected.'];
    }

    if (($file['size'] ?? 0) <= 0 || $file['size'] > UPLOAD_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Image exceeds the 3 MB maximum file size.'];
    }

    $tmpPath = $file['tmp_name'];
    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid upload source.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, and WebP images are permitted.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmpPath);
    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeToExt[$mime])) {
        return ['ok' => false, 'error' => 'Uploaded file content does not match a valid image format.'];
    }

    $imageInfo = @getimagesize($tmpPath);
    if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
        return ['ok' => false, 'error' => 'Corrupted or non-image file rejected.'];
    }

    $safeExt      = strtolower($mimeToExt[$mime]);
    $safeFilename = strtolower(bin2hex(random_bytes(16))) . '.' . $safeExt;
    $targetDir    = __DIR__ . '/../uploads/' . $subFolder;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Server upload folder (uploads/' . $subFolder . ') could not be created. Check folder permissions (0755).'];
    }
    if (!is_writable($targetDir)) {
        return ['ok' => false, 'error' => 'Server upload folder (uploads/' . $subFolder . ') is not writable by PHP. Check directory permissions.'];
    }

    // Atomic upload placement: move to hidden staging file, verify integrity & size, then rename
    $stagingPath = $targetDir . '/.uploading_' . $safeFilename;
    $destPath    = $targetDir . '/' . $safeFilename;
    if (!move_uploaded_file($tmpPath, $stagingPath)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded image to server disk.'];
    }

    clearstatcache(true, $stagingPath);
    $writtenSize = @filesize($stagingPath);
    if (!is_file($stagingPath) || !is_readable($stagingPath) || $writtenSize === false || $writtenSize <= 0) {
        @unlink($stagingPath);
        return ['ok' => false, 'error' => 'Uploaded image file was empty or unreadable after transfer. Check hosting disk quota.'];
    }

    if (!@rename($stagingPath, $destPath)) {
        if (!@copy($stagingPath, $destPath)) {
            @unlink($stagingPath);
            return ['ok' => false, 'error' => 'Failed to finalize uploaded image atomically on server disk.'];
        }
        @unlink($stagingPath);
    }

    @chmod($destPath, 0644);
    clearstatcache(true, $destPath);
    $finalSize = @filesize($destPath);
    $finalHash = (is_file($destPath) && is_readable($destPath) && $finalSize !== false && $finalSize > 0)
        ? @hash_file('sha256', $destPath)
        : false;
    if (!is_string($finalHash) || strlen($finalHash) !== 64) {
        @unlink($destPath);
        return ['ok' => false, 'error' => 'Uploaded image could not be verified on disk after saving. Please retry.'];
    }

    return [
        'ok'   => true,
        'path' => 'uploads/' . $subFolder . '/' . $safeFilename,
        'hash' => $finalHash,
        'size' => (int) $finalSize,
    ];
}

/**
 * Safely validates and stores an already-extracted temporary image file (e.g. from a ZIP archive).
 * Applies identical extension, size, finfo MIME, getimagesize(), randomized lowercase filename,
 * atomic staging-then-rename, and post-save disk verification.
 *
 * @return array{ok:bool, path?:string, hash?:string, size?:int, error?:string}
 */
function handleSecureExtractedImageFile(string $tempFilePath, string $originalName, string $subFolder = 'products'): array
{
    $allowedSubFolders = ['products', 'categories', 'banners'];
    if (!in_array($subFolder, $allowedSubFolders, true)) {
        return ['ok' => false, 'error' => 'Invalid upload destination.'];
    }
    if (!is_file($tempFilePath) || !is_readable($tempFilePath)) {
        return ['ok' => false, 'error' => 'Extracted file could not be read.'];
    }

    $size = (int) (@filesize($tempFilePath) ?: 0);
    if ($size <= 0 || $size > UPLOAD_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Image exceeds the 3 MB maximum file size or is empty.'];
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Only JPG, JPEG, PNG, and WebP images are permitted.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tempFilePath);
    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeToExt[$mime])) {
        return ['ok' => false, 'error' => 'File content does not match a valid image format.'];
    }

    $imageInfo = @getimagesize($tempFilePath);
    if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
        return ['ok' => false, 'error' => 'Corrupted or non-image file rejected.'];
    }

    $safeExt      = strtolower($mimeToExt[$mime]);
    $safeFilename = strtolower(bin2hex(random_bytes(16))) . '.' . $safeExt;
    $targetDir    = __DIR__ . '/../uploads/' . $subFolder;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Server upload folder (uploads/' . $subFolder . ') could not be created.'];
    }
    if (!is_writable($targetDir)) {
        return ['ok' => false, 'error' => 'Server upload folder (uploads/' . $subFolder . ') is not writable by PHP.'];
    }

    $stagingPath = $targetDir . '/.extract_' . $safeFilename;
    $destPath    = $targetDir . '/' . $safeFilename;
    if (!@rename($tempFilePath, $stagingPath)) {
        if (!@copy($tempFilePath, $stagingPath)) {
            return ['ok' => false, 'error' => 'Failed to save validated image to server disk.'];
        }
        @unlink($tempFilePath);
    }

    clearstatcache(true, $stagingPath);
    $writtenSize = @filesize($stagingPath);
    if (!is_file($stagingPath) || !is_readable($stagingPath) || $writtenSize === false || $writtenSize <= 0) {
        @unlink($stagingPath);
        return ['ok' => false, 'error' => 'Extracted image was empty or unreadable after saving.'];
    }

    if (!@rename($stagingPath, $destPath)) {
        @unlink($stagingPath);
        return ['ok' => false, 'error' => 'Failed to finalize extracted image atomically.'];
    }

    @chmod($destPath, 0644);
    clearstatcache(true, $destPath);
    $finalSize = @filesize($destPath);
    $finalHash = (is_file($destPath) && is_readable($destPath) && $finalSize !== false && $finalSize > 0)
        ? @hash_file('sha256', $destPath)
        : false;
    if (!is_string($finalHash) || strlen($finalHash) !== 64) {
        @unlink($destPath);
        return ['ok' => false, 'error' => 'Extracted image could not be verified on disk after saving.'];
    }

    return [
        'ok'   => true,
        'path' => 'uploads/' . $subFolder . '/' . $safeFilename,
        'hash' => $finalHash,
        'size' => (int) $finalSize,
    ];
}

/**
 * Safely validates and stores an uploaded product showcase video (MP4, WebM, MOV).
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function handleSecureVideoUpload(array $file): array
{
    $errCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'Video exceeds the server upload size limit. Please upload a shorter or compressed clip.'];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Video upload failed or no file was selected.'];
    }

    $maxBytes = defined('VIDEO_UPLOAD_MAX_BYTES') ? (int) VIDEO_UPLOAD_MAX_BYTES : (25 * 1024 * 1024);
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'Video exceeds the 25 MB maximum file size.'];
    }

    $tmpPath = $file['tmp_name'];
    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid video upload source.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['mp4', 'webm', 'mov'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Only MP4, WebM, and MOV videos are permitted.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmpPath);
    $mimeToExt = [
        'video/mp4'       => 'mp4',
        'video/webm'      => 'webm',
        'video/quicktime' => 'mov',
    ];
    if (!isset($mimeToExt[$mime])) {
        return ['ok' => false, 'error' => 'Uploaded file content does not match a valid video format.'];
    }

    $safeExt      = $mimeToExt[$mime];
    $safeFilename = bin2hex(random_bytes(16)) . '.' . $safeExt;
    $targetDir    = __DIR__ . '/../uploads/videos';
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Server video upload folder is not writable.'];
    }

    $destPath = $targetDir . '/' . $safeFilename;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded video.'];
    }
    @chmod($destPath, 0644);

    return [
        'ok'   => true,
        'path' => 'uploads/videos/' . $safeFilename,
    ];
}
