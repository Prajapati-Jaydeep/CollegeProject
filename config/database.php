<?php

declare(strict_types=1);

/**
 * Q2 (College Academic Community Portal) — Database Configuration & PDO Factory
 * Supports both local XAMPP environment and production deployment.
 */

define('CQ2_DB_DEFAULT_HOST', 'localhost');
define('CQ2_DB_DEFAULT_NAME', 'cq2_portal');
define('CQ2_DB_DEFAULT_USER', 'root');
define('CQ2_DB_DEFAULT_PASS', '');
define('CQ2_DB_DEFAULT_PORT', 3306);

$appTimezone = getenv('CQ2_APP_TIMEZONE') ?: 'Asia/Kolkata';
if (!in_array($appTimezone, timezone_identifiers_list(), true)) {
    throw new RuntimeException('Q2 APP_TIMEZONE must be a valid PHP timezone identifier.');
}
date_default_timezone_set($appTimezone);

function configure_db_timezone(PDO $pdo): void
{
    $offset = (new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get())))->format('P');
    $pdo->exec('SET time_zone = ' . $pdo->quote($offset));
}

function db(): PDO
{
    $role = strtolower((string) ($_SESSION['user_role'] ?? ''));
    $tenantUser = in_array($role, ['student', 'admin', 'college_admin', 'college_head', 'college_head_admin', 'faculty'], true);
    $collegeId = filter_var(
        $_SESSION['college_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($tenantUser && $collegeId === false) {
        error_log('CQ2 tenant database access denied: authenticated account has no college association.');
        throw new RuntimeException('Your account is not associated with an active college.');
    }
    if ($collegeId !== false) {
        require_once __DIR__ . '/../includes/tenant.php';
        return tenant_db_for_college_id($collegeId);
    }

    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('CQ2_DB_HOST') ?: CQ2_DB_DEFAULT_HOST;
    $name = getenv('CQ2_DB_NAME') ?: CQ2_DB_DEFAULT_NAME;
    $user = getenv('CQ2_DB_USER') ?: CQ2_DB_DEFAULT_USER;
    $pass = getenv('CQ2_DB_PASSWORD');
    if ($pass === false) {
        $pass = CQ2_DB_DEFAULT_PASS;
    }
    $port = (int) (getenv('CQ2_DB_PORT') ?: CQ2_DB_DEFAULT_PORT);

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, $options);
        configure_db_timezone($pdo);
        return $pdo;
    } catch (PDOException $e) {
        // Fallback: If localhost fails on Windows due to IPv6 / socket resolution, try 127.0.0.1
        if ($host === 'localhost') {
            try {
                $dsn = "mysql:host=127.0.0.1;port={$port};dbname={$name};charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $pass, $options);
                configure_db_timezone($pdo);
                return $pdo;
            } catch (PDOException $e2) {
                error_log('CQ2 Database Connection Failed (127.0.0.1): ' . $e2->getMessage());
            }
        }

        error_log('CQ2 Database Connection Failed: ' . $e->getMessage());
        throw new RuntimeException(
            'Unable to connect to the Q2 MySQL database. Please make sure MySQL is running in XAMPP Control Panel and database "cq2_portal" is imported.',
            (int) $e->getCode(),
            $e
        );
    }
}

/**
 * Check whether database is reachable without throwing unhandled exceptions.
 */
function db_check(): array
{
    try {
        $pdo = db();
        $pdo->query('SELECT 1');
        return ['connected' => true, 'error' => null];
    } catch (Throwable $e) {
        return ['connected' => false, 'error' => $e->getMessage()];
    }
}
