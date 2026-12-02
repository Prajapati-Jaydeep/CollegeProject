<?php

declare(strict_types=1);

function attendance_percentage(?int $attended, ?int $total): ?float
{
    if ($attended === null || $total === null || $total <= 0) {
        return null;
    }
    return round(($attended / $total) * 100, 2);
}

function attendance_status(?float $percentage, float $minimum = 75.0, float $critical = 65.0): string
{
    if ($percentage === null) {
        return 'INCOMPLETE';
    }
    if ($percentage < $critical) {
        return 'CRITICAL';
    }
    if ($percentage < $minimum) {
        return 'WARNING';
    }
    if ($percentage >= 90.0) {
        return 'EXCELLENT';
    }
    return 'ELIGIBLE';
}

function attendance_required_consecutive(?int $attended, ?int $total, float $minimum): ?int
{
    if ($attended === null || $total === null || $total <= 0 || $minimum >= 100.0) {
        return null;
    }
    $ratio = max(0.0, $minimum / 100);
    if (($attended / $total) >= $ratio) {
        return 0;
    }
    return (int) ceil((($ratio * $total) - $attended) / (1 - $ratio));
}

function attendance_thresholds(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT minimum_attendance_percentage, critical_threshold
         FROM attendance_settings
         WHERE course_id IS NULL AND semester_id IS NULL AND academic_year_id IS NULL
         ORDER BY updated_at DESC, id DESC
         LIMIT 1'
    );
    $row = $stmt->fetch();
    return [
        'minimum' => max(0.0, min(99.99, (float) ($row['minimum_attendance_percentage'] ?? 75.0))),
        'critical' => max(0.0, min(99.99, (float) ($row['critical_threshold'] ?? 65.0))),
    ];
}

function attendance_normalize_header(string $header): string
{
    $header = preg_replace('/^\xEF\xBB\xBF/', '', trim($header));
    $header = strtolower((string) preg_replace('/[\s-]+/', '_', (string) $header));
    $aliases = [
        'enrollment' => 'enrollment_no',
        'enrolment_no' => 'enrollment_no',
        'student_id' => 'enrollment_no',
        'student_name' => 'student_name',
        'name' => 'student_name',
        'subject_code' => 'subject',
        'subject_name' => 'subject',
        'theory_lectures_attended' => 'theory_attended',
        'theory_lectures_total' => 'theory_total',
        'practical_lectures_attended' => 'practical_attended',
        'practical_lectures_total' => 'practical_total',
    ];
    return $aliases[$header] ?? $header;
}

function attendance_csv_preview(PDO $pdo, $handle, int $semester): array
{
    $preview = [
        'records' => [],
        'total' => 0,
        'valid_count' => 0,
        'invalid_count' => 0,
        'matched_students' => 0,
        'unmatched_students' => 0,
        'unknown_subjects' => 0,
        'name_mismatches' => 0,
        'duplicates' => 0,
        'errors' => [],
    ];
    $header = fgetcsv($handle);
    if (!is_array($header) || !$header) {
        $preview['errors'][] = 'CSV file is empty.';
        return $preview;
    }

    $headers = array_map(static fn($item): string => attendance_normalize_header((string) $item), $header);
    $required = ['enrollment_no', 'subject', 'theory_attended', 'theory_total', 'practical_attended', 'practical_total'];
    $missing = array_values(array_diff($required, $headers));
    if ($missing) {
        $preview['errors'][] = 'Missing required CSV columns: ' . implode(', ', $missing) . '.';
        return $preview;
    }
    if (count($headers) !== count(array_unique($headers))) {
        $preview['errors'][] = 'CSV contains duplicate column names; keep each attendance column only once.';
        return $preview;
    }

    $columnIndexes = [];
    foreach ($headers as $index => $key) {
        if (!isset($columnIndexes[$key])) {
            $columnIndexes[$key] = $index;
        }
    }

    $studentStmt = $pdo->query(
        'SELECT s.id, s.enrollment_no, s.full_name, s.course, s.semester, u.id AS user_id
         FROM allowed_students s
         JOIN users u ON u.allowed_student_id = s.id AND u.role = "student" AND u.is_active = 1
         WHERE s.is_registered = 1
         ORDER BY u.id'
    );
    $students = [];
    foreach ($studentStmt->fetchAll() as $student) {
        $key = strtoupper(trim((string) $student['enrollment_no']));
        if (!isset($students[$key])) {
            $students[$key] = $student;
        }
    }

    $subjectStmt = $pdo->prepare(
        'SELECT id, subject_code, subject_name, course, semester
         FROM result_subjects_catalog
         WHERE active = 1 AND semester = :semester'
    );
    $subjectStmt->execute(['semester' => $semester]);
    $subjectsByCode = [];
    $subjectsByName = [];
    foreach ($subjectStmt->fetchAll() as $subject) {
        $scope = strtolower(trim((string) $subject['course'])) . '|' . (int) $subject['semester'] . '|';
        $codeKey = $scope . strtoupper(trim((string) $subject['subject_code']));
        $nameKey = $scope . mb_strtolower(trim((string) $subject['subject_name']));
        $subjectsByCode[$codeKey][] = $subject;
        $subjectsByName[$nameKey][] = $subject;
    }

    $seen = [];
    $line = 1;
    while (($row = fgetcsv($handle)) !== false) {
        $line++;
        if (count($preview['records']) >= 10000) {
            $preview['errors'][] = 'CSV exceeds the 10,000 row limit.';
            break;
        }
        $data = [];
        foreach ($columnIndexes as $key => $index) {
            $data[$key] = trim((string) ($row[$index] ?? ''));
        }
        if (!array_filter($data, static fn($value): bool => $value !== '')) {
            continue;
        }

        $record = [
            'line_number' => $line,
            'data' => $data,
            'student_id' => null,
            'user_id' => null,
            'subject_id' => null,
            'canonical_subject_name' => $data['subject'] ?? '',
            'theory_attended' => null,
            'theory_total' => null,
            'practical_attended' => null,
            'practical_total' => null,
            'name_mismatch' => false,
            'valid' => false,
            'errors' => [],
        ];
        if (count($row) !== count($headers)) {
            $record['errors'][] = 'This row has a different number of columns than the CSV header.';
        }

        $enrollment = strtoupper(trim((string) ($data['enrollment_no'] ?? '')));
        if (mb_strlen($enrollment) > 40) {
            $record['errors'][] = 'Enrollment number cannot exceed 40 characters.';
        }
        $student = $students[$enrollment] ?? null;
        if ($enrollment === '') {
            $record['errors'][] = 'Enrollment number is required.';
        } elseif (!$student) {
            $record['errors'][] = "Enrollment No. {$enrollment} not found in registered students.";
            $preview['unmatched_students']++;
        } else {
            $record['student_id'] = (int) $student['id'];
            $record['user_id'] = (int) $student['user_id'];
            $preview['matched_students']++;
            $uploadedName = trim((string) ($data['student_name'] ?? ''));
            if (mb_strlen($uploadedName) > 150) {
                $record['errors'][] = 'Uploaded student name cannot exceed 150 characters.';
            }
            if ($uploadedName !== '' && mb_strtolower($uploadedName) !== mb_strtolower(trim((string) $student['full_name']))) {
                $record['name_mismatch'] = true;
                $preview['name_mismatches']++;
            }
        }

        $subjectText = trim((string) ($data['subject'] ?? ''));
        if (mb_strlen($subjectText) > 150) {
            $record['errors'][] = 'Subject cannot exceed 150 characters.';
        }
        if ($subjectText === '') {
            $record['errors'][] = 'Subject is required.';
        } elseif ($student) {
            $scope = strtolower(trim((string) $student['course'])) . '|' . $semester . '|';
            $subjectMatches = $subjectsByCode[$scope . strtoupper($subjectText)] ?? [];
            if (!$subjectMatches) {
                $subjectMatches = $subjectsByName[$scope . mb_strtolower($subjectText)] ?? [];
            }
            if (count($subjectMatches) !== 1) {
                $record['errors'][] = "Subject \"{$subjectText}\" is not a unique active subject for {$student['course']} semester {$semester}.";
                $preview['unknown_subjects']++;
            } else {
                $subject = $subjectMatches[0];
                $record['subject_id'] = (int) $subject['id'];
                $record['canonical_subject_name'] = (string) $subject['subject_name'];
            }
        }

        $hasAttendance = false;
        foreach ([
            ['theory_attended', 'theory_total', 'Theory'],
            ['practical_attended', 'practical_total', 'Practical'],
        ] as [$attendedKey, $totalKey, $label]) {
            $attendedRaw = trim((string) ($data[$attendedKey] ?? ''));
            $totalRaw = trim((string) ($data[$totalKey] ?? ''));
            if ($attendedRaw === '' && $totalRaw === '') {
                continue;
            }
            $hasAttendance = true;
            if (!preg_match('/^\d{1,7}$/', $attendedRaw) || !preg_match('/^\d{1,7}$/', $totalRaw)) {
                $record['errors'][] = "{$label} attended and total must be non-negative whole numbers.";
                continue;
            }
            $attended = (int) $attendedRaw;
            $total = (int) $totalRaw;
            if ($attended > $total) {
                $record['errors'][] = "{$label}: attended lectures cannot be greater than total lectures.";
            }
            $record[$attendedKey] = $attended;
            $record[$totalKey] = $total;
        }
        if (!$hasAttendance) {
            $record['errors'][] = 'Enter Theory and/or Practical attendance.';
        }

        if ($record['student_id'] !== null && $record['subject_id'] !== null) {
            $duplicateKey = $record['student_id'] . '|' . $record['subject_id'];
            if (isset($seen[$duplicateKey])) {
                $record['errors'][] = 'Duplicate attendance record found for this student and subject.';
                $firstIndex = $seen[$duplicateKey];
                if (!in_array('Duplicate attendance record found for this student and subject.', $preview['records'][$firstIndex]['errors'], true)) {
                    $preview['records'][$firstIndex]['errors'][] = 'Duplicate attendance record found for this student and subject.';
                    $preview['records'][$firstIndex]['valid'] = false;
                }
                $preview['duplicates']++;
            } else {
                $seen[$duplicateKey] = count($preview['records']);
            }
        }

        $record['valid'] = !$record['errors'];
        $preview['records'][] = $record;
        $preview['total']++;
    }

    foreach ($preview['records'] as $record) {
        if ($record['valid']) {
            $preview['valid_count']++;
        } else {
            $preview['invalid_count']++;
        }
    }
    return $preview;
}

function attendance_import_notifications(PDO $pdo, int $importId, int $senderId, float $minimum, float $critical): int
{
    $stmt = $pdo->prepare(
        'SELECT r.student_id, s.full_name, u.id AS user_id, i.period_name, i.import_mode,
                r.subject_name, r.theory_attended, r.theory_total, r.practical_attended, r.practical_total
         FROM attendance_import_rows r
         JOIN attendance_imports i ON i.id = r.import_id
         JOIN allowed_students s ON s.id = r.student_id
         JOIN users u ON u.allowed_student_id = s.id AND u.role = "student" AND u.is_active = 1
         WHERE r.import_id = :import_id AND r.is_valid = 1
         ORDER BY u.id, r.subject_name'
    );
    $stmt->execute(['import_id' => $importId]);
    $students = [];
    foreach ($stmt->fetchAll() as $row) {
        $userId = (int) $row['user_id'];
        $theory = attendance_percentage(
            $row['theory_attended'] === null ? null : (int) $row['theory_attended'],
            $row['theory_total'] === null ? null : (int) $row['theory_total']
        );
        $practical = attendance_percentage(
            $row['practical_attended'] === null ? null : (int) $row['practical_attended'],
            $row['practical_total'] === null ? null : (int) $row['practical_total']
        );
        $subjectWarning = ($theory !== null && $theory < $minimum) || ($practical !== null && $practical < $minimum);
        $subjectCritical = ($theory !== null && $theory < $critical) || ($practical !== null && $practical < $critical);
        if (!isset($students[$userId])) {
            $students[$userId] = [
                'name' => (string) $row['full_name'],
                'period' => (string) $row['period_name'],
                'mode' => (string) $row['import_mode'],
                'subjects' => 0,
                'warnings' => 0,
                'critical' => false,
            ];
        }
        $students[$userId]['subjects']++;
        if ($subjectWarning) {
            $students[$userId]['warnings']++;
        }
        $students[$userId]['critical'] = $students[$userId]['critical'] || $subjectCritical;
    }

    $insert = $pdo->prepare(
        'INSERT IGNORE INTO notifications
            (recipient_id, sender_id, question_id, type, title, source_type, source_id, message, related_url)
         VALUES
            (:recipient_id, :sender_id, NULL, :type, :title, :source_type, :source_id, :message, :related_url)'
    );
    $created = 0;
    foreach ($students as $userId => $student) {
        $type = $student['critical'] ? 'ATTENDANCE_CRITICAL' : ($student['warnings'] > 0 ? 'ATTENDANCE_WARNING' : 'ATTENDANCE_UPDATE');
        $title = $student['critical'] ? 'Critical Attendance Warning' : ($student['warnings'] > 0 ? 'Attendance Warning' : 'Attendance Update');
        $message = $student['name'] . ', attendance was updated for ' . $student['subjects']
            . ' subject(s) in ' . $student['period'] . '. ';
        if ($student['warnings'] > 0) {
            $message .= $student['warnings'] . ' subject(s) have an attendance component below ' . number_format($minimum, 2) . '%.';
        } else {
            $message .= 'Your imported attendance is at or above the ' . number_format($minimum, 2) . '% threshold where data is available.';
        }
        if ($student['mode'] === 'CUMULATIVE') {
            $message .= ' Cumulative snapshot.';
        }
        $insert->execute([
            'recipient_id' => (int) $userId,
            'sender_id' => $senderId > 0 ? $senderId : null,
            'type' => $type,
            'title' => mb_substr($title, 0, 150),
            'source_type' => 'attendance_import',
            'source_id' => $importId,
            'message' => mb_substr($message, 0, 255),
            'related_url' => 'student/attendance.php?import_id=' . $importId,
        ]);
        $created += $insert->rowCount();
    }
    return $created;
}
