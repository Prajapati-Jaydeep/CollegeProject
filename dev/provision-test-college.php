<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/platform.php';

$pdo = platform_db();
$uuid = platform_uuid();
$reference = 'CQ2-TEST-' . strtoupper(bin2hex(random_bytes(3)));
$stmt = $pdo->prepare(
    'INSERT INTO colleges
     (college_uuid,college_code,college_name,institution_type,official_email,
      registration_status,activation_status,registration_reference)
     VALUES (:uuid,:code,:name,:type,:email,"APPROVED","INACTIVE",:reference)'
);
$stmt->execute([
    'uuid' => $uuid,
    'code' => 'TEST-' . time(),
    'name' => 'Provision Test College',
    'type' => 'College',
    'email' => 'head@test.invalid',
    'reference' => $reference,
]);
$collegeId = (int) $pdo->lastInsertId();
$application = $pdo->prepare(
    'INSERT INTO college_admin_applications
     (college_id,full_name,official_email,password_hash,verification_status)
     VALUES (:college_id,:name,:email,:password_hash,"PENDING")'
);
$application->execute([
    'college_id' => $collegeId,
    'name' => 'Test Head',
    'email' => 'head@test.invalid',
    'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
]);

echo json_encode(['college_id' => $collegeId, 'result' => provision_college_database($collegeId)], JSON_PRETTY_PRINT);
