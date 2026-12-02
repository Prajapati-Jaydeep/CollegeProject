<?php

declare(strict_types=1);

$adminActive = $adminActive ?? 'dashboard';

// Fetch pending reports count for admin badge
$pendingReportsCount = 0;
try {
    $pdo = db();
    $repStmt = $pdo->query('SELECT COUNT(*) FROM reports WHERE status = "pending"');
    $pendingReportsCount = (int) $repStmt->fetchColumn();
} catch (Throwable) {}
?>
<aside class="admin-sidebar" aria-label="Administrator navigation">
    <div class="sidebar-menu">
        <a href="<?= e(path_to('admin/profile.php')) ?>" class="sidebar-link <?= $adminActive === 'profile' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>My Profile</span>
        </a>
        <a href="<?= e(path_to('admin/dashboard.php')) ?>" class="sidebar-link <?= $adminActive === 'dashboard' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
            <span>Overview</span>
        </a>

        <a href="<?= e(path_to('admin/students.php')) ?>" class="sidebar-link <?= $adminActive === 'students' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Students Roster</span>
        </a>
        <a href="<?= e(path_to('admin/results.php')) ?>" class="sidebar-link <?= $adminActive === 'results' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/></svg>
            <span>Results</span>
        </a>
        <a href="<?= e(path_to('admin/attendance.php')) ?>" class="sidebar-link <?= $adminActive === 'attendance' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h3M8 18h7"/></svg>
            <span>Attendance Management</span>
        </a>

        <a href="<?= e(path_to('admin/questions.php')) ?>" class="sidebar-link <?= $adminActive === 'questions' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <span>Questions</span>
        </a>

        <a href="<?= e(path_to('admin/answers.php')) ?>" class="sidebar-link <?= $adminActive === 'answers' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>Answers</span>
        </a>

        <a href="<?= e(path_to('admin/categories.php')) ?>" class="sidebar-link <?= $adminActive === 'categories' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
            <span>Categories</span>
        </a>

        <a href="<?= e(path_to('admin/reports.php')) ?>" class="sidebar-link <?= $adminActive === 'reports' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
            <span>Reports</span>
            <?php if ($pendingReportsCount > 0): ?>
                <span class="badge-counter" style="background:var(--error);"><?= $pendingReportsCount ?></span>
            <?php endif; ?>
        </a>

        <a href="<?= e(path_to('admin/settings.php')) ?>" class="sidebar-link <?= $adminActive === 'settings' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            <span>System Settings</span>
        </a>

        <hr style="border:0;border-top:1px solid var(--border-light);margin:10px 0;">

        <a href="<?= e(path_to('auth/logout.php')) ?>" class="sidebar-link" style="color:var(--error);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span>Log out</span>
        </a>
    </div>
</aside>
