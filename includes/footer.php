<?php

declare(strict_types=1);

$user = current_user();
?>
<footer class="footer">
    <div class="wrap footer-inner">
        <div>
            <strong>Q2 — College Academic Community Portal</strong>
            <span class="footer-tagline">Ask. Learn. Share. Grow Together.</span>
            <span class="divider">·</span>
            <span>School of Computer Science, Shreyarth University</span>
        </div>
        <div class="footer-links">
            <a href="<?= e(path_to('index.php')) ?>">Home</a>
            <span class="divider">·</span>
            <a href="<?= e(path_to('student/categories.php')) ?>">Subjects</a>
            <span class="divider">·</span>
            <a href="<?= e(path_to('admin/login.php')) ?>">Admin Portal</a>
        </div>
    </div>
</footer>

<!-- Mobile Bottom Navigation for Touch Screens -->
<?php if ($user && $user['role'] === 'student'): ?>
<nav class="mobile-bottom-nav" aria-label="Mobile Navigation">
    <a href="<?= e(path_to('student/dashboard.php')) ?>" class="mobile-nav-item <?= ($activePage ?? '') === 'home' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        <span>Feed</span>
    </a>
    <a href="<?= e(path_to('student/search.php')) ?>" class="mobile-nav-item <?= ($activePage ?? '') === 'discover' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <span>Search</span>
    </a>
    <a href="<?= e(path_to('student/ask-question.php')) ?>" class="mobile-nav-item mobile-ask-btn">
        <span class="ask-circle">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        </span>
        <span>Ask</span>
    </a>
    <a href="<?= e(path_to('student/bookmarks.php')) ?>" class="mobile-nav-item <?= ($activePage ?? '') === 'bookmarks' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
        <span>Saved</span>
    </a>
    <a href="<?= e(path_to('student/attendance.php')) ?>" class="mobile-nav-item <?= ($activePage ?? '') === 'attendance' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h3M8 18h7"/></svg>
        <span>Attendance</span>
    </a>
    <a href="<?= e(path_to('student/profile.php')) ?>" class="mobile-nav-item <?= ($activePage ?? '') === 'profile' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        <span>Profile</span>
    </a>
</nav>
<?php endif; ?>

</body>
</html>
