<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$resetError = '';
$resetSuccess = '';
$step = 1;
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'lookup';

    if ($action === 'lookup') {
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $resetError = 'Please enter a valid university email address.';
        } else {
            try {
                $pdo = db();
                $stmt = $pdo->prepare('SELECT id, full_name FROM users WHERE email = :email LIMIT 1');
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();

                if (!$user) {
                    $resetError = 'No registered student account was found with that email address.';
                } else {
                    $step = 2;
                }
            } catch (Throwable $e) {
                $resetError = 'Unable to verify email at this moment.';
            }
        }
    } elseif ($action === 'reset') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($password === '' || strlen($password) < 8) {
            $resetError = 'New password must be at least 8 characters long.';
            $step = 2;
        } elseif ($password !== $confirmPassword) {
            $resetError = 'Passwords do not match.';
            $step = 2;
        } else {
            try {
                $pdo = db();
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE email = :email LIMIT 1');
                $stmt->execute(['hash' => $hash, 'email' => $email]);

                flash_set('success', 'Your password has been reset successfully. Please log in with your new password.');
                redirect('auth/login.php');
            } catch (Throwable $e) {
                $resetError = 'Failed to update password: ' . $e->getMessage();
                $step = 2;
            }
        }
    }
}

$title = 'Reset Password · Q2';
require __DIR__ . '/../includes/header.php';
?>

<main class="wrap auth-wrap" id="main">
    <aside class="auth-aside">
        <p class="eyebrow"><span></span> PASSWORD RECOVERY</p>
        <h2>Secure student<br><em>account recovery.</em></h2>
        <p>Verify your official university email to reset your credentials. If you lost access to your college email, contact the Department office.</p>
    </aside>

    <section class="auth-card">
        <div class="auth-card-header">
            <span class="auth-badge">ACCOUNT RECOVERY</span>
            <h1><?= $step === 1 ? 'Forgot your password?' : 'Set a new password' ?></h1>
            <p class="auth-sub">
                <?= $step === 1 
                    ? 'Enter your registered college email address to begin password reset.' 
                    : 'Create a new secure password for ' . e($email) ?>
            </p>
        </div>

        <?php if ($resetError !== ''): ?>
            <div class="alert-banner alert-error" role="alert">
                <span class="alert-icon">✕</span>
                <span class="alert-text"><?= e($resetError) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <form method="POST" action="" class="auth-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="lookup">

                <div class="form-group">
                    <label for="email">College Roster Email</label>
                    <div class="input-wrapper">
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            placeholder="you.name@shreyarth.edu" 
                            value="<?= e($email) ?>" 
                            required 
                            autofocus
                        >
                    </div>
                </div>

                <button type="submit" class="button primary auth-submit-btn">
                    <span>Verify College Account</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
        <?php else: ?>
            <form method="POST" action="" class="auth-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset">
                <input type="hidden" name="email" value="<?= e($email) ?>">

                <div class="form-group">
                    <label for="password">New Password</label>
                    <div class="input-wrapper password-input-wrap">
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            placeholder="At least 8 characters" 
                            required 
                            autofocus
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <div class="input-wrapper password-input-wrap">
                        <input 
                            type="password" 
                            id="confirm_password" 
                            name="confirm_password" 
                            placeholder="Re-enter new password" 
                            required
                        >
                    </div>
                </div>

                <button type="submit" class="button primary auth-submit-btn">
                    <span>Update Password</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
        <?php endif; ?>

        <div class="auth-links-footer">
            <p><a href="<?= e(path_to('auth/login.php')) ?>">&larr; Back to Log in</a></p>
        </div>
    </section>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
