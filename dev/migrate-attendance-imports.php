<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this migration from the command line.');
}

require_once __DIR__ . '/../config/database.php';
$pdo = db();
$sqlPath = __DIR__ . '/../database/migrations/2026_12_01_add_attendance_import_workflow.sql';
$sql = file_get_contents($sqlPath);
if ($sql === false) {
    throw new RuntimeException('Attendance import migration SQL file not found.');
}

$statements = array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $sql)));
foreach ($statements as $statement) {
    $pdo->exec($statement);
}

$indexStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name
       AND INDEX_NAME = :index_name'
);
$indexStmt->execute(['table_name' => 'attendance_imports', 'index_name' => 'uq_att_import_file_scope']);
if ((int) $indexStmt->fetchColumn() === 0) {
    $pdo->exec(
        'ALTER TABLE attendance_imports
         ADD UNIQUE KEY uq_att_import_file_scope
            (file_sha256, academic_year, semester, period_start, period_end, import_mode)'
    );
}

echo "Attendance import tables are up to date.\n";
