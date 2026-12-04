<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/local_debug.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/../includes/tenant.php';

require_college_head();

if (isset($_SESSION['college_id']) && (int) $_SESSION['college_id'] > 0) {
    $pdo = tenant_db();
} else {
    $pdo = db();
}

$stats = [
    'admins' => 0,
    'active_admins' => 0,
    'students' => 0,
    'attendance_imports' => 0,
    'results' => 0,
    'pending_reports' => 0,
];

try {
    $stats['admins'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin','COLLEGE_ADMIN','college_head')")->fetchColumn();
    $stats['active_admins'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin','COLLEGE_ADMIN') AND is_active=1")->fetchColumn();
    $stats['students'] = (int) $pdo->query('SELECT COUNT(*) FROM allowed_students')->fetchColumn();
    $stats['attendance_imports'] = (int) $pdo->query('SELECT COUNT(*) FROM attendance_imports')->fetchColumn();
    $stats['results'] = (int) $pdo->query('SELECT COUNT(*) FROM student_results')->fetchColumn();
    $stats['pending_reports'] = (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE status='pending'")->fetchColumn();
} catch (Throwable $e) {
    error_log('College Head dashboard error: ' . $e->getMessage());
}

$collegeHeadActive = 'dashboard';
$title = 'College Head Dashboard · CQ2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container">
  <?= flash_render() ?>
  <div class="admin-grid">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main id="main">
      <span class="auth-badge admin-badge">COLLEGE HEAD PORTAL</span>
      <h1 style="font-size:24px;margin:6px 0 20px;">College-wide Overview</h1>
      <section class="stat-grid">
        <?php foreach ($stats as $label => $value): ?>
          <article class="stat-card">
            <span><?= e(ucwords(str_replace('_',' ', $label))) ?></span>
            <strong><?= (int) $value ?></strong>
          </article>
        <?php endforeach; ?>
      </section>
      <div style="display:flex;gap:12px;margin-top:20px;flex-wrap:wrap;">
        <a class="button primary" href="<?= e(path_to('college-head/admins.php')) ?>">Manage Admin Accounts</a>
        <a class="button secondary" href="<?= e(path_to('college-head/activity.php')) ?>">View Admin Activity</a>
      </div>
    </main>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
