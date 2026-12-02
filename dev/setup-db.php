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

    // Verification & Migration checks
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    out("Found " . count($tables) . " tables in `{$dbName}`: " . implode(', ', $tables), $isCli, 'info');

    // Auto-migrate column phone in users if missing
    $hasPhone = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'phone'")->fetch();
    if (!$hasPhone) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(25) NULL AFTER `avatar`");
        out("Migrated: Added 'phone' column to `users`.", $isCli, 'success');
    }

    // Auto-migrate column designation in users if missing
    $hasDesignation = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'designation'")->fetch();
    if (!$hasDesignation) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `designation` VARCHAR(100) NULL AFTER `bio`");
        out("Migrated: Added 'designation' column to `users`.", $isCli, 'success');
    }

    // Auto-migrate column department in users if missing
    $hasDepartment = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'department'")->fetch();
    if (!$hasDepartment) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `department` VARCHAR(150) NULL AFTER `designation`");
        out("Migrated: Added 'department' column to `users`.", $isCli, 'success');
    }

    // Auto-migrate column expertise in users if missing
    $hasExpertise = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'expertise'")->fetch();
    if (!$hasExpertise) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `expertise` VARCHAR(255) NULL AFTER `department`");
        out("Migrated: Added 'expertise' column to `users`.", $isCli, 'success');
    }

    // Ensure Admin 1 (Rahul Sharma) and Admin 2 (Priya Patel) are seeded with complete profile fields
    $admin1 = $pdo->prepare('SELECT id FROM users WHERE email = "admin@shreyarth.edu" LIMIT 1');
    $admin1->execute();
    if ($admin1->fetch()) {
        $pdo->exec(
            'UPDATE users SET 
                full_name = "Rahul Sharma",
                designation = COALESCE(designation, "Senior Faculty Coordinator & Academic Mentor"),
                department = COALESCE(department, "School of Computer Science"),
                expertise = COALESCE(expertise, "Advanced Java, PHP, MySQL, Web Development"),
                phone = COALESCE(phone, "+91 98765 43210")
             WHERE email = "admin@shreyarth.edu"'
        );
    }

    $admin2 = $pdo->prepare('SELECT id FROM users WHERE email = "priya.patel@shreyarth.edu" LIMIT 1');
    $admin2->execute();
    if (!$admin2->fetch()) {
        $pdo->exec(
            'INSERT INTO users (full_name, email, password_hash, role, phone, bio, designation, department, expertise, is_active)
             VALUES (
                "Priya Patel",
                "priya.patel@shreyarth.edu",
                "$2y$10$i/iR1Dg03OJR.n5Yybc/k.yAi4ozJA1JOrOdyBnDRQ5d/rShSJ91u",
                "admin",
                "+91 98765 43211",
                "Faculty Mentor & Systems Specialist. Passionate about computer networking, Linux systems programming, cybersecurity fundamentals, and distributed architectures.",
                "Faculty Mentor & Systems Specialist",
                "School of Computer Science",
                "Computer Networks, Linux, Cybersecurity, Python",
                1
             )'
        );
        out("Seeded: Secondary Administrator (Priya Patel - priya.patel@shreyarth.edu).", $isCli, 'success');
    }

    // Auto-migrate column is_accepted in answers if missing
    $hasAccepted = $pdo->query("SHOW COLUMNS FROM `answers` LIKE 'is_accepted'")->fetch();
    if (!$hasAccepted) {
        $pdo->exec("ALTER TABLE `answers` ADD COLUMN `is_accepted` BOOLEAN NOT NULL DEFAULT FALSE AFTER `body`");
        out("Migrated: Added 'is_accepted' column to `answers`.", $isCli, 'success');
    }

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
