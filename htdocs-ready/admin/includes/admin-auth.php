<?php
/**
 * Centralized Admin Authorization Gate
 * Must be required at the very top of EVERY admin page before DB queries or HTML output.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

// Optionally specify $requiredRoles before including this file; defaults to all admin roles.
$rolesToCheck = $requiredRoles ?? ['super_admin', 'manager', 'editor'];
$admin = requireAdminLogin($rolesToCheck, 'login.php');
