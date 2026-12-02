<?php

declare(strict_types=1);

/**
 * Q2 (College Academic Community Portal) — Authentication & Authorization Guard
 */

require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if a session belongs to an authenticated user.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']);
}

/**
 * Check if the authenticated user is an administrator.
 */
function is_admin(): bool
{
    return is_logged_in() && (($_SESSION['user_role'] ?? '') === 'admin');
}

/**
 * Check if the authenticated user is a verified student.
 */
function is_student(): bool
{
    return is_logged_in() && (($_SESSION['user_role'] ?? '') === 'student');
}

/**
 * Retrieve current user session payload.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'id'                 => (int) $_SESSION['user_id'],
        'name'               => (string) ($_SESSION['user_name'] ?? 'User'),
        'email'              => (string) ($_SESSION['user_email'] ?? ''),
        'role'               => (string) ($_SESSION['user_role'] ?? 'student'),
        'allowed_student_id' => isset($_SESSION['allowed_student_id']) ? (int) $_SESSION['allowed_student_id'] : null,
        'course'             => (string) ($_SESSION['user_course'] ?? ''),
        'semester'           => (int) ($_SESSION['user_semester'] ?? 0),
    ];
}

/**
 * Enforce authentication for protected student routes.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        flash_set('error', 'Please log in with your college account to view this page.');
        redirect('auth/login.php');
    }
}

/**
 * Enforce student role access.
 */
function require_student(): void
{
    require_login();
    if (!is_student() && !is_admin()) {
        flash_set('error', 'Access restricted to verified college students.');
        redirect('index.php');
    }
}

/**
 * Enforce administrator authentication.
 * Prevents unauthorized students or guests from accessing admin pages.
 */
function require_admin(): void
{
    if (!is_admin()) {
        flash_set('error', 'Administrator credentials required to access this area.');
        redirect('admin/login.php');
    }
}

/**
 * Generate or fetch CSRF token for forms.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output a hidden HTML CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify submitted CSRF token.
 */
function verify_csrf_token(?string $token): bool
{
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Require valid CSRF token on POST requests.
 */
function require_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token((string) $token)) {
            http_response_code(403);
            die('Invalid or expired security token (CSRF). Please go back and refresh the form.');
        }
    }
}

/**
 * Establish authenticated user session.
 */
function login_user(array $user): void
{
    if (!headers_sent()) {
        @session_regenerate_id(true);
    }

    $_SESSION['user_id']            = (int) $user['id'];
    $_SESSION['user_name']          = (string) $user['full_name'];
    $_SESSION['user_email']         = (string) $user['email'];
    $_SESSION['user_role']          = (string) $user['role'];
    $_SESSION['allowed_student_id'] = $user['allowed_student_id'] ? (int) $user['allowed_student_id'] : null;
    $_SESSION['user_course']        = (string) ($user['course'] ?? '');
    $_SESSION['user_semester']      = (int) ($user['semester'] ?? 0);
    
    // Regenerate CSRF token on login
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Destroy current user session.
 */
function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies') && !headers_sent()) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
