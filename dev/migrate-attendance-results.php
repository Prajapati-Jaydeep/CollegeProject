<?php

declare(strict_types=1);

/**
 * Idempotent Database Migration & Relational Sync Runner for Q2
 * Upgrades Result Portal (Mid-Sem/Final-Sem) & Attendance Management System
 * while preserving all existing student, admin, question, and result data.
 */

require_once __DIR__ . '/../config/database.php';

$isCli = (php_sapi_name() === 'cli');
$pdo = db();

function mig_out(string $msg, bool $isCli): void
{
    echo ($isCli ? '[MIGRATE] ' . $msg . PHP_EOL : '<p>' . htmlspecialchars($msg) . '</p>');
}

function add_fk_if_missing(PDO $pdo, string $table, string $constraint, string $sql): void
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND CONSTRAINT_NAME = :cname'
    );
    $stmt->execute(['tbl' => $table, 'cname' => $constraint]);
    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->exec($sql);
    }
}

$sqlFile = __DIR__ . '/../database/migrations/2026_12_01_add_attendance_and_exam_types.sql';
$sql = file_get_contents($sqlFile);
if ($sql === false) {
    throw new RuntimeException('Migration SQL file not found.');
}

// Execute statements individually so MariaDB handles DDL cleanly
$statements = array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $sql)));
foreach ($statements as $statement) {
    // Strip leading comment lines
    $clean = preg_replace('/^(--[^\r\n]*[\r\n]+)+/', '', $statement);
    $clean = trim((string) $clean);
    if ($clean !== '') {
        $pdo->exec($clean);
    }
}
mig_out('Core DDL statements applied.', $isCli);

$attendanceImportSqlPath = __DIR__ . '/../database/migrations/2026_12_01_add_attendance_import_workflow.sql';
$attendanceImportSql = file_get_contents($attendanceImportSqlPath);
if ($attendanceImportSql === false) {
    throw new RuntimeException('Attendance import migration SQL file not found.');
}
$attendanceImportStatements = array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $attendanceImportSql)));
foreach ($attendanceImportStatements as $statement) {
    $clean = preg_replace('/^(--[^\r\n]*[\r\n]+)+/', '', $statement);
    $clean = trim((string) $clean);
    if ($clean !== '') {
        $pdo->exec($clean);
    }
}
if ((int) $pdo->query(
    'SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "attendance_imports"
       AND INDEX_NAME = "uq_att_import_file_scope"'
)->fetchColumn() === 0) {
    $pdo->exec(
        'ALTER TABLE attendance_imports
         ADD UNIQUE KEY uq_att_import_file_scope
            (file_sha256, academic_year, semester, period_start, period_end, import_mode)'
    );
}
mig_out('Attendance import history tables applied.', $isCli);

// 1. Add foreign keys on existing tables safely
add_fk_if_missing($pdo, 'allowed_students', 'fk_student_course',
    'ALTER TABLE `allowed_students` ADD CONSTRAINT `fk_student_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE'
);
add_fk_if_missing($pdo, 'result_subjects_catalog', 'fk_catalog_course',
    'ALTER TABLE `result_subjects_catalog` ADD CONSTRAINT `fk_catalog_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE'
);
add_fk_if_missing($pdo, 'result_subjects_catalog', 'fk_catalog_semester',
    'ALTER TABLE `result_subjects_catalog` ADD CONSTRAINT `fk_catalog_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE SET NULL ON UPDATE CASCADE'
);
add_fk_if_missing($pdo, 'student_results', 'fk_sr_course',
    'ALTER TABLE `student_results` ADD CONSTRAINT `fk_sr_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'student_results', 'fk_sr_semester',
    'ALTER TABLE `student_results` ADD CONSTRAINT `fk_sr_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'student_results', 'fk_sr_academic_year',
    'ALTER TABLE `student_results` ADD CONSTRAINT `fk_sr_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'student_results', 'fk_sr_examination',
    'ALTER TABLE `student_results` ADD CONSTRAINT `fk_sr_examination` FOREIGN KEY (`examination_id`) REFERENCES `examinations` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'result_announcements', 'fk_ra_course',
    'ALTER TABLE `result_announcements` ADD CONSTRAINT `fk_ra_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'result_announcements', 'fk_ra_semester',
    'ALTER TABLE `result_announcements` ADD CONSTRAINT `fk_ra_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'result_announcements', 'fk_ra_academic_year',
    'ALTER TABLE `result_announcements` ADD CONSTRAINT `fk_ra_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE SET NULL'
);
add_fk_if_missing($pdo, 'result_announcements', 'fk_ra_examination',
    'ALTER TABLE `result_announcements` ADD CONSTRAINT `fk_ra_examination` FOREIGN KEY (`examination_id`) REFERENCES `examinations` (`id`) ON DELETE SET NULL'
);
mig_out('Foreign keys verified.', $isCli);

// 2. Update unique index on student_results to include examination_type so MID_SEM & FINAL_SEM stay distinct
$idxColsStmt = $pdo->prepare(
    'SELECT COLUMN_NAME FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "student_results" AND INDEX_NAME = "uq_student_result_attempt"
     ORDER BY SEQ_IN_INDEX'
);
$idxColsStmt->execute();
$idxCols = $idxColsStmt->fetchAll(PDO::FETCH_COLUMN);
if ($idxCols && !in_array('examination_type', $idxCols, true)) {
    $pdo->exec('ALTER TABLE `student_results` DROP INDEX `uq_student_result_attempt`');
    $pdo->exec('ALTER TABLE `student_results` ADD UNIQUE KEY `uq_student_result_attempt` (`student_id`, `course`, `semester`, `academic_year`, `examination_type`, `examination_name`, `attempt_number`)');
    mig_out('Updated unique key uq_student_result_attempt to separate Mid-Sem and Final-Sem.', $isCli);
}

// 3. Seed courses from existing allowed_students, student_results, and standard programs
$existingCourseNames = array_unique(array_filter(array_merge(
    ['BCA', 'BCA-H', 'BCA H', 'B.Tech Computer Science'],
    $pdo->query('SELECT DISTINCT course FROM allowed_students WHERE course IS NOT NULL AND course != ""')->fetchAll(PDO::FETCH_COLUMN),
    $pdo->query('SELECT DISTINCT course FROM student_results WHERE course IS NOT NULL AND course != ""')->fetchAll(PDO::FETCH_COLUMN)
)));

$courseIns = $pdo->prepare(
    'INSERT INTO courses (course_name, course_code, duration_semesters, status)
     VALUES (:name, :code, :dur, "ACTIVE")
     ON DUPLICATE KEY UPDATE course_name = VALUES(course_name)'
);
foreach ($existingCourseNames as $cName) {
    $cName = trim((string) $cName);
    if ($cName === '') {
        continue;
    }
    $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '-', $cName));
    $code = trim($code, '-');
    if (strlen($code) > 35) {
        $code = substr($code, 0, 35);
    }
    $dur = (stripos($cName, 'Tech') !== false) ? 8 : 6;
    try {
        $courseIns->execute(['name' => $cName, 'code' => $code, 'dur' => $dur]);
    } catch (Throwable) {
        // Fallback if code collides
        $courseIns->execute(['name' => $cName, 'code' => $code . '-' . substr(md5($cName), 0, 4), 'dur' => $dur]);
    }
}

// Ensure semesters exist for every course
$courses = $pdo->query('SELECT id, duration_semesters FROM courses')->fetchAll();
$semIns = $pdo->prepare(
    'INSERT IGNORE INTO semesters (course_id, semester_number, semester_name, status)
     VALUES (:cid, :num, :sname, "ACTIVE")'
);
foreach ($courses as $c) {
    $maxSem = max(6, (int) $c['duration_semesters']);
    for ($s = 1; $s <= $maxSem; $s++) {
        $semIns->execute([
            'cid' => (int) $c['id'],
            'num' => $s,
            'sname' => 'Semester ' . $s,
        ]);
    }
}

// Seed academic years
$existingYears = array_unique(array_filter(array_merge(
    ['2025-26', '2026-27'],
    $pdo->query('SELECT DISTINCT academic_year FROM student_results WHERE academic_year IS NOT NULL AND academic_year != ""')->fetchAll(PDO::FETCH_COLUMN),
    $pdo->query('SELECT DISTINCT academic_year FROM result_announcements WHERE academic_year IS NOT NULL AND academic_year != ""')->fetchAll(PDO::FETCH_COLUMN)
)));
$ayIns = $pdo->prepare(
    'INSERT INTO academic_years (academic_year, start_date, end_date, is_current, status)
     VALUES (:ay, :sd, :ed, :cur, "ACTIVE")
     ON DUPLICATE KEY UPDATE status = "ACTIVE"'
);
foreach ($existingYears as $ay) {
    $ay = trim((string) $ay);
    if ($ay === '') {
        continue;
    }
    $startY = (int) substr($ay, 0, 4);
    $sd = ($startY >= 2000 && $startY <= 2100) ? "{$startY}-06-01" : null;
    $ed = ($startY >= 2000 && $startY <= 2100) ? ($startY + 1) . "-05-31" : null;
    $ayIns->execute(['ay' => $ay, 'sd' => $sd, 'ed' => $ed, 'cur' => ($ay === '2026-27') ? 1 : 0]);
}

// 4. Populate relational FKs on existing allowed_students, student_results, and result_announcements
$pdo->exec(
    'UPDATE allowed_students s
     JOIN courses c ON LOWER(TRIM(c.course_name)) = LOWER(TRIM(s.course))
     SET s.course_id = c.id
     WHERE s.course_id IS NULL'
);

// Normalize legacy examination_type in student_results ('Semester Examination' -> 'FINAL_SEM')
$pdo->exec(
    'UPDATE student_results
     SET examination_type = "FINAL_SEM"
     WHERE examination_type IS NULL OR TRIM(examination_type) = "" OR LOWER(TRIM(examination_type)) = "semester examination"'
);

$pdo->exec(
    'UPDATE student_results sr
     JOIN courses c ON LOWER(TRIM(c.course_name)) = LOWER(TRIM(sr.course))
     SET sr.course_id = c.id
     WHERE sr.course_id IS NULL'
);
$pdo->exec(
    'UPDATE student_results sr
     JOIN semesters sem ON sem.course_id = sr.course_id AND sem.semester_number = sr.semester
     SET sr.semester_id = sem.id
     WHERE sr.semester_id IS NULL'
);
$pdo->exec(
    'UPDATE student_results sr
     JOIN academic_years ay ON ay.academic_year = sr.academic_year
     SET sr.academic_year_id = ay.id
     WHERE sr.academic_year_id IS NULL'
);

$pdo->exec(
    'UPDATE result_announcements ra
     JOIN courses c ON LOWER(TRIM(c.course_name)) = LOWER(TRIM(ra.course))
     SET ra.course_id = c.id
     WHERE ra.course IS NOT NULL AND ra.course_id IS NULL'
);
$pdo->exec(
    'UPDATE result_announcements ra
     JOIN semesters sem ON sem.course_id = ra.course_id AND sem.semester_number = ra.semester
     SET ra.semester_id = sem.id
     WHERE ra.semester IS NOT NULL AND ra.semester_id IS NULL'
);
$pdo->exec(
    'UPDATE result_announcements ra
     JOIN academic_years ay ON ay.academic_year = ra.academic_year
     SET ra.academic_year_id = ay.id
     WHERE ra.academic_year IS NOT NULL AND ra.academic_year_id IS NULL'
);

// 5. Seed global default attendance_settings (75% min, 75% warning, 65% critical)
$hasGlobalSetting = (int) $pdo->query(
    'SELECT COUNT(*) FROM attendance_settings WHERE course_id IS NULL AND semester_id IS NULL AND academic_year_id IS NULL'
)->fetchColumn();
if ($hasGlobalSetting === 0) {
    $pdo->exec(
        'INSERT INTO attendance_settings (course_id, semester_id, academic_year_id, minimum_attendance_percentage, warning_threshold, critical_threshold, late_counts_as, leave_counts_as, notification_enabled, send_recovery_notification)
         VALUES (NULL, NULL, NULL, 75.00, 75.00, 65.00, "PRESENT", "ABSENT", 1, 0)'
    );
    mig_out('Seeded default attendance settings (75% min / 65% critical).', $isCli);
}

// 6. Seed default subjects catalog if empty
$subjCount = (int) $pdo->query('SELECT COUNT(*) FROM result_subjects_catalog')->fetchColumn();
if ($subjCount === 0) {
    $defaultSubjects = [
        ['CS501', 'Advanced Java', 'BCA-H', 5, 4.00],
        ['CS502', 'PHP & Web Development', 'BCA-H', 5, 4.00],
        ['CS503', 'Linux & Shell Scripting', 'BCA-H', 5, 4.00],
        ['CS504', 'Database Management Systems', 'BCA-H', 5, 4.00],
        ['BCA301', 'Object Oriented Programming', 'BCA', 3, 4.00],
        ['BCA302', 'Computer Networks', 'BCA', 3, 4.00],
        ['BCA303', 'Software Engineering', 'BCA', 3, 4.00],
        ['BTCS501', 'Operating Systems', 'B.Tech Computer Science', 5, 4.00],
        ['BTCS502', 'Design & Analysis of Algorithms', 'B.Tech Computer Science', 5, 4.00],
        ['BTCS503', 'Artificial Intelligence', 'B.Tech Computer Science', 5, 4.00],
    ];
    $subStmt = $pdo->prepare(
        'INSERT IGNORE INTO result_subjects_catalog (subject_code, subject_name, course, course_id, semester, semester_id, credits, maximum_marks, active)
         SELECT :code, :sname, c.course_name, c.id, :sem, sem.id, :cred, 100.00, 1
         FROM courses c
         JOIN semesters sem ON sem.course_id = c.id AND sem.semester_number = :sem2
         WHERE LOWER(TRIM(c.course_name)) = LOWER(TRIM(:cname))
         LIMIT 1'
    );
    foreach ($defaultSubjects as [$code, $sname, $cname, $sem, $cred]) {
        $subStmt->execute([
            'code' => $code,
            'sname' => $sname,
            'sem' => $sem,
            'sem2' => $sem,
            'cred' => $cred,
            'cname' => $cname,
        ]);
    }
    mig_out('Seeded initial subject catalog with course_id & semester_id relations.', $isCli);
}

// Ensure existing subjects have course_id and semester_id synced
$pdo->exec(
    'UPDATE result_subjects_catalog sub
     JOIN courses c ON LOWER(TRIM(c.course_name)) = LOWER(TRIM(sub.course))
     SET sub.course_id = c.id
     WHERE sub.course_id IS NULL'
);
$pdo->exec(
    'UPDATE result_subjects_catalog sub
     JOIN semesters sem ON sem.course_id = sub.course_id AND sem.semester_number = sub.semester
     SET sub.semester_id = sem.id
     WHERE sub.semester_id IS NULL'
);

// 7. Seed a dedicated Faculty account if none exists yet (without touching existing admins/students)
$facCount = (int) $pdo->query('SELECT COUNT(*) FROM faculty')->fetchColumn();
if ($facCount === 0) {
    $facEmail = 'faculty@shreyarth.edu';
    $uStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $uStmt->execute(['email' => $facEmail]);
    $facUserId = (int) $uStmt->fetchColumn();
    if ($facUserId === 0) {
        $hash = password_hash('Faculty@123', PASSWORD_DEFAULT);
        $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, phone, bio, designation, department, expertise, is_active)
             VALUES (:name, :email, :hash, "faculty", "+91 98765 43220", :bio, "Assistant Professor", "School of Computer Science", "Advanced Java, PHP, Linux", 1)'
        )->execute([
            'name' => 'Prof. Neha Verma',
            'email' => $facEmail,
            'hash' => $hash,
            'bio' => 'Faculty mentor for Computer Science core programming and web architecture courses.',
        ]);
        $facUserId = (int) $pdo->lastInsertId();
    }
    $pdo->prepare(
        'INSERT IGNORE INTO faculty (user_id, employee_id, department, designation, bio, status)
         VALUES (:uid, "FAC-SU-001", "School of Computer Science", "Assistant Professor", "Faculty mentor for Computer Science.", "ACTIVE")'
    )->execute(['uid' => $facUserId]);
    $facultyId = (int) $pdo->query("SELECT id FROM faculty WHERE user_id = {$facUserId} LIMIT 1")->fetchColumn();

    // Assign BCA-H Sem 5 subjects to Prof. Neha Verma for 2026-27
    $ayId = (int) $pdo->query('SELECT id FROM academic_years WHERE academic_year = "2026-27" LIMIT 1')->fetchColumn();
    if ($facultyId > 0 && $ayId > 0) {
        $adminId = (int) $pdo->query('SELECT id FROM users WHERE role = "admin" ORDER BY id ASC LIMIT 1')->fetchColumn();
        $assignStmt = $pdo->prepare(
            'INSERT IGNORE INTO faculty_subject_assignments (faculty_id, course_id, semester_id, subject_id, academic_year_id, assigned_by_admin_id, status)
             SELECT :fid, sub.course_id, sub.semester_id, sub.id, :ayid, :aid, "ACTIVE"
             FROM result_subjects_catalog sub
             WHERE sub.course = "BCA-H" AND sub.semester = 5 AND sub.course_id IS NOT NULL AND sub.semester_id IS NOT NULL'
        );
        $assignStmt->execute(['fid' => $facultyId, 'ayid' => $ayId, 'aid' => $adminId ?: null]);
    }
    mig_out('Seeded initial Faculty user (faculty@shreyarth.edu / Faculty@123) and subject assignments.', $isCli);
}

mig_out('Migration completed successfully!', $isCli);
