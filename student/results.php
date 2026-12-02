<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/result_helpers.php';

require_student();
$currentUser = current_user();
if (is_admin()) {
    redirect('admin/results.php');
}
$studentId = $currentUser['allowed_student_id'];
if (!$studentId) {
    flash_set('error', 'Your account is not linked to an official student roster record.');
    redirect('student/profile.php');
}

$pdo = db();
$studentStmt = $pdo->prepare('SELECT * FROM allowed_students WHERE id = :id LIMIT 1');
$studentStmt->execute(['id' => $studentId]);
$student = $studentStmt->fetch();
if (!$student) {
    http_response_code(403);
    exit('Your account is no longer linked to an official student roster record.');
}
$_SESSION['user_name'] = (string) $student['full_name'];
$_SESSION['user_course'] = (string) $student['course'];
$_SESSION['user_semester'] = (int) $student['semester'];

$searchEnrollment = strtoupper(trim((string) ($_GET['enrollment_no'] ?? $student['enrollment_no'] ?? '')));
$semesterFilter = trim((string) ($_GET['semester'] ?? ''));
$examTypeFilter = result_normalize_exam_type((string) ($_GET['exam_type'] ?? ''));
$academicYearFilter = trim((string) ($_GET['academic_year'] ?? ''));
$searchError = null;

if ($searchEnrollment !== '' && !preg_match('/^[0-9A-Z.-]{3,40}$/', $searchEnrollment)) {
    $searchError = 'Enter a valid enrollment number.';
} elseif ($searchEnrollment !== '' && strtoupper((string) $student['enrollment_no']) !== $searchEnrollment) {
    $searchError = 'This enrollment number is invalid or is not linked to your signed-in account. Use public lookup to check another student.';
}
if ($semesterFilter !== '' && !filter_var($semesterFilter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]])) {
    $searchError = 'Select a valid semester.';
    $semesterFilter = '';
}

$academicYearsList = $pdo->query('SELECT academic_year FROM academic_years ORDER BY academic_year DESC')->fetchAll(PDO::FETCH_COLUMN);

$allResults = [];
if ($searchError === null) {
    $resultStmt = $pdo->prepare(
        'SELECT * FROM student_results
         WHERE student_id = :student_id
         ORDER BY semester ASC, academic_year DESC, examination_type ASC, attempt_number DESC, id DESC'
    );
    $resultStmt->execute(['student_id' => $studentId]);
    $allResults = $resultStmt->fetchAll();
}
$visibleResults = array_values(array_filter($allResults, 'result_is_visible'));
if ($academicYearFilter !== '') {
    $visibleResults = array_values(array_filter($visibleResults, fn($r) => $r['academic_year'] === $academicYearFilter));
}

// Group visible results by semester AND examination_type so Mid-Sem & Final-Sem never overwrite each other
$resultsBySemAndExam = [];
foreach ($visibleResults as $row) {
    $semNum = (int) $row['semester'];
    $eType = result_normalize_exam_type((string) ($row['examination_type'] ?? 'FINAL_SEM')) ?: 'FINAL_SEM';
    if (!isset($resultsBySemAndExam[$semNum][$eType])) {
        $resultsBySemAndExam[$semNum][$eType] = $row;
    }
}

$marksByResult = [];
if ($visibleResults) {
    $resultIds = array_map(static fn(array $result): int => (int) $result['id'], $visibleResults);
    $marksStmt = $pdo->prepare(
        'SELECT * FROM result_subject_marks WHERE student_result_id IN (' .
        implode(',', array_fill(0, count($resultIds), '?')) . ') ORDER BY student_result_id, id'
    );
    $marksStmt->execute($resultIds);
    foreach ($marksStmt->fetchAll() as $mark) {
        $marksByResult[(int) $mark['student_result_id']][] = $mark;
    }
}

$activeExamTypesToRender = $examTypeFilter !== '' ? [$examTypeFilter] : ['MID_SEM', 'FINAL_SEM'];

$activePage = 'results';
$title = 'My Academic Results · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap app-container">
    <?= flash_render() ?>
    <div class="app-3col-grid">
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <span class="auth-badge">ACADEMIC RECORD</span>
                    <h1>My Academic Results</h1>
                    <p style="margin:4px 0 0;color:var(--text-muted);"><?= e($student['full_name'] ?? '') ?> · <?= e($student['enrollment_no'] ?? '') ?> · <?= e($student['course'] ?? '') ?></p>
                </div>
            </div>

            <form method="get" class="form-card student-result-search" style="margin-bottom:18px;">
                <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));align-items:end;gap:12px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="result-enrollment">Enrollment Number</label>
                        <input id="result-enrollment" name="enrollment_no" value="<?= e($searchEnrollment) ?>" autocomplete="off" required>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="result-semester-filter">Semester</label>
                        <select id="result-semester-filter" name="semester">
                            <option value="">All semesters (1–<?= (int) ($student['semester'] ?? 1) ?>)</option>
                            <?php for ($optionSemester = 1; $optionSemester <= max(1, (int) ($student['semester'] ?? 1)); $optionSemester++): ?>
                                <option value="<?= $optionSemester ?>" <?= (string) $optionSemester === $semesterFilter ? 'selected' : '' ?>>Semester <?= $optionSemester ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="result-exam-type">Examination Type</label>
                        <select id="result-exam-type" name="exam_type">
                            <option value="">Mid-Sem &amp; Final-Sem</option>
                            <option value="MID_SEM" <?= $examTypeFilter === 'MID_SEM' ? 'selected' : '' ?>>Mid-Semester Exam</option>
                            <option value="FINAL_SEM" <?= $examTypeFilter === 'FINAL_SEM' ? 'selected' : '' ?>>Final-Semester Exam</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="result-ay-filter">Academic Year</label>
                        <select id="result-ay-filter" name="academic_year">
                            <option value="">All Years</option>
                            <?php foreach ($academicYearsList as $ay): ?>
                                <option value="<?= e($ay) ?>" <?= $academicYearFilter === $ay ? 'selected' : '' ?>><?= e($ay) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="button primary" type="submit">Search Result</button>
                </div>
            </form>

            <?php if ($searchError): ?>
                <div class="alert-banner alert-error" role="alert"><span class="alert-icon">!</span><span class="alert-text"><?= e($searchError) ?></span></div>
            <?php endif; ?>

            <div class="stat-grid">
                <div class="stat-card"><div><div class="stat-val"><?= e($student['course'] ?? '—') ?></div><div class="stat-lbl">Course</div></div></div>
                <div class="stat-card"><div><div class="stat-val"><?= (int) ($student['semester'] ?? 0) ?></div><div class="stat-lbl">Current Semester</div></div></div>
                <div class="stat-card"><div><div class="stat-val"><?= count($visibleResults) ?></div><div class="stat-lbl">Published Results</div></div></div>
            </div>

            <div class="q-card-list" style="margin-top:18px;">
                <?php
                    $currentSemester = (int) ($student['semester'] ?? 0);
                    $semesterStart = $semesterFilter !== '' ? (int) $semesterFilter : 1;
                    $semesterEnd = $semesterFilter !== '' ? (int) $semesterFilter : $currentSemester;
                ?>
                <?php if ($semesterFilter !== '' && (int) $semesterFilter > $currentSemester): ?>
                    <article class="q-card"><h2>Semester <?= (int) $semesterFilter ?></h2><?= result_status_badge('NOT APPLICABLE') ?><p style="margin:8px 0 0;color:var(--text-muted);">This semester is beyond your current academic progression.</p></article>
                <?php elseif (!$searchError): ?>
                    <?php for ($semester = $semesterEnd; $semester >= $semesterStart; $semester--): ?>
                        <?php foreach ($activeExamTypesToRender as $etKey):
                            $row = $resultsBySemAndExam[$semester][$etKey] ?? null;
                            $availability = result_availability($pdo, $studentId, $semester, $academicYearFilter ?: null, null, $etKey);
                            $semesterAnnouncement = $availability['announcement'] ?? null;
                            // Skip empty non-announced cards when viewing ALL semesters + ALL exam types if nothing exists for Mid-Sem in past semesters, UNLESS user specifically filtered
                            if (!$row && $availability['code'] === 'RESULT_NOT_AVAILABLE' && $semesterFilter === '' && $examTypeFilter === '' && $etKey === 'MID_SEM' && $semester < $currentSemester) {
                                continue;
                            }
                        ?>
                        <article class="q-card">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                                <div>
                                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                        <h2 style="margin:0;">Semester <?= $semester ?> — <?= e(result_exam_type_short($etKey)) ?></h2>
                                        <?= result_status_badge($etKey) ?>
                                    </div>
                                    <?php if ($row): ?>
                                        <p style="margin:6px 0;color:var(--text-muted);">
                                            <?= e($row['examination_name']) ?> (<?= e($row['academic_year']) ?>) ·
                                            Published <?= e(!empty($row['published_at']) ? date('d M Y', strtotime($row['published_at'])) : '—') ?>
                                            <?php if (!empty($row['sgpa'])): ?> · SGPA <?= e((string) $row['sgpa']) ?><?php endif; ?>
                                        </p>
                                    <?php elseif ($availability['code'] === 'RESULT_ANNOUNCED' || $availability['code'] === 'RESULT_PENDING'): ?>
                                        <p style="margin:8px 0 4px;"><strong>STATUS: NOT YET DECLARED</strong></p>
                                        <?php if ($semesterAnnouncement && !empty($semesterAnnouncement['expected_date'])): ?>
                                            <p style="margin:4px 0;color:#1D4ED8;font-weight:600;">
                                                Expected Date: <?= e(date('d F Y', strtotime($semesterAnnouncement['expected_date']))) ?><?= !empty($semesterAnnouncement['expected_time']) ? ' at ' . e(date('g:i A', strtotime($semesterAnnouncement['expected_time']))) : '' ?>
                                            </p>
                                        <?php endif; ?>
                                        <p style="margin:4px 0;color:var(--text-muted);">
                                            <?= e($availability['message']) ?>
                                        </p>
                                    <?php elseif ($availability['code'] === 'RESULT_WITHHELD'): ?>
                                        <p style="margin:6px 0;color:var(--text-muted);">This result is currently withheld. Contact the college administration for details.</p>
                                    <?php else: ?>
                                        <p style="margin:6px 0;color:var(--text-muted);">Result information is currently unavailable. Please contact your college administration.</p>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <?php if ($row): ?>
                                        <?= result_status_badge($row['result_status']) ?>
                                    <?php elseif ($availability['code'] === 'RESULT_ANNOUNCED' || $availability['code'] === 'RESULT_PENDING'): ?>
                                        <?= result_status_badge('PENDING') ?>
                                    <?php elseif ($availability['code'] === 'RESULT_WITHHELD'): ?>
                                        <?= result_status_badge('WITHHELD') ?>
                                    <?php else: ?>
                                        <?= result_status_badge('NOT AVAILABLE') ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($row): ?>
                                <?php if (!empty($marksByResult[(int) $row['id']])): ?>
                                    <div class="table-responsive" style="margin-top:14px;">
                                        <table class="data-table">
                                            <thead><tr><th>Subject</th><th>Total</th><th>Credits</th><th>Grade</th></tr></thead>
                                            <tbody><?php foreach ($marksByResult[(int) $row['id']] as $mark): ?>
                                                <tr>
                                                    <td><?= e($mark['subject_code']) ?> — <?= e($mark['subject_name']) ?></td>
                                                    <td><?= e((string) ($mark['total_marks'] ?? '—')) ?><?= $mark['maximum_marks'] !== null ? '/' . e((string) $mark['maximum_marks']) : '' ?></td>
                                                    <td><?= e((string) $mark['credits']) ?></td>
                                                    <td><?= e((string) ($mark['grade'] ?? '—')) ?></td>
                                                </tr>
                                            <?php endforeach; ?></tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <p style="margin:12px 0 0;color:var(--text-muted);">No subject marks were entered for this published result.</p>
                                <?php endif; ?>
                                <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
                                    <a class="button primary compact" href="<?= e(path_to('student/result-detail.php?id=' . (int) $row['id'])) ?>">View Detailed Result</a>
                                    <a class="button secondary compact" href="<?= e(path_to('student/result-print.php?id=' . (int) $row['id'])) ?>" target="_blank">Print / PDF</a>
                                </div>
                            <?php endif; ?>
                        </article>
                        <?php endforeach; ?>
                    <?php endfor; ?>
                <?php endif; ?>
            </div>
        </main>
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
