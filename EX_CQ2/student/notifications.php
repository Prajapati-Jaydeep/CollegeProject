<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();
$pdo = db();

// Handle Mark All as Read
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_all_read') {
    require_csrf();
    try {
        $up = $pdo->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE recipient_id = :uid AND read_at IS NULL');
        $up->execute(['uid' => $currentUser['id']]);
        flash_set('success', 'All notifications marked as read.');
    } catch (Throwable $e) {
        flash_set('error', 'Failed to update notifications: ' . $e->getMessage());
    }
    redirect('student/notifications.php');
}

// Fetch notifications
$notifications = [];
try {
    $stmt = $pdo->prepare(
        'SELECT 
            n.id, n.message, n.type, n.read_at, n.created_at, n.question_id,
            q.title as question_title
         FROM notifications n
         LEFT JOIN questions q ON n.question_id = q.id
         WHERE n.recipient_id = :uid
         ORDER BY n.created_at DESC
         LIMIT 40'
    );
    $stmt->execute(['uid' => $currentUser['id']]);
    $notifications = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Error loading notifications: ' . $e->getMessage());
}

$activePage = 'notifications';
$title = 'Notifications · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: NOTIFICATIONS -->
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <h1>Notifications</h1>
                    <p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);">
                        Updates on questions you posted, responses from classmates, and campus alerts.
                    </p>
                </div>

                <?php if (!empty($notifications)): ?>
                    <form method="POST" action="">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="button secondary compact" style="font-size:12px;">Mark all as read</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="q-card-list">
                <?php if (empty($notifications)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        </div>
                        <h3>No notifications yet</h3>
                        <p>When someone answers your query or comments on your explanation, you will see it here.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($notifications as $n): ?>
                        <div class="widget-card" style="padding:16px 20px;border-left: 4px solid <?= empty($n['read_at']) ? 'var(--primary)' : 'var(--border)' ?>;background: <?= empty($n['read_at']) ? '#FAFBFD' : '#FFFFFF' ?>;">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
                                <div>
                                    <p style="margin:0 0 6px;font-size:14px;color:var(--text-main);font-weight:<?= empty($n['read_at']) ? '700' : '500' ?>;">
                                        <?= e($n['message']) ?>
                                    </p>
                                    <small style="color:var(--text-muted);font-size:12px;"><?= time_ago($n['created_at']) ?></small>
                                </div>

                                <?php if (!empty($n['question_id'])): ?>
                                    <a href="<?= e(path_to('student/question.php?id=' . (int) $n['question_id'])) ?>" class="button secondary compact" style="font-size:12px;flex-shrink:0;">
                                        View &rarr;
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
