<?php

declare(strict_types=1);

function result_import_preview_csv(PDO $pdo, $handle): array
{
    $required = ['enrollment_no','course','semester','academic_year','examination_name','result_status','subject_code','subject_name','credits'];
    $valid = [];
    $invalid = [];
    $duplicates = [];
    $seenSubjects = [];
    $rowsRead = 0;
    $errors = [];
    $header = fgetcsv($handle);
    $missing = $required;

    if (!$header) {
        $errors[] = 'The CSV file is empty.';
    } else {
        $normalizedHeader = array_map(
            static fn($column) => strtolower(trim(ltrim((string) $column, "\xEF\xBB\xBF"))),
            $header
        );
        $missing = array_diff($required, $normalizedHeader);
        if ($missing) {
            $errors[] = 'Missing required columns: ' . implode(', ', $missing);
        }
    }

    if ($header && !$missing) {
        $map = array_flip($normalizedHeader);
        $line = 1;
        $studentStmt = $pdo->prepare('SELECT id,course,semester FROM allowed_students WHERE enrollment_no=:enrollment LIMIT 1');
        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (!array_filter($row, static fn($value) => trim((string) $value) !== '')) {
                continue;
            }
            $rowsRead++;
            if (count($row) !== count($header)) {
                $invalid[] = [
                    'line' => $line,
                    'data' => ['enrollment_no' => trim((string) ($row[$map['enrollment_no']] ?? ''))],
                    'errors' => ['Column count does not match the CSV header'],
                ];
                continue;
            }

            $data = [];
            foreach ($map as $name => $index) {
                $data[$name] = trim((string) ($row[$index] ?? ''));
            }

            $lineErrors = [];
            $studentStmt->execute(['enrollment' => strtoupper($data['enrollment_no'])]);
            $student = $studentStmt->fetch();
            if (!$student) $lineErrors[] = 'Enrollment number not found';
            if (!filter_var($data['semester'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]])) $lineErrors[] = 'Invalid semester';
            if (!in_array(strtoupper($data['result_status']), ['PASS','FAIL','ATKT','BACKLOG','PENDING','WITHHELD','RECHECKING'], true)) $lineErrors[] = 'Invalid result status';
            if (!is_numeric($data['credits']) || (float) $data['credits'] < 0) $lineErrors[] = 'Invalid credits';
            if ($data['course'] === '' || mb_strlen($data['course']) > 120) $lineErrors[] = 'Course is required and must be at most 120 characters';
            if ($data['academic_year'] === '' || mb_strlen($data['academic_year']) > 20) $lineErrors[] = 'Academic year is required and must be at most 20 characters';
            if ($data['examination_name'] === '' || mb_strlen($data['examination_name']) > 150) $lineErrors[] = 'Examination name is required and must be at most 150 characters';
            if ($data['subject_code'] === '' || mb_strlen($data['subject_code']) > 40) $lineErrors[] = 'Subject code is required and must be at most 40 characters';
            if ($data['subject_name'] === '' || mb_strlen($data['subject_name']) > 150) $lineErrors[] = 'Subject name is required and must be at most 150 characters';
            if (is_numeric($data['credits']) && (float) $data['credits'] > 999.99) $lineErrors[] = 'Credits exceed the supported maximum of 999.99';
            if (($data['grade'] ?? '') !== '' && mb_strlen($data['grade']) > 10) $lineErrors[] = 'Grade must be at most 10 characters';

            $numericLimits = [
                'internal_marks' => 999999.99, 'internal_max_marks' => 999999.99,
                'external_marks' => 999999.99, 'external_max_marks' => 999999.99,
                'practical_marks' => 999999.99, 'practical_max_marks' => 999999.99,
                'sgpa' => 999.99, 'cgpa' => 999.99,
                'total_marks' => 999999.99, 'maximum_marks' => 999999.99,
                'grade_points' => 999.99,
            ];
            foreach ($numericLimits as $numericColumn => $maximumValue) {
                $value = $data[$numericColumn] ?? '';
                if ($value !== '' && (!is_numeric($value) || (float) $value < 0 || (float) $value > $maximumValue)) {
                    $lineErrors[] = 'Invalid or out-of-range value for ' . $numericColumn;
                }
            }

            if ($lineErrors) {
                $invalid[] = ['line' => $line, 'data' => $data, 'errors' => $lineErrors];
                continue;
            }

            $examType = strtoupper(trim((string) ($data['examination_type'] ?? 'FINAL_SEM')));
            if (!in_array($examType, ['MID_SEM', 'FINAL_SEM'], true)) {
                $examType = (stripos($examType, 'MID') !== false || stripos($data['examination_name'], 'MID') !== false) ? 'MID_SEM' : 'FINAL_SEM';
            }

            $key = strtoupper($data['enrollment_no']) . '|' . strtoupper($data['academic_year']) . '|' . (int) $data['semester'] . '|' . $examType . '|' . strtoupper($data['examination_name']);
            $subjectKey = $key . '|' . strtoupper($data['subject_code']);
            if (isset($seenSubjects[$subjectKey])) {
                $duplicates[] = ['line' => $line, 'key' => $subjectKey, 'errors' => 'Duplicate subject row for this result'];
                continue;
            }
            $seenSubjects[$subjectKey] = true;

            if (!isset($valid[$key])) {
                $valid[$key] = [
                    'student_id' => (int) $student['id'],
                    'enrollment_no' => $data['enrollment_no'],
                    'course' => $data['course'],
                    'semester' => (int) $data['semester'],
                    'academic_year' => $data['academic_year'],
                    'examination_name' => $data['examination_name'],
                    'examination_type' => $examType,
                    'result_status' => strtoupper($data['result_status']),
                    'sgpa' => ($data['sgpa'] ?? '') !== '' ? (float) $data['sgpa'] : null,
                    'cgpa' => ($data['cgpa'] ?? '') !== '' ? (float) $data['cgpa'] : null,
                    'total_marks' => ($data['total_marks'] ?? '') !== '' ? (float) $data['total_marks'] : null,
                    'maximum_marks' => ($data['maximum_marks'] ?? '') !== '' ? (float) $data['maximum_marks'] : null,
                    'subjects' => [],
                ];
            }

            $valid[$key]['subjects'][] = [
                'subject_code' => $data['subject_code'],
                'subject_name' => $data['subject_name'],
                'internal_marks' => $data['internal_marks'] ?? '',
                'internal_max_marks' => $data['internal_max_marks'] ?? '',
                'external_marks' => $data['external_marks'] ?? '',
                'external_max_marks' => $data['external_max_marks'] ?? '',
                'practical_marks' => $data['practical_marks'] ?? '',
                'practical_max_marks' => $data['practical_max_marks'] ?? '',
                'credits' => (float) $data['credits'],
                'grade' => $data['grade'] ?? '',
                'grade_points' => $data['grade_points'] ?? '',
                'result_status' => strtoupper($data['result_status']) === 'PASS' ? 'PASS' : 'FAIL',
            ];
        }
    }

    foreach ($valid as &$record) {
        $calculatedTotal = 0.0;
        $calculatedMaximum = 0.0;
        foreach ($record['subjects'] as $subject) {
            foreach (['internal_marks', 'external_marks', 'practical_marks'] as $field) {
                if ($subject[$field] !== '') {
                    $calculatedTotal += (float) $subject[$field];
                }
            }
            foreach (['internal_max_marks', 'external_max_marks', 'practical_max_marks'] as $field) {
                if ($subject[$field] !== '') {
                    $calculatedMaximum += (float) $subject[$field];
                }
            }
        }
        if ($record['total_marks'] === null) {
            $record['total_marks'] = $calculatedTotal;
        }
        if ($record['maximum_marks'] === null) {
            $record['maximum_marks'] = $calculatedMaximum;
        }
    }
    unset($record);

    return [
        'version' => 2,
        'valid' => array_values($valid),
        'invalid' => $invalid,
        'duplicates' => $duplicates,
        'total' => $rowsRead,
        'errors' => $errors,
    ];
}
