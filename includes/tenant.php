<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/platform_database.php';

function tenant_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $collegeId = (int) ($_SESSION['college_id'] ?? 0);
    if ($collegeId <= 0) {
        throw new RuntimeException('No authenticated college tenant is available.');
    }
    $pdo = tenant_db_for_college_id($collegeId);
    return $pdo;
}

function tenant_db_for_college_id(int $collegeId): PDO
{
    static $connections = [];
    if (isset($connections[$collegeId]) && $connections[$collegeId] instanceof PDO) {
        return $connections[$collegeId];
    }

    $registry = platform_db()->prepare(
        'SELECT r.database_name, r.database_host, r.database_port, r.provisioning_status,
                c.activation_status, c.registration_status
         FROM tenant_database_registry r
         JOIN colleges c ON c.id = r.college_id
         WHERE r.college_id = :college_id
         LIMIT 1'
    );
    $registry->execute(['college_id' => $collegeId]);
    $tenant = $registry->fetch();

    if (
        !$tenant
        || $tenant['provisioning_status'] !== 'SUCCESS'
        || $tenant['activation_status'] !== 'ACTIVE'
        || $tenant['registration_status'] !== 'APPROVED'
    ) {
        throw new RuntimeException('This college tenant is inactive or not provisioned.');
    }

    $host = (string) $tenant['database_host'];
    $port = (int) $tenant['database_port'];
    $name = (string) $tenant['database_name'];
    if (!preg_match('/^cq2_college_[a-zA-Z0-9_]+$/', $name)) {
        throw new RuntimeException('Invalid tenant database configuration.');
    }

    $user = getenv('CQ2_DB_USER') ?: CQ2_DB_DEFAULT_USER;
    $password = getenv('CQ2_DB_PASSWORD');
    $password = $password === false ? CQ2_DB_DEFAULT_PASS : $password;

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
    ];

    try {
        $tenantPdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, $options);
        configure_db_timezone($tenantPdo);
        $connections[$collegeId] = $tenantPdo;
        return $tenantPdo;
    } catch (PDOException $e) {
        error_log('CQ2 tenant database connection failed: ' . $e->getMessage());
        throw new RuntimeException('The college database is unavailable.');
    }
}

function student_roster_matches_by_email(string $email, ?int $collegeId = null): array
{
    $normalizedEmail = strtolower(trim($email));
    if ($normalizedEmail === '') {
        return [];
    }

    if ($collegeId !== null) {
        $collegeIds = [$collegeId];
    } else {
        $registry = platform_db()->query(
            'SELECT r.college_id
             FROM tenant_database_registry r
             JOIN colleges c ON c.id = r.college_id
             WHERE r.provisioning_status = "SUCCESS"
               AND c.registration_status = "APPROVED"
               AND c.activation_status = "ACTIVE"
             ORDER BY r.college_id'
        );
        $collegeIds = array_map('intval', $registry->fetchAll(PDO::FETCH_COLUMN));
    }

    $matches = [];
    foreach ($collegeIds as $candidateCollegeId) {
        $pdo = tenant_db_for_college_id((int) $candidateCollegeId);
        $roster = $pdo->prepare(
            'SELECT id, enrollment_no, full_name, email, course, semester, is_registered
             FROM allowed_students
             WHERE LOWER(TRIM(email)) = :email
             LIMIT 2'
        );
        $roster->execute(['email' => $normalizedEmail]);

        foreach ($roster->fetchAll() as $student) {
            $matches[] = [
                'college_id' => (int) $candidateCollegeId,
                'student' => $student,
            ];
            if (count($matches) > 1) {
                return $matches;
            }
        }
    }

    return $matches;
}

function tenant_admin_college_ids_for_email(string $email): array
{
    $stmt = platform_db()->prepare(
        'SELECT college_id
         FROM tenant_admin_accounts
         WHERE email = :email
         ORDER BY college_id'
    );
    $stmt->execute(['email' => strtolower(trim($email))]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function platform_audit(?int $platformUserId, ?int $collegeId, string $action, array $details = []): void
{
    try {
        $stmt = platform_db()->prepare(
            'INSERT INTO platform_audit_logs
             (platform_user_id,college_id,action,details,ip_address)
             VALUES (:uid,:college_id,:action,:details,:ip)'
        );
        $stmt->execute([
            'uid' => $platformUserId,
            'college_id' => $collegeId,
            'action' => $action,
            'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    } catch (Throwable $e) {
        error_log('CQ2 platform audit failed: ' . $e->getMessage());
    }
}
