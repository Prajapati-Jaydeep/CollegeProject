<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/local_debug.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/../includes/tenant.php';
require_once __DIR__ . '/../includes/captcha.php';

function admin_login_diagnostic(string $reason): void
{
    error_log('CQ2 admin login diagnostic: ' . $reason);
}

function normalize_admin_role(string $role): ?string
{
    $normalized = strtolower(trim($role));
    return match ($normalized) {
        'college_head', 'college_head_admin' => 'college_head',
        'admin', 'college_admin' => 'admin',
        default => null,
    };
}

if (is_admin()) {
    require_tenant_context();
    redirect('admin/dashboard.php');
}
if (is_college_head()) {
    require_tenant_context();
    redirect('college-head/dashboard.php');
}

$loginError = '';
$debugReason = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!captcha_verify('admin_login', (string) ($_POST['captcha'] ?? ''))) {
        $loginError = 'The security code is incorrect or expired. Refresh the code and try again.';
        $debugReason = 'captcha_failed';
    } elseif ($email === '' || $password === '') {
        $loginError = 'Please enter both your administrator email and password.';
        $debugReason = 'empty_credentials';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Please enter a valid administrator email address.';
        $debugReason = 'invalid_email_format';
    } else {
        try {
            $email = strtolower(trim($email));

            $applicationStmt = platform_db()->prepare(
                'SELECT c.id AS college_id, c.registration_status, c.activation_status,
                        a.full_name, a.official_email, a.password_hash, a.verification_status
                 FROM college_admin_applications a
                 JOIN colleges c ON c.id = a.college_id
                 WHERE LOWER(TRIM(a.official_email)) = :email
                 LIMIT 1'
            );
            $applicationStmt->execute(['email' => $email]);
            $platformApplication = $applicationStmt->fetch() ?: null;

            if ($platformApplication) {
                if (!password_verify($password, (string) ($platformApplication['password_hash'] ?? ''))) {
                    $debugReason = 'platform_app_password_mismatch';
                    admin_login_diagnostic($debugReason);
                    $loginError = 'Invalid administrator credentials. Access has been logged.';
                } elseif ($platformApplication['registration_status'] === 'PENDING_APPROVAL') {
                    $loginError = 'Your college registration is still pending platform approval.';
                    $debugReason = 'college_pending_approval';
                } elseif ($platformApplication['registration_status'] === 'PROVISIONING_FAILED') {
                    $loginError = 'Your college is approved but database provisioning failed. Please contact the platform administrator.';
                    $debugReason = 'college_provisioning_failed';
                } elseif ($platformApplication['registration_status'] === 'REJECTED') {
                    $loginError = 'Your college registration was rejected. Please contact the platform administrator.';
                    $debugReason = 'college_rejected';
                } elseif ($platformApplication['activation_status'] === 'SUSPENDED') {
                    $loginError = 'This college is currently suspended.';
                    $debugReason = 'college_suspended';
                } elseif (
                    $platformApplication['registration_status'] !== 'APPROVED'
                    || $platformApplication['activation_status'] !== 'ACTIVE'
                ) {
                    $loginError = 'Your college is not active yet. Please complete platform approval and provisioning.';
                    $debugReason = 'college_not_active';
                } else {
                    $collegeId = (int) $platformApplication['college_id'];
                    $tenantPdo = tenant_db_for_college_id($collegeId);
                    $tenantStmt = $tenantPdo->prepare(
                        'SELECT id, full_name, email, password_hash, role, avatar, phone, bio, department, is_active
                         FROM users
                         WHERE LOWER(TRIM(email)) = :email
                         LIMIT 1'
                    );
                    $tenantStmt->execute(['email' => $email]);
                    $tenantUser = $tenantStmt->fetch();

                    if (!$tenantUser) {
                        $debugReason = 'tenant_user_not_found';
                        admin_login_diagnostic($debugReason);
                        $loginError = 'Your college account was not found after provisioning.';
                    } elseif (!password_verify($password, (string) $tenantUser['password_hash'])) {
                        $debugReason = 'tenant_password_mismatch';
                        admin_login_diagnostic($debugReason);
                        $loginError = 'Invalid administrator credentials. Access has been logged.';
                    } elseif (!(bool) $tenantUser['is_active']) {
                        $debugReason = 'tenant_inactive_account';
                        admin_login_diagnostic($debugReason);
                        $loginError = 'This administrator account is disabled.';
                    } else {
                        $sessionRole = normalize_admin_role((string) $tenantUser['role']);
                        if ($sessionRole === null) {
                            $debugReason = 'tenant_role_rejected:' . (string) $tenantUser['role'];
                            admin_login_diagnostic($debugReason);
                            $loginError = 'Access denied: This account does not possess administrator privileges.';
                        } else {
                            login_user([
                                'id' => (int) $tenantUser['id'],
                                'full_name' => (string) $tenantUser['full_name'],
                                'email' => (string) $tenantUser['email'],
                                'role' => $sessionRole,
                                'avatar' => $tenantUser['avatar'] ? (string) $tenantUser['avatar'] : null,
                                'phone' => $tenantUser['phone'] ? (string) $tenantUser['phone'] : null,
                                'bio' => $tenantUser['bio'] ? (string) $tenantUser['bio'] : null,
                                'allowed_student_id' => null,
                                'department' => (string) ($tenantUser['department'] ?? ''),
                                'college_id' => $collegeId,
                            ]);
                            flash_set('success', 'Authenticated as college administrator. Welcome back, ' . $tenantUser['full_name'] . '.');
                            redirect($sessionRole === 'college_head'
                                ? 'college-head/dashboard.php'
                                : 'admin/dashboard.php');
                        }
                    }
                }
            }

            if ($loginError === '' && !$platformApplication) {
                $tenantCollegeIds = tenant_admin_college_ids_for_email($email);

                if ($tenantCollegeIds !== []) {
                    $lastFailure = 'tenant_loop_user_not_found';

                    foreach ($tenantCollegeIds as $collegeId) {
                        $tenantPdo = tenant_db_for_college_id($collegeId);
                        $tenantStmt = $tenantPdo->prepare(
                            'SELECT id, full_name, email, password_hash, role, avatar, phone, bio, department, is_active
                             FROM users
                             WHERE LOWER(TRIM(email)) = :email
                             LIMIT 1'
                        );
                        $tenantStmt->execute(['email' => $email]);
                        $tenantUser = $tenantStmt->fetch();

                        if (!$tenantUser) {
                            $lastFailure = 'tenant_college_' . $collegeId . '_user_not_found';
                            continue;
                        }
                        if (!password_verify($password, (string) $tenantUser['password_hash'])) {
                            $lastFailure = 'tenant_college_' . $collegeId . '_password_mismatch';
                            continue;
                        }
                        if (!(bool) $tenantUser['is_active']) {
                            $lastFailure = 'tenant_college_' . $collegeId . '_inactive';
                            continue;
                        }
                        $sessionRole = normalize_admin_role((string) $tenantUser['role']);
                        if ($sessionRole === null) {
                            $lastFailure = 'tenant_college_' . $collegeId . '_role_rejected:' . (string) $tenantUser['role'];
                            continue;
                        }

                        login_user([
                            'id' => (int) $tenantUser['id'],
                            'full_name' => (string) $tenantUser['full_name'],
                            'email' => (string) $tenantUser['email'],
                            'role' => $sessionRole,
                            'avatar' => $tenantUser['avatar'] ? (string) $tenantUser['avatar'] : null,
                            'phone' => $tenantUser['phone'] ? (string) $tenantUser['phone'] : null,
                            'bio' => $tenantUser['bio'] ? (string) $tenantUser['bio'] : null,
                            'allowed_student_id' => null,
                            'department' => (string) ($tenantUser['department'] ?? ''),
                            'college_id' => $collegeId,
                        ]);
                        flash_set('success', 'Authenticated as college administrator. Welcome back, ' . $tenantUser['full_name'] . '.');
                        redirect($sessionRole === 'college_head'
                            ? 'college-head/dashboard.php'
                            : 'admin/dashboard.php');
                    }

                    $debugReason = $lastFailure;
                    admin_login_diagnostic($debugReason);
                    $loginError = 'Invalid administrator credentials. Access has been logged.';
                }
            }

            if ($loginError === '') {
                $pdo = db();
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, email, password_hash, role, avatar, phone, bio, department, is_active
                     FROM users
                     WHERE LOWER(TRIM(email)) = :email
                     LIMIT 1'
                );
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();

                if (!$user) {
                    $debugReason = 'core_db_user_not_found';
                    admin_login_diagnostic($debugReason);
                    $loginError = 'Invalid administrator credentials. Access has been logged.';
                } elseif (!password_verify($password, (string) $user['password_hash'])) {
                    $debugReason = 'core_db_password_mismatch';
                    admin_login_diagnostic($debugReason);
                    $loginError = 'Invalid administrator credentials. Access has been logged.';
                } elseif (strtolower(trim((string) $user['role'])) === 'student') {
                    $debugReason = 'core_db_student_role';
                    admin_login_diagnostic($debugReason);
                    $loginError = 'Access denied. Student accounts cannot access the Admin Portal.';
                } elseif (!(bool) $user['is_active']) {
                    $debugReason = 'core_db_inactive_account';
                    admin_login_diagnostic($debugReason);
                    $loginError = 'This administrator account is disabled.';
                } else {
                    $sessionRole = normalize_admin_role((string) $user['role']);
                    if ($sessionRole === null) {
                        $debugReason = 'core_db_role_rejected:' . (string) $user['role'];
                        admin_login_diagnostic($debugReason);
                        $loginError = 'Access denied: This account does not possess administrator privileges.';
                    } else {
                        $debugReason = 'core_db_admin_missing_tenant';
                        admin_login_diagnostic($debugReason);
                        $loginError = 'This account is not associated with an active college tenant. Contact the platform administrator.';
                    }
                }
            }
        } catch (PDOException $e) {
            error_log('Admin login PDO error: ' . $e->getMessage());
            $loginError = 'Database error: Please ensure MySQL is running in XAMPP.';
            $debugReason = $isLocalDebug ? $e->getMessage() : 'pdo_exception';
        } catch (RuntimeException $e) {
            error_log('Admin login runtime error: ' . $e->getMessage());
            $loginError = $e->getMessage();
            $debugReason = $isLocalDebug ? $e->getMessage() : 'runtime_exception';
        }
    }

    if ($isLocalDebug && $debugReason !== '') {
        $loginError .= ' [Debug: ' . $debugReason . ']';
    }
}

$title = 'Administrator Login · Q2';
require __DIR__ . '/../includes/header.php';
?>

<main class="wrap auth-wrap admin-auth-wrap" id="main">
    <aside class="auth-aside admin-auth-aside">
        <p class="eyebrow"><span></span> CAMPUS MODERATION</p>
        <h2>Q2 Administration<br><em><?= e($collegeBranding['tagline']) ?></em></h2>
        <p>Restricted access for designated university faculty, department coordinators, and portal administrators.</p>

        <div class="roster-badge-box">
            <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Role-Based Access Control Enforced</span>
        </div>
    </aside>

    <section class="auth-card">
        <div class="auth-card-header">
            <span class="auth-badge admin-badge">ADMIN CONSOLE</span>
            <h1>Administrator Sign In</h1>
            <p class="auth-sub">Enter your staff/admin credentials to manage students, queries, and categories.</p>
        </div>

        <?= flash_render() ?>

        <?php if ($loginError !== ''): ?>
            <div class="alert-banner alert-error" role="alert">
                <span class="alert-icon">✕</span>
                <span class="alert-text"><?= e($loginError) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="auth-form" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">Administrator Email</label>
                <div class="input-wrapper">
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="admin@college.edu"
                        value="<?= e($email) ?>"
                        autocomplete="email"
                        required
                        autofocus
                    >
                </div>
            </div>

            <div class="form-group">
                <div class="label-row">
                    <label for="password">Password</label>
                    <a href="<?= e(path_to('auth/forgot_password.php?role=admin')) ?>" class="form-link">Forgot password?</a>
                </div>
                <div class="input-wrapper password-input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Administrator password"
                        autocomplete="current-password"
                        required
                    >
                    <button type="button" class="pwd-toggle" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('password', this)">Show</button>
                </div>
            </div>

            <?= captcha_widget('admin_login', 'admin-login-captcha') ?>

            <button type="submit" class="button primary auth-submit-btn">
                <span>Authenticate Admin</span>
                <span aria-hidden="true">&rarr;</span>
            </button>
        </form>

        <div class="auth-links-footer">
            <p>Are you a student? <a href="<?= e(path_to('auth/login.php')) ?>">Student Sign In</a></p>
            <p><a href="<?= e(path_to('index.php')) ?>">&larr; Return to Homepage</a></p>
        </div>
    </section>
</main>

<script>
function togglePasswordVisibility(inputId, button) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? 'Hide' : 'Show';
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>