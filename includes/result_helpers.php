<?php

declare(strict_types=1);

function result_normalize_exam_type(?string $examType): string
{
    $raw = strtoupper(trim((string) ($examType ?? '')));
    if ($raw === '' || $raw === 'ALL') {
        return '';
    }
    if (in_array($raw, ['MID_SEM', 'MID-SEM', 'MIDSEM', 'MID', 'MID-SEMESTER EXAMINATION', 'MID SEMESTER EXAMINATION'], true)) {
        return 'MID_SEM';
    }
    if (in_array($raw, ['FINAL_SEM', 'FINAL-SEM', 'FINALSEM', 'FINAL', 'FINAL-SEMESTER EXAMINATION', 'FINAL SEMESTER EXAMINATION', 'SEMESTER EXAMINATION'], true)) {
        return 'FINAL_SEM';
    }
    return $raw;
}

function result_exam_type_label(?string $examType): string
{
    $normalized = result_normalize_exam_type($examType);
    return match ($normalized) {
        'MID_SEM' => 'Mid-Semester Examination',
        'FINAL_SEM' => 'Final-Semester Examination',
        '' => 'All Examinations',
        default => (string) $examType,
    };
}

function result_exam_type_short(?string $examType): string
{
    $normalized = result_normalize_exam_type($examType);
    return match ($normalized) {
        'MID_SEM' => 'Mid-Sem',
        'FINAL_SEM' => 'Final-Sem',
        '' => 'All Exams',
        default => (string) $examType,
    };
}

function result_status_badge(string $status): string
{
    $status = strtoupper($status);
    $map = [
        'PASS' => ['result-pass', 'PASS'],
        'FAIL' => ['result-fail', 'FAIL'],
        'ATKT' => ['result-warning', 'ATKT/BACKLOG'],
        'BACKLOG' => ['result-warning', 'BACKLOG'],
        'PENDING' => ['result-pending', 'PENDING'],
        'ANNOUNCED' => ['result-info', 'ANNOUNCED'],
        'NOT AVAILABLE' => ['result-info', 'NOT AVAILABLE'],
        'NOT APPLICABLE' => ['result-info', 'NOT APPLICABLE'],
        'NOT PUBLISHED' => ['result-pending', 'NOT PUBLISHED'],
        'WITHHELD' => ['result-warning', 'WITHHELD'],
        'RECHECKING' => ['result-info', 'RECHECKING'],
        'PUBLISHED' => ['result-pass', 'PUBLISHED'],
        'DRAFT' => ['result-pending', 'DRAFT'],
        'UNDER_REVIEW' => ['result-info', 'UNDER REVIEW'],
        'READY_TO_PUBLISH' => ['result-info', 'READY TO PUBLISH'],
        'MID_SEM' => ['result-info', 'MID-SEM'],
        'FINAL_SEM' => ['result-pass', 'FINAL-SEM'],
    ];
    [$class, $label] = $map[$status] ?? ['result-pending', $status !== '' ? $status : 'PENDING'];
    return '<span class="status-badge ' . $class . '">' . e($label) . '</span>';
}

function result_is_visible(array $result): bool
{
    if (($result['publication_status'] ?? '') !== 'PUBLISHED') {
        return false;
    }
    if (!empty($result['scheduled_publish_at'])) {
        $scheduled = strtotime((string) $result['scheduled_publish_at']);
        if ($scheduled !== false && $scheduled > time()) {
            return false;
        }
    }
    if (!empty($result['published_at'])) {
        $published = strtotime((string) $result['published_at']);
        if ($published !== false && $published > time()) {
            return false;
        }
    }
    return true;
}

function result_student_announcements(PDO $pdo, int $studentId, int $limit = 5): array
{
    if ($studentId <= 0) {
        return [];
    }

    $limit = max(1, min(20, $limit));
    $stmt = $pdo->prepare(
        'SELECT DISTINCT a.id, a.title, a.announcement_type, a.target_type, a.course, a.semester,
                a.academic_year, a.examination_name, a.examination_type,
                a.expected_date, a.expected_time, a.announcement_message, a.created_at
         FROM result_announcements a
         JOIN allowed_students s ON s.id = :student_id
         LEFT JOIN result_announcement_targets t ON t.announcement_id = a.id
         WHERE UPPER(TRIM(a.status)) = "PUBLISHED"
           AND a.visible = 1
           AND (
             COALESCE(a.target_type, "COURSE_SEMESTER") = "ALL_STUDENTS"
             OR t.student_id = :student_id_target
             OR (
               COALESCE(a.target_type, "COURSE_SEMESTER") <> "SPECIFIC_STUDENTS"
               AND (
                 a.course IS NULL OR TRIM(a.course) = ""
                 OR LOWER(TRIM(a.course)) = LOWER(TRIM(s.course))
                 OR (a.course_id IS NOT NULL AND s.course_id IS NOT NULL AND a.course_id = s.course_id)
               )
               AND (a.semester IS NULL OR a.semester = s.semester)
               AND (
                 COALESCE(a.target_type, "COURSE_SEMESTER") = "COURSE_SEMESTER"
                 OR COALESCE(a.target_type, "COURSE_SEMESTER") = "SPECIFIC_COURSE"
                 OR COALESCE(a.target_type, "COURSE_SEMESTER") = "SPECIFIC_SEMESTER"
               )
             )
           )
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT ' . $limit
    );
    $stmt->execute(['student_id' => $studentId, 'student_id_target' => $studentId]);
    return $stmt->fetchAll();
}

function result_availability(
    PDO $pdo,
    int $studentId,
    int $semester,
    ?string $academicYear = null,
    ?string $examinationName = null,
    ?string $examinationType = null
): array {
    if ($studentId <= 0 || $semester < 1) {
        return [
            'code' => 'INVALID_REQUEST',
            'result' => null,
            'announcement' => null,
            'expected_date' => null,
            'expected_time' => null,
            'message' => 'Invalid student or semester selected.',
            'link' => null,
        ];
    }

    $studentStmt = $pdo->prepare('SELECT id, enrollment_no, full_name, course, course_id, semester, is_registered FROM allowed_students WHERE id = :id LIMIT 1');
    $studentStmt->execute(['id' => $studentId]);
    $student = $studentStmt->fetch();
    if (!$student) {
        return [
            'code' => 'STUDENT_NOT_FOUND',
            'result' => null,
            'announcement' => null,
            'expected_date' => null,
            'expected_time' => null,
            'message' => 'No student record was found.',
            'link' => null,
        ];
    }

    $normalizedExamType = result_normalize_exam_type($examinationType);
    $academicYear = trim((string) ($academicYear ?? ''));
    $examinationName = trim((string) ($examinationName ?? ''));

    $resultSql = 'SELECT sr.*, s.full_name, s.enrollment_no, s.course AS roster_course
                  FROM student_results sr
                  JOIN allowed_students s ON s.id = sr.student_id
                  WHERE sr.student_id = :student_id AND sr.semester = :semester';
    $resultParams = [
        'student_id' => $studentId,
        'semester' => $semester,
    ];
    if ($academicYear !== '') {
        $resultSql .= ' AND sr.academic_year = :academic_year';
        $resultParams['academic_year'] = $academicYear;
    }
    if ($examinationName !== '') {
        $resultSql .= ' AND sr.examination_name = :examination_name';
        $resultParams['examination_name'] = $examinationName;
    }
    if ($normalizedExamType !== '') {
        if ($normalizedExamType === 'FINAL_SEM') {
            $resultSql .= ' AND (UPPER(TRIM(sr.examination_type)) = "FINAL_SEM" OR LOWER(TRIM(sr.examination_type)) = "semester examination")';
        } else {
            $resultSql .= ' AND UPPER(TRIM(sr.examination_type)) = :examination_type';
            $resultParams['examination_type'] = $normalizedExamType;
        }
    }
    $resultSql .= ' ORDER BY sr.attempt_number DESC, sr.id DESC LIMIT 1';

    $resultStmt = $pdo->prepare($resultSql);
    $resultStmt->execute($resultParams);
    $result = $resultStmt->fetch() ?: null;

    if ($result && result_is_visible($result)) {
        return [
            'code' => 'RESULT_PUBLISHED',
            'result' => $result,
            'announcement' => null,
            'expected_date' => $result['declaration_date'] ?? null,
            'expected_time' => null,
            'message' => 'Result published.',
            'link' => 'student/result-detail.php?id=' . (int) $result['id'],
        ];
    }

    $annSql = 'SELECT a.* FROM result_announcements a
               LEFT JOIN result_announcement_targets t ON t.announcement_id = a.id
               WHERE UPPER(TRIM(a.status)) = "PUBLISHED" AND a.visible = 1';
    $annParams = [
        'semester' => $semester,
        'course' => (string) $student['course'],
        'course_id_filter' => $student['course_id'] ? (int) $student['course_id'] : 0,
        'course_id_match' => $student['course_id'] ? (int) $student['course_id'] : 0,
        'student_id' => $studentId,
        'student_id_target' => $studentId,
    ];

    if ($academicYear !== '') {
        $annSql .= ' AND (a.academic_year IS NULL OR TRIM(a.academic_year) = "" OR a.academic_year = :academic_year)';
        $annParams['academic_year'] = $academicYear;
    }
    if ($examinationName !== '') {
        $annSql .= ' AND (a.examination_name IS NULL OR TRIM(a.examination_name) = "" OR a.examination_name = :examination_name)';
        $annParams['examination_name'] = $examinationName;
    }

    if ($normalizedExamType !== '') {
        $annSql .= ' AND COALESCE(UPPER(TRIM(a.examination_type)), "ALL") IN (:exam_type_exact, "ALL")';
        $annParams['exam_type_exact'] = $normalizedExamType;
    }

    $annSql .= ' AND (
                   COALESCE(a.target_type, "COURSE_SEMESTER") = "ALL_STUDENTS"
                   OR t.student_id = :student_id_target
                   OR (
                     COALESCE(a.target_type, "COURSE_SEMESTER") NOT IN ("ALL_STUDENTS", "SPECIFIC_STUDENTS")
                     AND (a.semester IS NULL OR a.semester = :semester)
                     AND (
                       a.course IS NULL OR TRIM(a.course) = ""
                       OR LOWER(TRIM(a.course)) = LOWER(TRIM(:course))
                       OR (a.course_id IS NOT NULL AND :course_id_filter > 0 AND a.course_id = :course_id_match)
                     )
                     AND (t.id IS NULL OR t.student_id IS NULL OR t.student_id = :student_id)
                   )
                 )';

    if ($normalizedExamType !== '') {
        $annSql .= ' ORDER BY CASE WHEN UPPER(TRIM(COALESCE(a.examination_type, "ALL"))) = :exam_type_order THEN 0 ELSE 1 END, a.updated_at DESC, a.id DESC LIMIT 1';
        $annParams['exam_type_order'] = $normalizedExamType;
    } else {
        $annSql .= ' ORDER BY a.updated_at DESC, a.id DESC LIMIT 1';
    }

    $announcementStmt = $pdo->prepare($annSql);
    $announcementStmt->execute($annParams);
    $announcement = $announcementStmt->fetch() ?: null;

    if ($announcement) {
        return [
            'code' => $result ? 'RESULT_PENDING' : 'RESULT_ANNOUNCED',
            'result' => $result,
            'announcement' => $announcement,
            'expected_date' => $announcement['expected_date'] ?? null,
            'expected_time' => $announcement['expected_time'] ?? null,
            'message' => (string) ($announcement['announcement_message'] ?? ''),
            'link' => 'student/results.php?semester=' . $semester . ($normalizedExamType !== '' ? '&exam_type=' . urlencode($normalizedExamType) : ''),
        ];
    }

    if ($result) {
        if (($result['publication_status'] ?? '') === 'WITHHELD') {
            return [
                'code' => 'RESULT_WITHHELD',
                'result' => $result,
                'announcement' => null,
                'expected_date' => null,
                'expected_time' => null,
                'message' => 'This result is currently withheld. Please contact your college administration.',
                'link' => null,
            ];
        }
        return [
            'code' => 'RESULT_PENDING',
            'result' => $result,
            'announcement' => null,
            'expected_date' => $result['declaration_date'] ?? null,
            'expected_time' => null,
            'message' => 'Your result record is currently under preparation and awaiting publication.',
            'link' => null,
        ];
    }

    return [
        'code' => 'RESULT_NOT_AVAILABLE',
        'result' => null,
        'announcement' => null,
        'expected_date' => null,
        'expected_time' => null,
        'message' => 'Result information is currently unavailable. Please contact your college administration.',
        'link' => null,
    ];
}
