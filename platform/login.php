<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/auth.php';

if (is_platform_admin()) {
    redirect('platform/dashboard.php');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter valid credentials.';
    } else {
        try {
            $stmt = platform_db()->prepare(
                'SELECT id,name,email,password_hash,status FROM platform_users
                 WHERE email=:email AND role="PLATFORM_SUPER_ADMIN" LIMIT 1'
            );
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                $error = 'Invalid credentials.';
            } elseif ($user['status'] !== 'ACTIVE') {
                $error = 'This platform account is suspended.';
            } else {
                platform_login($user);
                redirect('platform/dashboard.php');
            }
        } catch (Throwable $e) {
            error_log('CQ2 platform login failed: ' . $e->getMessage());
            $error = 'Platform database unavailable.';
        }
    }
}

$title = 'CQ2 Platform Super Admin';
require __DIR__ . '/../includes/header.php';
?>
<main class="wrap auth-wrap" id="main">
  <section class="auth-card">
    <div class="auth-card-header"><span class="auth-badge">PLATFORM CONTROL</span><h1>Super Admin Login</h1></div>
    <?php if ($error !== ''): ?><div class="alert-banner alert-error"><span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span></div><?php endif; ?>
    <form method="POST" class="auth-form">
      <?= csrf_field() ?>
      <div class="form-group"><label for="email">Email</label><input id="email" type="email" name="email" required autocomplete="username"></div>
      <div class="form-group"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
      <button class="button primary" type="submit">Sign in</button>
    </form>
  </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
