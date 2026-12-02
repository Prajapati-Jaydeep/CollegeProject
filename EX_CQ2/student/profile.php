<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();
$pdo = db();

// Handle Bio update
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    require_csrf();
    $bio = trim((string) ($_POST['bio'] ?? ''));

    try {
        $stmt = $pdo->prepare('UPDATE users SET bio = :bio WHERE id = :id');
        $stmt->execute(['bio' => $bio, 'id' => $currentUser['id']]);
        flash_set('success', 'Profile bio updated.');
        redirect('student/profile.php');
    } catch (Throwable $e) {
        flash_set('error', 'Failed to update bio: ' . $e->getMessage());
    }
}

// Fetch Full Student Info & Stats
$studentData = [];
$stats = ['questions' => 0, 'answers' => 0, 'bookmarks' => 0];

try {
    $stmt = $pdo->prepare(
        'SELECT 
            u.id, u.full_name, u.email, u.bio, u.created_at,
            s.enrollment_no, s.course, s.semester
         FROM users u
         LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
         WHERE u.id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $currentUser['id']]);
    $studentData = $stmt->fetch() ?: [];

    // Stats
    $qCount = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE author_id = :uid AND status != "hidden"');
    $qCount->execute(['uid' => $currentUser['id']]);
    $stats['questions'] = (int) $qCount->fetchColumn();

    $aCount = $pdo->prepare('SELECT COUNT(*) FROM answers WHERE author_id = :uid AND is_hidden = 0');
    $aCount->execute(['uid' => $currentUser['id']]);
    $stats['answers'] = (int) $aCount->fetchColumn();

    $bCount = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = :uid');
    $bCount->execute(['uid' => $currentUser['id']]);
    $stats['bookmarks'] = (int) $bCount->fetchColumn();

} catch (Throwable $e) {
    flash_set('error', 'Database error: ' . $e->getMessage());
}

$activePage = 'profile';
$title = 'Student Profile · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: PROFILE -->
        <main id="main" class="feed-main">
            <div class="form-card" style="margin-bottom:20px;">
                <div style="display:flex;align-items:center;gap:20px;border-bottom:1px solid var(--border-light);padding-bottom:24px;margin-bottom:24px;flex-wrap:wrap;">
                    <span class="avatar-badge" style="width:72px;height:72px;font-size:26px;background:<?= avatar_bg($studentData['full_name'] ?? 'User') ?>;">
                        <?= user_initials($studentData['full_name'] ?? 'User') ?>
                    </span>
                    <div>
                        <span class="auth-badge">VERIFIED STUDENT ROSTER</span>
                        <h1 style="font-size:24px;font-weight:850;margin:6px 0 4px;"><?= e($studentData['full_name'] ?? $currentUser['name']) ?></h1>
                        <p style="color:var(--text-muted);margin:0;font-size:13px;">
                            <?= e($studentData['course'] ?? 'Computer Science') ?>
                            <?= !empty($studentData['semester']) ? ('· Semester ' . (int)$studentData['semester']) : '' ?>
                            · Enrollment: <code><?= e($studentData['enrollment_no'] ?? 'Verified') ?></code>
                        </p>
                    </div>
                </div>

                <!-- Academic Stats Row -->
                <div style="display:grid;grid-template-columns:repeat(3, 1fr);gap:14px;margin-bottom:28px;">
                    <div style="background:var(--bg-page);border:1px solid var(--border);border-radius:var(--radius-md);padding:14px;text-align:center;">
                        <span style="display:block;font-size:22px;font-weight:850;color:var(--primary);"><?= $stats['questions'] ?></span>
                        <span style="font-size:12px;font-weight:650;color:var(--text-muted);">Questions Asked</span>
                    </div>
                    <div style="background:var(--bg-page);border:1px solid var(--border);border-radius:var(--radius-md);padding:14px;text-align:center;">
                        <span style="display:block;font-size:22px;font-weight:850;color:#059669;"><?= $stats['answers'] ?></span>
                        <span style="font-size:12px;font-weight:650;color:var(--text-muted);">Answers Contributed</span>
                    </div>
                    <div style="background:var(--bg-page);border:1px solid var(--border);border-radius:var(--radius-md);padding:14px;text-align:center;">
                        <span style="display:block;font-size:22px;font-weight:850;color:#D97706;"><?= $stats['bookmarks'] ?></span>
                        <span style="font-size:12px;font-weight:650;color:var(--text-muted);">Bookmarks Saved</span>
                    </div>
                </div>

                <!-- Edit Bio Form -->
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="form-group">
                        <label for="bio">Student Academic Bio / Interests</label>
                        <textarea 
                            id="bio" 
                            name="bio" 
                            rows="4" 
                            placeholder="Share your interests (e.g. Distributed systems, Web Dev, Java, AI), project goals, or hobbies..."
                        ><?= e($studentData['bio'] ?? '') ?></textarea>
                        <small class="form-hint">Visible to classmates when viewing questions or answers you contribute.</small>
                    </div>

                    <div class="form-group">
                        <label>University Email</label>
                        <input type="text" value="<?= e($studentData['email'] ?? $currentUser['email']) ?>" disabled style="background:#F3F4F6;cursor:not-allowed;">
                        <small class="form-hint">Email is tied to official Shreyarth University records and cannot be altered.</small>
                    </div>

                    <button type="submit" class="button primary">Save Bio</button>
                </form>
            </div>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
