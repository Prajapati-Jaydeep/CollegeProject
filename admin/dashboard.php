<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/local_debug.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$adminUser = current_user();
$pdo = db();

$stats = [
    'registered_students' => 0,
    'roster_students'     => 0,
    'questions'           => 0,
    'answers'             => 0,
    'categories'          => 0,
    'pending_reports'     => 0,
    'results_total'       => 0,
    'results_published'   => 0,
    'results_draft'       => 0,
    'result_announcements'=> 0,
];

$recentStudents = [];
$recentQuestions = [];
$pendingReports = [];

try {
    $stats['registered_students'] = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE role = "student"')->fetchColumn();
    $stats['roster_students']     = (int) $pdo->query('SELECT COUNT(*) FROM allowed_students')->fetchColumn();
    $stats['questions']           = (int) $pdo->query('SELECT COUNT(*) FROM questions')->fetchColumn();
    $stats['answers']             = (int) $pdo->query('SELECT COUNT(*) FROM answers')->fetchColumn();
    $stats['categories']          = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $stats['pending_reports']     = (int) $pdo->query('SELECT COUNT(*) FROM reports WHERE status = "pending"')->fetchColumn();
    try {
        $stats['results_total'] = (int) $pdo->query('SELECT COUNT(*) FROM student_results')->fetchColumn();
        $stats['results_published'] = (int) $pdo->query("SELECT COUNT(*) FROM student_results WHERE publication_status='PUBLISHED'")->fetchColumn();
        $stats['results_draft'] = (int) $pdo->query("SELECT COUNT(*) FROM student_results WHERE publication_status='DRAFT'")->fetchColumn();
        $stats['result_announcements'] = (int) $pdo->query('SELECT COUNT(*) FROM result_announcements')->fetchColumn();
    } catch (Throwable) {}

    // Recent registered students
    $stQuery = $pdo->query(
        'SELECT u.id, u.full_name, u.email, u.created_at, s.enrollment_no, s.course, s.semester 
         FROM users u 
         LEFT JOIN allowed_students s ON u.allowed_student_id = s.id 
         WHERE u.role = "student" 
         ORDER BY u.created_at DESC 
         LIMIT 5'
    );
    $recentStudents = $stQuery->fetchAll();

    // Recent questions
    $qQuery = $pdo->query(
        'SELECT q.id, q.title, q.created_at, q.status, u.full_name as author_name, c.name as category_name 
         FROM questions q 
         JOIN users u ON q.author_id = u.id 
         JOIN categories c ON q.category_id = c.id 
         ORDER BY q.created_at DESC 
         LIMIT 5'
    );
    $recentQuestions = $qQuery->fetchAll();

    // Pending reports
    $rQuery = $pdo->query(
        'SELECT r.id, r.reason, r.created_at, u.full_name as reporter_name,
                r.question_id, r.answer_id, r.comment_id
         FROM reports r 
         JOIN users u ON r.reporter_id = u.id 
         WHERE r.status = "pending" 
         ORDER BY r.created_at DESC 
         LIMIT 5'
    );
    $pendingReports = $rQuery->fetchAll();

} catch (Throwable $e) {
    flash_set('error', 'Dashboard query error: ' . $e->getMessage());
}

$adminActive = 'dashboard';
$title = 'Admin Dashboard · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>

    <div class="admin-grid">
        <!-- 1. ADMIN SIDEBAR -->
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>

        <!-- 2. MAIN ADMIN CONTENT -->
        <main id="main">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
                <div>
                    <span class="auth-badge admin-badge">ADMINISTRATION CONSOLE</span>
                    <h1 style="font-size:24px;font-weight:850;margin:4px 0 0;">System Overview</h1>
                    <p style="color:var(--text-muted);font-size:13px;margin:0;">
                        <?= e(current_college_branding()['name']) ?> · Portal Status
                    </p>
                </div>

                <div style="display:flex;gap:10px;">
                    <a href="<?= e(path_to('admin/students.php#csv-import')) ?>" class="button primary compact">
                        <span>+ Import Roster CSV</span>
                    </a>
                    <a href="<?= e(path_to('admin/categories.php#add-category')) ?>" class="button secondary compact">
                        <span>+ Add Subject</span>
                    </a>
                </div>
            </div>

            <!-- Stats Grid (Section 9) -->
            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background:#EEF4FF;color:var(--primary);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    </div>
                    <div>
                        <div class="stat-val"><?= $stats['registered_students'] ?></div>
                        <div class="stat-lbl">Active Students</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon" style="background:#F0FDF4;color:#16A34A;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                    </div>
                    <div>
                        <div class="stat-val"><?= $stats['roster_students'] ?></div>
                        <div class="stat-lbl">Roster Total</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon" style="background:#EFF6FF;color:#2563EB;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </div>
                    <div>
                        <div class="stat-val"><?= $stats['questions'] ?></div>
                        <div class="stat-lbl">Questions</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon" style="background:#FAF5FF;color:#9333EA;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <div>
                        <div class="stat-val"><?= $stats['answers'] ?></div>
                        <div class="stat-lbl">Answers</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon" style="background:#FFFBEB;color:#D97706;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                    </div>
                    <div>
                        <div class="stat-val"><?= $stats['categories'] ?></div>
                        <div class="stat-lbl">Subjects</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon" style="background:#FEF2F2;color:#DC2626;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                    </div>
                    <div>
                        <div class="stat-val"><?= $stats['pending_reports'] ?></div>
                        <div class="stat-lbl">Pending Reports</div>
                    </div>
                </div>
            </div>

            <div class="table-card" style="margin-bottom:18px;">
                <div class="table-header">
                    <h2>Result Portal</h2>
                    <a href="<?= e(path_to('admin/results.php')) ?>" style="font-size:13px;font-weight:700;">Manage Results &rarr;</a>
                </div>
                <div class="stat-grid" style="margin:0;">
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['results_total'] ?></div><div class="stat-lbl">Total Results</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['results_published'] ?></div><div class="stat-lbl">Published Results</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['results_draft'] ?></div><div class="stat-lbl">Draft Results</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['result_announcements'] ?></div><div class="stat-lbl">Announcements</div></div></div>
                </div>
                <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
                    <a href="<?= e(path_to('admin/add-result.php')) ?>" class="button primary compact">Add Result</a>
                    <a href="<?= e(path_to('admin/import-results.php')) ?>" class="button secondary compact">Bulk Upload</a>
                    <a href="<?= e(path_to('admin/announcements.php')) ?>" class="button secondary compact">Manage Announcements</a>
                    <a href="<?= e(path_to('admin/subjects.php')) ?>" class="button secondary compact">Manage Subjects</a>
                </div>
            </div>

            <!-- Recent Questions Table -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Recent Academic Questions</h2>
                    <a href="<?= e(path_to('admin/questions.php')) ?>" style="font-size:13px;font-weight:700;">View All &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Question Title</th>
                                <th>Student Author</th>
                                <th>Status</th>
                                <th>Posted</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentQuestions)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted);">No questions recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentQuestions as $q): ?>
                                    <tr>
                                        <td><span class="tag-label"><?= e($q['category_name']) ?></span></td>
                                        <td><strong><?= e(truncate($q['title'], 55)) ?></strong></td>
                                        <td><?= e($q['author_name']) ?></td>
                                        <td><span class="status-badge <?= e($q['status']) ?>"><?= strtoupper(e($q['status'])) ?></span></td>
                                        <td><?= time_ago($q['created_at']) ?></td>
                                        <td>
                                            <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>" class="button secondary compact" style="font-size:11px;" target="_blank">
                                                Inspect
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Students Table -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Recently Registered Students</h2>
                    <a href="<?= e(path_to('admin/students.php')) ?>" style="font-size:13px;font-weight:700;">Manage Roster &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Enrollment No</th>
                                <th>Full Name</th>
                                <th>Official Email</th>
                                <th>Course &amp; Semester</th>
                                <th>Registered</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentStudents)): ?>
                                <tr><td colspan="5" style="text-align:center;padding:24px;color:var(--text-muted);">No registered students found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentStudents as $s): ?>
                                    <tr>
                                        <td><code><?= e($s['enrollment_no'] ?? 'N/A') ?></code></td>
                                        <td><strong><?= e($s['full_name']) ?></strong></td>
                                        <td><?= e($s['email']) ?></td>
                                        <td><?= e($s['course'] ?? 'CS') ?> (Sem <?= (int) ($s['semester'] ?? 0) ?>)</td>
                                        <td><?= time_ago($s['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pending Reports Warning (if any) -->
            <?php if (!empty($pendingReports)): ?>
            <div class="table-card" style="border-left: 4px solid var(--error);">
                <div class="table-header">
                    <h2 style="color:var(--error-text);">Pending Content Moderation Queue</h2>
                    <a href="<?= e(path_to('admin/reports.php')) ?>" class="button danger compact">Review Reports (<?= count($pendingReports) ?>)</a>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Target</th>
                                <th>Report Reason</th>
                                <th>Reported By</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingReports as $r): ?>
                                <tr>
                                    <td>
                                        <strong>
                                            <?= !empty($r['question_id']) ? 'Question #' . $r['question_id'] : (!empty($r['answer_id']) ? 'Answer #' . $r['answer_id'] : 'Comment #' . $r['comment_id']) ?>
                                        </strong>
                                    </td>
                                    <td><?= e($r['reason']) ?></td>
                                    <td><?= e($r['reporter_name']) ?></td>
                                    <td><?= time_ago($r['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
