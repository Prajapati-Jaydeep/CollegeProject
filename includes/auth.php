<?php

declare(strict_types=1);

/**
 * Q2 (College Academic Community Portal) — Authentication & Authorization Guard
 */

require_once __DIR__ . '/functions.php';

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
    return is_logged_in()
        && in_array(($_SESSION['user_role'] ?? ''), ['admin','COLLEGE_ADMIN'], true);
}

function is_college_head(): bool
{
    return is_logged_in()
        && in_array(($_SESSION['user_role'] ?? ''), ['college_head','COLLEGE_HEAD_ADMIN','COLLEGE_HEAD'], true);
}

/**
 * Check if the authenticated user is a verified student.
 */
function is_student(): bool
{
    return is_logged_in() && (($_SESSION['user_role'] ?? '') === 'student');
}

/**
 * Check if the authenticated user is a faculty member.
 */
function is_faculty(): bool
{
    return is_logged_in() && (($_SESSION['user_role'] ?? '') === 'faculty');
}

/**
 * Resolve linked faculty profile ID for the current logged-in user (faculty or admin-faculty).
 */
function current_faculty_id(?PDO $pdo = null): ?int
{
    if (!is_logged_in()) {
        return null;
    }
    if (isset($_SESSION['faculty_id']) && is_numeric($_SESSION['faculty_id']) && (int) $_SESSION['faculty_id'] > 0) {
        return (int) $_SESSION['faculty_id'];
    }
    if ($pdo === null) {
        require_once __DIR__ . '/../config/database.php';
        $pdo = db();
    }
    try {
        $stmt = $pdo->prepare('SELECT id FROM faculty WHERE user_id = :uid AND status = "ACTIVE" LIMIT 1');
        $stmt->execute(['uid' => (int) $_SESSION['user_id']]);
        $fid = (int) $stmt->fetchColumn();
        if ($fid > 0) {
            $_SESSION['faculty_id'] = $fid;
            return $fid;
        }
    } catch (Throwable) {}
    return null;
}

/**
 * Enforce faculty role access (admins who also have a faculty profile or faculty users).
 */
function require_faculty(): void
{
    require_login();
    if (!is_faculty() && !is_admin()) {
        flash_set('error', 'Faculty credentials required to access this area.');
        redirect('auth/login.php');
    }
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
        'avatar'             => !empty($_SESSION['user_avatar']) ? (string) $_SESSION['user_avatar'] : null,
        'phone'              => !empty($_SESSION['user_phone']) ? (string) $_SESSION['user_phone'] : null,
        'bio'                => !empty($_SESSION['user_bio']) ? (string) $_SESSION['user_bio'] : null,
        'allowed_student_id' => isset($_SESSION['allowed_student_id']) ? (int) $_SESSION['allowed_student_id'] : null,
        'course'             => (string) ($_SESSION['user_course'] ?? ''),
        'semester'           => (int) ($_SESSION['user_semester'] ?? 0),
        'department'         => (string) ($_SESSION['user_department'] ?? ''),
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

    require_tenant_context();
}

function require_tenant_context(): void
{
    $role = strtolower((string) ($_SESSION['user_role'] ?? ''));
    if (!in_array($role, ['student', 'admin', 'college_admin', 'college_head', 'college_head_admin', 'faculty'], true)) {
        return;
    }

    $collegeId = filter_var(
        $_SESSION['college_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($collegeId !== false) {
        require_once __DIR__ . '/../config/database.php';
        require_once __DIR__ . '/tenant.php';
        try {
            tenant_db_for_college_id($collegeId);
            return;
        } catch (RuntimeException $e) {
            error_log('CQ2 authenticated tenant association is unavailable: ' . $e->getMessage());
        }
    }

    if ($collegeId === false) {
        error_log('CQ2 authenticated tenant user is missing a college association.');
    }
    http_response_code(403);
    $logoutUrl = e(path_to('auth/logout.php'));
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>College association unavailable</title>'
        . '<main><h1>College association unavailable</h1>'
        . '<p>Your account is not linked to an active college tenant. Sign out and use your college portal, or contact the platform administrator.</p>'
        . '<a href="' . $logoutUrl . '">Sign out</a></main></html>';
    exit;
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

    require_tenant_context();
}

function require_college_head(): void
{
    require_login();
    if (!is_college_head()) {
        flash_set('error', 'College Head credentials required to access this area.');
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
    $_SESSION['user_avatar']        = !empty($user['avatar']) ? (string) $user['avatar'] : null;
    $_SESSION['user_phone']         = !empty($user['phone']) ? (string) $user['phone'] : null;
    $_SESSION['user_bio']           = !empty($user['bio']) ? (string) $user['bio'] : null;
    $_SESSION['allowed_student_id'] = $user['allowed_student_id'] ? (int) $user['allowed_student_id'] : null;
    $_SESSION['user_course']        = (string) ($user['course'] ?? '');
    $_SESSION['user_semester']      = (int) ($user['semester'] ?? 0);
    $_SESSION['user_department']    = !empty($user['department']) ? (string) $user['department'] : '';
    $collegeId = filter_var($user['college_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($collegeId !== false) {
        $_SESSION['college_id'] = $collegeId;
    } else {
        unset($_SESSION['college_id']);
    }
    
    // Regenerate CSRF token on login
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Re-sync the active session data from the database.
 */
function refresh_user_session(int $userId): void
{
    require_once __DIR__ . '/../config/database.php';
    try {
        $pdo = db();
        $hasPhone = false;
        try {
            $colCheck = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'phone'");
            $hasPhone = ($colCheck && $colCheck->fetch() !== false);
        } catch (Throwable) {}

        $phoneSelect = $hasPhone ? 'u.phone' : 'NULL as phone';
        $stmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.role, u.avatar, {$phoneSelect}, u.allowed_student_id,
                    s.course, s.semester, u.bio, u.designation, u.department, u.expertise
             FROM users u
             LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
             WHERE u.id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if ($row) {
            $_SESSION['user_name']   = (string) $row['full_name'];
            $_SESSION['user_email']  = (string) $row['email'];
            $_SESSION['user_role']   = (string) $row['role'];
            $_SESSION['user_avatar'] = !empty($row['avatar']) ? (string) $row['avatar'] : null;
            $_SESSION['user_phone']  = !empty($row['phone']) ? (string) $row['phone'] : null;
            $_SESSION['user_bio']    = !empty($row['bio']) ? (string) $row['bio'] : null;
            $_SESSION['user_department'] = (string) ($row['department'] ?? '');
            if (!empty($row['course'])) {
                $_SESSION['user_course'] = (string) $row['course'];
            }
            if (!empty($row['semester'])) {
                $_SESSION['user_semester'] = (int) $row['semester'];
            }
        }
    } catch (Throwable $e) {
        // Silently continue if DB temporarily unavailable
    }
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
