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
    flash_set('error', 'Please log in to save bookmarks.');
    redirect('auth/login.php');
}

$currentUser = current_user();
$questionId = (int) ($_POST['question_id'] ?? 0);

if ($questionId <= 0) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid question ID.']);
        exit;
    }
    redirect('student/dashboard.php');
}

try {
    $pdo = db();

    // Check if currently bookmarked
    $checkStmt = $pdo->prepare('SELECT id FROM bookmarks WHERE user_id = :uid AND question_id = :qid LIMIT 1');
    $checkStmt->execute(['uid' => $currentUser['id'], 'qid' => $questionId]);
    $existing = $checkStmt->fetch();

    $bookmarked = false;

    if ($existing) {
        $del = $pdo->prepare('DELETE FROM bookmarks WHERE id = :id');
        $del->execute(['id' => $existing['id']]);
        $bookmarked = false;
    } else {
        $ins = $pdo->prepare('INSERT INTO bookmarks (user_id, question_id) VALUES (:uid, :qid)');
        $ins->execute(['uid' => $currentUser['id'], 'qid' => $questionId]);
        $bookmarked = true;
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'bookmarked' => $bookmarked]);
        exit;
    }

    flash_set('success', $bookmarked ? 'Question saved to bookmarks.' : 'Bookmark removed.');
    redirect($_SERVER['HTTP_REFERER'] ?? 'student/bookmarks.php');
} catch (Throwable $e) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Failed to toggle bookmark: ' . $e->getMessage()]);
        exit;
    }
    flash_set('error', 'Failed to update bookmark.');
    redirect('student/dashboard.php');
}
