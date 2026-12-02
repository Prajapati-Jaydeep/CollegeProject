<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/captcha.php';
require_once __DIR__ . '/../includes/result_helpers.php';
require_once __DIR__ . '/../includes/notification_helpers.php';

require_admin();
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$prefillStudentId = (int) ($_GET['student_id'] ?? 0);
$prefillSemester = (int) ($_GET['semester'] ?? 0);
$prefillExamType = result_normalize_exam_type((string) ($_GET['exam_type'] ?? ''));

$row = null;
$marks = [];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM student_results WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Result not found.');
    }
    $marksStmt = $pdo->prepare('SELECT * FROM result_subject_marks WHERE student_result_id = :id ORDER BY id');
    $marksStmt->execute(['id' => $id]);
    $marks = $marksStmt->fetchAll();
}

$students = $pdo->query('SELECT id, enrollment_no, full_name, course, semester FROM allowed_students ORDER BY full_name')->fetchAll();
$catalog = $pdo->query('SELECT id, subject_code, subject_name, course, semester, credits, maximum_marks FROM result_subjects_catalog WHERE active=1 ORDER BY course, semester, subject_code')->fetchAll();
$academicYears = $pdo->query('SELECT academic_year FROM academic_years ORDER BY is_current DESC, academic_year DESC')->fetchAll(PDO::FETCH_COLUMN);

$prefillStudent = null;
if (!$row && $prefillStudentId > 0) {
    foreach ($students as $st) {
        if ((int) $st['id'] === $prefillStudentId) {
            $prefillStudent = $st;
            break;
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    if (!captcha_verify('admin_result_submission', (string) ($_POST['captcha'] ?? ''))) {
        flash_set('error', 'The security code is incorrect or expired. Refresh the code and try again.');
        redirect('admin/add-result.php' . ($id > 0 ? '?id=' . $id : ''));
    }

    $studentId = (int) ($_POST['student_id'] ?? 0);
    $course = trim((string) ($_POST['course'] ?? ''));
    $semester = (int) ($_POST['semester'] ?? 0);
    $academicYear = trim((string) ($_POST['academic_year'] ?? ''));
    $examinationType = result_normalize_exam_type((string) ($_POST['examination_type'] ?? 'FINAL_SEM'));
    if ($examinationType === '') {
        $examinationType = 'FINAL_SEM';
    }
    $examinationName = trim((string) ($_POST['examination_name'] ?? ''));
    if ($examinationName === '') {
        $examinationName = result_exam_type_label($examinationType);
    }
    $attemptNumber = max(1, (int) ($_POST['attempt_number'] ?? 1));
    $declarationDate = trim((string) ($_POST['declaration_date'] ?? ''));
    $resultStatus = trim((string) ($_POST['result_status'] ?? 'PENDING'));
    $publicationStatus = ($_POST['save_action'] ?? '') === 'publish' ? 'PUBLISHED' : 'DRAFT';
    $errors = [];

    if ($studentId <= 0 || $course === '' || $semester < 1 || $academicYear === '' || $examinationName === '') {
        $errors[] = 'Student, course, semester, academic year and examination name are required.';
    }
    if (!in_array($examinationType, ['MID_SEM', 'FINAL_SEM'], true)) {
        $errors[] = 'Examination type must be Mid-Sem or Final-Sem.';
    }

    $subjectRows = $_POST['subjects'] ?? [];
    if (!is_array($subjectRows) || !$subjectRows) {
        $errors[] = 'Add at least one subject.';
    }

    if ($errors) {
        flash_set('error', implode(' ', $errors));
    } else {
        $totalMarks = 0.0;
        $maximumMarks = 0.0;
        $totalCredits = 0.0;
        $creditsEarned = 0.0;
        $backlogs = [];
        $preparedSubjects = [];
        foreach ($subjectRows as $subject) {
            $code = strtoupper(trim((string) ($subject['subject_code'] ?? '')));
            $name = trim((string) ($subject['subject_name'] ?? ''));
            if ($code === '' || $name === '') {
                $errors[] = 'Every subject requires a code and name.';
                continue;
            }
            $values = [];
            foreach (['internal', 'external', 'practical', 'viva'] as $field) {
                $valueKey = $field . '_marks';
                $maxKey = $field . '_max_marks';
                $value = trim((string) ($subject[$valueKey] ?? ''));
                $max = trim((string) ($subject[$maxKey] ?? ''));
                $values[$valueKey] = $value !== '' ? (float) $value : null;
                $values[$maxKey] = $max !== '' ? (float) $max : null;
                if ($values[$valueKey] !== null && $values[$maxKey] !== null && $values[$valueKey] > $values[$maxKey]) {
                    $errors[] = "{$code}: {$field} marks cannot exceed maximum marks.";
                }
            }
            $subjectTotal = array_sum(array_filter([$values['internal_marks'], $values['external_marks'], $values['practical_marks'], $values['viva_marks']], fn($v) => $v !== null));
            $subjectMax = array_sum(array_filter([$values['internal_max_marks'], $values['external_max_marks'], $values['practical_max_marks'], $values['viva_max_marks']], fn($v) => $v !== null));
            $credits = (float) ($subject['credits'] ?? 0);
            $status = trim((string) ($subject['subject_status'] ?? 'PASS'));
            $totalMarks += $subjectTotal;
            $maximumMarks += $subjectMax;
            $totalCredits += $credits;
            if ($status === 'PASS') {
                $creditsEarned += $credits;
            }
            if (in_array($status, ['FAIL', 'ATKT', 'ABSENT', 'WITHHELD'], true)) {
                $backlogs[] = $code;
            }

            $subjectId = (int) ($subject['subject_id'] ?? 0);
            if ($subjectId <= 0) {
                $catLookup = $pdo->prepare('SELECT id FROM result_subjects_catalog WHERE UPPER(subject_code) = :code AND LOWER(TRIM(course)) = LOWER(TRIM(:course)) AND semester = :sem LIMIT 1');
                $catLookup->execute(['code' => $code, 'course' => $course, 'sem' => $semester]);
                $subjectId = (int) $catLookup->fetchColumn();
            }

            $preparedSubjects[] = [
                'subject_id' => $subjectId > 0 ? $subjectId : null,
                'subject_code' => $code,
                'subject_name' => $name,
                'internal_marks' => $values['internal_marks'],
                'internal_max_marks' => $values['internal_max_marks'],
                'external_marks' => $values['external_marks'],
                'external_max_marks' => $values['external_max_marks'],
                'practical_marks' => $values['practical_marks'],
                'practical_max_marks' => $values['practical_max_marks'],
                'viva_marks' => $values['viva_marks'],
                'viva_max_marks' => $values['viva_max_marks'],
                'total_marks' => $subjectTotal,
                'maximum_marks' => $subjectMax ?: null,
                'credits' => $credits,
                'grade' => trim((string) ($subject['grade'] ?? '')) ?: null,
                'grade_points' => trim((string) ($subject['grade_points'] ?? '')) !== '' ? (float) $subject['grade_points'] : null,
                'subject_status' => $status,
            ];
        }

        if ($errors) {
            flash_set('error', implode(' ', $errors));
        } else {
            $totalMarksInput = trim((string) ($_POST['total_marks'] ?? ''));
            $maximumMarksInput = trim((string) ($_POST['maximum_marks'] ?? ''));
            $totalMarks = $totalMarksInput !== '' ? (float) $totalMarksInput : $totalMarks;
            $maximumMarks = $maximumMarksInput !== '' ? (float) $maximumMarksInput : $maximumMarks;
            $percentage = $maximumMarks > 0 ? round(($totalMarks / $maximumMarks) * 100, 2) : null;
            $sgpa = trim((string) ($_POST['sgpa'] ?? '')) !== '' ? (float) $_POST['sgpa'] : null;
            $cgpa = trim((string) ($_POST['cgpa'] ?? '')) !== '' ? (float) $_POST['cgpa'] : null;

            try {
                $pdo->beginTransaction();

                // Resolve normalized relational FKs (course_id, semester_id, academic_year_id, examination_id)
                $courseIdStmt = $pdo->prepare('SELECT id FROM courses WHERE LOWER(TRIM(course_name)) = LOWER(TRIM(:c)) LIMIT 1');
                $courseIdStmt->execute(['c' => $course]);
                $courseId = (int) $courseIdStmt->fetchColumn() ?: null;

                $semesterId = null;
                if ($courseId) {
                    $semIdStmt = $pdo->prepare('SELECT id FROM semesters WHERE course_id = :cid AND semester_number = :num LIMIT 1');
                    $semIdStmt->execute(['cid' => $courseId, 'num' => $semester]);
                    $semesterId = (int) $semIdStmt->fetchColumn() ?: null;
                }

                $ayIdStmt = $pdo->prepare('SELECT id FROM academic_years WHERE academic_year = :ay LIMIT 1');
                $ayIdStmt->execute(['ay' => $academicYear]);
                $academicYearId = (int) $ayIdStmt->fetchColumn();
                if (!$academicYearId) {
                    $pdo->prepare('INSERT IGNORE INTO academic_years (academic_year, status) VALUES (:ay, "ACTIVE")')->execute(['ay' => $academicYear]);
                    $ayIdStmt->execute(['ay' => $academicYear]);
                    $academicYearId = (int) $ayIdStmt->fetchColumn() ?: null;
                }

                $examStmt = $pdo->prepare(
                    'SELECT id FROM examinations
                     WHERE examination_type = :etype AND exam_name = :ename
                       AND (course_id <=> :cid) AND (semester_id <=> :sid) AND (academic_year_id <=> :ayid)
                     LIMIT 1'
                );
                $examStmt->execute([
                    'etype' => $examinationType,
                    'ename' => $examinationName,
                    'cid' => $courseId,
                    'sid' => $semesterId,
                    'ayid' => $academicYearId,
                ]);
                $examinationId = (int) $examStmt->fetchColumn();
                if (!$examinationId) {
                    $pdo->prepare(
                        'INSERT INTO examinations (exam_name, examination_type, course_id, semester_id, academic_year_id, exam_date, status)
                         VALUES (:ename, :etype, :cid, :sid, :ayid, :edate, "COMPLETED")'
                    )->execute([
                        'ename' => $examinationName,
                        'etype' => $examinationType,
                        'cid' => $courseId,
                        'sid' => $semesterId,
                        'ayid' => $academicYearId,
                        'edate' => $declarationDate !== '' ? $declarationDate : null,
                    ]);
                    $examinationId = (int) $pdo->lastInsertId();
                }

                $oldJson = $row ? json_encode($row) : null;
                $scheduled = trim((string) ($_POST['scheduled_publish_at'] ?? ''));
                $scheduledValue = $scheduled !== '' ? str_replace('T', ' ', $scheduled) . ':00' : null;
                $publishedAt = $publicationStatus === 'PUBLISHED' && !$scheduledValue ? date('Y-m-d H:i:s') : null;
                $summary = [
                    'student_id' => $studentId,
                    'course' => $course,
                    'course_id' => $courseId,
                    'semester' => $semester,
                    'semester_id' => $semesterId,
                    'academic_year' => $academicYear,
                    'academic_year_id' => $academicYearId,
                    'examination_name' => $examinationName,
                    'examination_type' => $examinationType,
                    'examination_id' => $examinationId,
                    'attempt_number' => $attemptNumber,
                    'total_marks' => $totalMarks,
                    'maximum_marks' => $maximumMarks ?: null,
                    'percentage' => $percentage,
                    'sgpa' => $sgpa,
                    'cgpa' => $cgpa,
                    'total_credits' => trim((string) ($_POST['total_credits'] ?? '')) !== '' ? (float) $_POST['total_credits'] : $totalCredits,
                    'credits_earned' => trim((string) ($_POST['credits_earned'] ?? '')) !== '' ? (float) $_POST['credits_earned'] : $creditsEarned,
                    'backlog_subjects' => $backlogs ? implode(', ', $backlogs) : null,
                    'remarks' => trim((string) ($_POST['remarks'] ?? '')) ?: null,
                    'result_status' => $resultStatus,
                    'publication_status' => $publicationStatus,
                    'declaration_date' => $declarationDate !== '' ? $declarationDate : null,
                    'published_at' => $publishedAt,
                    'scheduled_publish_at' => $scheduledValue,
                    'updated_by' => (int) $_SESSION['user_id'],
                ];

                if ($id > 0) {
                    $set = implode(', ', array_map(fn($key) => "`{$key}` = :{$key}", array_keys($summary)));
                    $summary['id'] = $id;
                    $pdo->prepare("UPDATE student_results SET {$set} WHERE id=:id")->execute($summary);
                    $resultId = $id;
                    $pdo->prepare('DELETE FROM result_subject_marks WHERE student_result_id=:id')->execute(['id' => $id]);
                } else {
                    $keys = array_keys(array_merge(['created_by' => (int) $_SESSION['user_id']], $summary));
                    $columns = implode(', ', array_map(fn($key) => "`{$key}`", $keys));
                    $placeholders = implode(', ', array_map(fn($key) => ":{$key}", $keys));
                    $values = array_merge(['created_by' => (int) $_SESSION['user_id']], $summary);
                    $pdo->prepare("INSERT INTO student_results ({$columns}) VALUES ({$placeholders})")->execute($values);
                    $resultId = (int) $pdo->lastInsertId();
                }

                $markStmt = $pdo->prepare(
                    'INSERT INTO result_subject_marks (student_result_id,subject_id,subject_code,subject_name,internal_marks,internal_max_marks,external_marks,external_max_marks,practical_marks,practical_max_marks,viva_marks,viva_max_marks,total_marks,maximum_marks,credits,grade,grade_points,subject_status)
                     VALUES (:student_result_id,:subject_id,:subject_code,:subject_name,:internal_marks,:internal_max_marks,:external_marks,:external_max_marks,:practical_marks,:practical_max_marks,:viva_marks,:viva_max_marks,:total_marks,:maximum_marks,:credits,:grade,:grade_points,:subject_status)'
                );
                foreach ($preparedSubjects as $subject) {
                    $subject['student_result_id'] = $resultId;
                    $markStmt->execute($subject);
                }

                $logStmt = $pdo->prepare('INSERT INTO result_audit_logs (result_id,admin_id,action,old_value,new_value,reason) VALUES (:rid,:aid,:action,:old,:new,:reason)');
                $logStmt->execute([
                    'rid' => $resultId,
                    'aid' => (int) $_SESSION['user_id'],
                    'action' => $id > 0 ? 'CORRECT' : 'CREATE',
                    'old' => $oldJson,
                    'new' => json_encode($summary),
                    'reason' => trim((string) ($_POST['correction_reason'] ?? '')) ?: ($id > 0 ? 'Result corrected by administrator' : 'New result created'),
                ]);

                sync_student_result_notification($pdo, $resultId, (int) $_SESSION['user_id']);
                $pdo->commit();
                flash_set('success', $id > 0 ? 'Result updated successfully.' : 'Result saved successfully.');
                redirect('admin/results.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Result save failed: ' . $e->getMessage());
                flash_set('error', 'Could not save the result. ' . $e->getMessage());
            }
        }
    }
}

$selectedExamType = $row
    ? (result_normalize_exam_type((string) $row['examination_type']) ?: 'FINAL_SEM')
    : ($prefillExamType ?: 'FINAL_SEM');
$defaultCourse = $row['course'] ?? ($prefillStudent['course'] ?? '');
$defaultSemester = $row['semester'] ?? ($prefillSemester > 0 ? $prefillSemester : ($prefillStudent['semester'] ?? ''));

$adminActive = 'results';
$title = ($id > 0 ? 'Edit' : 'Add') . ' Result · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container"><div class="admin-grid"><?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>
<main id="main"><?= flash_render() ?>
<div class="feed-header">
    <div>
        <span class="auth-badge admin-badge">RESULT MANAGEMENT</span>
        <h1><?= $id > 0 ? 'Edit Student Result' : 'Add Student Result' ?></h1>
    </div>
    <a class="button secondary compact" href="<?= e(path_to('admin/results.php')) ?>">← Back to Results</a>
</div>

<form method="post" class="table-card" style="padding:24px;">
<?= csrf_field() ?>
<h2 style="margin-top:0;">Student &amp; Examination</h2>
<div class="form-grid">
    <div class="form-group">
        <label>Student</label>
        <select name="student_id" id="student-select" required>
            <option value="">Select student</option>
            <?php foreach ($students as $student): ?>
                <?php $selectedSid = $row ? (int) $row['student_id'] : $prefillStudentId; ?>
                <option value="<?= (int) $student['id'] ?>" data-course="<?= e($student['course']) ?>" data-semester="<?= (int) $student['semester'] ?>" <?= $selectedSid === (int) $student['id'] ? 'selected' : '' ?>>
                    <?= e($student['full_name']) ?> — <?= e($student['enrollment_no']) ?> (<?= e($student['course']) ?> · Sem <?= (int) $student['semester'] ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group"><label>Course</label><input name="course" id="course-field" value="<?= e($defaultCourse) ?>" required></div>
    <div class="form-group"><label>Semester</label><input name="semester" id="semester-field" type="number" min="1" max="255" value="<?= e((string) $defaultSemester) ?>" required></div>
    <div class="form-group">
        <label>Academic Year</label>
        <input name="academic_year" list="ay-options" value="<?= e($row['academic_year'] ?? ($academicYears[0] ?? '2026-27')) ?>" placeholder="2026-27" required>
        <datalist id="ay-options"><?php foreach ($academicYears as $ay): ?><option value="<?= e($ay) ?>"><?php endforeach; ?></datalist>
    </div>
    <div class="form-group">
        <label>Examination Type</label>
        <select name="examination_type" id="exam-type-select" required>
            <option value="MID_SEM" <?= $selectedExamType === 'MID_SEM' ? 'selected' : '' ?>>Mid-Semester Examination (MID_SEM)</option>
            <option value="FINAL_SEM" <?= $selectedExamType === 'FINAL_SEM' ? 'selected' : '' ?>>Final-Semester Examination (FINAL_SEM)</option>
        </select>
    </div>
    <div class="form-group"><label>Examination Name</label><input name="examination_name" id="exam-name-field" value="<?= e($row['examination_name'] ?? result_exam_type_label($selectedExamType)) ?>" required></div>
    <div class="form-group"><label>Attempt Number</label><input name="attempt_number" type="number" min="1" value="<?= e((string) ($row['attempt_number'] ?? 1)) ?>"></div>
    <div class="form-group"><label>Declaration Date</label><input name="declaration_date" type="date" value="<?= e($row['declaration_date'] ?? '') ?>"></div>
    <div class="form-group"><label>Scheduled Publication</label><input name="scheduled_publish_at" type="datetime-local" value="<?= e(!empty($row['scheduled_publish_at']) ? str_replace(' ', 'T', substr($row['scheduled_publish_at'], 0, 16)) : '') ?>"></div>
    <div class="form-group"><label>Result Status</label><select name="result_status"><?php foreach (['PASS','FAIL','ATKT','BACKLOG','PENDING','WITHHELD','RECHECKING'] as $status): ?><option value="<?= $status ?>" <?= ($row['result_status'] ?? 'PENDING') === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?></select></div>
    <?php if ($id > 0): ?>
    <div class="form-group" style="grid-column:1/-1;"><label>Audit / Correction Reason</label><input name="correction_reason" placeholder="Reason for modifying this result record"></div>
    <?php else: ?>
    <input type="hidden" name="correction_reason" value="">
    <?php endif; ?>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;margin-top:24px;margin-bottom:12px;flex-wrap:wrap;gap:10px;">
    <h2 style="margin:0;">Subject Marks</h2>
    <button type="button" class="button secondary compact" id="load-catalog-subjects">Load Subjects for Course &amp; Semester</button>
</div>
<div id="subject-rows">
<?php $defaultMarks = $marks ?: [[]]; foreach ($defaultMarks as $markIndex => $mark): ?>
<div class="subject-row" style="border:1px solid var(--border-light);border-radius:10px;padding:14px;margin-bottom:12px;">
<div class="form-grid" style="grid-template-columns:1fr 2fr repeat(4,1fr) 1fr;">
<input type="hidden" name="subjects[<?= (int) $markIndex ?>][subject_id]" value="<?= e((string) ($mark['subject_id'] ?? '')) ?>">
<div class="form-group"><label>Code</label><input name="subjects[<?= (int) $markIndex ?>][subject_code]" value="<?= e($mark['subject_code'] ?? '') ?>" required></div>
<div class="form-group"><label>Subject Name</label><input name="subjects[<?= (int) $markIndex ?>][subject_name]" value="<?= e($mark['subject_name'] ?? '') ?>" required></div>
<div class="form-group"><label>Internal</label><input name="subjects[<?= (int) $markIndex ?>][internal_marks]" type="number" step="0.01" value="<?= e((string) ($mark['internal_marks'] ?? '')) ?>"><input name="subjects[<?= (int) $markIndex ?>][internal_max_marks]" type="number" step="0.01" value="<?= e((string) ($mark['internal_max_marks'] ?? '')) ?>" placeholder="Max"></div>
<div class="form-group"><label>External</label><input name="subjects[<?= (int) $markIndex ?>][external_marks]" type="number" step="0.01" value="<?= e((string) ($mark['external_marks'] ?? '')) ?>"><input name="subjects[<?= (int) $markIndex ?>][external_max_marks]" type="number" step="0.01" value="<?= e((string) ($mark['external_max_marks'] ?? '')) ?>" placeholder="Max"></div>
<div class="form-group"><label>Practical</label><input name="subjects[<?= (int) $markIndex ?>][practical_marks]" type="number" step="0.01" value="<?= e((string) ($mark['practical_marks'] ?? '')) ?>"><input name="subjects[<?= (int) $markIndex ?>][practical_max_marks]" type="number" step="0.01" value="<?= e((string) ($mark['practical_max_marks'] ?? '')) ?>" placeholder="Max"></div>
<div class="form-group"><label>Credits / Grade</label><input name="subjects[<?= (int) $markIndex ?>][credits]" type="number" step="0.01" value="<?= e((string) ($mark['credits'] ?? '')) ?>" placeholder="Credits"><input name="subjects[<?= (int) $markIndex ?>][grade]" value="<?= e($mark['grade'] ?? '') ?>" placeholder="Grade"></div>
</div>
<div class="form-grid" style="grid-template-columns:1fr 1fr 1fr 1fr;">
<div class="form-group"><label>Viva Marks</label><input name="subjects[<?= (int) $markIndex ?>][viva_marks]" type="number" step="0.01" value="<?= e((string) ($mark['viva_marks'] ?? '')) ?>"><input name="subjects[<?= (int) $markIndex ?>][viva_max_marks]" type="number" step="0.01" value="<?= e((string) ($mark['viva_max_marks'] ?? '')) ?>" placeholder="Max"></div>
<div class="form-group"><label>Grade Points</label><input name="subjects[<?= (int) $markIndex ?>][grade_points]" type="number" step="0.01" value="<?= e((string) ($mark['grade_points'] ?? '')) ?>"></div>
<div class="form-group"><label>Subject Status</label><select name="subjects[<?= (int) $markIndex ?>][subject_status]"><?php foreach (['PASS','FAIL','ATKT','ABSENT','WITHHELD','RECHECKING'] as $status): ?><option value="<?= $status ?>" <?= ($mark['subject_status'] ?? 'PASS') === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?></select></div>
<div class="form-group"><label>&nbsp;</label><button type="button" class="button secondary compact remove-subject">Remove</button></div>
</div></div>
<?php endforeach; ?>
</div>
<button type="button" class="button secondary compact" id="add-subject">+ Add Subject</button>
<h2 style="margin-top:24px;">Result Summary</h2>
<div class="form-grid">
<div class="form-group"><label>Total Marks</label><input name="total_marks" type="number" step="0.01" value="<?= e((string) ($row['total_marks'] ?? '')) ?>"></div>
<div class="form-group"><label>Maximum Marks</label><input name="maximum_marks" type="number" step="0.01" value="<?= e((string) ($row['maximum_marks'] ?? '')) ?>"></div>
<div class="form-group"><label>SGPA</label><input name="sgpa" type="number" step="0.01" value="<?= e((string) ($row['sgpa'] ?? '')) ?>"></div>
<div class="form-group"><label>CGPA</label><input name="cgpa" type="number" step="0.01" value="<?= e((string) ($row['cgpa'] ?? '')) ?>"></div>
<div class="form-group"><label>Total Credits</label><input name="total_credits" type="number" step="0.01" value="<?= e((string) ($row['total_credits'] ?? '')) ?>"></div>
<div class="form-group"><label>Credits Earned</label><input name="credits_earned" type="number" step="0.01" value="<?= e((string) ($row['credits_earned'] ?? '')) ?>"></div>
<div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input name="remarks" value="<?= e($row['remarks'] ?? '') ?>"></div>
</div>
<?= captcha_widget('admin_result_submission', 'admin-result-submission-captcha') ?>
<div style="display:flex;gap:10px;margin-top:18px;"><button class="button secondary" name="save_action" value="draft" type="submit">Save Draft</button><button class="button primary" name="save_action" value="publish" type="submit">Publish Result</button></div>
</form></main></div></div>
<script>
const subjectCatalog = <?= json_encode($catalog) ?>;
const studentSelect = document.getElementById('student-select');
studentSelect?.addEventListener('change', () => {
    const opt = studentSelect.options[studentSelect.selectedIndex];
    document.getElementById('course-field').value = opt.dataset.course || '';
    document.getElementById('semester-field').value = opt.dataset.semester || '';
});
document.getElementById('exam-type-select')?.addEventListener('change', (e) => {
    const nameField = document.getElementById('exam-name-field');
    if (nameField && (nameField.value === 'Mid-Semester Examination' || nameField.value === 'Final-Semester Examination' || nameField.value === 'Semester Examination' || nameField.value.trim() === '')) {
        nameField.value = e.target.value === 'MID_SEM' ? 'Mid-Semester Examination' : 'Final-Semester Examination';
    }
});
document.getElementById('add-subject')?.addEventListener('click', () => {
    const rows = document.getElementById('subject-rows');
    const first = rows.querySelector('.subject-row');
    if (!first) return;
    const clone = first.cloneNode(true);
    const index = rows.querySelectorAll('.subject-row').length;
    clone.querySelectorAll('[name]').forEach(el => {
        el.name = el.name.replace(/subjects\[\d+\]/, `subjects[${index}]`);
        if (el.tagName === 'SELECT') el.selectedIndex = 0;
        else el.value = '';
    });
    rows.appendChild(clone);
});
document.getElementById('load-catalog-subjects')?.addEventListener('click', () => {
    const course = (document.getElementById('course-field').value || '').trim().toLowerCase();
    const sem = parseInt(document.getElementById('semester-field').value || '0', 10);
    const matches = subjectCatalog.filter(s => s.course.trim().toLowerCase() === course && parseInt(s.semester, 10) === sem);
    if (!matches.length) {
        alert('No subjects found in catalog for this course and semester.');
        return;
    }
    const rows = document.getElementById('subject-rows');
    const template = rows.querySelector('.subject-row').cloneNode(true);
    rows.innerHTML = '';
    matches.forEach((subj, idx) => {
        const clone = template.cloneNode(true);
        clone.querySelectorAll('[name]').forEach(el => {
            el.name = el.name.replace(/subjects\[\d+\]/, `subjects[${idx}]`);
            if (el.tagName === 'SELECT') el.selectedIndex = 0;
            else el.value = '';
        });
        clone.querySelector(`[name="subjects[${idx}][subject_id]"]`).value = subj.id;
        clone.querySelector(`[name="subjects[${idx}][subject_code]"]`).value = subj.subject_code;
        clone.querySelector(`[name="subjects[${idx}][subject_name]"]`).value = subj.subject_name;
        clone.querySelector(`[name="subjects[${idx}][credits]"]`).value = subj.credits;
        rows.appendChild(clone);
    });
});
document.getElementById('subject-rows')?.addEventListener('click', (event) => {
    if (event.target.classList.contains('remove-subject')) {
        const rows = document.querySelectorAll('.subject-row');
        if (rows.length > 1) event.target.closest('.subject-row').remove();
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
