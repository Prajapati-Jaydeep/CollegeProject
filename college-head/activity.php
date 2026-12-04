<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/../includes/tenant.php';

require_college_head();
$pdo = isset($_SESSION['college_id']) && (int) $_SESSION['college_id'] > 0 ? tenant_db() : db();

$attendanceImports = [];
$resultAudits = [];
$reports = [];

try {
    $attendanceImports = $pdo->query(
        'SELECT ai.id,ai.academic_year,ai.semester,ai.period_name,ai.period_type,ai.import_mode,
                ai.status,ai.imported_rows,ai.skipped_rows,ai.created_at,u.full_name AS imported_by
         FROM attendance_imports ai
         LEFT JOIN users u ON u.id=ai.imported_by_user_id
         ORDER BY ai.created_at DESC LIMIT 100'
    )->fetchAll();
} catch (Throwable) {}

try {
    $resultAudits = $pdo->query(
        'SELECT ral.id,ral.action,ral.reason,ral.created_at,u.full_name AS admin_name
         FROM result_audit_logs ral
         LEFT JOIN users u ON u.id=ral.admin_id
         ORDER BY ral.created_at DESC LIMIT 100'
    )->fetchAll();
} catch (Throwable) {}

try {
    $reports = $pdo->query(
        'SELECT r.id,r.reason,r.status,r.created_at,reporter.full_name AS reporter_name,
                reviewer.full_name AS reviewer_name
         FROM reports r
         LEFT JOIN users reporter ON reporter.id=r.reporter_id
         LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by
         ORDER BY r.created_at DESC LIMIT 100'
    )->fetchAll();
} catch (Throwable) {}

$collegeHeadActive = 'activity';
$title = 'Admin Activity · CQ2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container">
  <?= flash_render() ?>
  <div class="admin-grid">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main id="main">
      <h1>Admin Data &amp; Activity</h1>

      <section class="table-card">
        <h2>Attendance Imports</h2>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>ID</th><th>Period</th><th>Mode</th><th>Status</th><th>Imported</th><th>Skipped</th><th>Admin</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($attendanceImports as $row): ?>
              <tr>
                <td><?= (int) $row['id'] ?></td>
                <td><?= e($row['period_name'] ?: $row['academic_year'] . ' / Sem ' . $row['semester']) ?></td>
                <td><?= e($row['import_mode']) ?></td>
                <td><?= e($row['status']) ?></td>
                <td><?= (int) $row['imported_rows'] ?></td>
                <td><?= (int) $row['skipped_rows'] ?></td>
                <td><?= e($row['imported_by'] ?: 'Unknown') ?></td>
                <td><?= e($row['created_at']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$attendanceImports): ?><tr><td colspan="8">No attendance imports recorded.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="table-card" style="margin-top:20px;">
        <h2>Result Audit Activity</h2>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Admin</th><th>Action</th><th>Reason</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($resultAudits as $row): ?>
              <tr><td><?= e($row['admin_name'] ?: 'Unknown') ?></td><td><?= e($row['action']) ?></td><td><?= e($row['reason'] ?: '-') ?></td><td><?= e($row['created_at']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$resultAudits): ?><tr><td colspan="4">No result audit activity recorded.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="table-card" style="margin-top:20px;">
        <h2>Moderation Reports</h2>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Reporter</th><th>Reason</th><th>Status</th><th>Reviewer</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($reports as $row): ?>
              <tr><td><?= e($row['reporter_name'] ?: 'Unknown') ?></td><td><?= e($row['reason']) ?></td><td><?= e($row['status']) ?></td><td><?= e($row['reviewer_name'] ?: 'Unassigned') ?></td><td><?= e($row['created_at']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$reports): ?><tr><td colspan="5">No moderation reports recorded.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
