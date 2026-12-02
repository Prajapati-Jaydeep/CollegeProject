<?php

declare(strict_types=1);

$activePage = $activePage ?? '';
$user = current_user();

$unreadCount = 0;
if ($user) {
    try {
        $pdo = db();
        $notifStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_id = :uid AND read_at IS NULL');
        $notifStmt->execute(['uid' => $user['id']]);
        $unreadCount = (int) $notifStmt->fetchColumn();
    } catch (Throwable) {
        $unreadCount = 0;
    }
}
?>
<aside class="app-sidebar-left" aria-label="Student navigation menu">
    <div class="sidebar-menu">
        <a href="<?= e(path_to('student/dashboard.php')) ?>" class="sidebar-link <?= $activePage === 'home' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            <span>Home Feed</span>
        </a>
        <a href="<?= e(path_to('student/search.php')) ?>" class="sidebar-link <?= $activePage === 'discover' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span>Discover</span>
        </a>
        <a href="<?= e(path_to('student/categories.php')) ?>" class="sidebar-link <?= $activePage === 'categories' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
            <span>Subjects</span>
        </a>
        <a href="<?= e(path_to('student/my-questions.php')) ?>" class="sidebar-link <?= $activePage === 'my-questions' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <span>My Questions</span>
        </a>
        <a href="<?= e(path_to('student/bookmarks.php')) ?>" class="sidebar-link <?= $activePage === 'bookmarks' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
            <span>Bookmarks</span>
        </a>
        <a href="<?= e(path_to('student/notifications.php')) ?>" class="sidebar-link <?= $activePage === 'notifications' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            <span>Notifications</span>
            <?php if ($unreadCount > 0): ?>
                <span class="badge-counter"><?= $unreadCount ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e(path_to('student/profile.php')) ?>" class="sidebar-link <?= $activePage === 'profile' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>Profile</span>
        </a>
    </div>

    <div class="sidebar-action-box">
        <a href="<?= e(path_to('student/ask-question.php')) ?>" class="button primary full-width">
            <span>+ Ask a Question</span>
        </a>
    </div>
</aside>
