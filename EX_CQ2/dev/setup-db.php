<?php

declare(strict_types=1);

/**
 * Q2 Database Setup & Diagnostic Tool
 * Usage:
 *   CLI: php dev/setup-db.php
 *   Web: http://localhost/CQ2/dev/setup-db.php
 */

$isCli = (php_sapi_name() === 'cli');

function out(string $msg, bool $isCli, string $type = 'info'): void {
    if ($isCli) {
        $prefix = match($type) {
            'success' => '[SUCCESS] ',
            'error'   => '[ERROR] ',
            'warn'    => '[WARNING] ',
            default   => '[INFO] '
        };
        echo $prefix . $msg . PHP_EOL;
    } else {
        $color = match($type) {
            'success' => '#15803d',
            'error'   => '#b91c1c',
            'warn'    => '#b45309',
            default   => '#1d4ed8'
        };
        echo "<div style='font-family:system-ui,sans-serif;margin:8px 0;padding:10px 14px;border-radius:6px;background:#f8fafc;border-left:4px solid {$color};color:#1e293b;'><strong style='color:{$color}'>" . strtoupper($type) . ":</strong> " . htmlspecialchars($msg) . "</div>";
    }
}

if (!$isCli) {
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Q2 Database Setup</title></head><body style='max-width:800px;margin:30px auto;font-family:system-ui,sans-serif;padding:20px;line-height:1.6;'>";
    echo "<h1 style='color:#2e69ff;'>Q2 Database Setup &amp; Migration Tool</h1>";
    echo "<p>Checking MySQL connection and initializing <code>cq2_portal</code> database...</p><hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0;'>";
}

$host = getenv('CQ2_DB_HOST') ?: 'localhost';
$port = (int) (getenv('CQ2_DB_PORT') ?: 3306);
$user = getenv('CQ2_DB_USER') ?: 'root';
$pass = getenv('CQ2_DB_PASSWORD');
if ($pass === false) {
    $pass = '';
}
$dbName = getenv('CQ2_DB_NAME') ?: 'cq2_portal';

out("Attempting connection to MySQL server at {$host}:{$port} as user '{$user}'...", $isCli);

try {
    // Connect without selecting database first
    $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    out("Connected successfully to MySQL server.", $isCli, 'success');
} catch (PDOException $e) {
    // Try 127.0.0.1
    try {
        $pdo = new PDO("mysql:host=127.0.0.1;port={$port};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        out("Connected successfully to MySQL server via 127.0.0.1 fallback.", $isCli, 'success');
    } catch (PDOException $e2) {
        out("MySQL Connection Failed: " . $e2->getMessage(), $isCli, 'error');
        out("Make sure Apache and MySQL services are started in your XAMPP Control Panel.", $isCli, 'warn');
        if (!$isCli) echo "</body></html>";
        exit(1);
    }
}

try {
    // Create database if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    out("Database `{$dbName}` verified/created.", $isCli, 'success');

    $pdo->exec("USE `{$dbName}`;");

    // Load schema file
    $sqlFile = __DIR__ . '/../database/cq2_database.sql';
    if (!file_exists($sqlFile)) {
        out("SQL schema file not found at: {$sqlFile}", $isCli, 'error');
        exit(1);
    }

    $sql = file_get_contents($sqlFile);
    out("Executing database schema & seed script...", $isCli);

    // Run statements
    $pdo->exec($sql);
    out("Database schema and seed records executed successfully!", $isCli, 'success');

    // Verification queries
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    out("Found " . count($tables) . " tables in `{$dbName}`: " . implode(', ', $tables), $isCli, 'info');

    $userCount = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $catCount = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    $rosterCount = $pdo->query("SELECT COUNT(*) FROM allowed_students")->fetchColumn();
    $qCount = $pdo->query("SELECT COUNT(*) FROM questions")->fetchColumn();

    out("Setup Verification Summary:", $isCli, 'success');
    out("- Users present: {$userCount} (Admin: admin@shreyarth.edu)", $isCli, 'info');
    out("- Categories seeded: {$catCount}", $isCli, 'info');
    out("- Allowed Students on roster: {$rosterCount}", $isCli, 'info');
    out("- Questions seeded: {$qCount}", $isCli, 'info');

    if (!$isCli) {
        echo "<div style='margin-top:24px;padding:16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;'>";
        echo "<h3 style='margin:0 0 8px;color:#166534;'>All Done!</h3>";
        echo "<p style='margin:0 0 12px;color:#15803d;'>The database has been initialized with all 10 tables, sample categories, admin account, and roster students.</p>";
        echo "<a href='../index.php' style='display:inline-block;background:#2e69ff;color:#fff;padding:8px 16px;border-radius:6px;text-decoration:none;font-weight:bold;'>Go to Q2 Homepage &rarr;</a>";
        echo "</div>";
    }

} catch (Throwable $e) {
    out("Setup Error: " . $e->getMessage(), $isCli, 'error');
    if (!$isCli) echo "</body></html>";
    exit(1);
}

if (!$isCli) {
    echo "</body></html>";
}
