<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$respond = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if (!is_logged_in()) {
    if ($isAjax) {
        $respond(['success' => false, 'redirect' => path_to('auth/login.php')], 401);
    }
    flash_set('error', 'Please log in to vote.');
    redirect('auth/login.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    if ($isAjax) {
        $respond(['success' => false, 'message' => 'Vote requests must use POST.'], 405);
    }
    redirect('student/dashboard.php');
}

if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
    if ($isAjax) {
        $respond(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.'], 403);
    }
    flash_set('error', 'Your session expired. Refresh the page and try again.');
    redirect($_SERVER['HTTP_REFERER'] ?? 'student/dashboard.php');
}

$currentUser = current_user();
$targetType = trim((string) ($_POST['target_type'] ?? ''));
$targetId = (int) ($_POST['target_id'] ?? 0);
$value = (int) ($_POST['value'] ?? 1);

if (!in_array($targetType, ['question', 'answer'], true) || $targetId <= 0 || !in_array($value, [1, -1], true)) {
    if ($isAjax) {
        $respond(['success' => false, 'message' => 'Invalid vote payload.'], 400);
    }
    redirect('student/dashboard.php');
}

try {
    $pdo = db();
    $targetTable = $targetType === 'question' ? 'questions' : 'answers';
    $column = $targetType === 'question' ? 'question_id' : 'answer_id';
    $pdo->beginTransaction();

    // Lock the target so concurrent taps for the same item cannot create duplicate votes.
    $targetStmt = $pdo->prepare("SELECT id FROM {$targetTable} WHERE id = :id FOR UPDATE");
    $targetStmt->execute(['id' => $targetId]);
    if (!$targetStmt->fetch()) {
        $pdo->rollBack();
        if ($isAjax) {
            $respond(['success' => false, 'message' => 'This item is no longer available.'], 404);
        }
        flash_set('error', 'This item is no longer available.');
        redirect('student/dashboard.php');
    }

    $checkStmt = $pdo->prepare(
        "SELECT id, value FROM votes WHERE user_id = :uid AND {$column} = :tid LIMIT 1 FOR UPDATE"
    );
    $checkStmt->execute(['uid' => $currentUser['id'], 'tid' => $targetId]);
    $existing = $checkStmt->fetch();

    $newUserVote = 0;

    if ($existing) {
        if ((int) $existing['value'] === $value) {
            $delStmt = $pdo->prepare('DELETE FROM votes WHERE id = :id');
            $delStmt->execute(['id' => $existing['id']]);
            $newUserVote = 0;
        } else {
            $upStmt = $pdo->prepare('UPDATE votes SET value = :val WHERE id = :id');
            $upStmt->execute(['val' => $value, 'id' => $existing['id']]);
            $newUserVote = $value;
        }
    } else {
        $insStmt = $pdo->prepare("INSERT INTO votes (user_id, {$column}, value) VALUES (:uid, :tid, :val)");
        $insStmt->execute(['uid' => $currentUser['id'], 'tid' => $targetId, 'val' => $value]);
        $newUserVote = $value;
    }

    $scoreStmt = $pdo->prepare("SELECT COALESCE(SUM(value), 0) FROM votes WHERE {$column} = :tid");
    $scoreStmt->execute(['tid' => $targetId]);
    $newScore = (int) $scoreStmt->fetchColumn();
    $pdo->commit();

    if ($isAjax) {
        $respond([
            'success'   => true,
            'new_score' => $newScore,
            'user_vote' => $newUserVote
        ]);
    }

    redirect($_SERVER['HTTP_REFERER'] ?? 'student/dashboard.php');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Vote registration failed: ' . $e->getMessage());
    if ($isAjax) {
        $respond(['success' => false, 'message' => 'Vote could not be saved. Please try again.'], 500);
    }
    flash_set('error', 'Vote registration failed.');
    redirect('student/dashboard.php');
}
