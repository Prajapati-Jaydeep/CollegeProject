<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

function is_platform_admin(): bool
{
    return is_numeric($_SESSION['platform_user_id'] ?? null)
        && ($_SESSION['platform_role'] ?? '') === 'PLATFORM_SUPER_ADMIN';
}

function require_platform_admin(): void
{
    if (!is_platform_admin()) {
        flash_set('error', 'Platform Super Admin authentication required.');
        redirect('platform/login.php');
    }
}

function platform_login(array $user): void
{
    if (!headers_sent()) {
        @session_regenerate_id(true);
    }
    $_SESSION['platform_user_id'] = (int) $user['id'];
    $_SESSION['platform_user_name'] = (string) $user['name'];
    $_SESSION['platform_role'] = 'PLATFORM_SUPER_ADMIN';
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
