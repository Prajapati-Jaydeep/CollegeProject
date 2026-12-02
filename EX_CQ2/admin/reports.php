<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$adminUser = current_user();
$pdo = db();

// Handle moderation actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $reportId = (int) ($_POST['report_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($reportId > 0) {
        try {
            if ($action === 'dismiss') {
                $stmt = $pdo->prepare('UPDATE reports SET status = "dismissed", reviewed_by = :aid, reviewed_at = CURRENT_TIMESTAMP WHERE id = :id');
                $stmt->execute(['aid' => $adminUser['id'], 'id' => $reportId]);
                flash_set('success', 'Report #' . $reportId . ' dismissed.');
            } elseif ($action === 'resolve') {
                $stmt = $pdo->prepare('UPDATE reports SET status = "resolved", reviewed_by = :aid, reviewed_at = CURRENT_TIMESTAMP WHERE id = :id');
                $stmt->execute(['aid' => $adminUser['id'], 'id' => $reportId]);
                flash_set('success', 'Report #' . $reportId . ' marked as resolved.');
            } elseif ($action === 'hide_and_resolve') {
                // Fetch report targets
                $rStmt = $pdo->prepare('SELECT question_id, answer_id, comment_id FROM reports WHERE id = :id LIMIT 1');
                $rStmt->execute(['id' => $reportId]);
                $target = $rStmt->fetch();

                if ($target) {
                    if (!empty($target['question_id'])) {
                        $pdo->prepare('UPDATE questions SET status = "hidden" WHERE id = :qid')->execute(['qid' => $target['question_id']]);
                    } elseif (!empty($target['answer_id'])) {
                        $pdo->prepare('UPDATE answers SET is_hidden = 1 WHERE id = :aid')->execute(['aid' => $target['answer_id']]);
                    } elseif (!empty($target['comment_id'])) {
                        $pdo->prepare('UPDATE comments SET is_hidden = 1 WHERE id = :cid')->execute(['cid' => $target['comment_id']]);
                    }

                    $stmt = $pdo->prepare('UPDATE reports SET status = "resolved", reviewed_by = :aid, reviewed_at = CURRENT_TIMESTAMP WHERE id = :id');
                    $stmt->execute(['aid' => $adminUser['id'], 'id' => $reportId]);
                    flash_set('success', 'Reported content has been hidden and report resolved.');
                }
            }
        } catch (Throwable $e) {
            flash_set('error', 'Action failed: ' . $e->getMessage());
        }
    }
    redirect('admin/reports.php');
}

// Fetch reports
$reports = [];
try {
    $stmt = $pdo->query(
        'SELECT 
            r.id, r.reason, r.status, r.created_at, r.reviewed_at,
            r.question_id, r.answer_id, r.comment_id,
            u.full_name as reporter_name,
            q.title as question_title,
            a.body as answer_body,
            c.body as comment_body
         FROM reports r
         JOIN users u ON r.reporter_id = u.id
         LEFT JOIN questions q ON r.question_id = q.id
         LEFT JOIN answers a ON r.answer_id = a.id
         LEFT JOIN comments c ON r.comment_id = c.id
         ORDER BY (r.status = "pending") DESC, r.created_at DESC
         LIMIT 100'
    );
    $reports = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Query error: ' . $e->getMessage());
}

$adminActive = 'reports';
$title = 'Reports & Moderation · Admin Q2';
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
                <h1 style="font-size:24px;font-weight:850;margin:0 0 4px;">Content Moderation &amp; Reports</h1>
                <p style="color:var(--text-muted);font-size:13px;margin:0;">
                    Review student reports regarding community violations, incorrect questions, or spam.
                </p>
            </div>

            <div class="table-card">
                <div class="table-header">
                    <h2>Moderation Queue (<?= count($reports) ?>)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Target Content</th>
                                <th>Reason Reported</th>
                                <th>Reported By</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reports)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:28px;color:var(--text-muted);">No reports submitted. All clear!</td></tr>
                            <?php else: ?>
                                <?php foreach ($reports as $r): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($r['question_id'])): ?>
                                                <strong>Question:</strong>
                                                <a href="<?= e(path_to('student/question.php?id=' . (int) $r['question_id'])) ?>" target="_blank">
                                                    <?= e(truncate($r['question_title'] ?? ('#' . $r['question_id']), 45)) ?>
                                                </a>
                                            <?php elseif (!empty($r['answer_id'])): ?>
                                                <strong>Answer #<?= (int) $r['answer_id'] ?>:</strong>
                                                <small style="color:var(--text-muted);display:block;"><?= e(truncate($r['answer_body'] ?? '', 45)) ?></small>
                                            <?php elseif (!empty($r['comment_id'])): ?>
                                                <strong>Comment:</strong>
                                                <small style="color:var(--text-muted);display:block;"><?= e(truncate($r['comment_body'] ?? '', 45)) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($r['reason']) ?></td>
                                        <td><?= e($r['reporter_name']) ?></td>
                                        <td>
                                            <span class="status-badge <?= e($r['status']) ?>">
                                                <?= strtoupper(e($r['status'])) ?>
                                            </span>
                                        </td>
                                        <td><?= time_ago($r['created_at']) ?></td>
                                        <td>
                                            <?php if ($r['status'] === 'pending'): ?>
                                                <div style="display:flex;gap:6px;">
                                                    <form method="POST" action="" style="display:inline;">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="hide_and_resolve">
                                                        <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                                                        <button type="submit" class="button danger compact" style="font-size:11px;padding:4px 8px;">
                                                            Hide &amp; Resolve
                                                        </button>
                                                    </form>

                                                    <form method="POST" action="" style="display:inline;">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="dismiss">
                                                        <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                                                        <button type="submit" class="button secondary compact" style="font-size:11px;padding:4px 8px;">
                                                            Dismiss
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <small style="color:var(--text-muted);"><?= time_ago($r['reviewed_at'] ?? $r['created_at']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
