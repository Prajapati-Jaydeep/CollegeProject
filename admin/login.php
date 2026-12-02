<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/captcha.php';

// If already an admin, go straight to dashboard
if (is_admin()) {
    redirect('admin/dashboard.php');
}

$loginError = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!captcha_verify('admin_login', (string) ($_POST['captcha'] ?? ''))) {
        $loginError = 'The security code is incorrect or expired. Refresh the code and try again.';
    } elseif ($email === '' || $password === '') {
        $loginError = 'Please enter both your administrator email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Please enter a valid administrator email address.';
    } else {
        try {
            $pdo = db();
            $stmt = $pdo->prepare(
                'SELECT id, full_name, email, password_hash, role, avatar, phone, bio, is_active
                 FROM users 
                 WHERE email = :email 
                 LIMIT 1'
            );
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                $loginError = 'Invalid administrator credentials. Access has been logged.';
            } elseif ($user['role'] === 'student') {
                $loginError = 'Access denied. Student accounts cannot access the Admin Portal.';
            } elseif ($user['role'] !== 'admin') {
                $loginError = 'Access denied: This account does not possess administrator privileges.';
            } elseif (!(bool) $user['is_active']) {
                $loginError = 'This administrator account is disabled.';
            } else {
                login_user([
                    'id'                 => (int) $user['id'],
                    'full_name'          => (string) $user['full_name'],
                    'email'              => (string) $user['email'],
                    'role'               => 'admin',
                    'avatar'             => $user['avatar'] ? (string) $user['avatar'] : null,
                    'phone'              => $user['phone'] ? (string) $user['phone'] : null,
                    'bio'                => $user['bio'] ? (string) $user['bio'] : null,
                    'allowed_student_id' => null,
                ]);

                flash_set('success', 'Authenticated as administrator. Welcome back, ' . $user['full_name'] . '.');
                redirect('admin/dashboard.php');
            }
        } catch (PDOException $e) {
            error_log('Admin login error: ' . $e->getMessage());
            $loginError = 'Database error: Please ensure MySQL is running in XAMPP.';
        } catch (RuntimeException $e) {
            $loginError = $e->getMessage();
        }
    }
}

$title = 'Administrator Login · Q2';
require __DIR__ . '/../includes/header.php';
?>

<main class="wrap auth-wrap admin-auth-wrap" id="main">
    <aside class="auth-aside admin-auth-aside">
        <p class="eyebrow"><span></span> CAMPUS MODERATION</p>
        <h2>Q2 Administration<br><em>Ask. Learn. Share. Grow Together.</em></h2>
        <p>Restricted access for designated university faculty, department coordinators, and portal administrators.</p>
        
        <div class="roster-badge-box">
            <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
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
                        placeholder="admin@shreyarth.edu" 
                        value="<?= e($email) ?>" 
                        autocomplete="email" 
                        required 
                        autofocus
                    >
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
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
function togglePasswordVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        btn.textContent = 'Hide';
    } else {
        input.type = 'password';
        btn.textContent = 'Show';
    }
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
