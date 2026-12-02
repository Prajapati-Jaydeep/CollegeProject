<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if (!is_logged_in()) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'redirect' => path_to('auth/login.php')]);
        exit;
    }
    flash_set('error', 'Please log in to vote.');
    redirect('auth/login.php');
}

$currentUser = current_user();
$targetType = trim((string) ($_POST['target_type'] ?? ''));
$targetId = (int) ($_POST['target_id'] ?? 0);
$value = (int) ($_POST['value'] ?? 1);

if (!in_array($targetType, ['question', 'answer'], true) || $targetId <= 0 || !in_array($value, [1, -1], true)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid vote payload.']);
        exit;
    }
    redirect('student/dashboard.php');
}

try {
    $pdo = db();
    $column = ($targetType === 'question') ? 'question_id' : 'answer_id';

    // Check existing vote
    $checkStmt = $pdo->prepare("SELECT id, value FROM votes WHERE user_id = :uid AND {$column} = :tid LIMIT 1");
    $checkStmt->execute(['uid' => $currentUser['id'], 'tid' => $targetId]);
    $existing = $checkStmt->fetch();

    $newUserVote = 0;

    if ($existing) {
        if ((int)$existing['value'] === $value) {
            // Clicked same vote button -> Toggle off / Remove vote
            $delStmt = $pdo->prepare('DELETE FROM votes WHERE id = :id');
            $delStmt->execute(['id' => $existing['id']]);
            $newUserVote = 0;
        } else {
            // Switched vote (e.g. from -1 to +1)
            $upStmt = $pdo->prepare('UPDATE votes SET value = :val WHERE id = :id');
            $upStmt->execute(['val' => $value, 'id' => $existing['id']]);
            $newUserVote = $value;
        }
    } else {
        // Insert new vote
        $insStmt = $pdo->prepare("INSERT INTO votes (user_id, {$column}, value) VALUES (:uid, :tid, :val)");
        $insStmt->execute(['uid' => $currentUser['id'], 'tid' => $targetId, 'val' => $value]);
        $newUserVote = $value;
    }

    // Calculate new total score
    $scoreStmt = $pdo->prepare("SELECT COALESCE(SUM(value), 0) FROM votes WHERE {$column} = :tid");
    $scoreStmt->execute(['tid' => $targetId]);
    $newScore = (int) $scoreStmt->fetchColumn();

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode([
            'success'   => true,
            'new_score' => $newScore,
            'user_vote' => $newUserVote
        ]);
        exit;
    }

    redirect($_SERVER['HTTP_REFERER'] ?? 'student/dashboard.php');
} catch (Throwable $e) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        exit;
    }
    flash_set('error', 'Vote registration failed.');
    redirect('student/dashboard.php');
}
