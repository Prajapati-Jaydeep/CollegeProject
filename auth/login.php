<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/tenant.php';
require_once __DIR__ . '/../includes/branding.php';
require_once __DIR__ . '/../includes/captcha.php';

if (is_logged_in()) {
    require_tenant_context();
    if (is_admin()) {
        redirect('admin/dashboard.php');
    } elseif (is_faculty()) {
        redirect('faculty/dashboard.php');
    } else {
        redirect('student/dashboard.php');
    }
}

$loginError = '';
$showRegisterLink = false;
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!captcha_verify('student_login', (string) ($_POST['captcha'] ?? ''))) {
        $loginError = 'The security code is incorrect or expired. Refresh the code and try again.';
    } elseif ($email === '' || $password === '') {
        $loginError = 'Please enter both your college email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Please enter a valid university email address.';
    } else {
        try {
            $requestCollegeId = verified_college_id_for_request();
            $rosterMatches = student_roster_matches_by_email(
                $email,
                $requestCollegeId > 0 ? $requestCollegeId : null
            );

            if ($rosterMatches === []) {
                $loginError = 'Email not found in an active college student roster. Please contact your college administrator.';
            } elseif (count($rosterMatches) > 1) {
                $loginError = 'This email is listed in multiple college rosters. Open your college portal to continue.';
            } else {
                $collegeId = $rosterMatches[0]['college_id'];
                $student = $rosterMatches[0]['student'];
                $pdo = tenant_db_for_college_id($collegeId);
                $stmt = $pdo->prepare(
                    'SELECT u.id, u.allowed_student_id, u.full_name, u.email, u.password_hash, u.role, u.avatar, u.phone, u.bio, u.department, u.is_active,
                            s.course, s.semester
                     FROM users u
                     LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
                     WHERE LOWER(TRIM(u.email)) = :email
                     LIMIT 1'
                );
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();

                if (!$user) {
                    if (!(bool) $student['is_registered']) {
                        $loginError = "Your email is on the college roster, but you haven't created an account yet. Please register first.";
                        $showRegisterLink = true;
                    } else {
                        $loginError = 'The roster is marked registered, but no login account was found. Please contact your college administrator.';
                    }
                } elseif (!password_verify($password, (string) $user['password_hash'])) {
                    $loginError = 'Invalid email or password. Please try again.';
                } elseif ($user['role'] !== 'student') {
                    $loginError = $user['role'] === 'admin'
                        ? 'Admin accounts cannot log in here. Please use the Administrator Portal.'
                        : 'This account cannot log in through the Student Portal.';
                } elseif (!(bool) $user['is_active']) {
                    $loginError = 'This account has been suspended or deactivated. Please contact campus admin.';
                } else {
                    login_user([
                        'id'                 => (int) $user['id'],
                        'full_name'          => (string) $user['full_name'],
                        'email'              => (string) $user['email'],
                        'role'               => (string) $user['role'],
                        'avatar'             => $user['avatar'] ? (string) $user['avatar'] : null,
                        'phone'              => $user['phone'] ? (string) $user['phone'] : null,
                        'bio'                => $user['bio'] ? (string) $user['bio'] : null,
                        'department'         => (string) ($user['department'] ?? ''),
                        'allowed_student_id' => $user['allowed_student_id'] ? (int) $user['allowed_student_id'] : null,
                        'course'             => (string) ($user['course'] ?? ''),
                        'semester'           => (int) ($user['semester'] ?? 0),
                        'college_id'         => $collegeId,
                    ]);

                    flash_set('success', 'Logged in successfully. Welcome back, ' . $user['full_name'] . '!');
                    redirect('student/dashboard.php');
                }
            }
        } catch (PDOException $e) {
            error_log('CQ2 Login failed: ' . $e->getMessage());
            $loginError = 'Unable to access the college login service right now. Please try again later.';
        } catch (RuntimeException $e) {
            error_log('CQ2 student login tenant lookup failed: ' . $e->getMessage());
            $loginError = 'The college portal or roster is unavailable. Please try again later.';
        }
    }
}

$title = 'Log in to Q2';
require __DIR__ . '/../includes/header.php';
?>

<main class="wrap auth-wrap" id="main">
    <aside class="auth-aside">
        <p class="eyebrow"><span></span> <?= e($collegeBranding['configured'] ? strtoupper($collegeBranding['name']) : 'Q2 · COLLEGE ACADEMIC COMMUNITY') ?></p>
        <h2>Ask. Learn. Share.<br><em>Grow Together.</em></h2>
        <p>Log in with your verified college credentials to ask questions, explore subjects, and help your peers.</p>
        
        <div class="roster-badge-box">
            <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>College-exclusive academic network</span>
        </div>
    </aside>

    <section class="auth-card">
        <div class="auth-card-header">
            <span class="auth-badge">STUDENT LOGIN</span>
            <h1>Welcome back</h1>
            <p class="auth-sub">Enter your college email and password to access your account.</p>
        </div>

        <?= flash_render() ?>

        <?php if ($loginError !== ''): ?>
            <div class="alert-banner alert-error" role="alert">
                <span class="alert-icon">✕</span>
                <span class="alert-text">
                    <?= e($loginError) ?>
                    <?php if ($showRegisterLink): ?>
                        <a href="<?= e(path_to('auth/register.php')) ?>">Register here</a>.
                    <?php endif; ?>
                </span>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="auth-form" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">College Email</label>
                <div class="input-wrapper">
                    <input 
                        type="email" 
                        id="email" 
                        name="email" 
                        placeholder="you.name@college.edu"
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
                    <a href="<?= e(path_to('auth/forgot_password.php?role=student')) ?>" class="form-link">Forgot password?</a>
                </div>
                <div class="input-wrapper password-input-wrap">
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        placeholder="Your account password" 
                        autocomplete="current-password" 
                        required
                    >
                    <button type="button" class="pwd-toggle" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('password', this)">Show</button>
                </div>
            </div>

            <?= captcha_widget('student_login', 'student-login-captcha') ?>

            <button type="submit" class="button primary auth-submit-btn">
                <span>Sign in to Q2</span>
                <span aria-hidden="true">&rarr;</span>
            </button>
        </form>

        <div class="auth-links-footer">
            <p>New to Q2? <a href="<?= e(path_to('auth/register.php')) ?>">Create an account</a></p>
            <p>Campus staff or faculty? <a href="<?= e(path_to('admin/login.php')) ?>">Administrator Portal</a></p>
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
