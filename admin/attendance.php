<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/attendance_helpers.php';

require_admin();
$pdo = db();
$thresholds = attendance_thresholds($pdo);
$preview = $_SESSION['attendance_import_preview'] ?? null;

if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="q2_attendance_template.csv"');
    echo "enrollment_no,student_name,subject,theory_attended,theory_total,practical_attended,practical_total\n";
    exit;
}

$validDate = static function (string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_threshold') {
        $minimum = filter_var($_POST['minimum_percentage'] ?? null, FILTER_VALIDATE_FLOAT);
        $critical = filter_var($_POST['critical_percentage'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($minimum === false || $critical === false || $minimum <= 0 || $minimum >= 100 || $critical < 0 || $critical >= $minimum) {
            flash_set('error', 'Enter a minimum threshold from 0 to under 100, and a critical threshold lower than the minimum.');
        } else {
            try {
                $settingStmt = $pdo->query(
                    'SELECT id FROM attendance_settings
                     WHERE course_id IS NULL AND semester_id IS NULL AND academic_year_id IS NULL
                     ORDER BY updated_at DESC, id DESC LIMIT 1'
                );
                $settingId = (int) $settingStmt->fetchColumn();
                if ($settingId > 0) {
                    $update = $pdo->prepare(
                        'UPDATE attendance_settings
                         SET minimum_attendance_percentage = :minimum, warning_threshold = :warning,
                             critical_threshold = :critical, updated_by_admin_id = :admin
                         WHERE id = :id'
                    );
                    $update->execute([
                        'minimum' => $minimum, 'warning' => $minimum, 'critical' => $critical,
                        'admin' => (int) $_SESSION['user_id'], 'id' => $settingId,
                    ]);
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO attendance_settings
                            (minimum_attendance_percentage, warning_threshold, critical_threshold, updated_by_admin_id)
                         VALUES (:minimum, :warning, :critical, :admin)'
                    );
                    $insert->execute([
                        'minimum' => $minimum, 'warning' => $minimum, 'critical' => $critical,
                        'admin' => (int) $_SESSION['user_id'],
                    ]);
                }
                flash_set('success', 'Attendance thresholds updated.');
            } catch (Throwable $e) {
                error_log('Attendance threshold update failed: ' . $e->getMessage());
                flash_set('error', 'Could not update attendance thresholds.');
            }
        }
        redirect('admin/attendance.php');
    }

    if ($action === 'clear_preview') {
        unset($_SESSION['attendance_import_preview']);
        redirect('admin/attendance.php');
    }

    if ($action === 'preview') {
        unset($_SESSION['attendance_import_preview']);
        $preview = null;
        $academicYear = trim((string) ($_POST['academic_year'] ?? ''));
        $semester = filter_var($_POST['semester'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]]);
        $periodType = strtoupper(trim((string) ($_POST['period_type'] ?? '')));
        $importMode = strtoupper(trim((string) ($_POST['import_mode'] ?? '')));
        $periodName = trim((string) ($_POST['period_name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $periodStart = '';
        $periodEnd = '';
        $metaErrors = [];

        $academicYearMatches = [];
        if (!preg_match('/^(\d{4})-(\d{2}|\d{4})$/', $academicYear, $academicYearMatches)) {
            $metaErrors[] = 'Enter an academic year such as 2026-27.';
        } else {
            $nextYear = (int) $academicYearMatches[1] + 1;
            $expectedSuffix = strlen($academicYearMatches[2]) === 2 ? substr((string) $nextYear, -2) : (string) $nextYear;
            if ($academicYearMatches[2] !== $expectedSuffix) {
                $metaErrors[] = 'The academic-year end must be the year immediately after its start.';
            }
        }
        if ($semester === false) {
            $metaErrors[] = 'Choose a valid semester.';
        }
        if (!in_array($periodType, ['MONTHLY', 'QUARTERLY', 'CUSTOM'], true)) {
            $metaErrors[] = 'Choose a valid attendance period type.';
        }
        if (!in_array($importMode, ['PERIOD', 'CUMULATIVE'], true)) {
            $metaErrors[] = 'Choose a valid import mode.';
        }

        if ($periodType === 'MONTHLY') {
            $month = trim((string) ($_POST['month'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $month) || !checkdate((int) substr($month, 5, 2), 1, (int) substr($month, 0, 4))) {
                $metaErrors[] = 'Choose a valid month.';
            } else {
                $periodStart = $month . '-01';
                $periodEnd = (new DateTimeImmutable($periodStart))->modify('last day of this month')->format('Y-m-d');
                $periodName = (new DateTimeImmutable($periodStart))->format('F Y');
            }
        } elseif (in_array($periodType, ['QUARTERLY', 'CUSTOM'], true)) {
            $periodStart = trim((string) ($_POST['period_start'] ?? ''));
            $periodEnd = trim((string) ($_POST['period_end'] ?? ''));
            if (!$validDate($periodStart) || !$validDate($periodEnd) || $periodStart > $periodEnd) {
                $metaErrors[] = 'Enter a valid start and end date; the end date cannot be earlier than the start date.';
            }
            if ($periodName === '' || mb_strlen($periodName) > 80) {
                $metaErrors[] = 'Enter a period label up to 80 characters.';
            }
        }
        if (mb_strlen($description) > 255) {
            $metaErrors[] = 'Remarks must be 255 characters or fewer.';
        }

        $file = $_FILES['attendance_csv'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $metaErrors[] = 'Choose a valid CSV file to upload.';
        } elseif ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $metaErrors[] = 'CSV file exceeds the 5 MB limit.';
        } elseif (strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'csv') {
            $metaErrors[] = 'Only CSV files are supported. Save the spreadsheet as CSV before uploading.';
        }

        if (!$metaErrors && is_array($file)) {
            $handle = fopen((string) $file['tmp_name'], 'rb');
            if ($handle === false) {
                $metaErrors[] = 'Could not open the uploaded CSV file.';
            } else {
                $csvPreview = attendance_csv_preview($pdo, $handle, (int) $semester);
                fclose($handle);
                $fileHash = hash_file('sha256', (string) $file['tmp_name']);
                if ($fileHash === false) {
                    $metaErrors[] = 'Could not verify the uploaded file.';
                } else {
                    $sameFile = $pdo->prepare(
                        'SELECT id FROM attendance_imports
                         WHERE file_sha256 = :hash AND academic_year = :year AND semester = :semester
                           AND period_start = :start_date AND period_end = :end_date AND import_mode = :mode
                         LIMIT 1'
                    );
                    $sameFile->execute([
                        'hash' => $fileHash, 'year' => $academicYear, 'semester' => $semester,
                        'start_date' => $periodStart, 'end_date' => $periodEnd, 'mode' => $importMode,
                    ]);
                    $duplicateImportId = (int) $sameFile->fetchColumn();
                    if ($duplicateImportId > 0) {
                        $csvPreview['errors'][] = "This exact file has already been imported as record #{$duplicateImportId}.";
                    }

                    $priorPeriodStmt = $pdo->prepare(
                        'SELECT id FROM attendance_imports
                         WHERE academic_year = :year AND semester = :semester AND period_type = :period_type
                           AND period_start = :start_date AND period_end = :end_date AND import_mode = :mode
                           AND is_current = 1 ORDER BY id DESC LIMIT 1'
                    );
                    $priorPeriodStmt->execute([
                        'year' => $academicYear, 'semester' => $semester, 'period_type' => $periodType,
                        'start_date' => $periodStart, 'end_date' => $periodEnd, 'mode' => $importMode,
                    ]);
                    $priorImportId = (int) $priorPeriodStmt->fetchColumn();
                    if ($priorImportId > 0 && $duplicateImportId === 0) {
                        $csvPreview['errors'][] = "Replacing current import #{$priorImportId} for this exact period; the prior version will remain in import history.";
                    }

                    $preview = [
                        'version' => 1,
                        'academic_year' => $academicYear,
                        'semester' => (int) $semester,
                        'period_type' => $periodType,
                        'period_name' => $periodName,
                        'period_start' => $periodStart,
                        'period_end' => $periodEnd,
                        'import_mode' => $importMode,
                        'description' => $description,
                        'file_name' => basename((string) $file['name']),
                        'file_sha256' => $fileHash,
                        'preview' => $csvPreview,
                    ];
                    $_SESSION['attendance_import_preview'] = $preview;
                }
            }
        }
        if ($metaErrors) {
            flash_set('error', implode(' ', $metaErrors));
        } elseif ($preview && empty($preview['preview']['errors'])) {
            flash_set('success', 'Attendance preview ready. Review all validation results before importing.');
        } elseif ($preview) {
            flash_set('error', implode(' ', $preview['preview']['errors']));
        }
        redirect('admin/attendance.php');
    }

    if ($action === 'confirm_import') {
        $preview = $_SESSION['attendance_import_preview'] ?? null;
        if (!$preview || (int) ($preview['version'] ?? 0) !== 1) {
            flash_set('error', 'Attendance preview expired. Upload the CSV again.');
            redirect('admin/attendance.php');
        }
        $csvPreview = $preview['preview'];
        $blockingErrors = array_filter(
            $csvPreview['errors'],
            static fn(string $message): bool => !str_starts_with($message, 'Replacing current import #')
        );
        if ($blockingErrors || $csvPreview['valid_count'] < 1) {
            flash_set('error', $blockingErrors ? implode(' ', $blockingErrors) : 'There are no valid rows to import.');
            redirect('admin/attendance.php');
        }

        try {
            $pdo->beginTransaction();
            $duplicateStmt = $pdo->prepare(
                'SELECT id FROM attendance_imports
                 WHERE file_sha256 = :hash AND academic_year = :year AND semester = :semester
                   AND period_start = :start_date AND period_end = :end_date AND import_mode = :mode
                 LIMIT 1'
            );
            $duplicateStmt->execute([
                'hash' => $preview['file_sha256'], 'year' => $preview['academic_year'],
                'semester' => $preview['semester'], 'start_date' => $preview['period_start'],
                'end_date' => $preview['period_end'], 'mode' => $preview['import_mode'],
            ]);
            if ($duplicateStmt->fetchColumn()) {
                throw new RuntimeException('This file has already been imported for the selected period.');
            }
            $replace = $pdo->prepare(
                'UPDATE attendance_imports
                 SET is_current = 0, status = "SUPERSEDED"
                 WHERE academic_year = :year AND semester = :semester AND period_type = :period_type
                   AND period_start = :start_date AND period_end = :end_date AND import_mode = :mode
                   AND is_current = 1'
            );
            $replace->execute([
                'year' => $preview['academic_year'], 'semester' => $preview['semester'],
                'period_type' => $preview['period_type'], 'start_date' => $preview['period_start'],
                'end_date' => $preview['period_end'], 'mode' => $preview['import_mode'],
            ]);

            $importInsert = $pdo->prepare(
                'INSERT INTO attendance_imports
                    (uploaded_by_user_id, file_name, file_sha256, academic_year, semester, period_type,
                     period_name, period_start, period_end, import_mode, description, total_records,
                     successful_records, failed_records)
                 VALUES
                    (:uploader, :file_name, :hash, :academic_year, :semester, :period_type,
                     :period_name, :period_start, :period_end, :import_mode, :description, :total,
                     :successful, :failed)'
            );
            $importInsert->execute([
                'uploader' => (int) $_SESSION['user_id'],
                'file_name' => mb_substr($preview['file_name'], 0, 255),
                'hash' => $preview['file_sha256'],
                'academic_year' => $preview['academic_year'],
                'semester' => $preview['semester'],
                'period_type' => $preview['period_type'],
                'period_name' => $preview['period_name'],
                'period_start' => $preview['period_start'],
                'period_end' => $preview['period_end'],
                'import_mode' => $preview['import_mode'],
                'description' => $preview['description'] !== '' ? $preview['description'] : null,
                'total' => $csvPreview['total'],
                'successful' => $csvPreview['valid_count'],
                'failed' => $csvPreview['invalid_count'],
            ]);
            $importId = (int) $pdo->lastInsertId();

            $rowInsert = $pdo->prepare(
                'INSERT INTO attendance_import_rows
                    (import_id, line_number, student_id, enrollment_no, uploaded_student_name, subject_id, subject_name,
                     theory_attended, theory_total, practical_attended, practical_total, is_valid, name_mismatch, validation_errors)
                 VALUES
                    (:import_id, :line_number, :student_id, :enrollment_no, :uploaded_name, :subject_id, :subject_name,
                     :theory_attended, :theory_total, :practical_attended, :practical_total, :is_valid, :name_mismatch, :errors)'
            );
            foreach ($csvPreview['records'] as $record) {
                $data = $record['data'];
                $rowInsert->execute([
                    'import_id' => $importId,
                    'line_number' => $record['line_number'],
                    'student_id' => $record['student_id'],
                    'enrollment_no' => mb_substr((string) ($data['enrollment_no'] ?? ''), 0, 40),
                    'uploaded_name' => mb_substr((string) ($data['student_name'] ?? ''), 0, 150),
                    'subject_id' => $record['subject_id'],
                    'subject_name' => mb_substr((string) $record['canonical_subject_name'], 0, 150),
                    'theory_attended' => $record['theory_attended'],
                    'theory_total' => $record['theory_total'],
                    'practical_attended' => $record['practical_attended'],
                    'practical_total' => $record['practical_total'],
                    'is_valid' => $record['valid'] ? 1 : 0,
                    'name_mismatch' => $record['name_mismatch'] ? 1 : 0,
                    'errors' => $record['errors'] ? mb_substr(implode('; ', $record['errors']), 0, 60000) : null,
                ]);
            }

            $createdNotifications = attendance_import_notifications(
                $pdo,
                $importId,
                (int) $_SESSION['user_id'],
                $thresholds['minimum'],
                $thresholds['critical']
            );
            $pdo->prepare('UPDATE attendance_imports SET notifications_generated = :count WHERE id = :id')
                ->execute(['count' => $createdNotifications, 'id' => $importId]);
            $pdo->commit();
            unset($_SESSION['attendance_import_preview']);
            flash_set(
                'success',
                "Attendance import completed. {$csvPreview['valid_count']} valid row(s), "
                . "{$csvPreview['invalid_count']} rejected row(s), {$createdNotifications} student notification(s)."
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Attendance import confirmation failed: ' . $e->getMessage());
            flash_set('error', 'Attendance import failed; no partial attendance data was saved.');
        }
        redirect('admin/attendance.php');
    }

    if ($action === 'correct_row') {
        $rowId = (int) ($_POST['row_id'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $readCount = static function (string $key): ?int {
            $value = trim((string) ($_POST[$key] ?? ''));
            return $value === '' ? null : (preg_match('/^\d{1,7}$/', $value) ? (int) $value : -1);
        };
        $values = [
            'theory_attended' => $readCount('theory_attended'),
            'theory_total' => $readCount('theory_total'),
            'practical_attended' => $readCount('practical_attended'),
            'practical_total' => $readCount('practical_total'),
        ];
        $invalid = $rowId < 1 || mb_strlen($reason) < 3 || mb_strlen($reason) > 255;
        foreach ([['theory_attended', 'theory_total'], ['practical_attended', 'practical_total']] as [$attendedKey, $totalKey]) {
            $attended = $values[$attendedKey];
            $total = $values[$totalKey];
            if (($attended === null) !== ($total === null) || $attended === -1 || $total === -1 || ($attended !== null && $attended > $total)) {
                $invalid = true;
            }
        }
        if ($values['theory_total'] === null && $values['practical_total'] === null) {
            $invalid = true;
        }

        try {
            $rowStmt = $pdo->prepare(
                'SELECT r.*, i.id AS import_id, s.full_name, u.id AS user_id
                 FROM attendance_import_rows r
                 JOIN attendance_imports i ON i.id = r.import_id
                 JOIN allowed_students s ON s.id = r.student_id
                 LEFT JOIN users u ON u.allowed_student_id = s.id AND u.role = "student" AND u.is_active = 1
                 WHERE r.id = :id AND r.is_valid = 1 LIMIT 1'
            );
            $rowStmt->execute(['id' => $rowId]);
            $old = $rowStmt->fetch();
            if (!$old || $invalid) {
                flash_set('error', 'Correction was not saved. Check the attendance values and provide a correction reason.');
            } else {
                $oldValues = [
                    'theory_attended' => $old['theory_attended'] === null ? null : (int) $old['theory_attended'],
                    'theory_total' => $old['theory_total'] === null ? null : (int) $old['theory_total'],
                    'practical_attended' => $old['practical_attended'] === null ? null : (int) $old['practical_attended'],
                    'practical_total' => $old['practical_total'] === null ? null : (int) $old['practical_total'],
                ];
                $pdo->beginTransaction();
                $pdo->prepare(
                    'UPDATE attendance_import_rows
                     SET theory_attended = :theory_attended, theory_total = :theory_total,
                         practical_attended = :practical_attended, practical_total = :practical_total
                     WHERE id = :id'
                )->execute($values + ['id' => $rowId]);
                $pdo->prepare(
                    'INSERT INTO attendance_corrections
                        (attendance_import_row_id, corrected_by_user_id, previous_values, new_values, reason)
                     VALUES (:row_id, :admin_id, :previous, :new, :reason)'
                )->execute([
                    'row_id' => $rowId,
                    'admin_id' => (int) $_SESSION['user_id'],
                    'previous' => json_encode($oldValues, JSON_THROW_ON_ERROR),
                    'new' => json_encode($values, JSON_THROW_ON_ERROR),
                    'reason' => $reason,
                ]);
                $correctionId = (int) $pdo->lastInsertId();
                if (!empty($old['user_id'])) {
                    $overallAttended = ($values['theory_attended'] ?? 0) + ($values['practical_attended'] ?? 0);
                    $overallTotal = ($values['theory_total'] ?? 0) + ($values['practical_total'] ?? 0);
                    $percent = attendance_percentage($overallAttended, $overallTotal);
                    $type = $percent !== null && $percent < $thresholds['critical']
                        ? 'ATTENDANCE_CRITICAL'
                        : (($percent !== null && $percent < $thresholds['minimum']) ? 'ATTENDANCE_WARNING' : 'ATTENDANCE_UPDATE');
                    $notify = $pdo->prepare(
                        'INSERT IGNORE INTO notifications
                            (recipient_id, sender_id, question_id, type, title, source_type, source_id, message, related_url)
                         VALUES
                            (:recipient_id, :sender_id, NULL, :type, :title, "attendance_correction", :source_id, :message, :related_url)'
                    );
                    $notify->execute([
                        'recipient_id' => (int) $old['user_id'],
                        'sender_id' => (int) $_SESSION['user_id'],
                        'type' => $type,
                        'title' => 'Attendance Record Corrected',
                        'source_id' => $correctionId,
                        'message' => 'An attendance record for ' . $old['subject_name'] . ' was corrected. '
                            . ($percent === null ? 'Attendance percentage is unavailable.' : 'Current combined attendance: ' . number_format($percent, 2) . '%.'),
                        'related_url' => 'student/attendance.php?import_id=' . (int) $old['import_id'] . '&subject_id=' . (int) $old['subject_id'],
                    ]);
                }
                $pdo->commit();
                flash_set('success', 'Attendance correction saved, audited, and reflected in the student view.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Attendance correction failed: ' . $e->getMessage());
            flash_set('error', 'Could not save this attendance correction.');
        }
        $viewId = (int) ($_POST['view_import_id'] ?? 0);
        redirect('admin/attendance.php' . ($viewId > 0 ? '?view_import=' . $viewId : ''));
    }
}

$totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM allowed_students WHERE is_registered = 1')->fetchColumn();
$latestImport = $pdo->query('SELECT * FROM attendance_imports WHERE is_current = 1 ORDER BY uploaded_at DESC, id DESC LIMIT 1')->fetch() ?: null;
$latestRows = [];
if ($latestImport) {
    $latestStmt = $pdo->prepare(
        'SELECT r.*, s.full_name, s.enrollment_no, s.course, s.semester, u.full_name AS account_name
         FROM attendance_import_rows r
         JOIN allowed_students s ON s.id = r.student_id
         LEFT JOIN users u ON u.allowed_student_id = s.id AND u.role = "student"
         WHERE r.import_id = :import_id AND r.is_valid = 1
         ORDER BY s.full_name, r.subject_name'
    );
    $latestStmt->execute(['import_id' => (int) $latestImport['id']]);
    $latestRows = $latestStmt->fetchAll();
}

$overview = [
    'students' => count(array_unique(array_map(static fn(array $row): int => (int) $row['student_id'], $latestRows))),
    'below' => [],
    'near' => [],
    'evaluated' => [],
    'subjects' => count(array_unique(array_map(static fn(array $row): int => (int) $row['subject_id'], $latestRows))),
];
foreach ($latestRows as $row) {
    $studentId = (int) $row['student_id'];
    $theory = attendance_percentage($row['theory_attended'] === null ? null : (int) $row['theory_attended'], $row['theory_total'] === null ? null : (int) $row['theory_total']);
    $practical = attendance_percentage($row['practical_attended'] === null ? null : (int) $row['practical_attended'], $row['practical_total'] === null ? null : (int) $row['practical_total']);
    $percentages = array_values(array_filter([$theory, $practical], static fn($value): bool => $value !== null));
    if (!$percentages) {
        continue;
    }
    $overview['evaluated'][$studentId] = true;
    if (min($percentages) < $thresholds['minimum']) {
        $overview['below'][$studentId] = true;
    }
    if (count(array_filter($percentages, static fn(float $value): bool => $value >= $thresholds['minimum'] && $value <= $thresholds['minimum'] + 5)) > 0) {
        $overview['near'][$studentId] = true;
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$attendanceFilter = trim((string) ($_GET['attendance_filter'] ?? ''));
$subjectFilter = trim((string) ($_GET['subject'] ?? ''));
$courseFilter = trim((string) ($_GET['course'] ?? ''));
$semesterFilter = trim((string) ($_GET['semester'] ?? ''));
$academicYearFilter = trim((string) ($_GET['academic_year'] ?? ''));
$periodFilter = trim((string) ($_GET['period'] ?? ''));
$periodTypeFilter = strtoupper(trim((string) ($_GET['period_type'] ?? '')));
$attendanceTypeFilter = strtolower(trim((string) ($_GET['attendance_type'] ?? 'overall')));
$attendanceTypeFilter = in_array($attendanceTypeFilter, ['theory', 'practical', 'overall'], true) ? $attendanceTypeFilter : 'overall';
$attendanceWhere = ['r.is_valid = 1', 'i.is_current = 1'];
$attendanceParams = [];
if ($search !== '') {
    $attendanceWhere[] = '(s.full_name LIKE :search_roster OR s.enrollment_no LIKE :search_enrollment OR u.full_name LIKE :search_account)';
    $attendanceParams['search_roster'] = '%' . $search . '%';
    $attendanceParams['search_enrollment'] = '%' . $search . '%';
    $attendanceParams['search_account'] = '%' . $search . '%';
}
if ($subjectFilter !== '') {
    $attendanceWhere[] = 'r.subject_name LIKE :subject';
    $attendanceParams['subject'] = '%' . $subjectFilter . '%';
}
if ($courseFilter !== '') {
    $attendanceWhere[] = 'LOWER(TRIM(s.course)) = LOWER(TRIM(:course))';
    $attendanceParams['course'] = $courseFilter;
}
if ($semesterFilter !== '' && ctype_digit($semesterFilter)) {
    $attendanceWhere[] = 'i.semester = :semester';
    $attendanceParams['semester'] = (int) $semesterFilter;
}
if ($academicYearFilter !== '') {
    $attendanceWhere[] = 'i.academic_year = :academic_year';
    $attendanceParams['academic_year'] = $academicYearFilter;
}
if ($periodFilter !== '') {
    $attendanceWhere[] = 'i.period_name LIKE :period_name';
    $attendanceParams['period_name'] = '%' . $periodFilter . '%';
}
if (in_array($periodTypeFilter, ['MONTHLY', 'QUARTERLY', 'CUSTOM'], true)) {
    $attendanceWhere[] = 'i.period_type = :period_type';
    $attendanceParams['period_type'] = $periodTypeFilter;
}
$attendanceRateSql = match ($attendanceTypeFilter) {
    'theory' => 'CASE WHEN r.theory_total > 0 THEN (r.theory_attended * 100.0 / r.theory_total) END',
    'practical' => 'CASE WHEN r.practical_total > 0 THEN (r.practical_attended * 100.0 / r.practical_total) END',
    default => 'CASE
        WHEN r.theory_total > 0 AND r.practical_total > 0 THEN LEAST(r.theory_attended * 100.0 / r.theory_total, r.practical_attended * 100.0 / r.practical_total)
        WHEN r.theory_total > 0 THEN (r.theory_attended * 100.0 / r.theory_total)
        WHEN r.practical_total > 0 THEN (r.practical_attended * 100.0 / r.practical_total)
        END',
};
if ($attendanceFilter === 'below75') {
    $attendanceWhere[] = "({$attendanceRateSql}) < :minimum_rate";
    $attendanceParams['minimum_rate'] = $thresholds['minimum'];
} elseif ($attendanceFilter === 'below65') {
    $attendanceWhere[] = "({$attendanceRateSql}) < :critical_rate";
    $attendanceParams['critical_rate'] = $thresholds['critical'];
} elseif ($attendanceFilter === 'above75') {
    $attendanceWhere[] = "({$attendanceRateSql}) >= :eligible_rate";
    $attendanceParams['eligible_rate'] = $thresholds['minimum'];
}
$adminRowsStmt = $pdo->prepare(
    'SELECT r.*, s.full_name, s.enrollment_no, s.course, s.semester AS current_semester,
            u.full_name AS account_name, i.id AS import_id, i.period_name, i.period_type,
            i.academic_year, i.semester, i.import_mode, i.uploaded_at
     FROM attendance_import_rows r
     JOIN attendance_imports i ON i.id = r.import_id
     JOIN allowed_students s ON s.id = r.student_id
     LEFT JOIN users u ON u.allowed_student_id = s.id AND u.role = "student"
     WHERE ' . implode(' AND ', $attendanceWhere) . '
     ORDER BY i.period_end DESC, s.full_name, r.subject_name
     LIMIT 500'
);
$adminRowsStmt->execute($attendanceParams);
$adminRows = $adminRowsStmt->fetchAll();

$imports = $pdo->query(
    'SELECT i.*, u.full_name AS uploader_name
     FROM attendance_imports i
     LEFT JOIN users u ON u.id = i.uploaded_by_user_id
     ORDER BY i.uploaded_at DESC, i.id DESC LIMIT 30'
)->fetchAll();

$viewImportId = (int) ($_GET['view_import'] ?? 0);
$viewStudentId = (int) ($_GET['student_id'] ?? 0);
$viewStudent = null;
$viewStudentRows = [];
if ($viewStudentId > 0) {
    $viewStudentStmt = $pdo->prepare(
        'SELECT s.id, s.full_name, s.enrollment_no, s.course, s.semester, u.full_name AS account_name
         FROM allowed_students s
         LEFT JOIN users u ON u.allowed_student_id = s.id AND u.role = "student"
         WHERE s.id = :id LIMIT 1'
    );
    $viewStudentStmt->execute(['id' => $viewStudentId]);
    $viewStudent = $viewStudentStmt->fetch() ?: null;
    if ($viewStudent) {
        $viewStudentRowsStmt = $pdo->prepare(
            'SELECT r.*, i.id AS import_id, i.period_name, i.academic_year, i.semester, i.import_mode, i.uploaded_at
             FROM attendance_import_rows r
             JOIN attendance_imports i ON i.id = r.import_id
             WHERE r.student_id = :student_id AND r.is_valid = 1 AND i.is_current = 1
             ORDER BY i.period_end DESC, i.uploaded_at DESC, r.subject_name'
        );
        $viewStudentRowsStmt->execute(['student_id' => $viewStudentId]);
        $viewStudentRows = $viewStudentRowsStmt->fetchAll();
    }
}
$viewImport = null;
$viewRows = [];
$correctionsByRow = [];
if ($viewImportId > 0) {
    $viewStmt = $pdo->prepare(
        'SELECT i.*, u.full_name AS uploader_name
         FROM attendance_imports i LEFT JOIN users u ON u.id = i.uploaded_by_user_id
         WHERE i.id = :id LIMIT 1'
    );
    $viewStmt->execute(['id' => $viewImportId]);
    $viewImport = $viewStmt->fetch() ?: null;
    if ($viewImport) {
        $viewRowsStmt = $pdo->prepare(
            'SELECT r.*, s.full_name, s.course, s.semester
             FROM attendance_import_rows r
             LEFT JOIN allowed_students s ON s.id = r.student_id
             WHERE r.import_id = :id ORDER BY r.line_number'
        );
        $viewRowsStmt->execute(['id' => $viewImportId]);
        $viewRows = $viewRowsStmt->fetchAll();
        $correctionStmt = $pdo->prepare(
            'SELECT c.*, u.full_name AS admin_name
             FROM attendance_corrections c
             LEFT JOIN users u ON u.id = c.corrected_by_user_id
             JOIN attendance_import_rows r ON r.id = c.attendance_import_row_id
             WHERE r.import_id = :id ORDER BY c.corrected_at DESC'
        );
        $correctionStmt->execute(['id' => $viewImportId]);
        foreach ($correctionStmt->fetchAll() as $correction) {
            $correctionsByRow[(int) $correction['attendance_import_row_id']][] = $correction;
        }
    }
}

$adminActive = 'attendance';
$title = 'Attendance Management · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container">
    <?= flash_render() ?>
    <div class="admin-grid">
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>
        <main id="main">
            <div class="feed-header">
                <div>
                    <span class="auth-badge admin-badge">STUDENT RECORDS</span>
                    <h1>Attendance Management</h1>
                    <p class="attendance-subtitle">Import, validate, review, and notify students about attendance.</p>
                </div>
                <a class="button secondary compact" href="<?= e(path_to('admin/attendance.php?download_template=1')) ?>">Download CSV Template</a>
            </div>

            <section class="stat-grid attendance-stat-grid">
                <article class="stat-card"><div><div class="stat-val"><?= $totalStudents ?></div><div class="stat-lbl">Registered Students</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= (int) $overview['students'] ?></div><div class="stat-lbl">Students in Latest Import</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= count($overview['below']) ?></div><div class="stat-lbl">Below <?= e(number_format($thresholds['minimum'], 1)) ?>%</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= count($overview['near']) ?></div><div class="stat-lbl">Near Threshold (+5%)</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= (int) $overview['subjects'] ?></div><div class="stat-lbl">Subjects in Latest Import</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= max(0, count($overview['evaluated']) - count($overview['below'])) ?></div><div class="stat-lbl">At/Above Minimum</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= $latestImport ? (int) $latestImport['successful_records'] . ' / ' . (int) $latestImport['failed_records'] : '—' ?></div><div class="stat-lbl">Latest Valid / Rejected Rows</div></div></article>
                <article class="stat-card"><div><div class="stat-val"><?= $latestImport ? e(date('M j, Y g:i A', strtotime($latestImport['uploaded_at']))) : '—' ?></div><div class="stat-lbl">Last Import Date &amp; Time</div></div></article>
            </section>

            <section class="form-card attendance-threshold-card">
                <div>
                    <h2>Attendance Thresholds</h2>
                    <p>Current minimum threshold applies to warnings. Zero-lecture components are not evaluated.</p>
                </div>
                <form method="post" class="attendance-threshold-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="update_threshold">
                    <label>Minimum %<input type="number" name="minimum_percentage" min="1" max="99.99" step="0.01" value="<?= e(number_format($thresholds['minimum'], 2, '.', '')) ?>" required></label>
                    <label>Critical below %<input type="number" name="critical_percentage" min="0" max="99.98" step="0.01" value="<?= e(number_format($thresholds['critical'], 2, '.', '')) ?>" required></label>
                    <button class="button secondary compact" type="submit">Save Thresholds</button>
                </form>
            </section>

            <section class="form-card attendance-upload-card">
                <h2>Upload Attendance</h2>
                <p>Upload a CSV with one row per student and subject. For Excel files, export/save as CSV first.</p>
                <form method="post" enctype="multipart/form-data" id="attendance-upload-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="preview">
                    <div class="attendance-form-grid">
                        <label>Academic Year<input name="academic_year" placeholder="2026-27" pattern="\d{4}-(\d{2}|\d{4})" required></label>
                        <label>Semester<input type="number" name="semester" min="1" max="255" required></label>
                        <label>Period Type
                            <select name="period_type" id="attendance-period-type">
                                <option value="MONTHLY">Monthly</option>
                                <option value="QUARTERLY">Quarterly</option>
                                <option value="CUSTOM">Custom</option>
                            </select>
                        </label>
                        <label>Import Mode
                            <select name="import_mode" required>
                                <option value="PERIOD">Period Record — separate period data</option>
                                <option value="CUMULATIVE">Cumulative Snapshot — totals through period end</option>
                            </select>
                        </label>
                        <label class="attendance-month-field">Month<input type="month" name="month" required></label>
                        <label class="attendance-dates-field" hidden>Period Name<input name="period_name" maxlength="80" placeholder="Q1 2026-27"></label>
                        <label class="attendance-dates-field" hidden>Start Date<input type="date" name="period_start"></label>
                        <label class="attendance-dates-field" hidden>End Date<input type="date" name="period_end"></label>
                        <label class="attendance-file-field">Attendance CSV (max 5 MB)
                            <span class="attendance-drop-zone" id="attendance-drop-zone" tabindex="0">
                                <span>Drop a CSV file here, or choose a file below.</span>
                                <input type="file" name="attendance_csv" accept=".csv,text/csv" required>
                            </span>
                        </label>
                        <label class="attendance-remarks-field">Remarks (optional)<input name="description" maxlength="255"></label>
                    </div>
                    <p class="attendance-template-hint">Required columns: enrollment_no, student_name, subject, theory_attended, theory_total, practical_attended, practical_total. Leave both values blank for a type not tracked.</p>
                    <button class="button primary" type="submit">Preview &amp; Validate</button>
                </form>
            </section>

            <?php if ($preview): $csvPreview = $preview['preview']; ?>
                <section class="attendance-preview">
                    <div class="table-card">
                        <div class="table-header">
                            <div><h2>Import Preview: <?= e($preview['period_name']) ?></h2><p><?= e($preview['file_name']) ?> · <?= e($preview['academic_year']) ?> · Semester <?= (int) $preview['semester'] ?> · <?= e($preview['import_mode']) ?> mode</p></div>
                        </div>
                        <div class="stat-grid attendance-preview-stats">
                            <?php foreach ([
                                'Total rows' => $csvPreview['total'],
                                'Valid' => $csvPreview['valid_count'],
                                'Invalid' => $csvPreview['invalid_count'],
                                'Matched students' => $csvPreview['matched_students'],
                                'Unmatched' => $csvPreview['unmatched_students'],
                                'Unknown subjects' => $csvPreview['unknown_subjects'],
                                'Name mismatches' => $csvPreview['name_mismatches'],
                                'Duplicates' => $csvPreview['duplicates'],
                            ] as $label => $value): ?>
                                <article class="stat-card"><div><div class="stat-val"><?= (int) $value ?></div><div class="stat-lbl"><?= e($label) ?></div></div></article>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($csvPreview['errors']): ?>
                            <div class="alert-banner alert-warning" role="status"><span class="alert-icon">!</span><span class="alert-text"><?= e(implode(' ', $csvPreview['errors'])) ?></span></div>
                        <?php endif; ?>
                        <?php if ($csvPreview['records']): ?>
                            <div class="table-responsive"><table class="data-table">
                                <thead><tr><th>Line</th><th>Enrollment</th><th>Student</th><th>Subject</th><th>Theory</th><th>Practical</th><th>Validation</th></tr></thead>
                                <tbody><?php foreach ($csvPreview['records'] as $record): ?>
                                    <tr>
                                        <td><?= (int) $record['line_number'] ?></td>
                                        <td><?= e($record['data']['enrollment_no'] ?? '') ?></td>
                                        <td><?= e($record['data']['student_name'] ?? '') ?><?= $record['name_mismatch'] ? ' · Name mismatch' : '' ?></td>
                                        <td><?= e($record['canonical_subject_name']) ?></td>
                                        <td><?= e((string) ($record['theory_attended'] ?? '—')) ?> / <?= e((string) ($record['theory_total'] ?? '—')) ?></td>
                                        <td><?= e((string) ($record['practical_attended'] ?? '—')) ?> / <?= e((string) ($record['practical_total'] ?? '—')) ?></td>
                                        <td><?= $record['valid'] ? '<span class="status-badge registered">VALID</span>' : '<span class="status-badge pending">INVALID</span>' ?><?= $record['errors'] ? '<small class="attendance-row-errors">' . e(implode(' ', $record['errors'])) . '</small>' : ($record['name_mismatch'] ? '<small class="attendance-row-errors">Uploaded name differs from roster; no profile change will be made.</small>' : '') ?></td>
                                    </tr>
                                <?php endforeach; ?></tbody>
                            </table></div>
                        <?php endif; ?>
                        <div class="bulk-result-import-actions">
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="confirm_import">
                                <button class="button primary" type="submit" <?= $csvPreview['valid_count'] < 1 || array_filter($csvPreview['errors'], static fn(string $message): bool => !str_starts_with($message, 'Replacing current import #')) ? 'disabled' : '' ?>>Import Valid Rows</button>
                                <span class="attendance-small-note">Invalid rows will be retained in the import report as rejected.</span>
                            </form>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_preview"><button class="button secondary" type="submit">Clear Preview</button></form>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($viewImport): ?>
                <section class="table-card attendance-history-panel">
                    <div class="table-header"><div><h2>Import Report #<?= (int) $viewImport['id'] ?> — <?= e($viewImport['period_name']) ?></h2><p><?= e($viewImport['file_name']) ?> · <?= e($viewImport['status']) ?> · uploaded by <?= e($viewImport['uploader_name'] ?? 'Former admin') ?></p></div><a class="button secondary compact" href="<?= e(path_to('admin/attendance.php')) ?>">Close Report</a></div>
                    <p><?= (int) $viewImport['successful_records'] ?> valid · <?= (int) $viewImport['failed_records'] ?> rejected · <?= (int) $viewImport['notifications_generated'] ?> notifications · <?= e($viewImport['import_mode']) ?> mode</p>
                    <div class="table-responsive"><table class="data-table">
                        <thead><tr><th>Line</th><th>Student / Enrollment</th><th>Subject</th><th>Theory</th><th>Practical</th><th>Validation / Correction</th></tr></thead>
                        <tbody><?php foreach ($viewRows as $row): ?>
                            <tr>
                                <td><?= (int) $row['line_number'] ?></td>
                                <td><?= e($row['full_name'] ?? 'Unmatched') ?><small class="attendance-row-errors"><?= e($row['enrollment_no']) ?></small></td>
                                <td><?= e($row['subject_name']) ?><?= (bool) $row['name_mismatch'] ? '<small class="attendance-row-errors">Uploaded name mismatch</small>' : '' ?></td>
                                <td><?= e((string) ($row['theory_attended'] ?? '—')) ?> / <?= e((string) ($row['theory_total'] ?? '—')) ?></td>
                                <td><?= e((string) ($row['practical_attended'] ?? '—')) ?> / <?= e((string) ($row['practical_total'] ?? '—')) ?></td>
                                <td>
                                    <?php if (!(bool) $row['is_valid']): ?><span class="attendance-row-errors"><?= e($row['validation_errors'] ?? 'Rejected') ?></span>
                                    <?php else: ?>
                                        <form method="post" class="attendance-correction-form">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="correct_row"><input type="hidden" name="row_id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="view_import_id" value="<?= (int) $viewImport['id'] ?>">
                                            <input aria-label="Theory attended" name="theory_attended" type="number" min="0" value="<?= e((string) ($row['theory_attended'] ?? '')) ?>" placeholder="Theory">
                                            <input aria-label="Theory total" name="theory_total" type="number" min="0" value="<?= e((string) ($row['theory_total'] ?? '')) ?>" placeholder="Total">
                                            <input aria-label="Practical attended" name="practical_attended" type="number" min="0" value="<?= e((string) ($row['practical_attended'] ?? '')) ?>" placeholder="Practical">
                                            <input aria-label="Practical total" name="practical_total" type="number" min="0" value="<?= e((string) ($row['practical_total'] ?? '')) ?>" placeholder="Total">
                                            <input name="reason" maxlength="255" required placeholder="Correction reason">
                                            <button class="button secondary compact" type="submit">Correct</button>
                                        </form>
                                        <?php foreach ($correctionsByRow[(int) $row['id']] ?? [] as $correction): ?>
                                            <small class="attendance-row-errors">Corrected by <?= e($correction['admin_name'] ?? 'Admin') ?> on <?= e(date('M j, Y g:i A', strtotime($correction['corrected_at']))) ?>: <?= e($correction['reason']) ?></small>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </section>
            <?php endif; ?>

            <?php if ($viewStudent): ?>
                <section class="table-card attendance-history-panel">
                    <div class="table-header"><div><h2>Attendance: <?= e($viewStudent['account_name'] ?: $viewStudent['full_name']) ?></h2><p><?= e($viewStudent['enrollment_no']) ?> · <?= e($viewStudent['course']) ?> · Semester <?= (int) $viewStudent['semester'] ?></p></div><a class="button secondary compact" href="<?= e(path_to('admin/attendance.php')) ?>">Close Student</a></div>
                    <div class="table-responsive"><table class="data-table">
                        <thead><tr><th>Period</th><th>Subject</th><th>Theory</th><th>Practical</th><th>Combined</th><th>Mode</th></tr></thead>
                        <tbody><?php if (!$viewStudentRows): ?><tr><td colspan="6">No current attendance records for this student.</td></tr><?php endif; ?>
                        <?php foreach ($viewStudentRows as $row):
                            $studentAttended = (int) ($row['theory_attended'] ?? 0) + (int) ($row['practical_attended'] ?? 0);
                            $studentTotal = (int) ($row['theory_total'] ?? 0) + (int) ($row['practical_total'] ?? 0);
                            $studentPercent = attendance_percentage($studentAttended, $studentTotal);
                        ?>
                            <tr>
                                <td><a href="<?= e(path_to('admin/attendance.php?view_import=' . (int) $row['import_id'])) ?>"><?= e($row['period_name']) ?></a><small class="attendance-row-errors"><?= e($row['academic_year']) ?> · Sem <?= (int) $row['semester'] ?></small></td>
                                <td><?= e($row['subject_name']) ?></td>
                                <td><?= e((string) ($row['theory_attended'] ?? '—')) ?> / <?= e((string) ($row['theory_total'] ?? '—')) ?></td>
                                <td><?= e((string) ($row['practical_attended'] ?? '—')) ?> / <?= e((string) ($row['practical_total'] ?? '—')) ?></td>
                                <td><?= $studentPercent === null ? '—' : number_format($studentPercent, 2) . '%' ?></td>
                                <td><?= e($row['import_mode']) ?></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </section>
            <?php endif; ?>

            <section class="form-card attendance-student-search">
                <div class="table-header"><div><h2>Current Attendance Records</h2><p>Search across the latest version of every imported period.</p></div></div>
                <form method="get" class="attendance-search-form">
                    <input type="search" name="search" value="<?= e($search) ?>" placeholder="Student name or enrollment">
                    <input type="search" name="subject" value="<?= e($subjectFilter) ?>" placeholder="Subject">
                    <input type="search" name="course" value="<?= e($courseFilter) ?>" placeholder="Course">
                    <input type="number" name="semester" min="1" max="255" value="<?= e($semesterFilter) ?>" placeholder="Semester">
                    <input type="search" name="academic_year" value="<?= e($academicYearFilter) ?>" placeholder="Academic year">
                    <input type="search" name="period" value="<?= e($periodFilter) ?>" placeholder="Month, quarter, or period">
                    <select name="period_type"><option value="">All periods</option><option value="MONTHLY" <?= $periodTypeFilter === 'MONTHLY' ? 'selected' : '' ?>>Monthly</option><option value="QUARTERLY" <?= $periodTypeFilter === 'QUARTERLY' ? 'selected' : '' ?>>Quarterly</option><option value="CUSTOM" <?= $periodTypeFilter === 'CUSTOM' ? 'selected' : '' ?>>Custom</option></select>
                    <select name="attendance_type"><option value="overall" <?= $attendanceTypeFilter === 'overall' ? 'selected' : '' ?>>Overall</option><option value="theory" <?= $attendanceTypeFilter === 'theory' ? 'selected' : '' ?>>Theory</option><option value="practical" <?= $attendanceTypeFilter === 'practical' ? 'selected' : '' ?>>Practical</option></select>
                    <select name="attendance_filter"><option value="">All statuses</option><option value="below75" <?= $attendanceFilter === 'below75' ? 'selected' : '' ?>>Below minimum</option><option value="below65" <?= $attendanceFilter === 'below65' ? 'selected' : '' ?>>Critical</option><option value="above75" <?= $attendanceFilter === 'above75' ? 'selected' : '' ?>>At/above minimum</option></select>
                    <button class="button primary compact" type="submit">Filter</button>
                    <?php if ($search !== '' || $subjectFilter !== '' || $attendanceFilter !== '' || $courseFilter !== '' || $semesterFilter !== '' || $academicYearFilter !== '' || $periodFilter !== '' || $periodTypeFilter !== '' || $attendanceTypeFilter !== 'overall'): ?><a class="button secondary compact" href="<?= e(path_to('admin/attendance.php')) ?>">Reset</a><?php endif; ?>
                </form>
                <div class="table-responsive"><table class="data-table">
                    <thead><tr><th>Student</th><th>Course / Semester</th><th>Subject</th><th>Theory</th><th>Practical</th><th>Combined</th><th>Period</th></tr></thead>
                    <tbody><?php if (!$adminRows): ?><tr><td colspan="7">No current attendance records match these filters.</td></tr><?php endif; ?>
                    <?php foreach ($adminRows as $row):
                        $attended = (int) ($row['theory_attended'] ?? 0) + (int) ($row['practical_attended'] ?? 0);
                        $total = (int) ($row['theory_total'] ?? 0) + (int) ($row['practical_total'] ?? 0);
                        $overall = attendance_percentage($attended, $total);
                    ?>
                        <tr>
                            <td><a href="<?= e(path_to('admin/attendance.php?student_id=' . (int) $row['student_id'])) ?>"><?= e($row['account_name'] ?: $row['full_name']) ?></a><small class="attendance-row-errors"><?= e($row['enrollment_no']) ?></small></td>
                            <td><?= e($row['course']) ?> · Sem <?= (int) $row['semester'] ?></td>
                            <td><?= e($row['subject_name']) ?></td>
                            <td><?= e((string) ($row['theory_attended'] ?? '—')) ?> / <?= e((string) ($row['theory_total'] ?? '—')) ?><?= ($rate = attendance_percentage($row['theory_attended'] === null ? null : (int) $row['theory_attended'], $row['theory_total'] === null ? null : (int) $row['theory_total'])) !== null ? ' · ' . number_format($rate, 2) . '%' : '' ?></td>
                            <td><?= e((string) ($row['practical_attended'] ?? '—')) ?> / <?= e((string) ($row['practical_total'] ?? '—')) ?><?= ($rate = attendance_percentage($row['practical_attended'] === null ? null : (int) $row['practical_attended'], $row['practical_total'] === null ? null : (int) $row['practical_total'])) !== null ? ' · ' . number_format($rate, 2) . '%' : '' ?></td>
                            <td><?= $overall === null ? '—' : number_format($overall, 2) . '%' ?></td>
                            <td><?= e($row['period_name']) ?><small class="attendance-row-errors"><?= e($row['academic_year']) ?> · <?= e($row['import_mode']) ?></small></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <?php if (count($adminRows) === 500): ?><p class="attendance-small-note">Showing the first 500 matches. Add filters to narrow the results.</p><?php endif; ?>
            </section>

            <section class="table-card attendance-history-panel">
                <div class="table-header"><div><h2>Attendance Import History</h2><p>Previous period versions remain available for audit. Only the latest version is current for a matching period.</p></div></div>
                <div class="table-responsive"><table class="data-table">
                    <thead><tr><th>Import</th><th>Academic Period</th><th>Mode</th><th>Records</th><th>Notifications</th><th>Uploaded</th><th>Status</th><th></th></tr></thead>
                    <tbody><?php if (!$imports): ?><tr><td colspan="8">No attendance imports yet.</td></tr><?php endif; ?>
                    <?php foreach ($imports as $import): ?>
                        <tr>
                            <td><?= e($import['file_name']) ?></td>
                            <td><?= e($import['period_name']) ?> · <?= e($import['academic_year']) ?> · Sem <?= (int) $import['semester'] ?></td>
                            <td><?= e($import['import_mode']) ?></td>
                            <td><?= (int) $import['successful_records'] ?> valid / <?= (int) $import['failed_records'] ?> rejected</td>
                            <td><?= (int) $import['notifications_generated'] ?></td>
                            <td><?= e(date('M j, Y g:i A', strtotime($import['uploaded_at']))) ?><small class="attendance-row-errors"><?= e($import['uploader_name'] ?? 'Former admin') ?></small></td>
                            <td><span class="status-badge <?= $import['is_current'] ? 'registered' : 'pending' ?>"><?= e($import['status']) ?></span></td>
                            <td><a class="button secondary compact" href="<?= e(path_to('admin/attendance.php?view_import=' . (int) $import['id'])) ?>">Report</a></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            </section>
        </main>
    </div>
</div>
<script>
(() => {
    const type = document.getElementById('attendance-period-type');
    if (!type) return;
    const monthly = document.querySelectorAll('.attendance-month-field');
    const dateFields = document.querySelectorAll('.attendance-dates-field');
    const monthInput = document.querySelector('input[name="month"]');
    const periodName = document.querySelector('input[name="period_name"]');
    const start = document.querySelector('input[name="period_start"]');
    const end = document.querySelector('input[name="period_end"]');
    const dropZone = document.getElementById('attendance-drop-zone');
    const fileInput = document.querySelector('input[name="attendance_csv"]');
    const update = () => {
        const isMonthly = type.value === 'MONTHLY';
        monthly.forEach(el => { el.hidden = !isMonthly; });
        dateFields.forEach(el => { el.hidden = isMonthly; });
        monthInput.required = isMonthly;
        periodName.required = !isMonthly;
        start.required = !isMonthly;
        end.required = !isMonthly;
    };
    type.addEventListener('change', update);
    update();
    dropZone.addEventListener('dragover', event => {
        event.preventDefault();
        dropZone.classList.add('is-dragging');
    });
    dropZone.addEventListener('dragleave', () => dropZone.classList.remove('is-dragging'));
    dropZone.addEventListener('drop', event => {
        event.preventDefault();
        dropZone.classList.remove('is-dragging');
        if (event.dataTransfer.files.length) {
            fileInput.files = event.dataTransfer.files;
        }
    });
    dropZone.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            fileInput.click();
        }
    });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
