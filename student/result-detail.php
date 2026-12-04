<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/result_helpers.php';
require_once __DIR__ . '/../includes/branding.php';

require_login();
$currentUser = current_user();
if (!is_student() || !$currentUser['allowed_student_id']) {
    http_response_code(403);
    exit('Access denied.');
}
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit('Result not found.');
}
$pdo = db();
$stmt = $pdo->prepare(
    'SELECT sr.*, s.full_name, s.enrollment_no, s.course AS roster_course, s.semester AS current_semester
     FROM student_results sr JOIN allowed_students s ON s.id = sr.student_id
     WHERE sr.id = :id AND sr.student_id = :student_id LIMIT 1'
);
$stmt->execute(['id' => $id, 'student_id' => $currentUser['allowed_student_id']]);
$result = $stmt->fetch();
if (!$result || !result_is_visible($result)) {
    http_response_code(404);
    exit('Result is unavailable or not published.');
}
$marksStmt = $pdo->prepare('SELECT * FROM result_subject_marks WHERE student_result_id = :id ORDER BY id');
$marksStmt->execute(['id' => $id]);
$marks = $marksStmt->fetchAll();
$collegeBranding = current_college_branding();
$activePage = 'results';
$title = 'Semester ' . (int) $result['semester'] . ' Result · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap app-container">
    <div class="app-3col-grid">
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>
        <main id="main" class="feed-main">
            <section class="table-card result-sheet">
                <div style="text-align:center;border-bottom:1px solid var(--border-light);padding-bottom:16px;">
                    <span class="auth-badge">Q2 RESULT DOCUMENT</span>
                    <?php if ($collegeBranding['logo_url']): ?><img src="<?= e($collegeBranding['logo_url']) ?>" alt="" style="display:block;width:56px;height:56px;object-fit:contain;margin:10px auto 4px;"><?php endif; ?>
                    <h1 style="margin:8px 0 2px;"><?= e($collegeBranding['name']) ?></h1>
                    <p style="margin:0 0 8px;color:var(--text-muted);"><?= e($collegeBranding['tagline']) ?></p>
                    <p style="margin:0;color:var(--text-muted);"><?= e($result['examination_name']) ?></p>
                </div>
                <div class="form-grid" style="grid-template-columns:1fr 1fr;margin-top:18px;">
                    <div><strong>Student Name</strong><p><?= e($result['full_name']) ?></p></div>
                    <div><strong>Enrollment Number</strong><p><?= e($result['enrollment_no']) ?></p></div>
                    <div><strong>Course</strong><p><?= e($result['course']) ?></p></div>
                    <div><strong>Semester</strong><p><?= (int) $result['semester'] ?></p></div>
                    <div><strong>Academic Year</strong><p><?= e($result['academic_year']) ?></p></div>
                    <div><strong>Declaration Date</strong><p><?= e(!empty($result['declaration_date']) ? date('d M Y', strtotime($result['declaration_date'])) : '—') ?></p></div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead><tr><th>Subject Code</th><th>Subject Name</th><th>Internal</th><th>External</th><th>Practical</th><th>Total</th><th>Credits</th><th>Grade</th><th>Grade Points</th></tr></thead>
                        <tbody>
                        <?php foreach ($marks as $mark): ?>
                            <tr>
                                <td><?= e($mark['subject_code']) ?></td><td><?= e($mark['subject_name']) ?></td>
                                <td><?= e((string) ($mark['internal_marks'] ?? '—')) ?><?= $mark['internal_max_marks'] !== null ? '/' . e((string) $mark['internal_max_marks']) : '' ?></td>
                                <td><?= e((string) ($mark['external_marks'] ?? '—')) ?><?= $mark['external_max_marks'] !== null ? '/' . e((string) $mark['external_max_marks']) : '' ?></td>
                                <td><?= e((string) ($mark['practical_marks'] ?? '—')) ?><?= $mark['practical_max_marks'] !== null ? '/' . e((string) $mark['practical_max_marks']) : '' ?></td>
                                <td><?= e((string) ($mark['total_marks'] ?? '—')) ?><?= $mark['maximum_marks'] !== null ? '/' . e((string) $mark['maximum_marks']) : '' ?></td>
                                <td><?= e((string) $mark['credits']) ?></td><td><?= e((string) ($mark['grade'] ?? '—')) ?></td><td><?= e((string) ($mark['grade_points'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="stat-grid" style="margin-top:18px;">
                    <div class="stat-card"><div><div class="stat-val"><?= e((string) ($result['total_marks'] ?? '—')) ?>/<?= e((string) ($result['maximum_marks'] ?? '—')) ?></div><div class="stat-lbl">Total Marks</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= e((string) ($result['percentage'] ?? '—')) ?>%</div><div class="stat-lbl">Percentage</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= e((string) ($result['sgpa'] ?? '—')) ?></div><div class="stat-lbl">SGPA</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= e((string) ($result['cgpa'] ?? '—')) ?></div><div class="stat-lbl">CGPA</div></div></div>
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:18px;flex-wrap:wrap;">
                    <?= result_status_badge($result['result_status']) ?>
                    <a class="button secondary compact" href="<?= e(path_to('student/result-print.php?id=' . (int) $result['id'])) ?>" target="_blank">Print / Save PDF</a>
                </div>
                <?php if (!empty($result['remarks'])): ?><p><strong>Remarks:</strong> <?= e($result['remarks']) ?></p><?php endif; ?>
                <?php if (!empty($result['backlog_subjects'])): ?><p><strong>Backlogs:</strong> <?= e($result['backlog_subjects']) ?></p><?php endif; ?>
            </section>
        </main>
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
