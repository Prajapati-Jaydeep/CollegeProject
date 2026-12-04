<?php

declare(strict_types=1);

require_once __DIR__ . '/tenant.php';

function platform_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
        . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
}

function college_code(string $name, int $collegeId = 0): string
{
    $code = strtoupper(preg_replace('/[^A-Z0-9]+/', '', $name) ?: 'COLLEGE');
    $code = substr($code, 0, 18);
    $suffix = $collegeId > 0 ? str_pad((string) $collegeId, 4, '0', STR_PAD_LEFT) : bin2hex(random_bytes(3));
    return $code . '-' . strtoupper($suffix);
}

function tenant_database_name(int $collegeId): string
{
    return 'cq2_college_' . str_pad((string) $collegeId, 4, '0', STR_PAD_LEFT);
}

function provision_college_database(int $collegeId): array
{
    $pdo = platform_db();
    $collegeStmt = $pdo->prepare('SELECT * FROM colleges WHERE id = :id LIMIT 1');
    $collegeStmt->execute(['id' => $collegeId]);
    $college = $collegeStmt->fetch();
    if (!$college) {
        return ['success' => false, 'error' => 'College registration was not found.'];
    }

    $databaseName = tenant_database_name($collegeId);
    $host = getenv('CQ2_DB_HOST') ?: CQ2_DB_DEFAULT_HOST;
    $port = (int) (getenv('CQ2_DB_PORT') ?: CQ2_DB_DEFAULT_PORT);

    $registryStmt = $pdo->prepare(
        'INSERT INTO tenant_database_registry
         (college_id,database_name,database_host,database_port,provisioning_status)
         VALUES (:college_id,:database_name,:host,:port,"PROVISIONING")
         ON DUPLICATE KEY UPDATE provisioning_status="PROVISIONING", provisioning_error=NULL,
         database_name=VALUES(database_name), database_host=VALUES(database_host),
         database_port=VALUES(database_port)'
    );
    $registryStmt->execute([
        'college_id' => $collegeId,
        'database_name' => $databaseName,
        'host' => $host,
        'port' => $port,
    ]);

    $admin = getenv('CQ2_DB_USER') ?: CQ2_DB_DEFAULT_USER;
    $password = getenv('CQ2_DB_PASSWORD');
    $password = $password === false ? CQ2_DB_DEFAULT_PASS : $password;

    try {
        $server = new PDO(
            "mysql:host={$host};port={$port};charset=utf8mb4",
            $admin,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $databaseName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $server->exec('USE `' . str_replace('`', '', $databaseName) . '`');

        $sqlPath = __DIR__ . '/../database/cq2_database.sql';
        $sql = file_get_contents($sqlPath);
        if ($sql === false) {
            throw new RuntimeException('Tenant schema file is missing.');
        }
        $sql = preg_replace('/CREATE DATABASE IF NOT EXISTS\s+`cq2_portal`[^;]*;/i', '', $sql);
        $sql = preg_replace('/USE\s+`cq2_portal`\s*;/i', '', $sql);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);

        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if ($statement === '' || str_starts_with(ltrim($statement), '--')) {
                continue;
            }
            $server->exec($statement);
        }

        $migrationDir = __DIR__ . '/../database/migrations';
        $migrationFiles = glob($migrationDir . '/*.sql');
        sort($migrationFiles);
        foreach ($migrationFiles as $migrationFile) {
            $migrationSql = file_get_contents($migrationFile);
            if ($migrationSql === false) {
                continue;
            }
            $migrationSql = preg_replace('/^\s*--.*$/m', '', $migrationSql);
            foreach (array_filter(array_map('trim', explode(';', $migrationSql))) as $statement) {
                if ($statement === '') {
                    continue;
                }
                try {
                    $server->exec($statement);
                } catch (PDOException $migrationError) {
                    $mysqlCode = (int) ($migrationError->errorInfo[1] ?? 0);
                    if (!in_array($mysqlCode, [1060,1061,1062,1068,1091], true)) {
                        throw $migrationError;
                    }
                }
            }
        }

        $tenant = new PDO(
            "mysql:host={$host};port={$port};dbname={$databaseName};charset=utf8mb4",
            $admin,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        foreach ([
            'allowed_students','users','categories','questions','answers','comments','votes',
            'bookmarks','notifications','reports','faculty','attendance_sessions',
            'student_results','result_announcements'
        ] as $table) {
            $exists = $tenant->query("SHOW TABLES LIKE " . $tenant->quote($table))->fetch();
            if (!$exists) {
                throw new RuntimeException("Required tenant table {$table} was not created.");
            }
        }

        $tenant->exec(
            'ALTER TABLE users MODIFY role ENUM(\'student\',\'admin\',\'faculty\',\'college_head\',\'COLLEGE_HEAD_ADMIN\',\'COLLEGE_ADMIN\',\'PLATFORM_SUPER_ADMIN\') NOT NULL DEFAULT \'student\''
        );
        $tenantHeadColumn = $tenant->query("SHOW COLUMNS FROM users LIKE 'head_admin_id'")->fetch();
        if (!$tenantHeadColumn) {
            $tenant->exec('ALTER TABLE users ADD COLUMN head_admin_id BIGINT UNSIGNED NULL AFTER department');
            $tenant->exec('ALTER TABLE users ADD INDEX idx_user_head_scope (head_admin_id, role, is_active)');
        }

        $applicationStmt = $pdo->prepare(
            'SELECT full_name,official_email,password_hash FROM college_admin_applications WHERE college_id=:college_id LIMIT 1'
        );
        $applicationStmt->execute(['college_id' => $collegeId]);
        $application = $applicationStmt->fetch();
        if ($application) {
            $head = $tenant->prepare(
                'INSERT INTO users (full_name,email,password_hash,role,is_active)
                 VALUES (:name,:email,:password_hash,"college_head",TRUE)
                 ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), password_hash=VALUES(password_hash),
                 role="college_head", is_active=TRUE'
            );
            $head->execute([
                'name' => (string) $application['full_name'],
                'email' => (string) $application['official_email'],
                'password_hash' => (string) $application['password_hash'],
            ]);
        }

        $pdo->prepare(
            'UPDATE tenant_database_registry
             SET provisioning_status="SUCCESS", verified_at=CURRENT_TIMESTAMP, provisioning_error=NULL
             WHERE college_id=:college_id'
        )->execute(['college_id' => $collegeId]);
        $pdo->prepare(
            'UPDATE colleges SET activation_status="ACTIVE", approved_at=CURRENT_TIMESTAMP,
             registration_status="APPROVED" WHERE id=:college_id'
        )->execute(['college_id' => $collegeId]);
        $pdo->prepare(
            'UPDATE college_admin_applications
             SET verification_status="ACTIVE"
             WHERE college_id=:college_id'
        )->execute(['college_id' => $collegeId]);

        platform_audit(null, $collegeId, 'COLLEGE_PROVISIONED', ['database' => $databaseName]);
        return ['success' => true, 'database_name' => $databaseName];
    } catch (Throwable $e) {
        $safeMessage = 'Provisioning failed: ' . $e->getMessage();
        error_log('CQ2 college provisioning failed [' . $collegeId . ']: ' . $e->getMessage());
        $pdo->prepare(
            'UPDATE tenant_database_registry
             SET provisioning_status="FAILED", provisioning_error=:error
             WHERE college_id=:college_id'
        )->execute(['error' => substr($safeMessage, 0, 4000), 'college_id' => $collegeId]);
        $pdo->prepare(
            'UPDATE colleges SET registration_status="PROVISIONING_FAILED", activation_status="INACTIVE"
             WHERE id=:college_id'
        )->execute(['college_id' => $collegeId]);
        platform_audit(null, $collegeId, 'COLLEGE_PROVISIONING_FAILED', ['error' => $e->getMessage()]);
        return ['success' => false, 'error' => $safeMessage];
    }
}
