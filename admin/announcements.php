<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/notification_helpers.php';
require_once __DIR__ . '/../includes/result_helpers.php';

require_admin();
$pdo = db();
$edit = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? 'save'));
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'delete' && $id > 0) {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM notifications WHERE source_type = "result_announcement" AND source_id = :id')->execute(['id' => $id]);
            $pdo->prepare('DELETE FROM result_announcements WHERE id=:id')->execute(['id' => $id]);
            $pdo->commit();
            flash_set('success', 'Announcement deleted.');
        } elseif ($action === 'toggle' && $id > 0) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE result_announcements SET status = CASE WHEN status="PUBLISHED" THEN "UNPUBLISHED" ELSE "PUBLISHED" END, updated_by=:admin WHERE id=:id')
                ->execute(['admin' => (int) $_SESSION['user_id'], 'id' => $id]);
            $notifCount = sync_result_announcement_notifications($pdo, $id, (int) $_SESSION['user_id']);
            $pdo->commit();
            flash_set('success', "Announcement visibility updated. Notifications created: {$notifCount}.");
        } elseif ($action === 'resolve' && $id > 0) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE result_announcements SET status="RESOLVED", updated_by=:admin WHERE id=:id')->execute(['admin' => (int) $_SESSION['user_id'], 'id' => $id]);
            sync_result_announcement_notifications($pdo, $id, (int) $_SESSION['user_id']);
            $pdo->commit();
            flash_set('success', 'Announcement marked resolved.');
        } else {
            $titleText = trim((string) ($_POST['title'] ?? ''));
            $announcementType = strtoupper(trim((string) ($_POST['announcement_type'] ?? 'IMPORTANT_NOTICE')));
            $message = trim((string) ($_POST['announcement_message'] ?? ''));
            $submitMode = trim((string) ($_POST['submit_mode'] ?? ''));
            $status = $submitMode === 'draft' ? 'DRAFT' : ($submitMode === 'publish' ? 'PUBLISHED' : strtoupper(trim((string) ($_POST['status'] ?? 'PUBLISHED'))));
            $targetType = strtoupper(trim((string) ($_POST['target_type'] ?? 'COURSE_SEMESTER')));
            $examType = strtoupper(trim((string) ($_POST['examination_type'] ?? 'ALL')));
            if (!in_array($examType, ['ALL', 'MID_SEM', 'FINAL_SEM'], true)) {
                $examType = 'ALL';
            }
            $semesterInput = trim((string) ($_POST['semester'] ?? ''));
            $semester = $semesterInput === ''
                ? null
                : filter_var($semesterInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]]);
            $allowedStatuses = ['DRAFT', 'PUBLISHED', 'UNPUBLISHED', 'RESOLVED'];
            $allowedTypes = ['RESULT_DATE', 'RESULT_DELAY', 'RESULT_PUBLISHED', 'IMPORTANT_NOTICE', 'EXAMINATION_NOTICE', 'GENERAL_ANNOUNCEMENT'];
            $allowedTargets = ['ALL_STUDENTS', 'SPECIFIC_COURSE', 'SPECIFIC_SEMESTER', 'COURSE_SEMESTER', 'SPECIFIC_STUDENTS'];

            if ($message === '') {
                flash_set('error', 'Announcement message is required.');
            } elseif (!in_array($status, $allowedStatuses, true)) {
                flash_set('error', 'Select a valid announcement status.');
            } elseif (!in_array($announcementType, $allowedTypes, true)) {
                flash_set('error', 'Select a valid announcement type.');
            } elseif (!in_array($targetType, $allowedTargets, true)) {
                flash_set('error', 'Select a valid target audience.');
            } elseif ($semester === false) {
                flash_set('error', 'Semester must be between 1 and 255.');
            } else {
                $courseText = trim((string) ($_POST['course'] ?? '')) ?: null;
                $academicYearText = trim((string) ($_POST['academic_year'] ?? '')) ?: null;

                $courseId = null;
                if ($courseText) {
                    $cStmt = $pdo->prepare('SELECT id FROM courses WHERE LOWER(TRIM(course_name)) = LOWER(TRIM(:c)) LIMIT 1');
                    $cStmt->execute(['c' => $courseText]);
                    $courseId = (int) $cStmt->fetchColumn() ?: null;
                }
                $semesterId = null;
                if ($courseId && $semester) {
                    $sStmt = $pdo->prepare('SELECT id FROM semesters WHERE course_id = :cid AND semester_number = :num LIMIT 1');
                    $sStmt->execute(['cid' => $courseId, 'num' => $semester]);
                    $semesterId = (int) $sStmt->fetchColumn() ?: null;
                }
                $academicYearId = null;
                if ($academicYearText) {
                    $ayStmt = $pdo->prepare('SELECT id FROM academic_years WHERE academic_year = :ay LIMIT 1');
                    $ayStmt->execute(['ay' => $academicYearText]);
                    $academicYearId = (int) $ayStmt->fetchColumn() ?: null;
                }

                $data = [
                    'title' => $titleText ?: null,
                    'announcement_type' => $announcementType,
                    'target_type' => $targetType,
                    'course' => $courseText,
                    'course_id' => $courseId,
                    'semester' => $semester,
                    'semester_id' => $semesterId,
                    'academic_year' => $academicYearText,
                    'academic_year_id' => $academicYearId,
                    'examination_name' => trim((string) ($_POST['examination_name'] ?? '')) ?: null,
                    'examination_type' => $examType,
                    'expected_date' => trim((string) ($_POST['expected_date'] ?? '')) ?: null,
                    'expected_time' => trim((string) ($_POST['expected_time'] ?? '')) ?: null,
                    'announcement_message' => $message,
                    'status' => $status,
                    'visible' => ($status === 'PUBLISHED' || isset($_POST['visible'])) ? 1 : 0,
                    'updated_by' => (int) $_SESSION['user_id'],
                ];
                $isUpdate = $id > 0;
                $pdo->beginTransaction();
                if ($isUpdate) {
                    $data['id'] = $id;
                    $pdo->prepare(
                        'UPDATE result_announcements
                         SET title=:title, announcement_type=:announcement_type, target_type=:target_type,
                             course=:course, course_id=:course_id, semester=:semester, semester_id=:semester_id,
                             academic_year=:academic_year, academic_year_id=:academic_year_id,
                             examination_name=:examination_name, examination_type=:examination_type,
                             expected_date=:expected_date, expected_time=:expected_time,
                             announcement_message=:announcement_message, status=:status, visible=:visible,
                             updated_by=:updated_by
                         WHERE id=:id'
                    )->execute($data);
                } else {
                    $data['created_by'] = $data['updated_by'];
                    $pdo->prepare(
                        'INSERT INTO result_announcements
                            (title, announcement_type, target_type, course, course_id, semester, semester_id, academic_year, academic_year_id, examination_name, examination_type, expected_date, expected_time, announcement_message, status, visible, created_by, updated_by)
                         VALUES
                            (:title, :announcement_type, :target_type, :course, :course_id, :semester, :semester_id, :academic_year, :academic_year_id, :examination_name, :examination_type, :expected_date, :expected_time, :announcement_message, :status, :visible, :created_by, :updated_by)'
                    )->execute($data);
                    $id = (int) $pdo->lastInsertId();
                }

                $pdo->prepare('DELETE FROM result_announcement_targets WHERE announcement_id=:id')->execute(['id' => $id]);
                if ($targetType === 'SPECIFIC_STUDENTS') {
                    $studentIds = array_values(array_filter(array_map('intval', (array) ($_POST['student_ids'] ?? []))));
                    $targetStmt = $pdo->prepare('INSERT INTO result_announcement_targets (announcement_id,student_id) VALUES (:announcement_id,:student_id)');
                    foreach (array_unique($studentIds) as $studentId) {
                        if ($studentId > 0) {
                            $targetStmt->execute(['announcement_id' => $id, 'student_id' => $studentId]);
                        }
                    }
                } elseif ($targetType === 'SPECIFIC_COURSE' || $targetType === 'COURSE_SEMESTER') {
                    if ($courseText) {
                        $pdo->prepare('INSERT INTO result_announcement_targets (announcement_id,course,semester) VALUES (:id,:course,:semester)')
                            ->execute(['id' => $id, 'course' => $courseText, 'semester' => $semester]);
                    }
                } elseif ($targetType === 'SPECIFIC_SEMESTER' && $semester !== null) {
                    $pdo->prepare('INSERT INTO result_announcement_targets (announcement_id,semester) VALUES (:id,:semester)')
                        ->execute(['id' => $id, 'semester' => $semester]);
                }

                $targetRecipients = announcement_target_recipient_ids($pdo, $data, $id);
                $recipientCount = sync_result_announcement_notifications($pdo, $id, (int) $_SESSION['user_id']);
                $pdo->commit();

                if ($status === 'PUBLISHED') {
                    $totalTargeted = count($targetRecipients);
                    flash_set('success', "Announcement published successfully. Recipients: {$totalTargeted} active student account(s). New notifications created: {$recipientCount}.");
                } else {
                    flash_set('success', $isUpdate ? 'Announcement updated.' : 'Announcement saved as ' . $status . '.');
                }
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Announcement update failed: ' . $e->getMessage());
        flash_set('error', 'Could not update the announcement: ' . $e->getMessage());
    }
    redirect('admin/announcements.php');
}

if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM result_announcements WHERE id=:id');
    $stmt->execute(['id' => (int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}

$announcements = $pdo->query(
    'SELECT a.*, uc.full_name AS creator_name, uu.full_name AS updater_name,
            (SELECT COUNT(*) FROM notifications n WHERE n.source_type="result_announcement" AND n.source_id=a.id) AS notif_count
     FROM result_announcements a
     LEFT JOIN users uc ON uc.id = a.created_by
     LEFT JOIN users uu ON uu.id = a.updated_by
     ORDER BY a.created_at DESC'
)->fetchAll();

$students = $pdo->query(
    'SELECT s.id, s.full_name, s.enrollment_no, s.course, s.semester,
            CASE WHEN u.id IS NOT NULL AND u.is_active = 1 THEN 1 ELSE 0 END AS has_active_user
     FROM allowed_students s
     LEFT JOIN users u ON u.allowed_student_id = s.id AND u.role = "student"
     ORDER BY s.full_name'
)->fetchAll();

$coursesList = $pdo->query('SELECT course_name FROM courses WHERE status="ACTIVE" ORDER BY course_name')->fetchAll(PDO::FETCH_COLUMN);
$academicYearsList = $pdo->query('SELECT academic_year FROM academic_years ORDER BY academic_year DESC')->fetchAll(PDO::FETCH_COLUMN);

$selectedStudentIds = [];
if ($edit) {
    $targetStmt = $pdo->prepare('SELECT student_id FROM result_announcement_targets WHERE announcement_id=:id');
    $targetStmt->execute(['id' => (int) $edit['id']]);
    $selectedStudentIds = array_map('intval', array_column($targetStmt->fetchAll(), 'student_id'));
}

$adminActive = 'results';
$title = 'Result Announcements · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container"><div class="admin-grid"><?php require __DIR__ . '/../includes/admin-sidebar.php'; ?><main id="main">
<?= flash_render() ?>
<div class="feed-header">
    <div><span class="auth-badge admin-badge">RESULT &amp; NOTICE ADMINISTRATION</span><h1>Result Announcements &amp; Pending Result Dates</h1></div>
    <a class="button secondary compact" href="<?= e(path_to('admin/results.php')) ?>">← Results</a>
</div>

<form method="post" class="table-card announcement-form" id="announcementForm">
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
    <div class="announcement-fields">
        <div class="form-group" style="grid-column:1/-1"><label for="announcement-title">Announcement Title</label><input id="announcement-title" name="title" value="<?= e($edit['title'] ?? '') ?>" maxlength="150" placeholder="Semester 5 Mid-Sem Result Update"></div>
        <div class="form-group"><label for="announcement-type">Announcement Type</label><select id="announcement-type" name="announcement_type"><?php foreach (['RESULT_DATE','RESULT_DELAY','RESULT_PUBLISHED','IMPORTANT_NOTICE','EXAMINATION_NOTICE','GENERAL_ANNOUNCEMENT'] as $type): ?><option value="<?= $type ?>" <?= ($edit['announcement_type'] ?? 'RESULT_DATE') === $type ? 'selected' : '' ?>><?= str_replace('_', ' ', e($type)) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label for="announcement-target">Target Audience</label><select id="announcement-target" name="target_type"><?php foreach (['ALL_STUDENTS','SPECIFIC_COURSE','SPECIFIC_SEMESTER','COURSE_SEMESTER','SPECIFIC_STUDENTS'] as $target): ?><option value="<?= $target ?>" <?= ($edit['target_type'] ?? 'COURSE_SEMESTER') === $target ? 'selected' : '' ?>><?= str_replace('_', ' ', e($target)) ?></option><?php endforeach; ?></select></div>
        <div class="form-group">
            <label for="announcement-course">Course</label>
            <input id="announcement-course" name="course" list="course-datalist" value="<?= e($edit['course'] ?? '') ?>" placeholder="Leave blank for all courses">
            <datalist id="course-datalist"><?php foreach ($coursesList as $cn): ?><option value="<?= e($cn) ?>"><?php endforeach; ?></datalist>
        </div>
        <div class="form-group"><label for="announcement-semester">Semester</label><input id="announcement-semester" name="semester" type="number" min="1" max="255" value="<?= e((string) ($edit['semester'] ?? '')) ?>" placeholder="All semesters"></div>
        <div class="form-group">
            <label for="announcement-year">Academic Year</label>
            <input id="announcement-year" name="academic_year" list="ay-datalist" value="<?= e($edit['academic_year'] ?? '') ?>" placeholder="2026-27">
            <datalist id="ay-datalist"><?php foreach ($academicYearsList as $ay): ?><option value="<?= e($ay) ?>"><?php endforeach; ?></datalist>
        </div>
        <div class="form-group">
            <label for="announcement-exam-type">Examination Type</label>
            <select id="announcement-exam-type" name="examination_type">
                <option value="ALL" <?= ($edit['examination_type'] ?? 'ALL') === 'ALL' ? 'selected' : '' ?>>General / All Examinations</option>
                <option value="MID_SEM" <?= ($edit['examination_type'] ?? '') === 'MID_SEM' ? 'selected' : '' ?>>Mid-Semester Examination (MID_SEM)</option>
                <option value="FINAL_SEM" <?= ($edit['examination_type'] ?? '') === 'FINAL_SEM' ? 'selected' : '' ?>>Final-Semester Examination (FINAL_SEM)</option>
            </select>
        </div>
        <div class="form-group"><label for="announcement-examination">Examination Name</label><input id="announcement-examination" name="examination_name" value="<?= e($edit['examination_name'] ?? '') ?>" placeholder="Mid-Semester / Final-Semester Examination"></div>
        <div class="form-group"><label for="announcement-date">Expected Result Date</label><input id="announcement-date" name="expected_date" type="date" value="<?= e($edit['expected_date'] ?? '') ?>"></div>
        <div class="form-group"><label for="announcement-time">Expected Result Time</label><input id="announcement-time" name="expected_time" type="time" value="<?= e($edit['expected_time'] ?? '') ?>"></div>
        <div class="form-group"><label for="announcement-status">Status</label><select id="announcement-status" name="status"><?php foreach (['DRAFT','PUBLISHED','UNPUBLISHED','RESOLVED'] as $status): ?><option value="<?= $status ?>" <?= ($edit['status'] ?? 'PUBLISHED') === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><span class="announcement-field-label">Visibility</span><label class="announcement-visibility"><input type="checkbox" name="visible" <?= !isset($edit) || $edit['visible'] ? 'checked' : '' ?>> <span>Visible to targeted students</span></label></div>
        <div class="form-group" id="specific-students-field" style="grid-column:1/-1"><label for="announcement-students">Specific Students (only when Target Audience = SPECIFIC STUDENTS)</label><select id="announcement-students" name="student_ids[]" multiple size="6"><?php foreach ($students as $student): ?><option value="<?= (int) $student['id'] ?>" <?= in_array((int) $student['id'], $selectedStudentIds, true) ? 'selected' : '' ?>><?= e($student['full_name']) ?> — <?= e($student['enrollment_no']) ?> (<?= e($student['course']) ?>, Sem <?= (int) $student['semester'] ?>)</option><?php endforeach; ?></select></div>
        <div class="form-group announcement-message-field"><label for="announcement-message">Announcement Message</label><textarea id="announcement-message" name="announcement_message" rows="4" required placeholder="Your Semester 5 Mid-Sem result is expected on 15 December 2026."><?= e($edit['announcement_message'] ?? '') ?></textarea></div>
    </div>

    <div id="audiencePreviewBox" style="background:#EEF4FF;border:1px solid #C7D7FE;border-radius:10px;padding:12px 16px;margin-bottom:16px;font-size:13px;color:#1E3A8A;">
        <strong>Target Audience Preview:</strong> <span id="audiencePreviewText">Calculating targeted active student accounts...</span>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button class="button secondary" type="submit" name="submit_mode" value="draft">Save Draft</button>
        <button class="button primary" type="submit" name="submit_mode" value="publish" id="publishAnnouncementBtn"><?= $edit ? 'Update &amp; Publish Announcement' : 'Publish Announcement' ?></button>
    </div>
</form>

<div class="table-card" style="margin-top:18px;">
    <div class="table-responsive"><table class="data-table"><thead><tr><th>Title / Exam Type</th><th>Target</th><th>Expected</th><th>Message</th><th>Status &amp; Meta</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($announcements as $a): ?>
        <tr>
            <td>
                <strong><?= e($a['title'] ?: 'Result Announcement') ?></strong><br>
                <?= result_status_badge(($a['examination_type'] ?? 'ALL') === 'ALL' ? 'ANNOUNCED' : (string) $a['examination_type']) ?>
                <small style="display:block;color:var(--text-muted);margin-top:4px;"><?= e(str_replace('_', ' ', (string) ($a['announcement_type'] ?? 'IMPORTANT_NOTICE'))) ?></small>
            </td>
            <td>
                <?= e(str_replace('_', ' ', (string) ($a['target_type'] ?? 'COURSE_SEMESTER'))) ?><br>
                <small style="color:var(--text-muted);"><?= e($a['course'] ?: 'All Courses') ?> <?= $a['semester'] ? '· Sem ' . (int) $a['semester'] : '' ?></small>
            </td>
            <td>
                <?= e($a['expected_date'] ? date('d M Y', strtotime($a['expected_date'])) : '—') ?>
                <?= !empty($a['expected_time']) ? '<br><small>' . e(date('g:i A', strtotime($a['expected_time']))) . '</small>' : '' ?>
            </td>
            <td style="max-width:260px;"><?= e($a['announcement_message']) ?></td>
            <td style="font-size:12px;">
                <?= result_status_badge($a['status']) ?><br>
                <small style="color:var(--text-muted);">
                    Notifications: <?= (int) $a['notif_count'] ?><br>
                    By: <?= e($a['updater_name'] ?: ($a['creator_name'] ?: 'Admin')) ?><br>
                    Updated: <?= e(date('d M Y H:i', strtotime($a['updated_at']))) ?>
                </small>
            </td>
            <td style="white-space:nowrap;">
                <a class="button secondary compact" href="?edit=<?= (int) $a['id'] ?>">Edit</a>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="button secondary compact">Toggle</button></form>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="resolve"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="button secondary compact">Resolve</button></form>
                <form method="post" style="display:inline;" onsubmit="return confirm('Delete this announcement?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="button danger compact">Delete</button></form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$announcements): ?><tr><td colspan="6">No announcements yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>
</main></div></div>
<script>
const activeRosterStudents = <?= json_encode(array_values(array_filter($students, fn($s) => (int) $s['has_active_user'] === 1))) ?>;
function computeTargetedCount() {
    const target = document.getElementById('announcement-target').value;
    const course = (document.getElementById('announcement-course').value || '').trim().toLowerCase();
    const sem = parseInt(document.getElementById('announcement-semester').value || '0', 10);
    const specificSelect = document.getElementById('announcement-students');
    const selectedIds = Array.from(specificSelect.selectedOptions).map(o => parseInt(o.value, 10));

    let matched = [];
    if (target === 'ALL_STUDENTS') {
        matched = activeRosterStudents;
    } else if (target === 'SPECIFIC_COURSE') {
        matched = activeRosterStudents.filter(s => s.course.trim().toLowerCase() === course);
    } else if (target === 'SPECIFIC_SEMESTER') {
        matched = activeRosterStudents.filter(s => parseInt(s.semester, 10) === sem);
    } else if (target === 'COURSE_SEMESTER') {
        matched = activeRosterStudents.filter(s =>
            (course === '' || s.course.trim().toLowerCase() === course) &&
            (sem === 0 || parseInt(s.semester, 10) === sem)
        );
    } else if (target === 'SPECIFIC_STUDENTS') {
        matched = activeRosterStudents.filter(s => selectedIds.includes(parseInt(s.id, 10)));
    }
    const specBox = document.getElementById('specific-students-field');
    if (specBox) specBox.style.display = target === 'SPECIFIC_STUDENTS' ? '' : 'none';
    document.getElementById('audiencePreviewText').textContent =
        `Will notify ${matched.length} active registered student account(s) (matching the target audience).`;
    return matched.length;
}
['announcement-target','announcement-course','announcement-semester','announcement-students'].forEach(id => {
    document.getElementById(id)?.addEventListener('change', computeTargetedCount);
    document.getElementById(id)?.addEventListener('input', computeTargetedCount);
});
computeTargetedCount();
document.getElementById('publishAnnouncementBtn')?.addEventListener('click', (e) => {
    const cnt = computeTargetedCount();
    if (!confirm(`You are about to publish this announcement to ${cnt} active student account(s). Notifications will be created for the selected audience. Continue?`)) {
        e.preventDefault();
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
