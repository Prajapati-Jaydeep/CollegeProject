<?php

declare(strict_types=1);

/**
 * Q2 Automated Unit & Logic Verification Suite
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/captcha.php';
require_once __DIR__ . '/../includes/attendance_helpers.php';

$testsPassed = 0;
$testsFailed = 0;

function assert_test(string $name, bool $condition): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo "PASS: {$name}\n";
    } else {
        $testsFailed++;
        echo "FAIL: {$name}\n";
    }
}

echo "=== Q2 Automated Test Suite ===\n\n";

// 1. Test HTML Escaping
assert_test("e() escapes special characters", e('<script>alert("xss")</script>') === '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;');
assert_test("e() handles null safely", e(null) === '');
assert_test("e() preserves safe strings", e('Normal Text 123') === 'Normal Text 123');

// 2. Test Avatar Initials & Background
assert_test("user_initials() extracts two letters", user_initials('Aarav Patel') === 'AP');
assert_test("user_initials() handles single name", user_initials('Admin') === 'A');
assert_test("user_initials() handles spaces", user_initials('  Diya   Sharma  ') === 'DS');
assert_test("avatar_bg() returns hex color", str_starts_with(avatar_bg('Aarav Patel'), '#'));

// 3. Test Slugify
assert_test("slugify() transforms string", slugify('Advanced Java & Spring') === 'advanced-java-spring');
assert_test("slugify() handles database management", slugify('Database Management') === 'database-management');

// 4. Test Truncate
assert_test("truncate() keeps short string intact", truncate('Short query', 50) === 'Short query');
assert_test("truncate() appends ellipsis when long", str_ends_with(truncate('This is a very long text that exceeds limit', 10), '...'));

// 5. Test CSRF Protection
$token1 = csrf_token();
assert_test("csrf_token() generates valid 64-char hex string", strlen($token1) === 64);
assert_test("verify_csrf_token() validates matching token", verify_csrf_token($token1) === true);
assert_test("verify_csrf_token() rejects tampered token", verify_csrf_token('invalid_token_string_here') === false);
assert_test("verify_csrf_token() rejects null/empty token", verify_csrf_token(null) === false);

// 5a. Test session-backed CAPTCHA verification
$_SESSION['cq2_captcha'] = [];
$captchaCode = captcha_generate('student_login');
$captchaWithWhitespace = substr($captchaCode, 0, 2) . ' ' . strtolower(substr($captchaCode, 2));
assert_test("CAPTCHA validates case-insensitively and ignores whitespace", captcha_verify('student_login', $captchaWithWhitespace) === true);
assert_test("CAPTCHA challenge cannot be replayed", captcha_verify('student_login', $captchaCode) === false);
$captchaCode = captcha_generate('student_registration');
assert_test("CAPTCHA rejects an incorrect answer", captcha_verify('student_registration', $captchaCode . 'X') === false);
$captchaCode = captcha_generate('result_lookup');
$_SESSION['cq2_captcha']['result_lookup']['expires_at'] = time() - 1;
assert_test("CAPTCHA rejects an expired challenge", captcha_verify('result_lookup', $captchaCode) === false);
assert_test("CAPTCHA rejects an unsupported purpose", captcha_verify('unsupported', 'ABCDE') === false);

// 6. Test Time Ago
assert_test("time_ago() handles current time", time_ago(date('Y-m-d H:i:s')) === 'Just now');
assert_test("time_ago() handles 10 mins ago", str_contains(time_ago(date('Y-m-d H:i:s', time() - 600)), 'min'));

// 7. Test User Session & Auth logic
$_SESSION = [];
assert_test("is_logged_in() false when empty session", is_logged_in() === false);
assert_test("is_admin() false when guest", is_admin() === false);
assert_test("is_student() false when guest", is_student() === false);

login_user([
    'id'                 => 10,
    'full_name'          => 'Test Student',
    'email'              => 'test.student@shreyarth.edu',
    'role'               => 'student',
    'bio'                => 'A profile bio for the session test.',
    'allowed_student_id' => 5,
    'course'             => 'B.Tech CS',
    'semester'           => 4,
]);

assert_test("is_logged_in() true after login_user()", is_logged_in() === true);
assert_test("is_student() true for student account", is_student() === true);
assert_test("is_admin() false for student account", is_admin() === false);
assert_test("current_user() returns proper payload", current_user()['email'] === 'test.student@shreyarth.edu');
assert_test("current_user() returns cached profile bio", current_user()['bio'] === 'A profile bio for the session test.');

logout_user();
assert_test("is_logged_in() false after logout_user()", is_logged_in() === false);

// 8. Test SQL File Existence & Integrity
$sqlPath = __DIR__ . '/../database/cq2_database.sql';
assert_test("cq2_database.sql exists", file_exists($sqlPath));
$sqlContent = file_get_contents($sqlPath);
assert_test("SQL defines allowed_students table", str_contains($sqlContent, 'CREATE TABLE `allowed_students`'));
assert_test("SQL defines users table", str_contains($sqlContent, 'CREATE TABLE `users`'));
assert_test("SQL defines questions table", str_contains($sqlContent, 'CREATE TABLE `questions`'));
assert_test("SQL defines answers table", str_contains($sqlContent, 'CREATE TABLE `answers`'));
assert_test("SQL defines comments table", str_contains($sqlContent, 'CREATE TABLE `comments`'));
assert_test("SQL defines votes table", str_contains($sqlContent, 'CREATE TABLE `votes`'));
assert_test("SQL defines bookmarks table", str_contains($sqlContent, 'CREATE TABLE `bookmarks`'));
assert_test("SQL defines notifications table", str_contains($sqlContent, 'CREATE TABLE `notifications`'));
assert_test("Notifications have a unique source key", str_contains($sqlContent, 'UNIQUE KEY `uq_notification_recipient_source`'));
assert_test("Notification source migration exists", file_exists(__DIR__ . '/../database/migrations/2026_11_28_add_notification_sources.sql'));
$notificationHelpers = file_get_contents(__DIR__ . '/../includes/notification_helpers.php');
assert_test("Result notifications verify the roster course and semester", str_contains($notificationHelpers, 'current_course') && str_contains($notificationHelpers, 'current_semester'));
assert_test("Announcement notifications deduplicate by source", str_contains($notificationHelpers, 'INSERT IGNORE') && str_contains($notificationHelpers, 'result_announcement'));
assert_test("SQL defines reports table", str_contains($sqlContent, 'CREATE TABLE `reports`'));
assert_test("SQL seeds categories", str_contains($sqlContent, 'Advanced Java'));
assert_test("SQL seeds initial admin account", str_contains($sqlContent, 'admin@shreyarth.edu'));
assert_test("SQL defines phone in users table", str_contains($sqlContent, '`phone` VARCHAR(25) NULL'));
assert_test("SQL defines is_accepted in answers table", str_contains($sqlContent, '`is_accepted` BOOLEAN NOT NULL DEFAULT FALSE'));

// 9. Test Avatar Rendering & Upload Hardening
assert_test("render_avatar() falls back to initials badge", str_contains(render_avatar(null, 'Diya Sharma', 40), 'DS'));
assert_test("render_avatar() uses proper dimensions", str_contains(render_avatar(null, 'Diya Sharma', 48), 'width:48px'));
assert_test("Uploads .htaccess exists for script execution prevention", file_exists(__DIR__ . '/../uploads/.htaccess'));
assert_test("student/edit-question.php exists", file_exists(__DIR__ . '/../student/edit-question.php'));
assert_test("student/profile.php exists", file_exists(__DIR__ . '/../student/profile.php'));
assert_test("admin/profile.php exists", file_exists(__DIR__ . '/../admin/profile.php'));
assert_test("admin profile migration exists", file_exists(__DIR__ . '/../database/migrations/2026_11_27_add_admin_profile_fields.sql'));

// 10. Test Admin / Student Name Synchronization
$adminStudentsCode = file_get_contents(__DIR__ . '/../admin/students.php');
assert_test("admin/students.php uses COALESCE for full_name synchronization", str_contains($adminStudentsCode, 'COALESCE(u.full_name, s.full_name) as full_name'));
assert_test(
    "admin/students.php searches roster and user names with distinct placeholders",
    str_contains($adminStudentsCode, 's.full_name LIKE :roster_name')
        && str_contains($adminStudentsCode, 'u.full_name LIKE :user_name')
);
$adminResultsCode = file_get_contents(__DIR__ . '/../admin/results.php');
assert_test(
    "admin results lists each result record for publication",
    str_contains($adminResultsCode, 'LEFT JOIN student_results sr ON sr.student_id = s.id')
        && !str_contains($adminResultsCode, 'latest_result_id')
);

$profileCode = file_get_contents(__DIR__ . '/../student/profile.php');
assert_test("student/profile.php uses users table as display-name source", str_contains($profileCode, 'UPDATE users SET full_name = :name'));
assert_test("student/profile.php does not overwrite official roster on name edit", !str_contains($profileCode, 'UPDATE allowed_students SET full_name = :name'));

// 11. Attendance calculations, thresholds, and feature wiring
assert_test("attendance percentage is rounded to two decimals", attendance_percentage(20, 26) === 76.92);
assert_test("attendance percentage stays unavailable for zero sessions", attendance_percentage(0, 0) === null);
assert_test("combined attendance uses weighted session totals", attendance_percentage(24, 31) === 77.42);
assert_test("attendance exactly at threshold is eligible", attendance_status(75.0, 75.0, 65.0) === 'ELIGIBLE');
assert_test("attendance below threshold is warning", attendance_status(74.99, 75.0, 65.0) === 'WARNING');
assert_test("attendance below critical threshold is critical", attendance_status(64.99, 75.0, 65.0) === 'CRITICAL');
assert_test("zero total does not generate attendance recovery estimate", attendance_required_consecutive(0, 0, 75.0) === null);
assert_test("attendance recovery lecture estimate is mathematically correct", attendance_required_consecutive(18, 26, 75.0) === 6);
assert_test("attendance import migration exists", file_exists(__DIR__ . '/../database/migrations/2026_12_01_add_attendance_import_workflow.sql'));
assert_test("attendance admin page exists", file_exists(__DIR__ . '/../admin/attendance.php'));
assert_test("student attendance page exists", file_exists(__DIR__ . '/../student/attendance.php'));
assert_test("student and admin sidebars link attendance", str_contains(file_get_contents(__DIR__ . '/../includes/sidebar.php'), 'student/attendance.php')
    && str_contains(file_get_contents(__DIR__ . '/../includes/admin-sidebar.php'), 'admin/attendance.php'));

// 12. Login role separation
$studentLoginCode = file_get_contents(__DIR__ . '/../auth/login.php');
$studentRoleCheck = strpos($studentLoginCode, "elseif (\$user['role'] !== 'student')");
$studentSessionStart = strpos($studentLoginCode, 'login_user([');
assert_test(
    "student login rejects non-student roles before creating a session",
    $studentRoleCheck !== false && $studentSessionStart !== false && $studentRoleCheck < $studentSessionStart
        && str_contains($studentLoginCode, 'Admin accounts cannot log in here. Please use the Administrator Portal.')
);
$adminLoginCode = file_get_contents(__DIR__ . '/../admin/login.php');
$adminStudentCheck = strpos($adminLoginCode, "elseif (\$user['role'] === 'student')");
$adminSessionStart = strpos($adminLoginCode, 'login_user([');
assert_test(
    "admin login rejects student accounts before creating a session",
    $adminStudentCheck !== false && $adminSessionStart !== false && $adminStudentCheck < $adminSessionStart
        && str_contains($adminLoginCode, 'Access denied. Student accounts cannot access the Admin Portal.')
);

echo "\n====================================\n";
echo "Tests Passed: {$testsPassed}\n";
echo "Tests Failed: {$testsFailed}\n";
echo "====================================\n";

if ($testsFailed > 0) {
    exit(1);
}
