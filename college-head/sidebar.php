<?php
$collegeHeadActive = $collegeHeadActive ?? 'dashboard';
?>
<aside class="admin-sidebar" aria-label="College Head navigation">
  <div class="sidebar-menu">
    <a href="<?= e(path_to('college-head/dashboard.php')) ?>" class="sidebar-link <?= $collegeHeadActive === 'dashboard' ? 'active' : '' ?>">
      <span>College Overview</span>
    </a>
    <a href="<?= e(path_to('college-head/admins.php')) ?>" class="sidebar-link <?= $collegeHeadActive === 'admins' ? 'active' : '' ?>">
      <span>Manage Admins</span>
    </a>
    <a href="<?= e(path_to('college-head/activity.php')) ?>" class="sidebar-link <?= $collegeHeadActive === 'activity' ? 'active' : '' ?>">
      <span>Admin Activity</span>
    </a>
    <a href="<?= e(path_to('college-head/profile.php')) ?>" class="sidebar-link <?= $collegeHeadActive === 'profile' ? 'active' : '' ?>">
      <span>Profile &amp; Branding</span>
    </a>
    <hr style="border:0;border-top:1px solid var(--border-light);margin:10px 0;">
    <a href="<?= e(path_to('auth/logout.php')) ?>" class="sidebar-link" style="color:var(--error);"><span>Log out</span></a>
  </div>
</aside>
