<?php

declare(strict_types=1);

define('CQ2_PLATFORM_DB_DEFAULT_NAME', 'cq2_platform');

require_once __DIR__ . '/database.php';

function platform_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('CQ2_DB_HOST') ?: CQ2_DB_DEFAULT_HOST;
    $port = (int) (getenv('CQ2_DB_PORT') ?: CQ2_DB_DEFAULT_PORT);
    $name = getenv('CQ2_PLATFORM_DB_NAME') ?: CQ2_PLATFORM_DB_DEFAULT_NAME;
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
        $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, $options);
        configure_db_timezone($pdo);
        return $pdo;
    } catch (PDOException $e) {
        error_log('CQ2 platform database connection failed: ' . $e->getMessage());
        throw new RuntimeException('The CQ2 platform database is unavailable.');
    }
}
