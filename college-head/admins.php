<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/../includes/tenant.php';

require_college_head();
$pdo = tenant_db();
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'create') {
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $department = trim((string) ($_POST['department'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            $error = 'Enter a name, valid email, and password of at least 12 characters.';
        } else {
            try {
                $headId = (int) $_SESSION['user_id'];
                $collegeId = (int) ($_SESSION['college_id'] ?? 0);
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO users
                         (full_name,email,password_hash,role,department,head_admin_id,is_active)
                         VALUES (:name,:email,:password_hash,"admin",:department,:head_id,1)'
                    );
                    $stmt->execute([
                        'name' => $name,
                        'email' => $email,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'department' => $department,
                        'head_id' => $headId,
                    ]);

                    if ($collegeId > 0) {
                        $indexStmt = platform_db()->prepare(
                            'INSERT INTO tenant_admin_accounts (email,college_id)
                             VALUES (:email,:college_id)'
                        );
                        $indexStmt->execute(['email' => $email, 'college_id' => $collegeId]);
                    }

                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
                flash_set('success', 'College Admin account created.');
                redirect('college-head/admins.php');
            } catch (Throwable $e) {
                error_log('College Head create Admin failed: ' . $e->getMessage());
                $error = 'The Admin account could not be created. The email may already exist.';
            }
        }
    } elseif (in_array($action, ['activate','deactivate','reset_password'], true)) {
        $adminId = (int) ($_POST['admin_id'] ?? 0);
        $headId = (int) $_SESSION['user_id'];
        if ($adminId <= 0) {
            $error = 'A valid Admin account is required.';
        } elseif ($action === 'reset_password') {
            $password = (string) ($_POST['password'] ?? '');
            if (strlen($password) < 12) {
                $error = 'Use a password of at least 12 characters.';
            } else {
                $pdo->prepare(
                    'UPDATE users SET password_hash=:password_hash
                     WHERE id=:id AND role IN ("admin","COLLEGE_ADMIN")
                       AND (head_admin_id=:head_id OR head_admin_id IS NULL)'
                )->execute([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => $adminId,
                    'head_id' => $headId,
                ]);
                flash_set('success', 'Admin password reset.');
                redirect('college-head/admins.php');
            }
        } else {
            $active = $action === 'activate' ? 1 : 0;
            $stmt = $pdo->prepare(
                'UPDATE users SET is_active=:active
                 WHERE id=:id AND role IN ("admin","COLLEGE_ADMIN")
                   AND (head_admin_id=:head_id OR head_admin_id IS NULL)'
            );
            $stmt->execute(['active' => $active, 'id' => $adminId, 'head_id' => $headId]);
            flash_set('success', $active ? 'Admin activated.' : 'Admin deactivated.');
            redirect('college-head/admins.php');
        }
    }
}

$admins = $pdo->query(
    'SELECT id,full_name,email,role,department,is_active,created_at,head_admin_id
     FROM users
     WHERE role IN ("admin","COLLEGE_ADMIN")
     ORDER BY created_at DESC'
)->fetchAll();

$collegeHeadActive = 'admins';
$title = 'Manage College Admins · CQ2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container">
  <?= flash_render() ?>
  <div class="admin-grid">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main id="main">
      <h1>Manage College Admin Accounts</h1>
      <?php if ($error !== ''): ?><div class="alert-banner alert-error"><span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span></div><?php endif; ?>
      <section class="table-card">
        <h2>Create Admin</h2>
        <form method="POST" class="student-roster-edit-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">
          <div class="form-group"><label for="full_name">Full Name</label><input id="full_name" name="full_name" required></div>
          <div class="form-group"><label for="email">Email</label><input id="email" type="email" name="email" required></div>
          <div class="form-group"><label for="department">Department / Scope</label><input id="department" name="department"></div>
          <div class="form-group"><label for="password">Temporary Password</label><input id="password" type="password" name="password" minlength="12" required></div>
          <button class="button primary" type="submit">Create Admin</button>
        </form>
      </section>
      <section class="table-card" style="margin-top:20px;">
        <h2>College Admins</h2>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Name</th><th>Email</th><th>Department</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($admins as $admin): ?>
              <tr>
                <td><?= e($admin['full_name']) ?></td>
                <td><?= e($admin['email']) ?></td>
                <td><?= e($admin['department'] ?: 'College-wide') ?></td>
                <td><?= !empty($admin['is_active']) ? 'Active' : 'Deactivated' ?></td>
                <td>
                  <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                    <button class="button <?= !empty($admin['is_active']) ? 'danger' : 'success' ?> compact" type="submit" name="action" value="<?= !empty($admin['is_active']) ? 'deactivate' : 'activate' ?>"><?= !empty($admin['is_active']) ? 'Deactivate' : 'Activate' ?></button>
                    <input type="password" name="password" minlength="12" placeholder="New password">
                    <button class="button secondary compact" type="submit" name="action" value="reset_password">Reset</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$admins): ?><tr><td colspan="5">No College Admin accounts yet.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
