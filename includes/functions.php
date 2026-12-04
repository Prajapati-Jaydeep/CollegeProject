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

    if (
        ini_set('session.use_only_cookies', '1') === false
        || ini_set('session.use_strict_mode', '1') === false
        || ini_set('session.use_trans_sid', '0') === false
    ) {
        throw new RuntimeException('Unable to enforce secure application session settings.');
    }
    $secureSessionCookie = !empty($_SERVER['HTTPS'])
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    if (!session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureSessionCookie,
        'httponly' => true,
        'samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Unable to configure secure session cookies.');
    }
    if (!session_start()) {
        throw new RuntimeException('Unable to start the application session.');
    }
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

/**
 * Render user avatar (image if uploaded and exists, otherwise colorful initials badge).
 */
function render_avatar(?string $avatar, string $name, int $size = 36, string $extraClass = ''): string
{
    $nameSafe = e($name);
    if (!empty($avatar)) {
        $baseDir = dirname(__DIR__);
        $fullPath = $baseDir . '/' . ltrim(str_replace('\\', '/', $avatar), '/');
        if (file_exists($fullPath)) {
            $webSrc = path_to($avatar);
            $mtime = @filemtime($fullPath);
            if ($mtime !== false) {
                $webSrc .= (str_contains($webSrc, '?') ? '&' : '?') . 'v=' . $mtime;
            }
            return sprintf(
                '<img src="%s" alt="%s" class="avatar-img %s" style="width:%dpx;height:%dpx;border-radius:50%%;object-fit:cover;display:inline-block;vertical-align:middle;">',
                e($webSrc),
                $nameSafe,
                e($extraClass),
                $size,
                $size
            );
        }
    }

    $bg = avatar_bg($name);
    $initials = user_initials($name);
    $fontSize = (int) max(10, floor($size * 0.38));
    return sprintf(
        '<span class="avatar-badge %s" style="width:%dpx;height:%dpx;font-size:%dpx;background:%s;display:inline-flex;align-items:center;justify-content:center;border-radius:50%%;color:#fff;font-weight:700;vertical-align:middle;" aria-hidden="true">%s</span>',
        e($extraClass),
        $size,
        $size,
        $fontSize,
        $bg,
        e($initials)
    );
}

/**
 * Handle secure avatar image upload.
 * Returns relative path (e.g. 'uploads/avatars/avatar_1_abc.png') or throws Exception.
 */
function save_uploaded_avatar(array $file, int $userId): string
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('Invalid upload parameters.');
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new RuntimeException('Uploaded image exceeds the 2MB size limit.');
        case UPLOAD_ERR_NO_FILE:
            throw new RuntimeException('No file was uploaded.');
        default:
            throw new RuntimeException('An error occurred during image upload.');
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('Avatar image file must be under 2MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMimes[$mime])) {
        throw new RuntimeException('Invalid image format. Only JPG, PNG, and WebP are permitted.');
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false) {
        throw new RuntimeException('Uploaded file is not a valid image.');
    }

    $ext = $allowedMimes[$mime];
    $uploadDir = dirname(__DIR__) . '/uploads/avatars';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $fileName = sprintf('avatar_%d_%s.%s', $userId, bin2hex(random_bytes(8)), $ext);
    $destPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        throw new RuntimeException('Failed to save uploaded image.');
    }

    return 'uploads/avatars/' . $fileName;
}

/**
 * Safely delete an existing avatar file from disk.
 */
function delete_avatar_file(?string $relativePath): void
{
    if (empty($relativePath)) {
        return;
    }

    $clean = str_replace(['..', '\\'], ['', '/'], $relativePath);
    if (!str_starts_with($clean, 'uploads/avatars/')) {
        return;
    }

    $fullPath = dirname(__DIR__) . '/' . $clean;
    if (file_exists($fullPath) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}
