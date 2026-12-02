<?php

declare(strict_types=1);

$user = current_user();
$homeLink = $user ? ($user['role'] === 'admin' ? path_to('admin/dashboard.php') : path_to('student/dashboard.php')) : path_to('index.php');
?>
<header class="topbar">
    <div class="wrap nav">
        <a href="<?= e($homeLink) ?>" class="brand" aria-label="Q2 - College Academic Community Portal">
            <span class="brand-icon" aria-hidden="true">Q2</span>
            <span class="brand-copy">
                <strong class="brand-name">Q2</strong>
                <small class="brand-tagline">College Academic Community Portal</small>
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

        <nav class="nav-links" aria-label="Primary navigation">
            <?php if (!$user): ?>
                <a class="nav-item" href="<?= e(path_to('auth/login.php')) ?>">Log in</a>
                <a class="button primary compact" href="<?= e(path_to('auth/register.php')) ?>">Join Q2</a>
            <?php elseif ($user['role'] === 'student'): ?>
                <a class="nav-item" href="<?= e(path_to('student/dashboard.php')) ?>" title="Feed">Feed</a>
                <a class="nav-item" href="<?= e(path_to('student/categories.php')) ?>" title="Categories">Subjects</a>
                <a class="button primary compact" href="<?= e(path_to('student/ask-question.php')) ?>">
                    <span>+ Ask Question</span>
                </a>
                
                <div style="position:relative; display:inline-block;" id="userMenuContainer">
                    <button type="button" class="nav-avatar-btn" onclick="toggleUserDropdown()" aria-haspopup="true">
                        <span class="avatar-badge" style="width:28px;height:28px;font-size:11px;background:<?= avatar_bg($user['name']) ?>;">
                            <?= user_initials($user['name']) ?>
                        </span>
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
                        <a href="<?= e(path_to('student/notifications.php')) ?>" class="sidebar-link" style="padding:7px 10px;font-size:13px;">Notifications</a>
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
                <a class="button secondary compact" href="<?= e(path_to('auth/logout.php')) ?>" style="color:var(--error);">Log out</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<script>
function toggleUserDropdown() {
    const el = document.getElementById('userDropdown');
    if (el) {
        el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
    }
}
document.addEventListener('click', (e) => {
    const container = document.getElementById('userMenuContainer');
    const dropdown = document.getElementById('userDropdown');
    if (container && dropdown && !container.contains(e.target)) {
        dropdown.style.display = 'none';
    }
});
</script>
