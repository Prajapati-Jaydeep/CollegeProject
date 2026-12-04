<?php

declare(strict_types=1);

/**
 * Q2 Automated Unit & Logic Verification Suite
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/branding.php';
require_once __DIR__ . '/../includes/password_reset.php';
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

assert_test("Central platform schema exists", file_exists(__DIR__ . '/../database/cq2_platform.sql'));
assert_test("College registration page exists", file_exists(__DIR__ . '/../college-registration.php'));
assert_test("Platform setup route exists", file_exists(__DIR__ . '/../platform/setup.php'));
assert_test("Platform dashboard exists", file_exists(__DIR__ . '/../platform/dashboard.php'));
assert_test("Tenant connection manager exists", file_exists(__DIR__ . '/../includes/tenant.php'));
assert_test("Tenant admin index migration exists", file_exists(__DIR__ . '/../database/migrations/2026_12_03_add_tenant_admin_accounts.sql'));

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
$_SESSION['college_id'] = 77;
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
    'department'         => 'Computer Science',
]);

assert_test("is_logged_in() true after login_user()", is_logged_in() === true);
assert_test("is_student() true for student account", is_student() === true);
assert_test("is_admin() false for student account", is_admin() === false);
assert_test("current_user() returns proper payload", current_user()['email'] === 'test.student@shreyarth.edu');
assert_test("current_user() returns cached profile bio", current_user()['bio'] === 'A profile bio for the session test.');
assert_test("current_user() includes department context", current_user()['department'] === 'Computer Science');
assert_test("login clears stale tenant IDs when none is supplied", !isset($_SESSION['college_id']));
assert_test("password recovery accepts student and admin scopes",
    password_reset_normalize_role('student') === 'student'
        && password_reset_normalize_role('admin') === 'admin'
);
assert_test("password recovery rejects unsupported roles", password_reset_normalize_role('college_head') === null);

logout_user();
assert_test("is_logged_in() false after logout_user()", is_logged_in() === false);
$tenantLoginUser = [
    'id' => 11,
    'full_name' => 'Tenant Login Test',
    'email' => 'tenant.login@example.invalid',
    'role' => 'student',
    'allowed_student_id' => 6,
    'college_id' => 77,
];
login_user($tenantLoginUser);
assert_test(
    "tenant context is restored after logout on the next login",
    ($_SESSION['college_id'] ?? null) === 77
);
$_SESSION = [];

// 8. Test SQL File Existence & Integrity
$sqlPath = __DIR__ . '/../database/cq2_database.sql';
assert_test("cq2_database.sql exists", file_exists($sqlPath));
$sqlContent = file_get_contents($sqlPath);
assert_test("SQL defines allowed_students table", str_contains($sqlContent, 'CREATE TABLE `allowed_students`'));
assert_test("SQL defines users table", str_contains($sqlContent, 'CREATE TABLE `users`'));
assert_test("SQL defines password reset OTP storage", str_contains($sqlContent, 'CREATE TABLE IF NOT EXISTS `password_resets`')
    && str_contains($sqlContent, '`attempts` TINYINT UNSIGNED')
    && str_contains($sqlContent, '`used_at` DATETIME NULL'));
assert_test("Standalone password reset SQL exists", file_exists(__DIR__ . '/../sql/password_resets.sql'));
assert_test("Existing databases have a password reset migration", file_exists(__DIR__ . '/../database/migrations/2026_12_04_add_password_resets.sql'));
assert_test("Student and admin logins link to role-scoped recovery", str_contains(
    file_get_contents(__DIR__ . '/../auth/login.php'),
    'forgot_password.php?role=student'
) && str_contains(
    file_get_contents(__DIR__ . '/../admin/login.php'),
    'forgot_password.php?role=admin'
));
assert_test("OTP verification endpoint exists", file_exists(__DIR__ . '/../auth/verify_otp.php'));
$passwordRecoveryCode = file_get_contents(__DIR__ . '/../auth/forgot_password.php');
assert_test("OTP resend link returns to the code request form", str_contains(
    $passwordRecoveryCode,
    "'&step=request'"
));
$passwordResetCode = file_get_contents(__DIR__ . '/../includes/password_reset.php');
$passwordMailerCode = file_get_contents(__DIR__ . '/../includes/mailer.php');
$composerManifest = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true);
assert_test(
    "PHPMailer dependency and Gmail SMTP mailer are configured",
    ($composerManifest['require']['phpmailer/phpmailer'] ?? null) === '^6.10'
        && str_contains($passwordMailerCode, 'function sendOtpMail(')
        && str_contains($passwordMailerCode, "smtp.gmail.com")
        && str_contains($passwordMailerCode, 'ENCRYPTION_STARTTLS')
        && str_contains($passwordMailerCode, 'ENCRYPTION_SMTPS')
        && str_contains($passwordResetCode, 'sendOtpMail($email, $otp, $role)')
);
assert_test(
    "Password recovery is tenant- and role-scoped",
    str_contains($passwordResetCode, 'student_roster_matches_by_email($email, $preferredCollegeId)')
        && str_contains($passwordResetCode, 'tenant_admin_accounts')
        && str_contains($passwordResetCode, 'college_admin_applications')
        && str_contains($passwordResetCode, 'LOWER(TRIM(email))')
);
assert_test(
    "Recovery sessions rotate and session cookies use secure attributes",
    str_contains($passwordRecoveryCode, 'If an active account matches, a verification code has been sent.')
        && str_contains($passwordRecoveryCode, 'session_regenerate_id(true)')
        && str_contains(file_get_contents(__DIR__ . '/../auth/verify_otp.php'), 'session_regenerate_id(true)')
        && str_contains(file_get_contents(__DIR__ . '/../includes/functions.php'), "'httponly' => true")
        && str_contains(file_get_contents(__DIR__ . '/../includes/functions.php'), "'samesite' => 'Lax'")
);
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

$questionPageCode = file_get_contents(__DIR__ . '/../student/question.php');
$voteEndpointCode = file_get_contents(__DIR__ . '/../student/vote.php');
$voteScriptCode = file_get_contents(__DIR__ . '/../assets/js/main.js');
$profileCode = file_get_contents(__DIR__ . '/../student/profile.php');
assert_test(
    "answer submission permits short Unicode replies and caps at 300 characters",
    str_contains($questionPageCode, "mb_strlen(\$answerBody, 'UTF-8')")
        && str_contains($questionPageCode, '$answerLength > 300')
        && !str_contains($questionPageCode, 'Answer must contain at least 10 characters')
        && str_contains($questionPageCode, 'maxlength="300"')
        && str_contains($questionPageCode, 'answerCharacterCounter')
);
assert_test(
    "vote requests lock the target, verify CSRF, and return the committed score",
    str_contains($voteEndpointCode, 'FOR UPDATE')
        && str_contains($voteEndpointCode, 'verify_csrf_token')
        && str_contains($voteEndpointCode, '$pdo->commit()')
        && str_contains($voteEndpointCode, 'COALESCE(SUM(value), 0)')
);
assert_test(
    "vote UI blocks duplicate taps and synchronizes up/down state",
    str_contains($voteScriptCode, "container.dataset.pending = 'true'")
        && str_contains($voteScriptCode, "classList.toggle('active-down'")
        && str_contains($voteScriptCode, 'window.CQ2_CSRF_TOKEN')
);
assert_test(
    "profile settings include compact Security, Edit, Lock, and Text icon boxes",
    str_contains($profileCode, 'profile-security-tools')
        && str_contains($profileCode, '<span>Security</span>')
        && str_contains($profileCode, '<span>Edit</span>')
        && str_contains($profileCode, '<span>Lock</span>')
        && str_contains($profileCode, '<span>Text</span>')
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
$tenantCode = file_get_contents(__DIR__ . '/../includes/tenant.php');
$headAdminsCode = file_get_contents(__DIR__ . '/../college-head/admins.php');
$adminStudentCheck = strpos($adminLoginCode, "elseif (strtolower(trim((string) \$user['role'])) === 'student')");
$adminPendingCheck = strpos($adminLoginCode, 'Your college registration is still pending platform approval.');
assert_test(
    "admin login rejects core student accounts",
    $adminStudentCheck !== false
        && str_contains($adminLoginCode, 'Access denied. Student accounts cannot access the Admin Portal.')
);
assert_test(
    "admin login explains pending college approval",
    $adminPendingCheck !== false && str_contains($adminLoginCode, 'PENDING_APPROVAL')
);
assert_test(
    "tenant Admin login resolves indexed college accounts",
    str_contains($adminLoginCode, 'tenant_admin_college_ids_for_email')
        && str_contains($tenantCode, 'FROM tenant_admin_accounts')
);
assert_test(
    "shared student-role rejection runs only after tenant Admin lookup",
    strpos($adminLoginCode, 'tenant_admin_college_ids_for_email')
        < $adminStudentCheck
);
assert_test(
    "College Head-created Admins are indexed for tenant login",
    str_contains($headAdminsCode, 'INSERT INTO tenant_admin_accounts')
        && str_contains($headAdminsCode, 'password_hash($password, PASSWORD_DEFAULT)')
);
assert_test("College Head dashboard exists", file_exists(__DIR__ . '/../college-head/dashboard.php'));
assert_test("College Head Admin management exists", file_exists(__DIR__ . '/../college-head/admins.php'));
assert_test("College Head activity view exists", file_exists(__DIR__ . '/../college-head/activity.php'));
assert_test("Role migration defines College Head scope", str_contains(
    file_get_contents(__DIR__ . '/../database/migrations/2026_12_02_add_college_head_roles.sql'),
    'head_admin_id'
));
$collegeHeadAuthCode = file_get_contents(__DIR__ . '/../includes/auth.php');
assert_test(
    "Admin and College Head routes have separate guards",
    str_contains($collegeHeadAuthCode, 'function require_admin(): void')
        && str_contains($collegeHeadAuthCode, 'function require_college_head(): void')
);
$adminPagesCode = file_get_contents(__DIR__ . '/../admin/attendance.php');
assert_test("Operational attendance page requires the Admin guard", str_contains($adminPagesCode, 'require_admin();'));

// 13. College Head and student profile branding/layout
$collegeBrandingCode = file_get_contents(__DIR__ . '/../includes/branding.php');
$navbarCode = file_get_contents(__DIR__ . '/../includes/navbar.php');
assert_test("Generic branding is Q2-only and has no college logo", generic_college_branding()['name'] === 'Q2 - College Academic Community Portal'
    && generic_college_branding()['logo_url'] === null
    && generic_college_branding()['configured'] === false);
assert_test("Navbar replaces generic Q2 branding with a neutral fallback",
    str_contains($navbarCode, "'Academic Community'")
        && !str_contains($navbarCode, 'aria-hidden="true">Q2</span>')
        && str_contains($navbarCode, 'College association unavailable')
);
assert_test("Shared college branding validates theme colors", str_contains($collegeBrandingCode, 'branding_valid_color'));
assert_test("Verified host branding requires verified domains", str_contains($collegeBrandingCode, 'd.verification_status="VERIFIED"'));
$collegeProfileCode = file_get_contents(__DIR__ . '/../college-head/profile.php');
$collegeRegistrationCode = file_get_contents(__DIR__ . '/../college-registration.php');
assert_test("College branding profile and registration use canonical college columns",
    str_contains($collegeProfileCode, 'tagline=:tagline,logo_path=:logo_path')
        && str_contains($collegeProfileCode, 'primary_color=:primary_color,secondary_color=:secondary_color')
        && !str_contains($collegeProfileCode, 'brand_settings=:brand_settings')
        && !str_contains($collegeRegistrationCode, 'brand_settings')
);
assert_test("Header exposes a shared tenant context", str_contains(
    file_get_contents(__DIR__ . '/../includes/header.php'),
    'window.CQ2_TENANT'
));
$sharedBrandingLayoutCode = file_get_contents(__DIR__ . '/../includes/navbar.php')
    . file_get_contents(__DIR__ . '/../includes/footer.php');
assert_test("Shared navbar and footer render centrally resolved logo, name, and tagline",
    str_contains($sharedBrandingLayoutCode, 'current_college_branding()')
        && str_contains($sharedBrandingLayoutCode, 'brand-logo')
        && str_contains($sharedBrandingLayoutCode, 'brand-name')
        && str_contains($sharedBrandingLayoutCode, 'footer-tagline')
);
$navbarCode = file_get_contents(__DIR__ . '/../includes/navbar.php');
$databaseConfigCode = file_get_contents(__DIR__ . '/../config/database.php');
$authCode = file_get_contents(__DIR__ . '/../includes/auth.php');
$tenantCode = file_get_contents(__DIR__ . '/../includes/tenant.php');
$studentLoginCode = file_get_contents(__DIR__ . '/../auth/login.php');
$studentRegistrationCode = file_get_contents(__DIR__ . '/../auth/register.php');
assert_test("Admin and student navbar use shared college branding",
    str_contains($navbarCode, 'current_college_branding()')
        && str_contains($navbarCode, '$brandName')
        && str_contains($navbarCode, '$collegeBranding[\'logo_url\']')
        && str_contains($navbarCode, '$brandTagline')
        && str_contains($navbarCode, 'user_initials($brandName)')
        && !str_contains($navbarCode, 'No assigned Head yet')
        && !str_contains($navbarCode, 'Shreyarth University')
);
assert_test("Authenticated tenant sessions route portal queries to the tenant database",
    str_contains($databaseConfigCode, '$_SESSION[\'college_id\']')
        && str_contains($databaseConfigCode, 'tenant_db_for_college_id($collegeId)')
        && str_contains($databaseConfigCode, 'authenticated account has no college association')
        && str_contains($authCode, 'function require_tenant_context(): void')
);
assert_test("Student login resolves tenant from normalized roster email",
    str_contains($studentLoginCode, 'verified_college_id_for_request()')
        && str_contains($studentLoginCode, 'student_roster_matches_by_email(')
        && str_contains($studentLoginCode, 'LOWER(TRIM(u.email)) = :email')
        && !str_contains($studentLoginCode, 'Open the student portal from your college')
        && !str_contains($studentLoginCode, 'student login denied')
        && str_contains($studentLoginCode, "'college_id'         => \$collegeId")
);
assert_test("Student login retains CAPTCHA, password, role, and account checks",
    str_contains($studentLoginCode, "captcha_verify('student_login'")
        && str_contains($studentLoginCode, 'password_verify($password')
        && str_contains($studentLoginCode, "\$user['role'] !== 'student'")
        && str_contains($studentLoginCode, "\$user['is_active']")
);
assert_test("Student re-login can restore the tenant association after logout",
    str_contains($studentLoginCode, "'college_id'         => \$collegeId")
        && str_contains($authCode, "\$_SESSION['college_id'] = \$collegeId;")
        && str_contains(file_get_contents(__DIR__ . '/../auth/logout.php'), 'logout_user();')
);
assert_test("Student registration resolves tenant from normalized roster email",
    str_contains($studentRegistrationCode, 'student_roster_matches_by_email(')
        && str_contains($tenantCode, 'LOWER(TRIM(email)) = :email')
        && str_contains($tenantCode, 'tenant_database_registry')
        && str_contains($studentRegistrationCode, "'college_id'         => \$collegeId")
        && !str_contains($studentRegistrationCode, 'student registration denied')
);
assert_test("Student registration retains CSRF, CAPTCHA, and actionable errors",
    str_contains($studentRegistrationCode, 'require_csrf();')
        && str_contains($studentRegistrationCode, "captcha_verify('student_registration'")
        && str_contains($studentRegistrationCode, 'Email not found in an active college student roster')
        && str_contains($studentRegistrationCode, 'An account already exists for this email')
);
assert_test("College branding updates are live and logo URLs are cache-busted",
    str_contains($collegeBrandingCode, 'unavailable_college_branding')
        && str_contains($collegeBrandingCode, 'filemtime($logoFile)')
        && str_contains($collegeProfileCode, "UPDATE colleges")
);
$resultPrintCode = file_get_contents(__DIR__ . '/../student/result-print.php');
assert_test("Standalone result print uses shared branding and theme data",
    str_contains($resultPrintCode, 'current_college_branding()')
        && str_contains($resultPrintCode, 'branding_css_variables($collegeBranding)')
        && str_contains($resultPrintCode, 'college-logo')
        && str_contains($resultPrintCode, 'college-tagline')
);
$landingCode = file_get_contents(__DIR__ . '/../index.php');
assert_test("Public landing page has generic default branding", !str_contains($landingCode, 'Shreyarth University')
    && str_contains($landingCode, 'Q2 - College Academic Community Portal')
    && str_contains($landingCode, 'current_college_branding()'));
assert_test("College branding migration is present", file_exists(__DIR__ . '/../database/migrations/2026_12_02_add_college_branding_fields.sql'));
assert_test("College Head profile page is available", file_exists(__DIR__ . '/../college-head/profile.php'));
assert_test("College Head navigation links to profile and branding", str_contains(
    file_get_contents(__DIR__ . '/../college-head/sidebar.php'),
    'college-head/profile.php'
));
$studentProfileCode = file_get_contents(__DIR__ . '/../student/profile.php');
assert_test("Student bio has 1000-character server and client limits", str_contains($studentProfileCode, "mb_strlen(\$bio) > 1000")
    && str_contains($studentProfileCode, 'maxlength="1000"'));
assert_test("Student profile includes a live bio character counter", str_contains($studentProfileCode, 'bioCharacterCounter')
    && str_contains($studentProfileCode, 'updateBioCharacterCount'));
assert_test("Student profile uses the full university name and middle-dot metadata", str_contains($studentProfileCode, 'Shreyarth University') === false
    && str_contains($studentProfileCode, '$universityName')
    && str_contains($studentProfileCode, 'profile-academic-meta'));
assert_test("Responsive bottom navigation defines consistent icon and label sizing", str_contains(
    file_get_contents(__DIR__ . '/../assets/css/responsive.css'),
    'flex: 0 0 21px'
));

echo "\n====================================\n";
echo "Tests Passed: {$testsPassed}\n";
echo "Tests Failed: {$testsFailed}\n";
echo "====================================\n";

if ($testsFailed > 0) {
    exit(1);
}
