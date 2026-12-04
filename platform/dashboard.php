<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/../includes/platform.php';
require_once __DIR__ . '/auth.php';

require_platform_admin();

$error = '';
$pdo = platform_db();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $collegeId = (int) ($_POST['college_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($collegeId <= 0) {
        $error = 'A valid college registration is required.';
    } else {
        try {
            if ($action === 'approve') {
                $update = $pdo->prepare('UPDATE colleges SET registration_status="APPROVED" WHERE id=:id');
                $update->execute(['id' => $collegeId]);
                $result = provision_college_database($collegeId);
                if (!$result['success']) {
                    $error = $result['error'];
                } else {
                    flash_set('success', 'College approved and tenant database provisioned.');
                }
                platform_audit((int) $_SESSION['platform_user_id'], $collegeId, 'COLLEGE_APPROVAL', $result);
            } elseif ($action === 'reject') {
                $reason = trim((string) ($_POST['reason'] ?? ''));
                if ($reason === '') {
                    $error = 'A rejection reason is required.';
                } else {
                    $pdo->prepare(
                        'UPDATE colleges SET registration_status="REJECTED", activation_status="INACTIVE", rejection_reason=:reason WHERE id=:id'
                    )->execute(['reason' => $reason, 'id' => $collegeId]);
                    platform_audit((int) $_SESSION['platform_user_id'], $collegeId, 'COLLEGE_REJECTED', ['reason' => $reason]);
                    flash_set('success', 'College registration rejected.');
                }
            } elseif ($action === 'suspend') {
                $pdo->prepare('UPDATE colleges SET activation_status="SUSPENDED" WHERE id=:id')->execute(['id' => $collegeId]);
                platform_audit((int) $_SESSION['platform_user_id'], $collegeId, 'COLLEGE_SUSPENDED');
                flash_set('success', 'College suspended.');
            } elseif ($action === 'reactivate') {
                $pdo->prepare(
                    'UPDATE colleges SET activation_status="ACTIVE"
                     WHERE id=:id AND registration_status="APPROVED"'
                )->execute(['id' => $collegeId]);
                platform_audit((int) $_SESSION['platform_user_id'], $collegeId, 'COLLEGE_REACTIVATED');
                flash_set('success', 'College reactivated.');
            } else {
                $error = 'Unknown platform action.';
            }
        } catch (Throwable $e) {
            error_log('CQ2 platform dashboard action failed: ' . $e->getMessage());
            $error = 'The platform action could not be completed.';
        }
    }
}

$counts = [
    'total' => (int) $pdo->query('SELECT COUNT(*) FROM colleges')->fetchColumn(),
    'pending' => (int) $pdo->query("SELECT COUNT(*) FROM colleges WHERE registration_status='PENDING_APPROVAL'")->fetchColumn(),
    'active' => (int) $pdo->query("SELECT COUNT(*) FROM colleges WHERE activation_status='ACTIVE'")->fetchColumn(),
    'suspended' => (int) $pdo->query("SELECT COUNT(*) FROM colleges WHERE activation_status='SUSPENDED'")->fetchColumn(),
];
$colleges = $pdo->query(
    'SELECT c.*, r.provisioning_status,
            a.full_name AS head_name, a.official_email AS head_email
     FROM colleges c
     LEFT JOIN tenant_database_registry r ON r.college_id=c.id
     LEFT JOIN college_admin_applications a ON a.college_id=c.id
     ORDER BY c.created_at DESC'
)->fetchAll();

$title = 'CQ2 Platform Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<main class="wrap" id="main" style="padding-block:32px;">
  <?= flash_render() ?>
  <?php if ($error !== ''): ?><div class="alert-banner alert-error"><span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span></div><?php endif; ?>
  <div style="display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:24px;">
    <div><p class="eyebrow"><span></span> PLATFORM CONTROL</p><h1>College Registrations</h1></div>
    <a class="button secondary" href="<?= e(path_to('platform/logout.php')) ?>">Log out</a>
  </div>

  <section class="stat-grid">
    <article class="stat-card"><span>Total colleges</span><strong><?= $counts['total'] ?></strong></article>
    <article class="stat-card"><span>Pending</span><strong><?= $counts['pending'] ?></strong></article>
    <article class="stat-card"><span>Active</span><strong><?= $counts['active'] ?></strong></article>
    <article class="stat-card"><span>Suspended</span><strong><?= $counts['suspended'] ?></strong></article>
  </section>

  <section class="panel-card" style="margin-top:24px;">
    <div class="table-responsive">
      <table class="data-table">
        <thead><tr><th>College</th><th>Reference</th><th>Head Admin</th><th>Status</th><th>Provisioning</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($colleges as $college): ?>
          <tr>
            <td><strong><?= e($college['college_name']) ?></strong><br><small><?= e($college['city'] . ', ' . $college['state']) ?></small></td>
            <td><?= e($college['registration_reference']) ?></td>
            <td><?= e($college['head_name'] ?: '') ?><br><small><?= e($college['head_email'] ?: '') ?></small></td>
            <td><span class="badge"><?= e($college['registration_status']) ?></span><br><small><?= e($college['activation_status']) ?></small></td>
            <td><?= e($college['provisioning_status'] ?: 'NOT_STARTED') ?></td>
            <td>
              <?php if ($college['registration_status'] === 'PENDING_APPROVAL'): ?>
                <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="college_id" value="<?= (int) $college['id'] ?>">
                  <button class="button success compact" type="submit" name="action" value="approve">Approve</button>
                  <input type="text" name="reason" placeholder="Rejection reason" aria-label="Rejection reason">
                  <button class="button danger compact" type="submit" name="action" value="reject">Reject</button>
                </form>
              <?php elseif ($college['activation_status'] === 'ACTIVE'): ?>
                <form method="POST"><?= csrf_field() ?><input type="hidden" name="college_id" value="<?= (int) $college['id'] ?>"><button class="button danger compact" type="submit" name="action" value="suspend">Suspend</button></form>
              <?php elseif ($college['activation_status'] === 'SUSPENDED'): ?>
                <form method="POST"><?= csrf_field() ?><input type="hidden" name="college_id" value="<?= (int) $college['id'] ?>"><button class="button success compact" type="submit" name="action" value="reactivate">Reactivate</button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$colleges): ?><tr><td colspan="6">No college registrations yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
