<?php

declare(strict_types=1);

/**
 * Q2 (College Academic Community Portal) — Core Utility Functions
 */

if (session_status() === PHP_SESSION_NONE) {
    $savePath = session_save_path();
    if ($savePath !== '' && !@is_writable($savePath)) {
        @session_save_path(sys_get_temp_dir());
    }
    @session_start();
}

/**
 * Escape HTML output safely.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Determine the web root URL for CQ2 dynamically.
 * Works whether project is installed at http://localhost/CQ2/ or http://localhost/CQ2/CQ2/
 */
function app_base_url(): string
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    
    // Find the marker folder 'CQ2'
    if (preg_match('#^(/.*?CQ2(?:/CQ2)?)(?:/.*)?$#i', $scriptName, $matches)) {
        $baseUrl = rtrim($matches[1], '/') . '/';
    } else {
        $dir = dirname($scriptName);
        $baseUrl = ($dir === '/' || $dir === '\\') ? '/' : rtrim($dir, '/') . '/';
    }

    return $baseUrl;
}

/**
 * Resolve an internal application link or asset URL.
 */
function path_to(string $path): string
{
    global $basePath;
    if (isset($basePath) && $basePath !== '') {
        return rtrim($basePath, '/') . '/' . ltrim($path, '/');
    }
    return app_base_url() . ltrim($path, '/');
}

/**
 * Perform safe HTTP redirect.
 */
function redirect(string $path): void
{
    $target = (preg_match('#^https?://#i', $path) || str_starts_with($path, '/')) 
        ? $path 
        : path_to($path);

    header("Location: {$target}");
    exit;
}

/**
 * Store a flash message in session.
 */
function flash_set(string $type, string $message): void
{
    if (!isset($_SESSION['cq2_flash'])) {
        $_SESSION['cq2_flash'] = [];
    }
    $_SESSION['cq2_flash'][$type] = $message;
}

/**
 * Retrieve and clear a flash message.
 */
function flash_get(string $type): ?string
{
    if (isset($_SESSION['cq2_flash'][$type])) {
        $msg = $_SESSION['cq2_flash'][$type];
        unset($_SESSION['cq2_flash'][$type]);
        return $msg;
    }
    return null;
}

/**
 * Render all available flash alert banners.
 */
function flash_render(): string
{
    $html = '';
    if (isset($_SESSION['cq2_flash']) && is_array($_SESSION['cq2_flash'])) {
        foreach ($_SESSION['cq2_flash'] as $type => $msg) {
            $class = match($type) {
                'success' => 'alert-success',
                'error'   => 'alert-error',
                'warning' => 'alert-warning',
                default   => 'alert-info'
            };
            $icon = match($type) {
                'success' => '✓',
                'error'   => '✕',
                'warning' => '!',
                default   => 'ℹ'
            };
            $html .= '<div class="alert-banner ' . $class . '" role="alert">';
            $html .= '<span class="alert-icon">' . $icon . '</span>';
            $html .= '<span class="alert-text">' . e($msg) . '</span>';
            $html .= '</div>';
        }
        unset($_SESSION['cq2_flash']);
    }
    return $html;
}

/**
 * Return human-friendly time elapsed.
 */
function time_ago(string $datetime): string
{
    try {
        $timestamp = strtotime($datetime);
        if (!$timestamp) return $datetime;

        $diff = time() - $timestamp;

        if ($diff < 60) {
            return 'Just now';
        } elseif ($diff < 3600) {
            $mins = max(1, (int) floor($diff / 60));
            return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 86400) {
            $hours = (int) floor($diff / 3600);
            return $hours . ' hr' . ($hours > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 604800) {
            $days = (int) floor($diff / 86400);
            return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
        } else {
            return date('M j, Y', $timestamp);
        }
    } catch (Throwable) {
        return $datetime;
    }
}

/**
 * Extract 1-2 initials for user avatar badge.
 */
function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || empty($parts[0])) {
        return 'U';
    }
    $initials = mb_substr($parts[0], 0, 1);
    if (isset($parts[1]) && !empty($parts[1])) {
        $initials .= mb_substr($parts[1], 0, 1);
    }
    return mb_strtoupper($initials);
}

/**
 * Generate a consistent pastel avatar background from name.
 */
function avatar_bg(string $name): string
{
    $colors = ['#2E69FF', '#7C3AED', '#059669', '#D97706', '#DB2777', '#0891B2', '#4F46E5', '#DC2626'];
    $index = abs(crc32($name)) % count($colors);
    return $colors[$index];
}

/**
 * Clean string truncation for excerpts.
 */
function truncate(string $text, int $limit = 150): string
{
    $plain = strip_tags($text);
    if (mb_strlen($plain) <= $limit) {
        return $plain;
    }
    return mb_substr($plain, 0, $limit) . '...';
}

/**
 * Generate clean URL-friendly slug.
 */
function slugify(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'n-a' : $text;
}
