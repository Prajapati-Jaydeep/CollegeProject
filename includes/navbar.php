<?php

declare(strict_types=1);

$user = current_user();
require_once __DIR__ . '/branding.php';
$collegeBranding = current_college_branding();
$homeLink = $user
    ? match ($user['role']) {
        'college_head' => path_to('college-head/dashboard.php'),
        'admin' => path_to('admin/dashboard.php'),
        default => path_to('student/dashboard.php'),
    }
    : path_to('index.php');
$tenantPortalUser = $user && in_array($user['role'], ['student', 'admin', 'college_head', 'faculty'], true);
$brandName = $collegeBranding['name'];
$brandTagline = $collegeBranding['tagline'];
if (!$collegeBranding['configured']) {
    if ($tenantPortalUser) {
        $brandName = 'College association unavailable';
        $brandTagline = 'Contact your college administrator.';
    } else {
        $brandName = 'Academic Community';
        $brandTagline = 'Ask. Learn. Share. Grow Together.';
    }
}
$shortName = trim((string) ($collegeBranding['short_name'] ?? ''));
$brandInitials = $collegeBranding['configured'] && $shortName !== ''
    ? mb_substr($shortName, 0, 3, 'UTF-8')
    : user_initials($brandName);
$navbarUnreadCount = 0;
$navbarNotifications = [];
if ($user && $user['role'] === 'student') {
    try {
        $navbarPdo = db();
        $navbarUnreadStmt = $navbarPdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_id=:uid AND read_at IS NULL');
        $navbarUnreadStmt->execute(['uid' => $user['id']]);
        $navbarUnreadCount = (int) $navbarUnreadStmt->fetchColumn();
        $navbarNotifStmt = $navbarPdo->prepare('SELECT id,title,message,type,source_type,source_id,related_url,read_at,created_at FROM notifications WHERE recipient_id=:uid ORDER BY created_at DESC LIMIT 5');
        $navbarNotifStmt->execute(['uid' => $user['id']]);
        $navbarNotifications = $navbarNotifStmt->fetchAll();
    } catch (Throwable) {}
}
?>
<header class="topbar">
    <div class="wrap nav">
        <a href="<?= e($homeLink) ?>" class="brand" aria-label="<?= e($brandName) ?> portal">
            <?php if ($collegeBranding['logo_url']): ?>
                <img class="brand-logo" src="<?= e($collegeBranding['logo_url']) ?>" alt="">
            <?php elseif ($tenantPortalUser): ?>
                <?php if ($collegeBranding['configured']): ?>
                    <span class="brand-icon" aria-hidden="true"><?= e($brandInitials) ?></span>
                <?php else: ?>
                    <span class="brand-icon" aria-hidden="true">!</span>
                <?php endif; ?>
            <?php else: ?>
                <span class="brand-icon" aria-hidden="true"><?= e($brandInitials) ?></span>
            <?php endif; ?>
            <span class="brand-copy">
                <strong class="brand-name"><?= e($brandName) ?></strong>
                <small class="brand-tagline"><?= e($brandTagline) ?></small>
            </span>
        </a>

        <?php if (!$user || $user['role'] === 'student'): ?>
        <form class="nav-search" action="<?= e(path_to('student/search.php')) ?>" method="GET">
            <svg class="nav-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input 
                type="search" 
                name="q" 
                class="nav-search-input" 
                placeholder="Search questions, subjects, code..." 
                value="<?= e($_GET['q'] ?? '') ?>"
                aria-label="Search questions"
            >
        </form>
        <?php endif; ?>

        <?php if ($user): ?>
            <button type="button" class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Open navigation menu" aria-controls="mobileNavigationDrawer" aria-expanded="false">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <line x1="4" y1="6" x2="20" y2="6"></line>
                    <line x1="4" y1="12" x2="20" y2="12"></line>
                    <line x1="4" y1="18" x2="20" y2="18"></line>
                </svg>
            </button>
        <?php endif; ?>

        <nav class="nav-links" aria-label="Primary navigation">
            <?php if (!$user): ?>
                <a class="nav-item" href="<?= e(path_to('result/public.php')) ?>">Check Result</a>
                <a class="nav-item" href="<?= e(path_to('auth/login.php')) ?>">Log in</a>
                <a class="nav-item" href="<?= e(path_to('college-registration.php')) ?>">Register College</a>
                <a class="button primary compact" href="<?= e(path_to('auth/register.php')) ?>">Join Q2</a>
            <?php elseif ($user['role'] === 'student'): ?>
                <a class="nav-item" href="<?= e(path_to('student/dashboard.php')) ?>" title="Feed">Feed</a>
                <a class="nav-item" href="<?= e(path_to('student/categories.php')) ?>" title="Categories">Subjects</a>
                <a class="nav-item" href="<?= e(path_to('student/results.php')) ?>" title="Academic Results">Results</a>
                <a class="button primary compact" href="<?= e(path_to('student/ask-question.php')) ?>">
                    <span>+ Ask Question</span>
                </a>
                <div style="position:relative;display:inline-block;" id="notificationBellContainer">
                    <button type="button" id="notificationBell" class="nav-avatar-btn" onclick="toggleNotificationDropdown()" aria-haspopup="true" aria-label="Notifications">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <span id="notificationUnreadBadge" class="badge-counter" style="<?= $navbarUnreadCount ? '' : 'display:none;' ?>"><?= (int) $navbarUnreadCount ?></span>
                    </button>
                    <div id="notificationDropdown" style="display:none;position:absolute;right:0;top:calc(100% + 8px);width:320px;background:#fff;border:1px solid var(--border);border-radius:10px;box-shadow:var(--shadow-lg);padding:8px;z-index:300;">
                        <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 8px;">
                            <b>Notifications</b>
                            <button type="button" id="markAllNotificationsRead" class="button secondary compact">Mark all read</button>
                        </div>
                        <div id="notificationDropdownList">
                        <?php if (!$navbarNotifications): ?>
                            <p style="padding:10px;color:var(--text-muted);font-size:13px;">No notifications yet.</p>
                        <?php endif; ?>
                        <?php foreach ($navbarNotifications as $notification): ?>
                            <a href="<?= e(path_to((string) ($notification['related_url'] ?: 'student/notifications.php'))) ?>" class="sidebar-link notification-dropdown-item" data-notification-id="<?= (int) $notification['id'] ?>" style="display:block;padding:9px 10px;border-left:3px solid <?= empty($notification['read_at']) ? 'var(--primary)' : 'transparent' ?>;">
                                <strong style="display:block;font-size:13px;"><?= e($notification['title'] ?: 'Q2 Update') ?></strong>
                                <span style="display:block;font-size:12px;color:var(--text-muted);"><?= e(truncate($notification['message'], 90)) ?></span>
                                <small style="color:var(--text-muted);"><?= e(time_ago($notification['created_at'])) ?></small>
                            </a>
                        <?php endforeach; ?>
                        </div>
                        <a href="<?= e(path_to('student/notifications.php')) ?>" class="sidebar-link" style="text-align:center;padding:8px;font-size:13px;">View all notifications</a>
                    </div>
                </div>
                
                <div style="position:relative; display:inline-block;" id="userMenuContainer">
                    <button type="button" class="nav-avatar-btn" onclick="toggleUserDropdown()" aria-haspopup="true">
                        <?= render_avatar($user['avatar'] ?? null, $user['name'], 28) ?>
                        <span><?= e($user['name']) ?></span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div id="userDropdown" style="display:none;position:absolute;right:0;top:calc(100% + 8px);width:210px;background:#fff;border:1px solid var(--border);border-radius:10px;box-shadow:var(--shadow-lg);padding:8px;z-index:200;">
                        <div style="padding:8px 12px;border-bottom:1px solid var(--border-light);margin-bottom:6px;">
                            <b style="display:block;font-size:13px;"><?= e($user['name']) ?></b>
                            <small style="color:var(--text-muted);font-size:11px;"><?= e($user['email']) ?></small>
                        </div>
                        <a href="<?= e(path_to('student/profile.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">My Profile</a>
                        <a href="<?= e(path_to('student/my-questions.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">My Questions</a>
                        <a href="<?= e(path_to('student/bookmarks.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Saved Bookmarks</a>
                        <a href="<?= e(path_to('student/results.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Academic Results</a>
                        <a href="<?= e(path_to('student/notifications.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Notifications</a>
                        <hr style="border:0;border-top:1px solid var(--border-light);margin:6px 0;">
                        <a href="<?= e(path_to('auth/logout.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;color:var(--error);">Log out</a>
                    </div>
                </div>
            <?php elseif ($user['role'] === 'college_head'): ?>
                <a class="nav-item" href="<?= e(path_to('college-head/dashboard.php')) ?>">College Head</a>
                <a class="nav-item" href="<?= e(path_to('college-head/admins.php')) ?>">Manage Admins</a>
                <a class="nav-item" href="<?= e(path_to('college-head/activity.php')) ?>">Activity</a>
                <a class="nav-item" href="<?= e(path_to('college-head/profile.php')) ?>">Profile &amp; Branding</a>
                <div style="position:relative;display:inline-block;" id="collegeHeadMenuContainer">
                    <button type="button" class="nav-avatar-btn" onclick="toggleCollegeHeadDropdown()" aria-haspopup="true">
                        <?= render_avatar($user['avatar'] ?? null, $user['name'], 28) ?>
                        <span><?= e($user['name']) ?></span>
                    </button>
                    <div id="collegeHeadDropdown" style="display:none;position:absolute;right:0;top:calc(100% + 8px);width:210px;background:#fff;border:1px solid var(--border);border-radius:10px;box-shadow:var(--shadow-lg);padding:8px;z-index:200;">
                        <a href="<?= e(path_to('college-head/dashboard.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Dashboard</a>
                        <a href="<?= e(path_to('college-head/admins.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Manage Admins</a>
                        <a href="<?= e(path_to('college-head/profile.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Profile &amp; Branding</a>
                        <hr style="border:0;border-top:1px solid var(--border-light);margin:6px 0;">
                        <a href="<?= e(path_to('auth/logout.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;color:var(--error);">Log out</a>
                    </div>
                </div>
            <?php elseif ($user['role'] === 'admin'): ?>
                <a class="nav-item" href="<?= e(path_to('admin/dashboard.php')) ?>">Dashboard</a>
                <a class="nav-item" href="<?= e(path_to('admin/students.php')) ?>">Students</a>
                <a class="nav-item" href="<?= e(path_to('admin/questions.php')) ?>">Questions</a>
                <a class="nav-item" href="<?= e(path_to('admin/categories.php')) ?>">Categories</a>
                <a class="nav-item" href="<?= e(path_to('admin/reports.php')) ?>">Reports</a>
                <div style="position:relative;display:inline-block;" id="adminMenuContainer">
                    <button type="button" class="nav-avatar-btn" onclick="toggleAdminDropdown()" aria-haspopup="true">
                        <?= render_avatar($user['avatar'] ?? null, $user['name'], 28) ?>
                        <span><?= e($user['name']) ?></span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div id="adminDropdown" style="display:none;position:absolute;right:0;top:calc(100% + 8px);width:210px;background:#fff;border:1px solid var(--border);border-radius:10px;box-shadow:var(--shadow-lg);padding:8px;z-index:200;">
                        <a href="<?= e(path_to('admin/profile.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">My Profile</a>
                        <a href="<?= e(path_to('admin/settings.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Settings</a>
                        <hr style="border:0;border-top:1px solid var(--border-light);margin:6px 0;">
                        <a href="<?= e(path_to('auth/logout.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;color:var(--error);">Log out</a>
                    </div>
                </div>
            <?php endif; ?>
        </nav>
    </div>
</header>

<script>
function toggleNotificationDropdown() {
    const el = document.getElementById('notificationDropdown');
    if (el) el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
}
function toggleUserDropdown() {
    const el = document.getElementById('userDropdown');
    if (el) {
        el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
    }
}
function toggleAdminDropdown() {
    const el = document.getElementById('adminDropdown');
    if (el) {
        el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
    }
}
function toggleCollegeHeadDropdown() {
    const el = document.getElementById('collegeHeadDropdown');
    if (el) {
        el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
    }
}
document.addEventListener('click', (e) => {
    const notificationContainer = document.getElementById('notificationBellContainer');
    const notificationDropdown = document.getElementById('notificationDropdown');
    if (notificationContainer && notificationDropdown && !notificationContainer.contains(e.target)) {
        notificationDropdown.style.display = 'none';
    }
    const container = document.getElementById('userMenuContainer');
    const dropdown = document.getElementById('userDropdown');
    if (container && dropdown && !container.contains(e.target)) {
        dropdown.style.display = 'none';
    }
    const adminContainer = document.getElementById('adminMenuContainer');
    const adminDropdown = document.getElementById('adminDropdown');
    if (adminContainer && adminDropdown && !adminContainer.contains(e.target)) {
        adminDropdown.style.display = 'none';
    }
    const collegeHeadContainer = document.getElementById('collegeHeadMenuContainer');
    const collegeHeadDropdown = document.getElementById('collegeHeadDropdown');
    if (collegeHeadContainer && collegeHeadDropdown && !collegeHeadContainer.contains(e.target)) {
        collegeHeadDropdown.style.display = 'none';
    }
});
</script>
