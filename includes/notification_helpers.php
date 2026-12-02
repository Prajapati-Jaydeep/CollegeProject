<?php

declare(strict_types=1);

require_once __DIR__ . '/result_helpers.php';

function sync_student_result_notification(PDO $pdo, int $resultId, int $adminId): int
{
    $stmt = $pdo->prepare(
        'SELECT sr.id, sr.course, sr.semester, sr.academic_year, sr.examination_name, sr.examination_type,
                sr.publication_status, sr.scheduled_publish_at,
                s.course AS current_course, s.semester AS current_semester,
                u.id AS recipient_id
         FROM student_results sr
         JOIN allowed_students s ON s.id = sr.student_id
         LEFT JOIN users u ON u.allowed_student_id = s.id AND u.role = "student" AND u.is_active = 1
         WHERE sr.id = :result_id
         LIMIT 1'
    );
    $stmt->execute(['result_id' => $resultId]);
    $result = $stmt->fetch();
    $sourceType = 'student_result';

    if (!$result) {
        $pdo->prepare('DELETE FROM notifications WHERE source_type = :source_type AND source_id = :source_id')
            ->execute(['source_type' => $sourceType, 'source_id' => $resultId]);
        return 0;
    }

    $recipientId = (int) ($result['recipient_id'] ?? 0);
    $matchesCurrentStudent = $recipientId > 0
        && strcasecmp(trim((string) $result['course']), trim((string) $result['current_course'])) === 0
        && (int) $result['semester'] <= max(1, (int) $result['current_semester']);

    if ($result['publication_status'] !== 'PUBLISHED' || !$matchesCurrentStudent) {
        $pdo->prepare('DELETE FROM notifications WHERE source_type = :source_type AND source_id = :source_id')
            ->execute(['source_type' => $sourceType, 'source_id' => $resultId]);
        return 0;
    }

    $pdo->prepare(
        'DELETE FROM notifications
         WHERE source_type = :source_type AND source_id = :source_id AND recipient_id <> :recipient_id'
    )->execute(['source_type' => $sourceType, 'source_id' => $resultId, 'recipient_id' => $recipientId]);

    $isScheduled = !empty($result['scheduled_publish_at'])
        && strtotime((string) $result['scheduled_publish_at']) > time();
    $examShort = result_exam_type_short((string) ($result['examination_type'] ?? 'FINAL_SEM'));
    $notifTitle = $isScheduled
        ? "{$examShort} Result Publication Scheduled"
        : "{$examShort} Result Published";
    $message = $isScheduled
        ? "Your {$result['course']} Semester {$result['semester']} {$examShort} result is scheduled for " . date('M j, Y g:i A', strtotime((string) $result['scheduled_publish_at'])) . '.'
        : "Your {$result['course']} Semester {$result['semester']} {$examShort} result has been published ({$result['academic_year']}).";
    $message = mb_substr($message, 0, 255);

    $insert = $pdo->prepare(
        'INSERT IGNORE INTO notifications
            (recipient_id, sender_id, question_id, type, title, source_type, source_id, message, related_url)
         VALUES
            (:recipient_id, :sender_id, NULL, :type, :title, :source_type, :source_id, :message, :related_url)'
    );
    $insert->execute([
        'recipient_id' => $recipientId,
        'sender_id' => $adminId > 0 ? $adminId : null,
        'type' => $isScheduled ? 'result_scheduled' : 'result_published',
        'title' => mb_substr($notifTitle, 0, 150),
        'source_type' => $sourceType,
        'source_id' => $resultId,
        'message' => $message,
        'related_url' => 'student/result-detail.php?id=' . $resultId,
    ]);

    return $insert->rowCount();
}

function announcement_target_recipient_ids(PDO $pdo, array $announcement, int $announcementId): array
{
    $course = trim((string) ($announcement['course'] ?? ''));
    $semester = (int) ($announcement['semester'] ?? 0);
    $targetType = strtoupper(trim((string) ($announcement['target_type'] ?? 'COURSE_SEMESTER')));

    $recipientSql = 'SELECT DISTINCT u.id
                     FROM allowed_students s
                     JOIN users u ON u.allowed_student_id = s.id
                     WHERE u.role = "student" AND u.is_active = 1';
    $recipientParams = [];
    if ($targetType === 'SPECIFIC_COURSE') {
        $recipientSql .= ' AND LOWER(TRIM(s.course)) = LOWER(TRIM(:course))';
        $recipientParams['course'] = $course;
    } elseif ($targetType === 'SPECIFIC_SEMESTER') {
        $recipientSql .= ' AND s.semester = :semester';
        $recipientParams['semester'] = $semester;
    } elseif ($targetType === 'COURSE_SEMESTER') {
        if ($course !== '') {
            $recipientSql .= ' AND LOWER(TRIM(s.course)) = LOWER(TRIM(:course))';
            $recipientParams['course'] = $course;
        }
        if ($semester > 0) {
            $recipientSql .= ' AND s.semester = :semester';
            $recipientParams['semester'] = $semester;
        }
    } elseif ($targetType === 'SPECIFIC_STUDENTS') {
        $recipientSql .= ' AND s.id IN (SELECT student_id FROM result_announcement_targets WHERE announcement_id = :announcement_id)';
        $recipientParams['announcement_id'] = $announcementId;
    }

    $recipientStmt = $pdo->prepare($recipientSql);
    $recipientStmt->execute($recipientParams);
    return array_map('intval', array_column($recipientStmt->fetchAll(), 'id'));
}

function sync_result_announcement_notifications(PDO $pdo, int $announcementId, int $adminId): int
{
    $stmt = $pdo->prepare('SELECT * FROM result_announcements WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $announcementId]);
    $announcement = $stmt->fetch();
    $sourceType = 'result_announcement';

    if (!$announcement) {
        $pdo->prepare('DELETE FROM notifications WHERE source_type = :source_type AND source_id = :source_id')
            ->execute(['source_type' => $sourceType, 'source_id' => $announcementId]);
        return 0;
    }

    $isTargetedPublished = strtoupper(trim((string) $announcement['status'])) === 'PUBLISHED' && (bool) $announcement['visible'];

    if (!$isTargetedPublished) {
        $pdo->prepare('DELETE FROM notifications WHERE source_type = :source_type AND source_id = :source_id')
            ->execute(['source_type' => $sourceType, 'source_id' => $announcementId]);
        return 0;
    }

    $examType = result_normalize_exam_type((string) ($announcement['examination_type'] ?? ''));
    $examPrefix = $examType !== '' ? '[' . result_exam_type_short($examType) . '] ' : '';
    $title = trim((string) ($announcement['title'] ?? ''))
        ?: (trim((string) ($announcement['examination_name'] ?? '')) ?: 'University announcement');
    $fullTitle = mb_substr($examPrefix . $title, 0, 150);
    $message = mb_substr(trim((string) $announcement['announcement_message']), 0, 255);
    $relatedUrl = 'student/results.php';
    if (!empty($announcement['semester'])) {
        $relatedUrl .= '?semester=' . (int) $announcement['semester'];
        if ($examType !== '') {
            $relatedUrl .= '&exam_type=' . urlencode($examType);
        }
    }

    $recipientIds = announcement_target_recipient_ids($pdo, $announcement, $announcementId);

    if (!$recipientIds) {
        $pdo->prepare('DELETE FROM notifications WHERE source_type = :source_type AND source_id = :source_id')
            ->execute(['source_type' => $sourceType, 'source_id' => $announcementId]);
        return 0;
    }

    $recipientPlaceholders = [];
    $recipientParams = [];
    foreach ($recipientIds as $index => $recipientId) {
        $key = 'recipient_' . $index;
        $recipientPlaceholders[] = ':' . $key;
        $recipientParams[$key] = (int) $recipientId;
    }
    $recipientParams['source_type'] = $sourceType;
    $recipientParams['source_id'] = $announcementId;
    $deleteStale = $pdo->prepare(
        'DELETE FROM notifications
         WHERE source_type=:source_type AND source_id=:source_id
           AND recipient_id NOT IN (' . implode(',', $recipientPlaceholders) . ')'
    );
    $deleteStale->execute($recipientParams);

    // Update existing notifications cleanly if admin meaningfully edited title/message/link without duplicating rows
    $updateExisting = $pdo->prepare(
        'UPDATE notifications
         SET title = :title, message = :message, related_url = :related_url
         WHERE source_type = :source_type AND source_id = :source_id'
    );
    $updateExisting->execute([
        'title' => $fullTitle,
        'message' => $message,
        'related_url' => $relatedUrl,
        'source_type' => $sourceType,
        'source_id' => $announcementId,
    ]);

    $insertCount = 0;
    $insert = $pdo->prepare(
        'INSERT IGNORE INTO notifications
            (recipient_id, sender_id, question_id, type, title, source_type, source_id, message, related_url)
         VALUES (:recipient_id, :sender_id, NULL, "result_announcement", :title, :source_type, :source_id, :message, :related_url)'
    );
    foreach ($recipientIds as $recipientId) {
        $insert->execute([
            'recipient_id' => (int) $recipientId,
            'sender_id' => $adminId > 0 ? $adminId : null,
            'title' => $fullTitle,
            'source_type' => $sourceType,
            'source_id' => $announcementId,
            'message' => $message,
            'related_url' => $relatedUrl,
        ]);
        $insertCount += $insert->rowCount();
    }

    return $insertCount;
}
