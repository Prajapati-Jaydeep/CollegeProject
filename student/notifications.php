<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_login();
$currentUser = current_user();
$pdo = db();

// Open & mark read redirect handler
if (isset($_GET['open'])) {
    $openId = (int) $_GET['open'];
    if ($openId > 0) {
        $nStmt = $pdo->prepare('SELECT id, question_id, related_url FROM notifications WHERE id = :id AND recipient_id = :uid LIMIT 1');
        $nStmt->execute(['id' => $openId, 'uid' => $currentUser['id']]);
        $nRow = $nStmt->fetch();
        if ($nRow) {
            $pdo->prepare('UPDATE notifications SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP) WHERE id = :id AND recipient_id = :uid')
                ->execute(['id' => $openId, 'uid' => $currentUser['id']]);
            if (!empty($nRow['question_id'])) {
                redirect('student/question.php?id=' . (int) $nRow['question_id']);
            } elseif (!empty($nRow['related_url'])) {
                redirect((string) $nRow['related_url']);
            }
        }
    }
    redirect('student/notifications.php');
}

// Handle Mark All as Read / Mark Read
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'mark_all_read') {
        try {
            $up = $pdo->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE recipient_id = :uid AND read_at IS NULL');
            $up->execute(['uid' => $currentUser['id']]);
            flash_set('success', 'All notifications marked as read.');
        } catch (Throwable $e) {
            flash_set('error', 'Failed to update notifications: ' . $e->getMessage());
        }
        redirect('student/notifications.php');
    } elseif ($action === 'mark_read') {
        $notificationId = (int) ($_POST['id'] ?? 0);
        $up = $pdo->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE id = :id AND recipient_id = :uid');
        $up->execute(['id' => $notificationId, 'uid' => $currentUser['id']]);
        redirect('student/notifications.php' . (!empty($_GET['filter']) ? '?filter=' . urlencode((string) $_GET['filter']) : ''));
    }
}

$filter = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
$allowedFilters = ['all', 'unread', 'results', 'announcements', 'attendance', 'important'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$where = ['n.recipient_id = :uid'];
if ($filter === 'unread') {
    $where[] = 'n.read_at IS NULL';
} elseif ($filter === 'results') {
    $where[] = 'n.type IN ("result_published", "result_scheduled")';
} elseif ($filter === 'announcements') {
    $where[] = 'n.type = "result_announcement"';
} elseif ($filter === 'attendance') {
    $where[] = 'n.type IN ("ATTENDANCE_WARNING", "ATTENDANCE_CRITICAL", "ATTENDANCE_UPDATE")';
} elseif ($filter === 'important') {
    $where[] = 'n.type IN ("ATTENDANCE_CRITICAL", "ATTENDANCE_WARNING", "result_published", "result_announcement")';
}

$whereSql = implode(' AND ', $where);
$notifications = [];
try {
    $stmt = $pdo->prepare(
        "SELECT 
            n.id, n.title, n.message, n.type, n.related_url, n.read_at, n.created_at, n.question_id, n.source_type, n.source_id,
            q.title as question_title
         FROM notifications n
         LEFT JOIN questions q ON n.question_id = q.id
         WHERE {$whereSql}
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT 60"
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
        <?php
            if (is_faculty()) {
                require __DIR__ . '/../includes/faculty-sidebar.php';
            } elseif (is_admin()) {
                require __DIR__ . '/../includes/admin-sidebar.php';
            } else {
                require __DIR__ . '/../includes/sidebar.php';
            }
        ?>

        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <h1>Notifications</h1>
                    <p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);">
                        Attendance warnings, academic results, announcements, and community updates.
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

            <div class="feed-tabs" style="margin-bottom:16px;flex-wrap:wrap;">
                <?php foreach ([
                    'all' => 'All',
                    'unread' => 'Unread',
                    'attendance' => 'Attendance',
                    'results' => 'Results',
                    'announcements' => 'Announcements',
                    'important' => 'Important',
                ] as $fKey => $fLabel): ?>
                    <a href="?filter=<?= e($fKey) ?>" class="feed-tab <?= $filter === $fKey ? 'active' : '' ?>"><?= e($fLabel) ?></a>
                <?php endforeach; ?>
            </div>

            <div class="q-card-list">
                <?php if (empty($notifications)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        </div>
                        <h3>No notifications found</h3>
                        <p>There are no notifications matching this filter right now.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($notifications as $n):
                        $isUnread = empty($n['read_at']);
                        $isCritical = ($n['type'] ?? '') === 'ATTENDANCE_CRITICAL';
                        $isWarning = ($n['type'] ?? '') === 'ATTENDANCE_WARNING';
                        $borderColor = $isCritical ? '#DC2626' : ($isWarning ? '#D97706' : ($isUnread ? 'var(--primary)' : 'var(--border)'));
                    ?>
                        <div class="widget-card" style="padding:16px 20px;border-left:4px solid <?= $borderColor ?>;background:<?= $isUnread ? '#FAFBFD' : '#FFFFFF' ?>;margin-bottom:12px;">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                                <div style="flex:1 1 280px;">
                                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                                        <strong><?= e($n['title'] ?: 'Q2 Update') ?></strong>
                                        <?php if ($isUnread): ?>
                                            <span class="status-badge result-info">UNREAD</span>
                                        <?php endif; ?>
                                        <?php if ($isCritical): ?>
                                            <span class="status-badge result-fail">CRITICAL</span>
                                        <?php elseif ($isWarning): ?>
                                            <span class="status-badge result-warning">WARNING</span>
                                        <?php endif; ?>
                                    </div>
                                    <p style="margin:0 0 6px;font-size:14px;color:var(--text-main);font-weight:<?= $isUnread ? '600' : '400' ?>;">
                                        <?= e($n['message']) ?>
                                    </p>
                                    <small style="color:var(--text-muted);font-size:12px;"><?= time_ago($n['created_at']) ?> · <?= e(date('M j, Y g:i A', strtotime($n['created_at']))) ?></small>
                                </div>

                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                    <?php if (!empty($n['question_id']) || !empty($n['related_url'])): ?>
                                        <a href="<?= e(path_to('student/notifications.php?open=' . (int) $n['id'])) ?>" class="button primary compact" style="font-size:12px;">
                                            Open &rarr;
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($isUnread): ?>
                                        <form method="post" action="?filter=<?= e($filter) ?>" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="mark_read">
                                            <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                            <button type="submit" class="button secondary compact" style="font-size:12px;">Mark read</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>

        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
