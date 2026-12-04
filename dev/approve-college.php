<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/platform.php';

$reference = trim((string) ($argv[1] ?? ''));
if ($reference === '') {
    fwrite(STDERR, "Usage: php dev/approve-college.php CQ2-EE5293440A\n");
    exit(1);
}

$pdo = platform_db();
$stmt = $pdo->prepare('SELECT id FROM colleges WHERE registration_reference=:reference LIMIT 1');
$stmt->execute(['reference' => $reference]);
$collegeId = (int) $stmt->fetchColumn();

if ($collegeId <= 0) {
    fwrite(STDERR, "College registration {$reference} was not found.\n");
    exit(1);
}

$result = provision_college_database($collegeId);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit($result['success'] ? 0 : 1);
