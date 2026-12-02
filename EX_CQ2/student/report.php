<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_login();
$currentUser = current_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $targetType = trim((string) ($_POST['target_type'] ?? ''));
    $targetId = (int) ($_POST['target_id'] ?? 0);
    $reason = trim((string) ($_POST['reason'] ?? ''));

    if ($reason === '' || $targetId <= 0 || !in_array($targetType, ['question', 'answer', 'comment'], true)) {
        flash_set('error', 'Please provide a valid reason for the report.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'student/dashboard.php');
    }

    try {
        $pdo = db();

        $qid = ($targetType === 'question') ? $targetId : null;
        $aid = ($targetType === 'answer') ? $targetId : null;
        $cid = ($targetType === 'comment') ? $targetId : null;

        $stmt = $pdo->prepare(
            'INSERT INTO reports (reporter_id, question_id, answer_id, comment_id, reason, status)
             VALUES (:rep, :qid, :aid, :cid, :reason, "pending")'
        );
        $stmt->execute([
            'rep'    => $currentUser['id'],
            'qid'    => $qid,
            'aid'    => $aid,
            'cid'    => $cid,
            'reason' => $reason
        ]);

        flash_set('success', 'Thank you. Your report has been submitted to the academic moderation team for review.');
    } catch (Throwable $e) {
        flash_set('error', 'Failed to submit report: ' . $e->getMessage());
    }

    redirect($_SERVER['HTTP_REFERER'] ?? 'student/dashboard.php');
}

redirect('student/dashboard.php');
