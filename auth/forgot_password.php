<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/password_reset.php';

$requestedRole = (string) ($_POST['role'] ?? $_GET['role'] ?? 'student');
$role = password_reset_normalize_role($requestedRole);
if ($role === null) {
    http_response_code(400);
    exit('Invalid password recovery role.');
}

$roleLabel = $role === 'admin' ? 'administrator' : 'student';
$resetError = '';
$email = '';
$step = 'request';
$flow = $_SESSION['cq2_password_reset_flow'] ?? null;
$verified = $_SESSION['cq2_password_reset_verified'] ?? null;

if (is_array($flow) && ($flow['role'] ?? null) === $role) {
    $email = (string) ($flow['email'] ?? '');
    if ((int) ($flow['requested_at'] ?? 0) + 900 > time()) {
        if (
            is_array($verified)
            && ($verified['role'] ?? null) === $role
            && (int) ($verified['verified_until'] ?? 0) > time()
        ) {
            $step = 'reset';
        } else {
            $step = 'otp';
        }
    } else {
        unset($_SESSION['cq2_password_reset_flow'], $_SESSION['cq2_password_reset_verified']);
        $flow = null;
        $verified = null;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'request_otp') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $resetError = 'Enter a valid email address.';
        } else {
            try {
                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('The recovery session could not be secured.');
                }
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $collegeId = password_reset_issue_otp($email, $role);
                $_SESSION['cq2_password_reset_flow'] = [
                    'email' => $email,
                    'role' => $role,
                    'college_id' => $collegeId,
                    'requested_at' => time(),
                ];
                unset($_SESSION['cq2_password_reset_verified']);
                flash_set('success', 'If an active account matches, a verification code has been sent.');
                redirect('auth/forgot_password.php?role=' . $role . '&step=otp');
            } catch (PDOException $e) {
                error_log('CQ2 password reset request database error: ' . $e->getMessage());
                $resetError = 'Password recovery is temporarily unavailable. Please try again later.';
            } catch (RuntimeException $e) {
                error_log('CQ2 password reset request error: ' . $e->getMessage());
                $resetError = 'Password recovery is temporarily unavailable. Please try again later.';
            }
        }
    } elseif ($action === 'reset_password') {
        $verified = $_SESSION['cq2_password_reset_verified'] ?? null;
        if (
            !is_array($flow)
            || !is_array($verified)
            || ($flow['role'] ?? null) !== $role
            || ($verified['role'] ?? null) !== $role
            || (int) ($verified['verified_until'] ?? 0) <= time()
        ) {
            unset($_SESSION['cq2_password_reset_flow'], $_SESSION['cq2_password_reset_verified']);
            $resetError = 'Your verification session expired. Request a new code.';
            $step = 'request';
        } else {
            $newPassword = (string) ($_POST['password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
            if (
                mb_strlen($newPassword) < 8
                || mb_strlen($newPassword) > 128
                || !preg_match('/[A-Z]/', $newPassword)
                || !preg_match('/[a-z]/', $newPassword)
                || !preg_match('/\d/', $newPassword)
            ) {
                $resetError = 'Use 8–128 characters with at least one uppercase letter, lowercase letter, and number.';
                $step = 'reset';
            } elseif ($newPassword !== $confirmPassword) {
                $resetError = 'The passwords do not match.';
                $step = 'reset';
            } else {
                try {
                    $updated = password_reset_update_password(
                        $flow,
                        (int) ($verified['reset_id'] ?? 0),
                        $newPassword
                    );
                    if (!$updated) {
                        unset($_SESSION['cq2_password_reset_flow'], $_SESSION['cq2_password_reset_verified']);
                        $resetError = 'Your verification expired. Request a new code.';
                        $step = 'request';
                    } else {
                        unset($_SESSION['cq2_password_reset_flow'], $_SESSION['cq2_password_reset_verified']);
                        if (session_regenerate_id(true)) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        } else {
                            error_log('CQ2 password reset completed but the recovery session ID could not be rotated.');
                        }
                        flash_set('success', 'Your password was reset. Sign in with your new password.');
                        redirect($role === 'admin' ? 'admin/login.php' : 'auth/login.php');
                    }
                } catch (PDOException $e) {
                    error_log('CQ2 password reset update database error: ' . $e->getMessage());
                    $resetError = 'Password recovery is temporarily unavailable. Please try again later.';
                    $step = 'reset';
                } catch (RuntimeException $e) {
                    error_log('CQ2 password reset update error: ' . $e->getMessage());
                    $resetError = 'Password recovery is temporarily unavailable. Please try again later.';
                    $step = 'reset';
                }
            }
        }
    } else {
        http_response_code(400);
        exit('Invalid password recovery action.');
    }
}

$step = (string) ($_GET['step'] ?? $step);
if ($step !== 'otp' && $step !== 'reset') {
    $step = 'request';
}
$flowIsCurrent = is_array($flow)
    && ($flow['role'] ?? null) === $role
    && (int) ($flow['requested_at'] ?? 0) + 900 > time();
if ($step === 'otp' && !$flowIsCurrent) {
    $step = 'request';
}
if (
    $step === 'reset'
    && (
        !$flowIsCurrent
        || !is_array($verified)
        || ($verified['role'] ?? null) !== $role
        || (int) ($verified['verified_until'] ?? 0) <= time()
    )
) {
    $step = $flowIsCurrent ? 'otp' : 'request';
}

$title = 'Reset Password · Q2';
require __DIR__ . '/../includes/header.php';
?>

<main class="wrap auth-wrap" id="main">
    <aside class="auth-aside">
        <p class="eyebrow"><span></span> PASSWORD RECOVERY</p>
        <h2>Secure account<br><em>recovery.</em></h2>
        <p>Verify the email address linked to your <?= e($roleLabel) ?> account. The one-time code expires after 10 minutes.</p>
    </aside>

    <section class="auth-card">
        <div class="auth-card-header">
            <span class="auth-badge">ACCOUNT RECOVERY</span>
            <h1>
                <?= $step === 'reset' ? 'Set a new password' : ($step === 'otp' ? 'Enter your verification code' : 'Forgot your password?') ?>
            </h1>
            <p class="auth-sub">
                <?php if ($step === 'request'): ?>
                    Request a one-time code for your <?= e($roleLabel) ?> account.
                <?php elseif ($step === 'otp'): ?>
                    Check the inbox for <?= e($email) ?> if an active account matches. The code expires after 10 minutes.
                <?php else: ?>
                    Choose a new password for <?= e($email) ?>.
                <?php endif; ?>
            </p>
        </div>

        <?= flash_render() ?>

        <?php if ($resetError !== ''): ?>
            <div class="alert-banner alert-error" role="alert">
                <span class="alert-icon">✕</span>
                <span class="alert-text"><?= e($resetError) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($step === 'request'): ?>
            <form method="POST" action="<?= e(path_to('auth/forgot_password.php?role=' . $role)) ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request_otp">
                <input type="hidden" name="role" value="<?= e($role) ?>">

                <div class="form-group">
                    <label for="email">Account Email</label>
                    <div class="input-wrapper">
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="you.name@college.edu"
                            value="<?= e($email) ?>"
                            maxlength="254"
                            autocomplete="email"
                            required
                            autofocus
                        >
                    </div>
                </div>

                <button type="submit" class="button primary auth-submit-btn">
                    <span>Send verification code</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
        <?php elseif ($step === 'otp'): ?>
            <form method="POST" action="<?= e(path_to('auth/verify_otp.php')) ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="otp">6-digit verification code</label>
                    <div class="input-wrapper">
                        <input
                            type="text"
                            id="otp"
                            name="otp"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            pattern="[0-9]{6}"
                            minlength="6"
                            maxlength="6"
                            required
                            autofocus
                        >
                    </div>
                    <small class="form-hint">The code expires in 10 minutes. You can request another code after 60 seconds.</small>
                </div>

                <button type="submit" class="button primary auth-submit-btn">
                    <span>Verify code</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
            <p class="form-hint" style="margin-top:14px;">
                <a href="<?= e(path_to('auth/forgot_password.php?role=' . $role . '&step=request')) ?>">Request a new code</a>
            </p>
        <?php else: ?>
            <form method="POST" action="<?= e(path_to('auth/forgot_password.php?role=' . $role . '&step=reset')) ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="role" value="<?= e($role) ?>">

                <div class="form-group">
                    <label for="password">New Password</label>
                    <div class="input-wrapper password-input-wrap">
                        <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" maxlength="128" required autofocus>
                        <button type="button" class="pwd-toggle" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('password', this)">Show</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <div class="input-wrapper password-input-wrap">
                        <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="128" required>
                        <button type="button" class="pwd-toggle" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('confirm_password', this)">Show</button>
                    </div>
                    <small class="form-hint">Use at least 8 characters, including uppercase, lowercase, and a number.</small>
                </div>

                <button type="submit" class="button primary auth-submit-btn">
                    <span>Update password</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
        <?php endif; ?>

        <div class="auth-links-footer">
            <p><a href="<?= e(path_to($role === 'admin' ? 'admin/login.php' : 'auth/login.php')) ?>">&larr; Back to <?= e($roleLabel) ?> sign in</a></p>
        </div>
    </section>
</main>

<script>
function togglePasswordVisibility(inputId, button) {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.type = input.type === 'password' ? 'text' : 'password';
    button.textContent = input.type === 'password' ? 'Show' : 'Hide';
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
