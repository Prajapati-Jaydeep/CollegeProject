<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$pdo = db();

$importSuccess = '';
$importError = '';

// Handle CSV Import
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_csv') {
    require_csrf();

    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $importError = 'Please upload a valid CSV file.';
    } else {
        $tmpPath = $_FILES['csv_file']['tmp_name'];
        $fileName = $_FILES['csv_file']['name'];
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if ($ext !== 'csv') {
            $importError = 'Invalid file type. Only .csv files are supported.';
        } else {
            $handle = fopen($tmpPath, 'r');
            if ($handle === false) {
                $importError = 'Unable to read uploaded CSV file.';
            } else {
                $header = fgetcsv($handle);
                if (!$header) {
                    $importError = 'CSV file is empty.';
                } else {
                    // Normalize headers
                    $cols = array_map(fn($c) => strtolower(trim((string)$c)), $header);
                    $enrollIdx = array_search('enrollment_no', $cols);
                    if ($enrollIdx === false) $enrollIdx = array_search('enrollment', $cols);

                    $nameIdx = array_search('full_name', $cols);
                    if ($nameIdx === false) $nameIdx = array_search('name', $cols);

                    $emailIdx = array_search('email', $cols);
                    $courseIdx = array_search('course', $cols);
                    $semIdx = array_search('semester', $cols);

                    if ($enrollIdx === false || $nameIdx === false || $emailIdx === false) {
                        $importError = 'CSV must contain at least enrollment_no, full_name, and email columns.';
                    } else {
                        $inserted = 0;
                        $skipped = 0;

                        $stmt = $pdo->prepare(
                            'INSERT INTO allowed_students (enrollment_no, full_name, email, course, semester)
                             VALUES (:enroll, :name, :email, :course, :sem)
                             ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), course = VALUES(course), semester = VALUES(semester)'
                        );

                        while (($row = fgetcsv($handle)) !== false) {
                            $enroll = trim($row[$enrollIdx] ?? '');
                            $name = trim($row[$nameIdx] ?? '');
                            $email = strtolower(trim($row[$emailIdx] ?? ''));
                            $course = ($courseIdx !== false && isset($row[$courseIdx])) ? trim($row[$courseIdx]) : 'Computer Science';
                            $sem = ($semIdx !== false && isset($row[$semIdx])) ? max(1, (int)$row[$semIdx]) : 1;

                            if ($enroll === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                $skipped++;
                                continue;
                            }

                            try {
                                $stmt->execute([
                                    'enroll' => $enroll,
                                    'name'   => $name,
                                    'email'  => $email,
                                    'course' => $course,
                                    'sem'    => $sem
                                ]);
                                $inserted++;
                            } catch (Throwable) {
                                $skipped++;
                            }
                        }
                        fclose($handle);

                        flash_set('success', "Roster import complete! Successfully processed {$inserted} student records ({$skipped} skipped/duplicates).");
                        redirect('admin/students.php');
                    }
                }
            }
        }
    }
}

// Handle Manual Student Add
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_student') {
    require_csrf();
    $enroll = trim((string) ($_POST['enrollment_no'] ?? ''));
    $name = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $course = trim((string) ($_POST['course'] ?? 'B.Tech Computer Science'));
    $sem = max(1, (int) ($_POST['semester'] ?? 1));

    if ($enroll === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash_set('error', 'Please provide a valid enrollment number, student name, and university email.');
    } else {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO allowed_students (enrollment_no, full_name, email, course, semester)
                 VALUES (:enroll, :name, :email, :course, :sem)'
            );
            $stmt->execute(['enroll' => $enroll, 'name' => $name, 'email' => $email, 'course' => $course, 'sem' => $sem]);
            flash_set('success', 'Student ' . $name . ' added to official university roster.');
        } catch (Throwable $e) {
            flash_set('error', 'Failed to add student (email or enrollment might already exist).');
        }
    }
    redirect('admin/students.php');
}

// Handle official roster profile edits. The users table remains the canonical display profile.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'update_student_profile') {
    require_csrf();
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $name = trim((string) ($_POST['full_name'] ?? ''));
    $course = trim((string) ($_POST['course'] ?? ''));
    $semesterInput = trim((string) ($_POST['semester'] ?? ''));
    $semester = filter_var($semesterInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]]);

    if ($studentId <= 0 || mb_strlen($name) < 2 || mb_strlen($name) > 150 || $course === '' || mb_strlen($course) > 120 || $semester === false) {
        flash_set('error', 'Enter a valid student name, course, and semester (1–255).');
    } else {
        try {
            $pdo->beginTransaction();
            $rosterStmt = $pdo->prepare(
                'UPDATE allowed_students SET full_name = :name, course = :course, semester = :semester WHERE id = :id'
            );
            $rosterStmt->execute([
                'name' => $name,
                'course' => $course,
                'semester' => $semester,
                'id' => $studentId,
            ]);
            if ($rosterStmt->rowCount() === 0) {
                $existsStmt = $pdo->prepare('SELECT id FROM allowed_students WHERE id = :id');
                $existsStmt->execute(['id' => $studentId]);
                if (!$existsStmt->fetchColumn()) {
                    throw new RuntimeException('Student roster record was not found.');
                }
            }
            $pdo->commit();
            flash_set('success', 'Official student roster record updated. Existing account display names are unchanged.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Student roster profile update failed: ' . $e->getMessage());
            flash_set('error', 'Could not update the student profile. Please try again.');
        }
    }
    redirect('admin/students.php');
}

// Handle Student Delete
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_student') {
    require_csrf();
    $studentId = (int) ($_POST['student_id'] ?? 0);
    try {
        $del = $pdo->prepare('DELETE FROM allowed_students WHERE id = :id');
        $del->execute(['id' => $studentId]);
        flash_set('success', 'Student record removed from official roster.');
    } catch (Throwable $e) {
        flash_set('error', 'Failed to remove student: ' . $e->getMessage());
    }
    redirect('admin/students.php');
}

// Search and Filter
$search = trim((string) ($_GET['search'] ?? ''));
$filter = trim((string) ($_GET['filter'] ?? 'all'));

$where = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = '(s.full_name LIKE :roster_name OR u.full_name LIKE :user_name OR s.email LIKE :roster_email OR u.email LIKE :user_email OR s.enrollment_no LIKE :enrollment_no)';
    $searchPattern = '%' . $search . '%';
    $params['roster_name'] = $searchPattern;
    $params['user_name'] = $searchPattern;
    $params['roster_email'] = $searchPattern;
    $params['user_email'] = $searchPattern;
    $params['enrollment_no'] = $searchPattern;
}

if ($filter === 'registered') {
    $where[] = 's.is_registered = 1';
} elseif ($filter === 'unregistered') {
    $where[] = 's.is_registered = 0';
}

$whereSql = implode(' AND ', $where);

$students = [];
$editStudent = null;
if (isset($_GET['edit'])) {
    $editStmt = $pdo->prepare('SELECT id, full_name, enrollment_no, course, semester FROM allowed_students WHERE id = :id LIMIT 1');
    $editStmt->execute(['id' => (int) $_GET['edit']]);
    $editStudent = $editStmt->fetch() ?: null;
}
try {
    $stmt = $pdo->prepare(
        "SELECT 
            s.id, s.enrollment_no, 
            COALESCE(u.full_name, s.full_name) as full_name,
            s.full_name as original_roster_name,
            COALESCE(u.email, s.email) as email,
            s.course, s.semester, s.is_registered, s.created_at,
            u.id as user_id, u.avatar as user_avatar, u.is_active
         FROM allowed_students s
         LEFT JOIN users u ON s.id = u.allowed_student_id
         WHERE {$whereSql}
         ORDER BY s.created_at DESC
         LIMIT 100"
    );
    $stmt->execute($params);
    $students = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Query error: ' . $e->getMessage());
}

$adminActive = 'students';
$title = 'Students Roster · Admin Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>

    <?php if ($importError !== ''): ?>
        <div class="alert-banner alert-error" role="alert">
            <span class="alert-icon">✕</span>
            <span class="alert-text"><?= e($importError) ?></span>
        </div>
    <?php endif; ?>

    <div class="admin-grid">
        <!-- 1. ADMIN SIDEBAR -->
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>

        <!-- 2. MAIN CONTENT -->
        <main id="main">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
                <div>
                    <h1 style="font-size:24px;font-weight:850;margin:0 0 4px;">Student Roster Management</h1>
                    <p style="color:var(--text-muted);font-size:13px;margin:0;">
                        Official verified student list for <?= e(current_college_branding()['name']) ?>. Only emails listed here can register.
                    </p>
                </div>

                <div style="display:flex;gap:8px;">
                    <a href="#csv-import" class="button primary compact" onclick="document.getElementById('csvSection').style.display='block'">
                        Import CSV
                    </a>
                    <a href="#add-student" class="button secondary compact" onclick="document.getElementById('addSection').style.display='block'">
                        + Add Student
                    </a>
                </div>
            </div>

            <!-- CSV Import Modal / Card -->
            <div id="csvSection" class="form-card" style="display:none;margin-bottom:20px;background:#F9FAFB;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <h3 style="font-size:16px;font-weight:750;margin:0;">Bulk Import Student Roster (CSV)</h3>
                    <button type="button" onclick="document.getElementById('csvSection').style.display='none'" style="background:none;border:none;cursor:pointer;font-weight:bold;">✕</button>
                </div>
                <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
                    Upload a CSV file containing columns: <code>enrollment_no, full_name, email, course, semester</code>. Existing enrollment records will be updated automatically.
                </p>
                <form method="POST" action="" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import_csv">
                    <input type="file" name="csv_file" accept=".csv" required style="padding:6px;font-size:13px;">
                    <button type="submit" class="button primary compact">Upload &amp; Import</button>
                </form>
            </div>

            <!-- Manual Add Student Card -->
            <div id="addSection" class="form-card" style="display:none;margin-bottom:20px;background:#F9FAFB;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <h3 style="font-size:16px;font-weight:750;margin:0;">Add Student to Official Roster</h3>
                    <button type="button" onclick="document.getElementById('addSection').style.display='none'" style="background:none;border:none;cursor:pointer;font-weight:bold;">✕</button>
                </div>
                <form method="POST" action="" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:12px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_student">
                    <div>
                        <label style="font-size:12px;font-weight:700;">Enrollment No</label>
                        <input type="text" name="enrollment_no" placeholder="SU2024CS006" required>
                    </div>
                    <div>
                        <label style="font-size:12px;font-weight:700;">Full Name</label>
                        <input type="text" name="full_name" placeholder="Student Name" required>
                    </div>
                    <div>
                        <label style="font-size:12px;font-weight:700;">University Email</label>
                        <input type="email" name="email" placeholder="name@college.edu" required>
                    </div>
                    <div>
                        <label style="font-size:12px;font-weight:700;">Course</label>
                        <input type="text" name="course" value="B.Tech Computer Science">
                    </div>
                    <div>
                        <label style="font-size:12px;font-weight:700;">Semester</label>
                        <input type="number" name="semester" value="4" min="1" max="255">
                    </div>
                    <div style="display:flex;align-items:flex-end;">
                        <button type="submit" class="button primary compact" style="width:100%;">Add Student</button>
                    </div>
                </form>
            </div>

            <?php if ($editStudent): ?>
                <form method="post" class="form-card student-roster-edit" style="margin-bottom:20px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_student_profile">
                    <input type="hidden" name="student_id" value="<?= (int) $editStudent['id'] ?>">
                    <div class="table-header" style="padding:0 0 16px;margin-bottom:16px;">
                        <div>
                            <h2 style="margin:0;">Edit University Profile</h2>
                            <small style="color:var(--text-muted);"><?= e($editStudent['enrollment_no']) ?></small>
                        </div>
                        <a class="button secondary compact" href="<?= e(path_to('admin/students.php')) ?>">Cancel</a>
                    </div>
                    <div class="student-roster-edit-grid">
                        <div class="form-group">
                            <label for="edit-student-name">Student Name</label>
                            <input id="edit-student-name" name="full_name" value="<?= e($editStudent['full_name']) ?>" maxlength="150" required>
                        </div>
                        <div class="form-group">
                            <label for="edit-student-course">Course</label>
                            <input id="edit-student-course" name="course" value="<?= e($editStudent['course']) ?>" maxlength="120" required>
                        </div>
                        <div class="form-group">
                            <label for="edit-student-semester">Current Semester</label>
                            <input id="edit-student-semester" name="semester" type="number" min="1" max="255" value="<?= (int) $editStudent['semester'] ?>" required>
                        </div>
                    </div>
                    <button class="button primary" type="submit">Save University Profile</button>
                </form>
            <?php endif; ?>

            <!-- Search and Filter Bar -->
            <div class="form-card" style="padding:14px;margin-bottom:18px;">
                <form method="GET" action="" style="display:flex;gap:12px;flex-wrap:wrap;">
                    <input 
                        type="search" 
                        name="search" 
                        placeholder="Search by name, email, or enrollment..." 
                        value="<?= e($search) ?>" 
                        style="flex:1;min-width:240px;height:38px;padding:6px 12px;"
                    >
                    <select name="filter" style="width:160px;height:38px;padding:6px 10px;">
                        <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All Students</option>
                        <option value="registered" <?= $filter === 'registered' ? 'selected' : '' ?>>Registered Only</option>
                        <option value="unregistered" <?= $filter === 'unregistered' ? 'selected' : '' ?>>Unregistered</option>
                    </select>
                    <button type="submit" class="button primary compact">Filter</button>
                    <?php if ($search !== '' || $filter !== 'all'): ?>
                        <a href="students.php" class="button secondary compact">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Students Data Table -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Roster Records (<?= count($students) ?>)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Enrollment</th>
                                <th>Student Name</th>
                                <th>College Email</th>
                                <th>Course &amp; Sem</th>
                                <th>Registration Status</th>
                                <th>Date Added</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($students)): ?>
                                <tr><td colspan="7" style="text-align:center;padding:28px;color:var(--text-muted);">No student records matched the criteria.</td></tr>
                            <?php else: ?>
                                <?php foreach ($students as $s): ?>
                                    <tr>
                                        <td><code><?= e($s['enrollment_no']) ?></code></td>
                                        <td>
                                            <div style="display:flex;align-items:center;gap:10px;">
                                                <?= render_avatar($s['user_avatar'] ?? null, $s['full_name'], 30) ?>
                                                <div>
                                                    <strong style="color:var(--text-main);display:block;"><?= e($s['full_name']) ?></strong>
                                                    <?php if ((bool)$s['is_registered'] && $s['full_name'] !== $s['original_roster_name']): ?>
                                                        <small style="display:block;font-size:11px;color:var(--text-muted);">Enrolled as: <?= e($s['original_roster_name']) ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= e($s['email']) ?></td>
                                        <td><?= e($s['course']) ?> · Sem <?= (int)$s['semester'] ?></td>
                                        <td>
                                            <span class="status-badge <?= (bool)$s['is_registered'] ? 'registered' : 'unregistered' ?>">
                                                <?= (bool)$s['is_registered'] ? '✓ REGISTERED' : 'UNREGISTERED' ?>
                                            </span>
                                        </td>
                                        <td><?= date('M j, Y', strtotime($s['created_at'])) ?></td>
                                        <td>
                                            <a href="<?= e(path_to('admin/students.php?edit=' . (int) $s['id'])) ?>" class="button secondary compact" style="font-size:11px;padding:3px 8px;">Edit</a>
                                            <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Remove student from official roster?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_student">
                                                <input type="hidden" name="student_id" value="<?= (int) $s['id'] ?>">
                                                <button type="submit" class="button secondary compact" style="color:var(--error);border-color:#FCA5A5;font-size:11px;padding:3px 8px;">
                                                    Delete
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
