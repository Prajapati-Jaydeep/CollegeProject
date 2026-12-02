<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$adminUser = current_user();
$pdo = db();

// Handle Password Change
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    require_csrf();
    $currentPass = (string) ($_POST['current_password'] ?? '');
    $newPass = (string) ($_POST['new_password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPass === '' || $newPass === '' || $confirmPass === '') {
        flash_set('error', 'Please fill in all password fields.');
    } elseif (strlen($newPass) < 8) {
        flash_set('error', 'New password must be at least 8 characters long.');
    } elseif ($newPass !== $confirmPass) {
        flash_set('error', 'New passwords do not match.');
    } else {
        try {
            $uStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
            $uStmt->execute(['id' => $adminUser['id']]);
            $currentHash = (string) $uStmt->fetchColumn();

            if (!password_verify($currentPass, $currentHash)) {
                flash_set('error', 'Current password was incorrect.');
            } else {
                $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                $up = $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
                $up->execute(['h' => $newHash, 'id' => $adminUser['id']]);
                flash_set('success', 'Administrator password updated successfully.');
                redirect('admin/settings.php');
            }
        } catch (Throwable $e) {
            flash_set('error', 'Database error: ' . $e->getMessage());
        }
    }
}

$dbStatus = db_check();

$adminActive = 'settings';
$title = 'System Settings · Admin Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>

    <div class="admin-grid">
        <!-- 1. ADMIN SIDEBAR -->
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>

        <!-- 2. MAIN CONTENT -->
        <main id="main">
            <div style="margin-bottom:20px;">
                <h1 style="font-size:24px;font-weight:850;margin:0 0 4px;">System &amp; Security Settings</h1>
                <p style="color:var(--text-muted);font-size:13px;margin:0;">
                    Manage administrator credentials and review XAMPP environment configurations.
                </p>
                <a href="<?= e(path_to('admin/profile.php')) ?>" class="button secondary compact" style="margin-top:12px;">Manage My Profile</a>
            </div>

            <!-- Password Change Card -->
            <div class="form-card" style="margin-bottom:24px;">
                <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Update Administrator Password</h2>
                <form method="POST" action="" style="max-width:480px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>

                    <div class="form-group">
                        <label for="new_password">New Password (min 8 characters)</label>
                        <input type="password" id="new_password" name="new_password" required>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required>
                    </div>

                    <button type="submit" class="button primary">Update Credentials</button>
                </form>
            </div>

            <!-- System Diagnostics Card -->
            <div class="form-card">
                <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Server Environment &amp; Stack Info</h2>
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:16px;">
                    <div style="background:var(--bg-page);padding:14px;border-radius:var(--radius-md);border:1px solid var(--border);">
                        <strong style="display:block;font-size:12px;color:var(--text-muted);margin-bottom:4px;">PHP RUNTIME</strong>
                        <span style="font-size:15px;font-weight:700;">PHP <?= phpversion() ?></span>
                    </div>

                    <div style="background:var(--bg-page);padding:14px;border-radius:var(--radius-md);border:1px solid var(--border);">
                        <strong style="display:block;font-size:12px;color:var(--text-muted);margin-bottom:4px;">MYSQL DATABASE</strong>
                        <span style="font-size:15px;font-weight:700;"><code>cq2_portal</code></span>
                        <span class="status-badge <?= $dbStatus['connected'] ? 'open' : 'closed' ?>" style="margin-left:6px;">
                            <?= $dbStatus['connected'] ? 'CONNECTED' : 'DISCONNECTED' ?>
                        </span>
                    </div>

                    <div style="background:var(--bg-page);padding:14px;border-radius:var(--radius-md);border:1px solid var(--border);">
                        <strong style="display:block;font-size:12px;color:var(--text-muted);margin-bottom:4px;">WEB SERVER</strong>
                        <span style="font-size:14px;font-weight:700;"><?= e($_SERVER['SERVER_SOFTWARE'] ?? 'Apache / XAMPP') ?></span>
                    </div>

                    <div style="background:var(--bg-page);padding:14px;border-radius:var(--radius-md);border:1px solid var(--border);">
                        <strong style="display:block;font-size:12px;color:var(--text-muted);margin-bottom:4px;">ENCRYPTION &amp; SESSIONS</strong>
                        <span style="font-size:14px;font-weight:700;">bcrypt (cost 10) + CSRF Guards</span>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
