<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$user = current_user();
$pdo = db();
header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET read_at=CURRENT_TIMESTAMP WHERE recipient_id=:uid AND read_at IS NULL');
        $stmt->execute(['uid' => $user['id']]);
    } elseif ($action === 'mark_read') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE notifications SET read_at=CURRENT_TIMESTAMP WHERE id=:id AND recipient_id=:uid');
        $stmt->execute(['id' => $id, 'uid' => $user['id']]);
    }
}

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_id=:uid AND read_at IS NULL');
$countStmt->execute(['uid' => $user['id']]);
$unread = (int) $countStmt->fetchColumn();

$listStmt = $pdo->prepare(
    'SELECT id,title,message,type,source_type,source_id,related_url,read_at,created_at
     FROM notifications WHERE recipient_id=:uid ORDER BY created_at DESC LIMIT 8'
);
$listStmt->execute(['uid' => $user['id']]);
$notifications = $listStmt->fetchAll();

echo json_encode(['success' => true, 'unread' => $unread, 'notifications' => $notifications]);
