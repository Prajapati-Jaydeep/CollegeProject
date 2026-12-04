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
    redirect(is_admin() ? 'admin/dashboard.php' : 'student/dashboard.php');
}

$registerError = '';
$registerSuccess = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!captcha_verify('student_registration', (string) ($_POST['captcha'] ?? ''))) {
        $registerError = 'The security code is incorrect or expired. Refresh the code and try again.';
    } elseif ($email === '' || $password === '' || $confirmPassword === '') {
        $registerError = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $registerError = 'Please enter a valid university email address.';
    } elseif (strlen($password) < 8) {
        $registerError = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirmPassword) {
        $registerError = 'Passwords do not match. Please verify your password.';
    } else {
        try {
            $requestCollegeId = verified_college_id_for_request();
            $rosterMatches = student_roster_matches_by_email(
                $email,
                $requestCollegeId > 0 ? $requestCollegeId : null
            );

            if ($rosterMatches === []) {
                $registerError = 'Email not found in an active college student roster. Ask your college administrator to add it first.';
            } elseif (count($rosterMatches) > 1) {
                $registerError = 'This email matches more than one college roster. Open your college portal or contact a college administrator.';
            } else {
                $collegeId = $rosterMatches[0]['college_id'];
                $student = $rosterMatches[0]['student'];
                $pdo = tenant_db_for_college_id($collegeId);

                $userCheck = $pdo->prepare(
                    'SELECT id FROM users WHERE LOWER(TRIM(email)) = :email LIMIT 1'
                );
                $userCheck->execute(['email' => $email]);
                if ($userCheck->fetch()) {
                    $registerError = 'An account already exists for this email. Please log in or reset your password.';
                } elseif ((bool) $student['is_registered']) {
                    $registerError = 'This roster account has already been registered. Please log in or reset your password.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->beginTransaction();

                    $insertStmt = $pdo->prepare(
                        'INSERT INTO users (allowed_student_id, full_name, email, password_hash, role, is_active)
                         VALUES (:allowed_student_id, :full_name, :email, :password_hash, "student", 1)'
                    );
                    $insertStmt->execute([
                        'allowed_student_id' => (int) $student['id'],
                        'full_name'          => (string) $student['full_name'],
                        'email'              => $email,
                        'password_hash'      => $passwordHash,
                    ]);

                    $newUserId = (int) $pdo->lastInsertId();

                    $updateStmt = $pdo->prepare(
                        'UPDATE allowed_students SET is_registered = 1 WHERE id = :id'
                    );
                    $updateStmt->execute(['id' => (int) $student['id']]);

                    $notifStmt = $pdo->prepare(
                        'INSERT INTO notifications (recipient_id, message, type)
                         VALUES (:uid, :msg, "welcome")'
                    );
                    $notifStmt->execute([
                        'uid' => $newUserId,
                        'msg' => 'Welcome to Q2, ' . $student['full_name'] . '! Feel free to explore questions and ask your own.',
                    ]);

                    $pdo->commit();

                    login_user([
                        'id'                 => $newUserId,
                        'full_name'          => $student['full_name'],
                        'email'              => $email,
                        'role'               => 'student',
                        'allowed_student_id' => (int) $student['id'],
                        'course'             => $student['course'],
                        'semester'           => (int) $student['semester'],
                        'college_id'         => $collegeId,
                    ]);

                    flash_set('success', 'Welcome! Your account has been verified against the college roster.');
                    redirect('student/dashboard.php');
                }
            }
        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('CQ2 Registration error: ' . $e->getMessage());
            $registerError = 'Unable to verify the college roster or save the account right now. Please try again later.';
        } catch (RuntimeException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('CQ2 Registration tenant lookup failed: ' . $e->getMessage());
            $registerError = 'Unable to reach the college roster right now. Please try again later.';
        }
    }
}

$title = 'Join Q2';
require __DIR__ . '/../includes/header.php';
?>

<main class="wrap auth-wrap" id="main">
    <aside class="auth-aside">
        <p class="eyebrow"><span></span> <?= e($collegeBranding['configured'] ? strtoupper($collegeBranding['name']) : 'Q2 · COLLEGE ACADEMIC COMMUNITY') ?></p>
        <h2>Ask. Learn. Share.<br><em>Grow Together.</em></h2>
        <p>A private community for the School of Computer Science. Ask questions, get help from seniors and peers, and share your knowledge.</p>
        <div class="roster-badge-box">
            <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Verified roster registration only</span>
        </div>
    </aside>

    <section class="auth-card">
        <div class="auth-card-header">
            <span class="auth-badge">STUDENT REGISTRATION</span>
            <h1>Create your account</h1>
            <p class="auth-sub">Enter the university email assigned to you on the official student roster.</p>
        </div>

        <?php if ($registerError !== ''): ?>
            <div class="alert-banner alert-error" role="alert">
                <span class="alert-icon">✕</span>
                <span class="alert-text"><?= e($registerError) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($registerSuccess !== ''): ?>
            <div class="alert-banner alert-success" role="status">
                <span class="alert-icon">✓</span>
                <span class="alert-text"><?= e($registerSuccess) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="auth-form" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">College Roster Email</label>
                <div class="input-wrapper">
                    <input 
                        type="email" 
                        id="email" 
                        name="email" 
                        placeholder="you.name@college.edu"
                        value="<?= e($email) ?>" 
                        autocomplete="email" 
                        required
                    >
                </div>
                <small class="form-hint">Must match the email on your college's enrolled student roster.</small>
            </div>

            <div class="form-group">
                <label for="password">Create Password</label>
                <div class="input-wrapper password-input-wrap">
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        placeholder="At least 8 characters" 
                        autocomplete="new-password" 
                        required
                    >
                    <button type="button" class="pwd-toggle" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('password', this)">Show</button>
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-wrapper password-input-wrap">
                    <input 
                        type="password" 
                        id="confirm_password" 
                        name="confirm_password" 
                        placeholder="Re-enter your password" 
                        autocomplete="new-password" 
                        required
                    >
                    <button type="button" class="pwd-toggle" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('confirm_password', this)">Show</button>
                </div>
            </div>

            <?= captcha_widget('student_registration', 'student-registration-captcha') ?>

            <button type="submit" class="button primary auth-submit-btn">
                <span>Create Student Account</span>
                <span aria-hidden="true">&rarr;</span>
            </button>
        </form>

        <div class="auth-links-footer">
            <p>Already registered? <a href="<?= e(path_to('auth/login.php')) ?>">Log in to your account</a></p>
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
