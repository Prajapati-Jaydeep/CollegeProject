<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/result_helpers.php';
require_once __DIR__ . '/../includes/captcha.php';

$pdo = db();
$result = null;
$announcement = null;
$availability = null;
$student = null;
$resultPending = false;
$searched = false;
$error = null;
$enrollment = '';
$semester = '';
$examType = 'FINAL_SEM';
$academicYear = '';

$academicYearsList = $pdo->query('SELECT academic_year FROM academic_years ORDER BY academic_year DESC')->fetchAll(PDO::FETCH_COLUMN);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $enrollment = strtoupper(trim((string) ($_POST['enrollment_no'] ?? '')));
    $semester = trim((string) ($_POST['semester'] ?? ''));
    $examType = result_normalize_exam_type((string) ($_POST['examination_type'] ?? 'FINAL_SEM')) ?: 'FINAL_SEM';
    $academicYear = trim((string) ($_POST['academic_year'] ?? ''));
    $captcha = trim((string) ($_POST['captcha'] ?? ''));
    $searched = true;

    $now = time();
    $_SESSION['result_search_window'] = $_SESSION['result_search_window'] ?? ['start' => $now, 'count' => 0];
    $window = &$_SESSION['result_search_window'];
    if ($now - (int) $window['start'] > 60) {
        $window = ['start' => $now, 'count' => 0];
    }
    $window['count']++;
    if ((int) $window['count'] > 10) {
        $error = 'Too many search attempts. Please wait one minute and try again.';
    } elseif ($enrollment === '' || $semester === '') {
        $error = 'Enrollment number and semester are required.';
    } elseif (!preg_match('/^[0-9A-Z.-]{3,40}$/', $enrollment)) {
        $error = 'Please enter a valid enrollment number.';
    } elseif (!filter_var($semester, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]])) {
        $error = 'Please select a valid semester.';
    } elseif (!captcha_verify('result_lookup', $captcha)) {
        $error = 'The security code is incorrect or expired. Refresh the code and try again.';
    } else {
        try {
            $studentStmt = $pdo->prepare('SELECT id, full_name, course, semester FROM allowed_students WHERE enrollment_no = :enrollment LIMIT 1');
            $studentStmt->execute(['enrollment' => $enrollment]);
            $student = $studentStmt->fetch();
            if (!$student) {
                $error = 'No student record was found for this enrollment number.';
            } else {
                $availability = result_availability($pdo, (int) $student['id'], (int) $semester, $academicYear ?: null, null, $examType);
                $result = $availability['result'];
                $announcement = $availability['announcement'];
                $resultPending = in_array($availability['code'], ['RESULT_PENDING', 'RESULT_ANNOUNCED', 'RESULT_WITHHELD'], true);
            }
        } catch (Throwable $e) {
            error_log('Public result lookup failed: ' . $e->getMessage());
            $error = 'Results are temporarily unavailable. Please try again later.';
        }
    }
}

$title = 'Check Your Result · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap public-result-page" style="max-width:780px;margin:32px auto;">
    <?= flash_render() ?>
    <div class="auth-card" style="max-width:none;">
        <div class="auth-header">
            <span class="auth-badge">PUBLIC RESULT PORTAL</span>
            <h1>Check Your Result</h1>
            <p>Enter your university enrollment number, semester, and examination type to view Mid-Sem or Final-Sem results.</p>
        </div>

        <form class="public-result-form" method="post" action="">
            <?= csrf_field() ?>
            <div class="public-result-form-grid">
                <div class="form-group">
                    <label for="enrollment_no">Roll / Enrollment Number</label>
                    <input id="enrollment_no" name="enrollment_no" value="<?= e($enrollment) ?>" maxlength="40" required autocomplete="off" placeholder="e.g. 2402104107">
                </div>
                <div class="form-group">
                    <label for="semester">Semester</label>
                    <input id="semester" name="semester" type="number" min="1" max="255" value="<?= e($semester) ?>" required placeholder="Enter semester (e.g. 4)">
                </div>
                <div class="form-group">
                    <label for="examination_type">Examination Type</label>
                    <select id="examination_type" name="examination_type" required>
                        <option value="FINAL_SEM" <?= $examType === 'FINAL_SEM' ? 'selected' : '' ?>>Final-Semester Examination</option>
                        <option value="MID_SEM" <?= $examType === 'MID_SEM' ? 'selected' : '' ?>>Mid-Semester Examination</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="academic_year">Academic Year (Optional)</label>
                    <select id="academic_year" name="academic_year">
                        <option value="">Latest Available</option>
                        <?php foreach ($academicYearsList as $ay): ?>
                            <option value="<?= e($ay) ?>" <?= $academicYear === $ay ? 'selected' : '' ?>><?= e($ay) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?= captcha_widget('result_lookup', 'result-lookup-captcha') ?>
            <button class="button primary full-width" type="submit">Search Result</button>
        </form>

        <?php if ($error): ?>
            <div class="alert-banner alert-error" style="margin-top:18px;">
                <span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($resultPending): ?>
            <section class="table-card" style="margin-top:20px;padding:22px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                    <h2 style="margin:0;">Semester <?= (int) $semester ?> — <?= e(result_exam_type_short($examType)) ?> Result</h2>
                    <?= result_status_badge('PENDING') ?>
                </div>
                <p style="margin:12px 0 6px;"><strong>STATUS: NOT YET DECLARED</strong></p>
                <?php if ($announcement && !empty($announcement['expected_date'])): ?>
                    <p style="margin:4px 0;color:#1D4ED8;">Expected Date: <strong><?= e(date('d F Y', strtotime($announcement['expected_date']))) ?><?= !empty($announcement['expected_time']) ? ' at ' . e(date('g:i A', strtotime($announcement['expected_time']))) : '' ?></strong></p>
                <?php endif; ?>
                <?php if ($announcement): ?>
                    <p style="margin:8px 0 0;"><strong>Message from Administration:</strong><br><?= nl2br(e($announcement['announcement_message'])) ?></p>
                <?php else: ?>
                    <p style="margin:8px 0 0;color:var(--text-muted);"><?= e($availability['message'] ?? 'The result is not published yet. Please check again later.') ?></p>
                <?php endif; ?>
            </section>
        <?php elseif ($searched && !$error && !$result): ?>
            <section class="table-card" style="margin-top:20px;padding:22px;">
                <h2 style="margin:0 0 8px;">Semester <?= (int) $semester ?> — <?= e(result_exam_type_short($examType)) ?> Result</h2>
                <p style="margin:0;color:var(--text-muted);">Result information is currently unavailable. Please contact your college administration.</p>
            </section>
        <?php elseif ($result && result_is_visible($result)): ?>
            <?php
                $marksStmt = $pdo->prepare('SELECT * FROM result_subject_marks WHERE student_result_id = :id ORDER BY id');
                $marksStmt->execute(['id' => $result['id']]);
                $marks = $marksStmt->fetchAll();
            ?>
            <section class="table-card" style="margin-top:20px;padding:22px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
                    <div>
                        <h2 style="margin:0;"><?= e($result['full_name']) ?> — Semester <?= (int) $semester ?></h2>
                        <small style="color:var(--text-muted);"><?= e($result['examination_name']) ?> · <?= e($result['academic_year']) ?></small>
                    </div>
                    <?= result_status_badge($examType) ?>
                </div>
                <div class="stat-grid" style="grid-template-columns:repeat(3,1fr);">
                    <div class="stat-card"><div><div class="stat-val"><?= e((string) ($result['sgpa'] ?? '—')) ?></div><div class="stat-lbl">SGPA</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= e((string) ($result['total_marks'] ?? '—')) ?></div><div class="stat-lbl">Total Marks</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= result_status_badge($result['result_status']) ?></div><div class="stat-lbl">Status</div></div></div>
                </div>
                <?php if ($marks): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead><tr><th>Code</th><th>Subject</th><th>Internal</th><th>External</th><th>Total</th><th>Credits</th><th>Grade</th></tr></thead>
                        <tbody>
                        <?php foreach ($marks as $mark): ?>
                            <tr>
                                <td><?= e($mark['subject_code']) ?></td><td><?= e($mark['subject_name']) ?></td>
                                <td><?= e((string) ($mark['internal_marks'] ?? '—')) ?></td><td><?= e((string) ($mark['external_marks'] ?? '—')) ?></td>
                                <td><?= e((string) ($mark['total_marks'] ?? '—')) ?></td><td><?= e((string) $mark['credits']) ?></td><td><?= e((string) ($mark['grade'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <p style="font-size:12px;color:var(--text-muted);margin-top:14px;">Public document: Q2 result information. This view does not replace an official university marksheet.</p>
            </section>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
