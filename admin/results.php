<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/result_helpers.php';
require_once __DIR__ . '/../includes/notification_helpers.php';

require_admin();
$pdo = db();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? ''));
    $id = (int) ($_POST['id'] ?? 0);
    $reason = trim((string) ($_POST['reason'] ?? ''));

    if ($id <= 0) {
        flash_set('error', 'Invalid result record.');
    } else {
        $rowStmt = $pdo->prepare('SELECT * FROM student_results WHERE id = :id');
        $rowStmt->execute(['id' => $id]);
        $old = $rowStmt->fetch();
        if (!$old) {
            flash_set('error', 'Result record not found.');
        } elseif ($action === 'publish') {
            $scheduled = trim((string) ($_POST['scheduled_publish_at'] ?? ''));
            $scheduledValue = $scheduled !== '' ? str_replace('T', ' ', $scheduled) . ':00' : null;
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE student_results SET publication_status = "PUBLISHED", scheduled_publish_at = :scheduled, published_at = CASE WHEN :scheduled_at IS NULL THEN NOW() ELSE NULL END, updated_by = :admin WHERE id = :id');
            $stmt->execute(['scheduled' => $scheduledValue, 'scheduled_at' => $scheduledValue, 'admin' => (int) $_SESSION['user_id'], 'id' => $id]);
            $log = $pdo->prepare('INSERT INTO result_audit_logs (result_id, admin_id, action, old_value, new_value, reason) VALUES (:rid, :aid, "PUBLISH", :old, :new, :reason)');
            $log->execute(['rid' => $id, 'aid' => (int) $_SESSION['user_id'], 'old' => json_encode($old), 'new' => json_encode(['publication_status' => 'PUBLISHED', 'scheduled_publish_at' => $scheduledValue]), 'reason' => $reason]);
            $notifCreated = sync_student_result_notification($pdo, $id, (int) $_SESSION['user_id']);
            $pdo->commit();
            flash_set('success', $scheduledValue ? 'Result publication scheduled.' : "Result published successfully. Notification synced ({$notifCreated} new).");
        } elseif ($action === 'unpublish') {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE student_results SET publication_status = "DRAFT", published_at = NULL, scheduled_publish_at = NULL, updated_by = :admin WHERE id = :id');
            $stmt->execute(['admin' => (int) $_SESSION['user_id'], 'id' => $id]);
            $log = $pdo->prepare('INSERT INTO result_audit_logs (result_id, admin_id, action, old_value, new_value, reason) VALUES (:rid, :aid, "UNPUBLISH", :old, :new, :reason)');
            $log->execute(['rid' => $id, 'aid' => (int) $_SESSION['user_id'], 'old' => json_encode($old), 'new' => json_encode(['publication_status' => 'DRAFT']), 'reason' => $reason]);
            sync_student_result_notification($pdo, $id, (int) $_SESSION['user_id']);
            $pdo->commit();
            flash_set('success', 'Result unpublished.');
        } elseif ($action === 'delete') {
            if ($old['publication_status'] === 'PUBLISHED') {
                flash_set('error', 'Published results must be unpublished before deletion.');
            } else {
                $pdo->beginTransaction();
                $log = $pdo->prepare('INSERT INTO result_audit_logs (result_id, admin_id, action, old_value, reason) VALUES (:rid, :aid, "DELETE", :old, :reason)');
                $log->execute(['rid' => $id, 'aid' => (int) $_SESSION['user_id'], 'old' => json_encode($old), 'reason' => $reason]);
                $pdo->prepare('DELETE FROM notifications WHERE source_type = "student_result" AND source_id = :id')->execute(['id' => $id]);
                $pdo->prepare('DELETE FROM student_results WHERE id = :id')->execute(['id' => $id]);
                $pdo->commit();
                flash_set('success', 'Result deleted.');
            }
        }
    }
    redirect('admin/results.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
}

$search = trim((string) ($_GET['search'] ?? ''));
$course = trim((string) ($_GET['course'] ?? ''));
$semester = trim((string) ($_GET['semester'] ?? ''));
$academicYear = trim((string) ($_GET['academic_year'] ?? ''));
$examType = result_normalize_exam_type((string) ($_GET['examination_type'] ?? ''));
$publication = trim((string) ($_GET['publication_status'] ?? ''));
$viewStudentId = (int) ($_GET['view_student_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$coursesList = $pdo->query('SELECT course_name FROM courses WHERE status="ACTIVE" ORDER BY course_name')->fetchAll(PDO::FETCH_COLUMN);
$academicYearsList = $pdo->query('SELECT academic_year FROM academic_years ORDER BY academic_year DESC')->fetchAll(PDO::FETCH_COLUMN);

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(s.full_name LIKE :search_name OR s.enrollment_no LIKE :search_enrollment OR CAST(s.id AS CHAR) LIKE :search_id)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_enrollment'] = '%' . $search . '%';
    $params['search_id'] = '%' . $search . '%';
}
if ($course !== '') {
    $where[] = 'LOWER(TRIM(COALESCE(sr.course, s.course))) = LOWER(TRIM(:course))';
    $params['course'] = $course;
}
if ($semester !== '' && ctype_digit($semester)) {
    $where[] = 'COALESCE(sr.semester, s.semester) = :semester';
    $params['semester'] = (int) $semester;
}
if ($academicYear !== '') {
    $where[] = 'sr.academic_year = :academic_year';
    $params['academic_year'] = $academicYear;
}
if ($examType !== '') {
    if ($examType === 'FINAL_SEM') {
        $where[] = '(UPPER(TRIM(sr.examination_type)) = "FINAL_SEM" OR LOWER(TRIM(sr.examination_type)) = "semester examination")';
    } else {
        $where[] = 'UPPER(TRIM(sr.examination_type)) = :exam_type';
        $params['exam_type'] = $examType;
    }
}
if ($publication !== '') {
    $where[] = 'sr.publication_status = :publication';
    $params['publication'] = $publication;
}

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM allowed_students s LEFT JOIN student_results sr ON sr.student_id = s.id WHERE {$whereSql}");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();

$sql = "SELECT s.id AS student_id, s.full_name, s.enrollment_no, s.course, s.semester,
               s.academic_status, s.is_registered,
               sr.id AS result_id, sr.course AS result_course, sr.semester AS result_semester,
               sr.academic_year, sr.examination_name, sr.examination_type, sr.sgpa,
               sr.result_status, sr.publication_status, sr.scheduled_publish_at,
               sr.published_at, sr.attempt_number
        FROM allowed_students s
        LEFT JOIN student_results sr ON sr.student_id = s.id
        WHERE {$whereSql}
        ORDER BY s.full_name ASC, sr.semester ASC, sr.academic_year DESC, sr.examination_type ASC, sr.attempt_number DESC, sr.id DESC
        LIMIT {$perPage} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$studentRows = $stmt->fetchAll();

// Determine if we should show an individual student's full semester breakdown card
$inspectedStudent = null;
$inspectedAcademicHistory = [];
if ($viewStudentId > 0) {
    $stStmt = $pdo->prepare('SELECT * FROM allowed_students WHERE id = :id LIMIT 1');
    $stStmt->execute(['id' => $viewStudentId]);
    $inspectedStudent = $stStmt->fetch() ?: null;
} elseif ($search !== '') {
    $uniqueStudentIds = array_values(array_unique(array_column($studentRows, 'student_id')));
    if (count($uniqueStudentIds) === 1) {
        $stStmt = $pdo->prepare('SELECT * FROM allowed_students WHERE id = :id LIMIT 1');
        $stStmt->execute(['id' => (int) $uniqueStudentIds[0]]);
        $inspectedStudent = $stStmt->fetch() ?: null;
    }
}

if ($inspectedStudent) {
    $curSem = max(1, (int) $inspectedStudent['semester']);
    for ($sem = 1; $sem <= $curSem + 1; $sem++) {
        $midAvail = result_availability($pdo, (int) $inspectedStudent['id'], $sem, $academicYear ?: null, null, 'MID_SEM');
        $finAvail = result_availability($pdo, (int) $inspectedStudent['id'], $sem, $academicYear ?: null, null, 'FINAL_SEM');
        $inspectedAcademicHistory[$sem] = [
            'is_future' => $sem > $curSem,
            'MID_SEM' => $midAvail,
            'FINAL_SEM' => $finAvail,
        ];
    }
}

$results = [];
foreach ($studentRows as $studentRow) {
    $result = !empty($studentRow['result_id']) ? [
        'id' => (int) $studentRow['result_id'],
        'course' => $studentRow['result_course'],
        'semester' => (int) $studentRow['result_semester'],
        'academic_year' => $studentRow['academic_year'],
        'examination_name' => $studentRow['examination_name'],
        'examination_type' => $studentRow['examination_type'],
        'sgpa' => $studentRow['sgpa'],
        'result_status' => $studentRow['result_status'],
        'publication_status' => $studentRow['publication_status'],
        'scheduled_publish_at' => $studentRow['scheduled_publish_at'],
        'published_at' => $studentRow['published_at'],
        'attempt_number' => (int) $studentRow['attempt_number'],
    ] : null;
    $resultCourse = $result['course'] ?? $studentRow['course'];
    $resultSemester = (int) ($result['semester'] ?? $studentRow['semester']);
    $rowExamType = $result ? result_normalize_exam_type((string) $result['examination_type']) : $examType;

    $availability = $result
        ? ['announcement' => null]
        : result_availability($pdo, (int) $studentRow['student_id'], $resultSemester, $academicYear ?: null, null, $rowExamType ?: null);

    $results[] = [
        'student_id' => (int) $studentRow['student_id'],
        'full_name' => $studentRow['full_name'],
        'enrollment_no' => $studentRow['enrollment_no'],
        'course' => $resultCourse,
        'semester' => $resultSemester,
        'is_registered' => (bool) $studentRow['is_registered'],
        'result' => $result,
        'announcement' => $availability['announcement'] ?? null,
    ];
}

$stats = [
    'total' => (int) $pdo->query('SELECT COUNT(*) FROM student_results')->fetchColumn(),
    'published' => (int) $pdo->query("SELECT COUNT(*) FROM student_results WHERE publication_status='PUBLISHED'")->fetchColumn(),
    'mid_sem' => (int) $pdo->query("SELECT COUNT(*) FROM student_results WHERE UPPER(TRIM(examination_type))='MID_SEM'")->fetchColumn(),
    'final_sem' => (int) $pdo->query("SELECT COUNT(*) FROM student_results WHERE UPPER(TRIM(examination_type))='FINAL_SEM'")->fetchColumn(),
];

$adminActive = 'results';
$title = 'Manage Results · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container">
    <?= flash_render() ?>
    <div class="admin-grid">
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>
        <main id="main">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div>
                    <span class="auth-badge admin-badge">RESULT ADMINISTRATION</span>
                    <h1 style="margin:4px 0 0;">Search Student Academic Records &amp; Results</h1>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a class="button primary compact" href="<?= e(path_to('admin/add-result.php')) ?>">+ Add Result</a>
                    <a class="button secondary compact" href="<?= e(path_to('admin/import-results.php')) ?>">Bulk CSV Import</a>
                    <a class="button secondary compact" href="<?= e(path_to('admin/announcements.php')) ?>">Announcements</a>
                    <a class="button secondary compact" href="<?= e(path_to('admin/subjects.php')) ?>">Subjects</a>
                    <a class="button secondary compact" href="<?= e(path_to('admin/result-audit.php')) ?>">Audit History</a>
                </div>
            </div>

            <div class="stat-grid" style="margin-top:18px;">
                <div class="stat-card"><div><div class="stat-val"><?= $stats['total'] ?></div><div class="stat-lbl">Total Results</div></div></div>
                <div class="stat-card"><div><div class="stat-val"><?= $stats['published'] ?></div><div class="stat-lbl">Published</div></div></div>
                <div class="stat-card"><div><div class="stat-val"><?= $stats['mid_sem'] ?></div><div class="stat-lbl">Mid-Sem Records</div></div></div>
                <div class="stat-card"><div><div class="stat-val"><?= $stats['final_sem'] ?></div><div class="stat-lbl">Final-Sem Records</div></div></div>
            </div>

            <form class="table-card" method="get" style="margin-top:18px;padding:18px;">
                <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));align-items:end;">
                    <div class="form-group" style="margin-bottom:0;"><label>Student / Enrollment / ID</label><input name="search" value="<?= e($search) ?>" placeholder="Name, Enrollment, or ID"></div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Course</label>
                        <select name="course">
                            <option value="">All Courses</option>
                            <?php foreach ($coursesList as $cName): ?>
                                <option value="<?= e($cName) ?>" <?= strcasecmp($course, $cName) === 0 ? 'selected' : '' ?>><?= e($cName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;"><label>Semester</label><input name="semester" value="<?= e($semester) ?>" type="number" min="1" max="12" placeholder="All"></div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Academic Year</label>
                        <select name="academic_year">
                            <option value="">All Years</option>
                            <?php foreach ($academicYearsList as $ay): ?>
                                <option value="<?= e($ay) ?>" <?= $academicYear === $ay ? 'selected' : '' ?>><?= e($ay) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Exam Type</label>
                        <select name="examination_type">
                            <option value="">All Exam Types</option>
                            <option value="MID_SEM" <?= $examType === 'MID_SEM' ? 'selected' : '' ?>>Mid-Sem</option>
                            <option value="FINAL_SEM" <?= $examType === 'FINAL_SEM' ? 'selected' : '' ?>>Final-Sem</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Publication</label>
                        <select name="publication_status">
                            <option value="">All</option>
                            <?php foreach (['DRAFT','UNDER_REVIEW','READY_TO_PUBLISH','PUBLISHED','WITHHELD','RECHECKING'] as $status): ?>
                                <option value="<?= $status ?>" <?= $publication === $status ? 'selected' : '' ?>><?= str_replace('_', ' ', e($status)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button class="button primary" type="submit">Search</button>
                        <?php if ($search || $course || $semester || $academicYear || $examType || $publication || $viewStudentId): ?>
                            <a class="button secondary" href="<?= e(path_to('admin/results.php')) ?>">Reset</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if ($inspectedStudent): ?>
                <section class="table-card" style="margin-top:18px;padding:22px;border-left:4px solid var(--primary);">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
                        <div>
                            <span class="auth-badge">STUDENT ACADEMIC PROFILE</span>
                            <h2 style="margin:4px 0 4px;"><?= e($inspectedStudent['full_name']) ?> (<?= e($inspectedStudent['enrollment_no']) ?>)</h2>
                            <p style="margin:0;color:var(--text-muted);font-size:13px;">
                                Course: <strong><?= e($inspectedStudent['course']) ?></strong> ·
                                Current Semester: <strong><?= (int) $inspectedStudent['semester'] ?></strong> ·
                                Academic Status: <strong><?= e($inspectedStudent['academic_status'] ?? 'ACTIVE') ?></strong>
                            </p>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <a class="button secondary compact" href="<?= e(path_to('admin/students.php?search=' . urlencode($inspectedStudent['enrollment_no']))) ?>">Roster Profile</a>
                            <a class="button primary compact" href="<?= e(path_to('admin/add-result.php?student_id=' . (int) $inspectedStudent['id'])) ?>">+ Add Result</a>
                            <a class="button secondary compact" href="<?= e(path_to('admin/announcements.php')) ?>">Manage Announcements</a>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Semester</th>
                                    <th>Mid-Sem Status</th>
                                    <th>Final-Sem Status</th>
                                    <th>Announcements / Notes</th>
                                    <th>Quick Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($inspectedAcademicHistory as $semNum => $semData): ?>
                                <tr>
                                    <td><strong>Semester <?= (int) $semNum ?></strong><?= $semData['is_future'] ? '<br><small style="color:var(--text-muted);">Upcoming</small>' : '' ?></td>
                                    <?php foreach (['MID_SEM', 'FINAL_SEM'] as $etKey):
                                        $av = $semData[$etKey];
                                    ?>
                                        <td>
                                            <?php if ($semData['is_future'] && $av['code'] === 'RESULT_NOT_AVAILABLE'): ?>
                                                <?= result_status_badge('NOT APPLICABLE') ?>
                                            <?php elseif ($av['code'] === 'RESULT_PUBLISHED'): ?>
                                                <?= result_status_badge($av['result']['result_status']) ?>
                                                <small style="display:block;color:var(--text-muted);margin-top:4px;">SGPA: <?= e((string) ($av['result']['sgpa'] ?? '—')) ?> · Published</small>
                                            <?php elseif ($av['code'] === 'RESULT_ANNOUNCED' || $av['code'] === 'RESULT_PENDING'): ?>
                                                <?= result_status_badge('PENDING') ?>
                                                <?php if (!empty($av['expected_date'])): ?>
                                                    <small style="display:block;color:var(--text-muted);margin-top:4px;">Expected: <?= e(date('d M Y', strtotime($av['expected_date']))) ?></small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?= result_status_badge('NOT AVAILABLE') ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td style="font-size:12px;color:var(--text-muted);max-width:280px;">
                                        <?php
                                            $notes = [];
                                            if ($semData['MID_SEM']['announcement']) {
                                                $notes[] = '<strong>Mid-Sem:</strong> ' . e($semData['MID_SEM']['announcement']['announcement_message']);
                                            }
                                            if ($semData['FINAL_SEM']['announcement']) {
                                                $notes[] = '<strong>Final-Sem:</strong> ' . e($semData['FINAL_SEM']['announcement']['announcement_message']);
                                            }
                                            echo $notes ? implode('<br>', $notes) : '—';
                                        ?>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <?php if ($semData['MID_SEM']['result']): ?>
                                            <a class="button secondary compact" href="<?= e(path_to('admin/add-result.php?id=' . (int) $semData['MID_SEM']['result']['id'])) ?>">Edit Mid-Sem</a>
                                        <?php elseif (!$semData['is_future']): ?>
                                            <a class="button secondary compact" href="<?= e(path_to('admin/add-result.php?student_id=' . (int) $inspectedStudent['id'] . '&semester=' . (int) $semNum . '&exam_type=MID_SEM')) ?>">+ Mid-Sem</a>
                                        <?php endif; ?>
                                        <?php if ($semData['FINAL_SEM']['result']): ?>
                                            <a class="button secondary compact" href="<?= e(path_to('admin/add-result.php?id=' . (int) $semData['FINAL_SEM']['result']['id'])) ?>">Edit Final-Sem</a>
                                        <?php elseif (!$semData['is_future']): ?>
                                            <a class="button primary compact" href="<?= e(path_to('admin/add-result.php?student_id=' . (int) $inspectedStudent['id'] . '&semester=' . (int) $semNum . '&exam_type=FINAL_SEM')) ?>">+ Final-Sem</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

            <div class="table-card" style="margin-top:18px;">
                <div class="table-responsive"><table class="data-table"><thead><tr><th>Student</th><th>Enrollment</th><th>Course / Sem</th><th>Exam Type</th><th>Academic Year</th><th>SGPA</th><th>Result</th><th>Publication</th><th>Actions</th></tr></thead><tbody>
                <?php foreach ($results as $row):
                    $rowResult = $row['result'];
                ?>
                    <tr>
                        <td><?= e($row['full_name']) ?></td>
                        <td><?= e($row['enrollment_no']) ?></td>
                        <td><?= e($row['course']) ?> / Sem <?= (int) $row['semester'] ?></td>
                        <td><?= $rowResult ? result_status_badge(result_normalize_exam_type((string) $rowResult['examination_type']) ?: 'FINAL_SEM') : '<span class="muted">—</span>' ?></td>
                        <td><?= e((string) ($rowResult['academic_year'] ?? '—')) ?></td>
                        <td><?= e((string) ($rowResult['sgpa'] ?? '—')) ?></td>
                        <td><?= $rowResult ? result_status_badge($rowResult['result_status']) : result_status_badge($row['announcement'] ? 'PENDING' : 'NOT PUBLISHED') ?></td>
                        <td><?= $rowResult ? result_status_badge($rowResult['publication_status']) : ($row['announcement'] ? result_status_badge('PENDING') : result_status_badge('DRAFT')) ?></td>
                        <td style="white-space:nowrap;">
                            <a class="button secondary compact" href="?view_student_id=<?= (int) $row['student_id'] ?>&search=<?= urlencode($search) ?>">Academic History</a>
                            <?php if ($rowResult): ?>
                                <a class="button secondary compact" href="<?= e(path_to('admin/add-result.php?id=' . (int) $rowResult['id'])) ?>">Edit</a>
                                <?php if ($rowResult['publication_status'] === 'PUBLISHED'): ?>
                                    <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="unpublish"><input type="hidden" name="id" value="<?= (int) $rowResult['id'] ?>"><input type="hidden" name="reason" value="Administrative unpublish"><button class="button secondary compact" type="submit" onclick="return confirm('Unpublish this result?');">Unpublish</button></form>
                                <?php else: ?>
                                    <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?= (int) $rowResult['id'] ?>"><input type="hidden" name="reason" value="Administrative publication"><button class="button primary compact" type="submit">Publish</button></form>
                                <?php endif; ?>
                                <a class="button secondary compact" href="<?= e(path_to('admin/result-audit.php?result_id=' . (int) $rowResult['id'])) ?>">History</a>
                            <?php else: ?>
                                <a class="button primary compact" href="<?= e(path_to('admin/add-result.php?student_id=' . (int) $row['student_id'])) ?>">Add Result</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$results): ?><tr><td colspan="9">No students match the search filters.</td></tr><?php endif; ?>
                </tbody></table></div>
                <?php $pages = max(1, (int) ceil($total / $perPage)); if ($pages > 1): ?>
                    <div style="display:flex;gap:8px;padding:14px;"><?php for ($p = 1; $p <= $pages; $p++): ?><a class="button <?= $p === $page ? 'primary' : 'secondary' ?> compact" href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&course=<?= urlencode($course) ?>&semester=<?= urlencode($semester) ?>&academic_year=<?= urlencode($academicYear) ?>&examination_type=<?= urlencode($examType) ?>&publication_status=<?= urlencode($publication) ?>"><?= $p ?></a><?php endfor; ?></div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
