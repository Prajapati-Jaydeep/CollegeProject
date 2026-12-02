<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$pdo = db();
$resultId = (int) ($_GET['result_id'] ?? 0);
$where = '';
$params = [];
if ($resultId > 0) {
    $where = 'WHERE l.result_id = :result_id';
    $params['result_id'] = $resultId;
}
$stmt = $pdo->prepare(
    "SELECT l.*, u.full_name AS admin_name, s.full_name AS student_name, s.enrollment_no
     FROM result_audit_logs l
     LEFT JOIN users u ON u.id=l.admin_id
     LEFT JOIN student_results sr ON sr.id=l.result_id
     LEFT JOIN allowed_students s ON s.id=sr.student_id
     {$where}
     ORDER BY l.created_at DESC LIMIT 500"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();
$adminActive = 'results';
$title = 'Result Audit History · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container"><div class="admin-grid"><?php require __DIR__ . '/../includes/admin-sidebar.php'; ?><main id="main">
<div class="feed-header"><div><span class="auth-badge admin-badge">SENSITIVE RECORD HISTORY</span><h1>Result Audit History</h1></div><a class="button secondary compact" href="<?= e(path_to('admin/results.php')) ?>">← Results</a></div>
<div class="table-card"><div class="table-responsive"><table class="data-table"><thead><tr><th>Date / Time</th><th>Result</th><th>Action</th><th>Administrator</th><th>Reason</th><th>Changes</th></tr></thead><tbody>
<?php foreach ($logs as $log): ?><tr><td><?= e(date('d M Y H:i', strtotime($log['created_at']))) ?></td><td><?= e($log['student_name'] ?: 'Deleted / unavailable') ?><?= $log['enrollment_no'] ? ' · ' . e($log['enrollment_no']) : '' ?></td><td><?= e($log['action']) ?></td><td><?= e($log['admin_name'] ?: 'System') ?></td><td><?= e($log['reason'] ?: '—') ?></td><td><details><summary>View values</summary><small><strong>Before:</strong> <?= e((string) ($log['old_value'] ?: '—')) ?><br><strong>After:</strong> <?= e((string) ($log['new_value'] ?: '—')) ?></small></details></td></tr><?php endforeach; ?>
<?php if (!$logs): ?><tr><td colspan="6">No audit records found.</td></tr><?php endif; ?>
</tbody></table></div></div>
</main></div></div><?php require __DIR__ . '/../includes/footer.php'; ?>
