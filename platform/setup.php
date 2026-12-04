<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/platform_database.php';

$setupKey = getenv('CQ2_PLATFORM_SETUP_KEY');
$providedKey = (string) ($_GET['key'] ?? ($_POST['key'] ?? ''));
$error = '';
$success = false;

try {
    $pdo = platform_db();
    $count = (int) $pdo->query("SELECT COUNT(*) FROM platform_users WHERE role='PLATFORM_SUPER_ADMIN'")->fetchColumn();
} catch (Throwable $e) {
    $count = 0;
    $error = 'The central platform database is not initialized. Import database/cq2_platform.sql first.';
}

if ($count > 0) {
    http_response_code(404);
    exit;
}

if ($setupKey === false || $setupKey === '' || !hash_equals($setupKey, $providedKey)) {
    http_response_code(403);
    $error = 'A valid CQ2_PLATFORM_SETUP_KEY is required to access first-time setup.';
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid name and email address.';
    } elseif (strlen($password) < 12) {
        $error = 'Use a password with at least 12 characters.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Password confirmation does not match.';
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO platform_users (name,email,password_hash,role,status)
             VALUES (:name,:email,:password_hash,"PLATFORM_SUPER_ADMIN","ACTIVE")'
        );
        $stmt->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
        $success = true;
        unset($setupKey);
    }
}

$title = 'CQ2 Platform Initial Setup';
require __DIR__ . '/../includes/header.php';
?>
<main class="wrap auth-wrap" id="main">
  <section class="auth-card">
    <div class="auth-card-header">
      <span class="auth-badge">ONE-TIME SETUP</span>
      <h1>Create Platform Super Admin</h1>
    </div>
    <?php if ($success): ?>
      <div class="alert-banner alert-success"><span class="alert-icon">✓</span><span class="alert-text">Platform Super Admin created. This setup route is now locked.</span></div>
      <a class="button primary" href="<?= e(path_to('platform/login.php')) ?>">Continue to login</a>
    <?php else: ?>
      <?php if ($error !== ''): ?><div class="alert-banner alert-error"><span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span></div><?php endif; ?>
      <?php if ($setupKey !== false && $setupKey !== '' && hash_equals($setupKey, $providedKey)): ?>
      <form method="POST" class="auth-form">
        <?= csrf_field() ?>
        <input type="hidden" name="key" value="<?= e($providedKey) ?>">
        <div class="form-group"><label for="name">Full name</label><input id="name" name="name" required autocomplete="name"></div>
        <div class="form-group"><label for="email">Email</label><input id="email" type="email" name="email" required autocomplete="email"></div>
        <div class="form-group"><label for="password">Password</label><input id="password" type="password" name="password" minlength="12" required autocomplete="new-password"></div>
        <div class="form-group"><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" minlength="12" required autocomplete="new-password"></div>
        <button class="button primary" type="submit">Create Super Admin</button>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
