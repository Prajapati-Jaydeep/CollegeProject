<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/branding.php';

require_student();
$currentUser = current_user();
$pdo = db();
$collegeBranding = current_college_branding();
$universityName = $collegeBranding['configured'] ? $collegeBranding['name'] : '';

// 1. Bulletproof check and auto-migration for 'phone' column in `users`
$hasPhoneCol = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'phone'");
    if ($colCheck && $colCheck->fetch() !== false) {
        $hasPhoneCol = true;
    } else {
        // Attempt to dynamically add column if missing
        try {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(25) NULL AFTER `avatar`");
            $hasPhoneCol = true;
        } catch (Throwable $e) {
            error_log('Could not add users.phone during profile load: ' . $e->getMessage());
            $hasPhoneCol = false;
        }
    }
} catch (Throwable $e) {
    error_log('Could not inspect users.phone during profile load: ' . $e->getMessage());
    $hasPhoneCol = false;
}

// 3. Handle Form Actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = trim((string) ($_POST['action'] ?? ''));

    // A. UPDATE PROFILE (Name, Phone, Bio)
    if ($action === 'update_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));

        $errors = [];
        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            $errors[] = 'Full name must be between 2 and 150 characters.';
        }
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number using 7 to 20 digits and common phone separators.';
        }
        if (!$hasPhoneCol && $phone !== '') {
            $errors[] = 'The contact number cannot be saved because the users.phone database column is unavailable.';
        }
        if (mb_strlen($bio) > 1000) {
            $errors[] = 'Bio cannot exceed 1000 characters.';
        }

        if (!empty($errors)) {
            flash_set('error', implode(' ', $errors));
        } else {
            try {
                $pdo->beginTransaction();

                if ($hasPhoneCol) {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET full_name = :name, phone = :phone, bio = :bio WHERE id = :id'
                    );
                    $stmt->execute([
                        'name'  => $fullName,
                        'phone' => ($phone !== '') ? $phone : null,
                        'bio'   => ($bio !== '') ? $bio : null,
                        'id'    => $currentUser['id']
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET full_name = :name, bio = :bio WHERE id = :id'
                    );
                    $stmt->execute([
                        'name'  => $fullName,
                        'bio'   => ($bio !== '') ? $bio : null,
                        'id'    => $currentUser['id']
                    ]);
                }

                $pdo->commit();

                refresh_user_session($currentUser['id']);
                $_SESSION['user_name'] = $fullName;
                $_SESSION['user_phone'] = $phone !== '' ? $phone : null;
                $_SESSION['user_bio'] = $bio !== '' ? $bio : null;
                flash_set('success', 'Profile details updated successfully.');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Student profile update failed for user ' . $currentUser['id'] . ': ' . $e->getMessage());
                flash_set('error', 'Failed to update profile. Please try again.');
            }
        }
        redirect('student/profile.php#edit-profile');
    }

    // B. UPLOAD AVATAR
    if ($action === 'upload_avatar') {
        if (!isset($_FILES['avatar']) || empty($_FILES['avatar']['name'])) {
            flash_set('error', 'Please choose an image file (JPG, PNG, or WebP) to upload.');
        } else {
            try {
                // Fetch existing avatar to delete if present
                $oldStmt = $pdo->prepare('SELECT avatar FROM users WHERE id = :id');
                $oldStmt->execute(['id' => $currentUser['id']]);
                $oldAvatar = $oldStmt->fetchColumn();

                $newAvatarPath = save_uploaded_avatar($_FILES['avatar'], $currentUser['id']);

                $upStmt = $pdo->prepare('UPDATE users SET avatar = :av WHERE id = :id');
                $upStmt->execute(['av' => $newAvatarPath, 'id' => $currentUser['id']]);

                if (!empty($oldAvatar)) {
                    delete_avatar_file((string) $oldAvatar);
                }

                refresh_user_session($currentUser['id']);
                flash_set('success', 'Profile photo updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', $e->getMessage());
            }
        }
        redirect('student/profile.php#photo');
    }

    // C. REMOVE AVATAR
    if ($action === 'remove_avatar') {
        try {
            $oldStmt = $pdo->prepare('SELECT avatar FROM users WHERE id = :id');
            $oldStmt->execute(['id' => $currentUser['id']]);
            $oldAvatar = $oldStmt->fetchColumn();

            if (!empty($oldAvatar)) {
                delete_avatar_file((string) $oldAvatar);
            }

            $upStmt = $pdo->prepare('UPDATE users SET avatar = NULL WHERE id = :id');
            $upStmt->execute(['id' => $currentUser['id']]);

            refresh_user_session($currentUser['id']);
            flash_set('success', 'Profile photo removed. Default initials avatar restored.');
        } catch (Throwable $e) {
            flash_set('error', 'Failed to remove avatar: ' . $e->getMessage());
        }
        redirect('student/profile.php#photo');
    }

    // D. CHANGE PASSWORD
    if ($action === 'change_password') {
        $currentPass = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirmPass = (string) ($_POST['confirm_password'] ?? '');

        $errors = [];
        if ($currentPass === '' || $newPass === '' || $confirmPass === '') {
            $errors[] = 'All password fields are required.';
        } elseif ($newPass !== $confirmPass) {
            $errors[] = 'New password and confirmation do not match.';
        } elseif (strlen($newPass) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        } elseif (!preg_match('/[A-Z]/', $newPass) || !preg_match('/[a-z]/', $newPass) || !preg_match('/\d/', $newPass)) {
            $errors[] = 'New password must include uppercase, lowercase, and numeric characters.';
        }

        if (empty($errors)) {
            try {
                $pwdStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
                $pwdStmt->execute(['id' => $currentUser['id']]);
                $hash = (string) $pwdStmt->fetchColumn();

                if (!password_verify($currentPass, $hash)) {
                    $errors[] = 'Your current password was entered incorrectly.';
                } else {
                    $newHash = password_hash($newPass, PASSWORD_BCRYPT);
                    $upPwd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                    $upPwd->execute(['hash' => $newHash, 'id' => $currentUser['id']]);
                    refresh_user_session($currentUser['id']);
                    if (!headers_sent()) {
                        @session_regenerate_id(true);
                    }
                    flash_set('success', 'Password successfully changed. Keep your login credentials safe.');
                    redirect('student/profile.php#password');
                }
            } catch (Throwable $e) {
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }

        if (!empty($errors)) {
            flash_set('error', implode(' ', $errors));
            redirect('student/profile.php#password');
        }
    }
}

// 3. Fetch Full Student Info & Academic Statistics (Using safe phone expression)
$studentData = [
    'full_name' => $currentUser['name'],
    'email' => $currentUser['email'],
    'phone' => $currentUser['phone'],
    'bio' => $currentUser['bio'] ?? '',
    'avatar' => $currentUser['avatar'],
    'course' => $currentUser['course'],
    'semester' => $currentUser['semester'],
    'enrollment_no' => '',
    'created_at' => null,
];
$stats = ['questions' => 0, 'answers' => 0, 'bookmarks' => 0];

try {
    $phoneField = $hasPhoneCol ? 'u.phone' : 'NULL as phone';
    $stmt = $pdo->prepare(
        "SELECT 
            u.id, u.full_name, u.email, {$phoneField}, u.avatar, u.bio, u.created_at,
            s.enrollment_no, s.course, s.semester
         FROM users u
         LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
         WHERE u.id = :id
         LIMIT 1"
    );
    $stmt->execute(['id' => $currentUser['id']]);
    $fetchedStudentData = $stmt->fetch();
    if ($fetchedStudentData) {
        $studentData = array_merge($studentData, $fetchedStudentData);
        $_SESSION['user_name'] = (string) $studentData['full_name'];
        $_SESSION['user_email'] = (string) $studentData['email'];
        $_SESSION['user_phone'] = !empty($studentData['phone']) ? (string) $studentData['phone'] : null;
        $_SESSION['user_bio'] = !empty($studentData['bio']) ? (string) $studentData['bio'] : null;
        $_SESSION['user_avatar'] = !empty($studentData['avatar']) ? (string) $studentData['avatar'] : null;
        $_SESSION['user_course'] = (string) ($studentData['course'] ?? '');
        $_SESSION['user_semester'] = (int) ($studentData['semester'] ?? 0);
    }

    // Academic Stats
    $qCount = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE author_id = :uid AND status != "hidden"');
    $qCount->execute(['uid' => $currentUser['id']]);
    $stats['questions'] = (int) $qCount->fetchColumn();

    $aCount = $pdo->prepare('SELECT COUNT(*) FROM answers WHERE author_id = :uid AND is_hidden = 0');
    $aCount->execute(['uid' => $currentUser['id']]);
    $stats['answers'] = (int) $aCount->fetchColumn();

    $bCount = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = :uid');
    $bCount->execute(['uid' => $currentUser['id']]);
    $stats['bookmarks'] = (int) $bCount->fetchColumn();

    // Fetch Recent Activity (Questions)
    $myRecentQuestions = [];
    $recentQStmt = $pdo->prepare(
        'SELECT q.id, q.title, q.body, q.created_at, c.name as category_name
         FROM questions q
         JOIN categories c ON q.category_id = c.id
         WHERE q.author_id = :uid AND q.status != "hidden"
         ORDER BY q.created_at DESC
         LIMIT 3'
    );
    $recentQStmt->execute(['uid' => $currentUser['id']]);
    $myRecentQuestions = $recentQStmt->fetchAll();

    // Fetch Available Categories for Interests
    $subjectCategories = $pdo->query('SELECT name FROM categories ORDER BY name ASC LIMIT 6')->fetchAll(PDO::FETCH_COLUMN);

} catch (Throwable $e) {
    error_log('Student profile load failed for user ' . $currentUser['id'] . ': ' . $e->getMessage());
    flash_set('error', 'Could not refresh your profile from the database. Showing the latest available session values; try again shortly.');
}

$activePage = 'profile';
$title = ($studentData['full_name'] ?? $currentUser['name']) . ' · Student Profile · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: PROFILE PER FIGMA SPEC -->
        <main id="main" class="feed-main">
            <!-- Student Profile Overview Card (Figma Node 84:3085) -->
            <div class="profile-overview-card">
                <!-- Cover Banner (Figma Node 84:3086) -->
                <div class="profile-cover">
                    <button type="button" class="profile-cover-action" onclick="switchProfileTab('photo')" title="Change or update profile photo">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                        <span>Change Photo</span>
                    </button>
                </div>

                <!-- Profile Introduction Section (Figma Node 84:3092) -->
                <div class="profile-intro-section">
                    <!-- Circular Avatar (Figma Node 84:3093) -->
                    <div class="profile-avatar-wrap" id="profileAvatarContainer">
                        <?= render_avatar($studentData['avatar'] ?? null, $studentData['full_name'] ?? 'User', 96) ?>
                    </div>

                    <!-- Student Name & Verified Checkmark (Figma Node 84:3098) -->
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:8px;">
                        <h1 style="font-size:26px;font-weight:800;color:#182338;letter-spacing:-0.5px;margin:0;">
                            <?= e($studentData['full_name'] ?? $currentUser['name']) ?>
                        </h1>
                        <span style="display:inline-flex;align-items:center;gap:4px;background:#EEF3FF;color:#2E69FF;border:1px solid #DCE7FF;border-radius:20px;padding:3px 10px;font-size:12px;font-weight:700;">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                            Verified Student
                        </span>
                    </div>

                    <!-- Academic Identity (Figma Node 84:3102) -->
                    <p class="profile-academic-meta">
                        <span><?= e($studentData['course'] ?? 'Computer Science') ?></span>
                        <span aria-hidden="true">·</span>
                        <span><?= !empty($studentData['semester']) ? 'Semester ' . (int) $studentData['semester'] : 'Undergraduate' ?></span>
                        <?php if ($universityName !== ''): ?>
                            <span aria-hidden="true">·</span>
                            <span class="profile-university-name"><?= e($universityName) ?></span>
                        <?php endif; ?>
                    </p>

                    <!-- College Email (Figma Node 84:3106) -->
                    <div style="display:flex;align-items:center;gap:6px;font-size:12px;color:#596579;margin:2px 0 4px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <code style="font-family:monospace;font-size:12px;color:#182338;background:#F7F9FC;padding:2px 6px;border-radius:4px;border:1px solid #E8ECF2;">
                            <?= e($studentData['email'] ?? $currentUser['email']) ?>
                        </code>
                        <?php if (!empty($studentData['phone'])): ?>
                            <span style="color:#CBD5E1;margin:0 4px;">•</span>
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <span><?= e($studentData['phone']) ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Bio (Figma Node 84:3110) -->
                    <p style="font-size:14px;color:#596579;line-height:1.65;margin:4px 0 0;max-width:780px;">
                        <?= !empty($studentData['bio']) ? nl2br(e($studentData['bio'])) : '<em>No bio shared yet. Click "Edit Profile" below to add your academic interests and projects.</em>' ?>
                    </p>
                </div>

                <!-- Profile Statistics Row (Figma Node 84:3111) -->
                <div style="border-top:1px solid #E8ECF2;padding:18px 28px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:20px;background:#FAFAFC;">
                    <div style="display:flex;gap:36px;align-items:center;flex-wrap:wrap;">
                        <div style="display:flex;flex-direction:column;">
                            <span style="font-size:24px;font-weight:750;color:#2E69FF;letter-spacing:-0.5px;"><?= $stats['questions'] ?></span>
                            <span style="font-size:12px;color:#596579;font-weight:500;">Questions Asked</span>
                        </div>
                        <div style="display:flex;flex-direction:column;">
                            <span style="font-size:24px;font-weight:750;color:#2E69FF;letter-spacing:-0.5px;"><?= $stats['answers'] ?></span>
                            <span style="font-size:12px;color:#596579;font-weight:500;">Answers Given</span>
                        </div>
                        <div style="display:flex;flex-direction:column;">
                            <span style="font-size:24px;font-weight:750;color:#2E69FF;letter-spacing:-0.5px;"><?= $stats['bookmarks'] ?></span>
                            <span style="font-size:12px;color:#596579;font-weight:500;">Saved Bookmarks</span>
                        </div>
                    </div>

                    <div style="display:flex;align-items:center;gap:7px;color:#66718A;font-size:12px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        <span>Joined <?= date('F Y', strtotime($studentData['created_at'] ?? 'now')) ?></span>
                    </div>
                </div>
            </div>

            <!-- Profile Section Switcher / Action Tabs (Figma Node 84:3127) -->
            <div class="profile-tab-bar" role="tablist" aria-label="Profile Sections">
                <button 
                    type="button" 
                    class="profile-tab-item active" 
                    id="tabBtnEditProfile" 
                    role="tab"
                    aria-selected="true"
                    aria-controls="edit-profile"
                    onclick="switchProfileTab('edit-profile')"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    <span>Edit Profile</span>
                </button>

                <button 
                    type="button" 
                    class="profile-tab-item" 
                    id="tabBtnPhoto" 
                    role="tab"
                    aria-selected="false"
                    aria-controls="photo"
                    onclick="switchProfileTab('photo')"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                    <span>Profile Photo</span>
                </button>

                <button 
                    type="button" 
                    class="profile-tab-item" 
                    id="tabBtnPassword" 
                    role="tab"
                    aria-selected="false"
                    aria-controls="password"
                    onclick="switchProfileTab('password')"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <span>Account &amp; Password</span>
                </button>

                <button 
                    type="button" 
                    class="profile-tab-item" 
                    id="tabBtnActivity" 
                    role="tab"
                    aria-selected="false"
                    aria-controls="activity"
                    onclick="switchProfileTab('activity')"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <span>My Contributions</span>
                </button>
            </div>

            <!-- ============================================================== -->
            <!-- TAB 1: EDIT PROFILE -->
            <!-- ============================================================== -->
            <section id="edit-profile" class="form-card profile-form-card" role="tabpanel" aria-labelledby="tabBtnEditProfile" style="margin-bottom:24px;">
                <div style="margin-bottom:20px;border-bottom:1px solid #E8ECF2;padding-bottom:14px;">
                    <h2 style="font-size:16px;font-weight:750;color:#182338;margin:0 0 4px;">Personal Information</h2>
                    <p style="font-size:13px;color:#596579;margin:0;">
                        Update your public display name, contact phone number, and academic interests.
                    </p>
                </div>

                <form method="POST" action="" id="formEditProfile" class="profile-edit-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="form-group">
                        <label for="full_name">
                            Full Name <span style="color:var(--error);">*</span>
                        </label>
                        <input 
                            type="text" 
                            id="full_name" 
                            name="full_name" 
                            value="<?= e($studentData['full_name'] ?? '') ?>" 
                            required 
                            minlength="2"
                            maxlength="150"
                            placeholder="Your full student name"
                        >
                        <small class="form-hint">Displayed on questions, answers, and comments you post across Q2.</small>
                    </div>

                    <div class="form-group">
                        <label for="phone">
                            Phone Number (Optional)
                        </label>
                        <input 
                            type="tel" 
                            id="phone" 
                            name="phone" 
                            placeholder="+91 XXXXX XXXXX"
                            value="<?= e($studentData['phone'] ?? '') ?>" 
                            maxlength="20"
                            pattern="[0-9+() -]{7,20}"
                            inputmode="tel"
                            autocomplete="tel"
                        >
                        <small class="form-hint">Optional. Useful for peer academic study groups.</small>
                    </div>

                    <div class="form-group">
                        <label for="bio">
                            About Me / Academic Bio
                        </label>
                        <textarea 
                            id="bio" 
                            name="bio" 
                            aria-describedby="bioCharacterCounter bioHelp"
                            rows="4" 
                            maxlength="1000"
                            placeholder="Share your technical interests (e.g. Distributed Systems, React, Python, Java), semester goals, or projects..."
                        ><?= e($studentData['bio'] ?? '') ?></textarea>
                        <div class="profile-bio-meta">
                            <small class="form-hint" id="bioHelp">Max 1000 characters. Visible to verified campus classmates.</small>
                            <small id="bioCharacterCounter" class="profile-bio-counter" aria-live="polite"><?= mb_strlen((string) ($studentData['bio'] ?? ''), 'UTF-8') ?> / 1000</small>
                        </div>
                    </div>

                    <!-- Locked University Records Box -->
                    <div class="profile-locked-records">
                        <div style="display:flex;align-items:center;gap:6px;margin-bottom:8px;">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#66718A" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <span style="font-size:12px;font-weight:700;color:#66718A;letter-spacing:0.5px;">LOCKED UNIVERSITY RECORDS</span>
                        </div>
                        <div class="profile-locked-grid">
                            <div><strong>College Email:</strong> <?= e($studentData['email'] ?? $currentUser['email']) ?></div>
                            <div><strong>Enrollment No:</strong> <code><?= e($studentData['enrollment_no'] ?? 'Verified') ?></code></div>
                            <div><strong>Academic Program:</strong> <?= e($studentData['course'] ?? 'Computer Science') ?></div>
                            <div><strong>Current Semester:</strong> Semester <?= (int) ($studentData['semester'] ?? 1) ?></div>
                        </div>
                        <small class="profile-locked-hint">
                            Program, enrollment, and email are verified against official <?= e($universityName) ?> records and cannot be altered by students.
                        </small>
                    </div>

                    <!-- "Save Profile Changes" Button (Per Figma Request) -->
                    <div style="display:flex;align-items:center;gap:12px;margin-top:20px;">
                        <button type="submit" class="btn-save-profile" id="btnSaveProfile">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            <span>Save Profile Changes</span>
                        </button>
                    </div>
                </form>
            </section>

            <!-- ============================================================== -->
            <!-- TAB 2: PROFILE PHOTO -->
            <!-- ============================================================== -->
            <section id="photo" class="form-card profile-form-card" role="tabpanel" aria-labelledby="tabBtnPhoto" aria-hidden="true" style="display:none;margin-bottom:24px;">
                <div style="margin-bottom:20px;border-bottom:1px solid #E8ECF2;padding-bottom:14px;">
                    <h2 style="font-size:16px;font-weight:750;color:#182338;margin:0 0 4px;">Profile Photo Management</h2>
                    <p style="font-size:13px;color:#596579;margin:0;">
                        Upload a clear avatar or headshot. Supported formats: <strong>JPG, PNG, or WebP</strong> (under 2MB).
                    </p>
                </div>

                <div style="display:flex;align-items:flex-start;gap:28px;flex-wrap:wrap;">
                    <!-- Live Preview Container -->
                    <div style="text-align:center;">
                        <div id="avatarLivePreviewBox" style="width:104px;height:104px;border-radius:50%;border:4px solid #E8ECF2;box-shadow:var(--shadow-sm);overflow:hidden;display:flex;align-items:center;justify-content:center;background:#F7F9FC;margin:0 auto 10px;">
                            <?= render_avatar($studentData['avatar'] ?? null, $studentData['full_name'] ?? 'User', 96) ?>
                        </div>
                        <span style="font-size:12px;font-weight:600;color:#66718A;display:block;">Live Preview</span>
                    </div>

                    <!-- Upload Form -->
                    <div style="flex:1;min-width:260px;">
                        <form method="POST" action="" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="upload_avatar">

                            <div class="form-group" style="margin-bottom:16px;">
                                <label for="avatarFileInput" style="font-size:13px;font-weight:600;color:#182338;margin-bottom:8px;display:block;">
                                    Select Image File
                                </label>
                                <input 
                                    type="file" 
                                    name="avatar" 
                                    id="avatarFileInput" 
                                    accept="image/jpeg,image/png,image/webp" 
                                    required
                                    onchange="handleAvatarPreview(this)"
                                    style="font-size:13px;padding:8px;border:1px dashed #CBD5E1;border-radius:8px;width:100%;background:#F8FAFC;"
                                >
                            </div>

                            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                                <button type="submit" class="btn-save-profile">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                    <span>Upload &amp; Save Photo</span>
                                </button>
                            </div>
                        </form>

                        <?php if (!empty($studentData['avatar'])): ?>
                            <form method="POST" action="" style="display:inline-block;margin-top:14px;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove_avatar">
                                <button 
                                    type="submit" 
                                    class="button secondary compact" 
                                    style="color:var(--error);border-color:#FCA5A5;font-size:12px;"
                                    onclick="return confirm('Reset to default initials avatar?');"
                                >
                                    ✕ Remove Photo &amp; Reset to Initials
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- ============================================================== -->
            <!-- TAB 3: ACCOUNT & PASSWORD -->
            <!-- ============================================================== -->
            <section id="password" class="form-card profile-form-card" role="tabpanel" aria-labelledby="tabBtnPassword" aria-hidden="true" style="display:none;margin-bottom:24px;">
                <div style="margin-bottom:20px;border-bottom:1px solid #E8ECF2;padding-bottom:14px;">
                    <h2 style="font-size:16px;font-weight:750;color:#182338;margin:0 0 4px;">Update Password &amp; Security</h2>
                    <p style="font-size:13px;color:#596579;margin:0;">
                        Ensure your college account remains protected by choosing a strong password.
                    </p>
                </div>

                <div class="profile-security-tools" role="list" aria-label="Profile and security tools">
                    <div class="profile-security-tool" role="listitem" title="Security options for your account" data-tooltip="Security settings for your account" aria-label="Security">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                        <span>Security</span>
                    </div>
                    <div class="profile-security-tool" role="listitem" title="Edit your public profile details" data-tooltip="Edit your name, phone, and bio" aria-label="Edit profile">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>
                        <span>Edit</span>
                    </div>
                    <div class="profile-security-tool" role="listitem" title="Change your account password" data-tooltip="Change your password to protect this account" aria-label="Password protection">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Lock</span>
                    </div>
                    <div class="profile-security-tool" role="listitem" title="Manage the text shown on your profile" data-tooltip="Update the academic bio shown on your profile" aria-label="Profile text">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
                        <span>Text</span>
                    </div>
                </div>

                <form method="POST" action="" style="max-width:540px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="form-group">
                        <label for="current_password" style="font-size:13px;font-weight:600;color:#182338;">
                            Current Password <span style="color:var(--error);">*</span>
                        </label>
                        <input 
                            type="password" 
                            id="current_password" 
                            name="current_password" 
                            required 
                            autocomplete="current-password"
                        >
                        <button type="button" class="password-toggle" data-password-target="current_password" onclick="togglePasswordVisibility(this)" aria-label="Show current password">Show</button>
                    </div>

                    <div class="form-group">
                        <label for="new_password" style="font-size:13px;font-weight:600;color:#182338;">
                            New Password <span style="color:var(--error);">*</span>
                        </label>
                        <input 
                            type="password" 
                            id="new_password" 
                            name="new_password" 
                            required 
                            minlength="8"
                            autocomplete="new-password"
                        >
                        <button type="button" class="password-toggle" data-password-target="new_password" onclick="togglePasswordVisibility(this)" aria-label="Show new password">Show</button>
                        <small class="form-hint">At least 8 characters, including uppercase, lowercase, and numeric characters.</small>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password" style="font-size:13px;font-weight:600;color:#182338;">
                            Confirm New Password <span style="color:var(--error);">*</span>
                        </label>
                        <input 
                            type="password" 
                            id="confirm_password" 
                            name="confirm_password" 
                            required 
                            minlength="8"
                            autocomplete="new-password"
                        >
                        <button type="button" class="password-toggle" data-password-target="confirm_password" onclick="togglePasswordVisibility(this)" aria-label="Show confirmed password">Show</button>
                    </div>

                    <button type="submit" class="btn-save-profile">
                        <span>Update Password</span>
                    </button>
                </form>

                <hr style="border:0;border-top:1px solid #E8ECF2;margin:28px 0 20px;">

                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                    <div>
                        <b style="font-size:14px;color:#182338;">Active College Session</b>
                        <p style="font-size:12px;color:#596579;margin:2px 0 0;">
                            Sign out of your session on this browser device.
                        </p>
                    </div>
                    <a href="<?= e(path_to('auth/logout.php')) ?>" class="button secondary compact" style="color:var(--error);border-color:#FCA5A5;">
                        Log Out Now
                    </a>
                </div>
            </section>

            <!-- ============================================================== -->
            <!-- TAB 4: MY CONTRIBUTIONS & ACTIVITY (Figma Node 84:3125) -->
            <!-- ============================================================== -->
            <section id="activity" class="form-card profile-form-card" role="tabpanel" aria-labelledby="tabBtnActivity" aria-hidden="true" style="display:none;margin-bottom:24px;">
                <div style="margin-bottom:20px;border-bottom:1px solid #E8ECF2;padding-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                    <div>
                        <h2 style="font-size:16px;font-weight:750;color:#182338;margin:0 0 4px;">My Recent Contributions</h2>
                        <p style="font-size:13px;color:#596579;margin:0;">
                            A snapshot of your academic queries and discussions on campus.
                        </p>
                    </div>
                    <a href="<?= e(path_to('student/my-questions.php')) ?>" class="btn-profile-edit" style="font-size:12px;height:32px;">
                        <span>View All Questions &rarr;</span>
                    </a>
                </div>

                <?php if (empty($myRecentQuestions)): ?>
                    <div class="empty-state" style="padding:28px 20px;">
                        <p style="margin:0 0 14px;color:#596579;">You have not posted any questions yet.</p>
                        <a href="<?= e(path_to('student/ask-question.php')) ?>" class="btn-save-profile">
                            <span>+ Ask a Question</span>
                        </a>
                    </div>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:14px;">
                        <?php foreach ($myRecentQuestions as $rq): ?>
                            <div style="border:1px solid #E8ECF2;border-radius:8px;padding:16px;background:#FAFAFC;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                                    <span class="q-category-tag"><?= e($rq['category_name']) ?></span>
                                    <small style="color:#66718A;font-size:12px;"><?= time_ago($rq['created_at']) ?></small>
                                </div>
                                <h3 style="font-size:15px;font-weight:700;margin:0 0 6px;">
                                    <a href="<?= e(path_to('student/question.php?id=' . (int)$rq['id'])) ?>" style="color:#182338;text-decoration:none;">
                                        <?= e($rq['title']) ?>
                                    </a>
                                </h3>
                                <p style="font-size:13px;color:#596579;margin:0;line-height:1.5;">
                                    <?= e(truncate($rq['body'], 140)) ?>
                                </p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>

        <!-- 3. RIGHT SIDEBAR: STUDENT DETAILS PER FIGMA (Node 84:3259) -->
        <aside class="app-sidebar-right" aria-label="Student Information">
            <!-- Student Information Card (Figma Node 84:3260) -->
            <div style="border:1px solid #E8ECF2;border-radius:12px;padding:20px;background:#FFFFFF;margin-bottom:20px;box-shadow:var(--shadow-sm);">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                    <h3 style="font-size:15px;font-weight:700;color:#182338;margin:0;">Student Information</h3>
                    <button type="button" onclick="switchProfileTab('edit-profile')" style="background:none;border:none;cursor:pointer;color:#2E69FF;display:flex;align-items:center;" title="Edit student details">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </button>
                </div>

                <div style="display:flex;flex-direction:column;gap:14px;">
                    <!-- University -->
                    <div style="display:flex;gap:11px;align-items:flex-start;">
                        <div style="color:#2E69FF;margin-top:2px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 10a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v11H9z"/></svg>
                        </div>
                        <div>
                            <span style="display:block;font-size:11px;color:#66718A;font-weight:500;">University</span>
                            <span style="font-size:13px;font-weight:600;color:#182338;"><?= e($universityName) ?></span>
                        </div>
                    </div>

                    <!-- Department -->
                    <div style="display:flex;gap:11px;align-items:flex-start;">
                        <div style="color:#2E69FF;margin-top:2px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M8 10h.01"/><path d="M16 10h.01"/><path d="M8 14h.01"/><path d="M16 14h.01"/></svg>
                        </div>
                        <div>
                            <span style="display:block;font-size:11px;color:#66718A;font-weight:500;">Department</span>
                            <span style="font-size:13px;font-weight:600;color:#182338;">School of Computer Science</span>
                        </div>
                    </div>

                    <!-- Course -->
                    <div style="display:flex;gap:11px;align-items:flex-start;">
                        <div style="color:#2E69FF;margin-top:2px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                        </div>
                        <div>
                            <span style="display:block;font-size:11px;color:#66718A;font-weight:500;">Course</span>
                            <span style="font-size:13px;font-weight:600;color:#182338;"><?= e($studentData['course'] ?? 'B.Tech / BCA') ?></span>
                        </div>
                    </div>

                    <!-- Year & Semester -->
                    <div style="display:flex;gap:11px;align-items:flex-start;">
                        <div style="color:#2E69FF;margin-top:2px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        </div>
                        <div>
                            <span style="display:block;font-size:11px;color:#66718A;font-weight:500;">Year &amp; Semester</span>
                            <span style="font-size:13px;font-weight:600;color:#182338;">Semester <?= (int) ($studentData['semester'] ?? 1) ?></span>
                        </div>
                    </div>

                    <!-- Enrollment -->
                    <div style="display:flex;gap:11px;align-items:flex-start;">
                        <div style="color:#2E69FF;margin-top:2px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="8" x2="17" y2="8"/><line x1="7" y1="12" x2="17" y2="12"/></svg>
                        </div>
                        <div>
                            <span style="display:block;font-size:11px;color:#66718A;font-weight:500;">Enrollment No</span>
                            <code style="font-family:monospace;font-size:12px;color:#182338;background:#F1F5F9;padding:1px 5px;border-radius:4px;">
                                <?= e($studentData['enrollment_no'] ?? 'Verified') ?>
                            </code>
                        </div>
                    </div>

                    <hr style="border:0;border-top:1px solid #E8ECF2;margin:4px 0;">

                    <!-- Verified Membership -->
                    <div style="display:flex;gap:8px;align-items:center;color:#059669;font-size:12px;font-weight:600;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span>Verified College Email</span>
                    </div>
                </div>
            </div>

            <!-- Academic Interests / Subjects (Figma Node 84:3300) -->
            <div style="border:1px solid #E8ECF2;border-radius:12px;padding:20px;background:#FFFFFF;margin-bottom:20px;box-shadow:var(--shadow-sm);">
                <h3 style="font-size:15px;font-weight:700;color:#182338;margin:0 0 6px;">Subjects I'm Learning</h3>
                <p style="font-size:12px;color:#596579;margin:0 0 14px;line-height:1.5;">
                    Topics you explore and contribute answers to in the campus community.
                </p>

                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
                    <?php if (!empty($subjectCategories)): ?>
                        <?php foreach ($subjectCategories as $subj): ?>
                            <a href="<?= e(path_to('student/dashboard.php?category=' . urlencode(slugify($subj)))) ?>" style="display:inline-block;background:#F7F9FC;border:1px solid #E8ECF2;border-radius:6px;padding:4px 10px;font-size:12px;color:#596579;text-decoration:none;transition:all 0.15s ease;">
                                # <?= e($subj) ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <a href="<?= e(path_to('student/categories.php')) ?>" style="font-size:12px;font-weight:600;color:#2E69FF;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                    <span>Explore all subjects &rarr;</span>
                </a>
            </div>

            <!-- Community Reminder Card (Figma Node 84:3314) -->
            <div style="background:#EEF3FF;border-radius:12px;padding:20px;box-shadow:var(--shadow-sm);">
                <div style="color:#2E69FF;margin-bottom:8px;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                </div>
                <h4 style="font-size:14px;font-weight:700;color:#182338;margin:0 0 6px;">
                    Learning, one answer at a time.
                </h4>
                <p style="font-size:12px;color:#596579;line-height:1.6;margin:0 0 12px;">
                    Your knowledge can spark an "aha!" moment for your classmates. Find questions needing answers today.
                </p>
                <a href="<?= e(path_to('student/dashboard.php?sort=unanswered')) ?>" style="font-size:12px;font-weight:600;color:#2358E6;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                    <span>Find unanswered questions &rarr;</span>
                </a>
            </div>
        </aside>
    </div>
</div>

<script>
/**
 * Seamless Profile Tab Switcher
 * Supports: 'edit-profile', 'photo', 'password', 'activity'
 */
function switchProfileTab(tabId) {
    const panels = {
        'edit-profile': document.getElementById('edit-profile'),
        'photo':        document.getElementById('photo'),
        'password':     document.getElementById('password'),
        'activity':     document.getElementById('activity')
    };

    const buttons = {
        'edit-profile': document.getElementById('tabBtnEditProfile'),
        'photo':        document.getElementById('tabBtnPhoto'),
        'password':     document.getElementById('tabBtnPassword'),
        'activity':     document.getElementById('tabBtnActivity')
    };

    // If requested tab does not exist, default to 'edit-profile'
    if (!panels[tabId]) {
        tabId = 'edit-profile';
    }

    // Toggle panels
    Object.keys(panels).forEach(key => {
        if (panels[key]) {
            panels[key].style.display = (key === tabId) ? 'block' : 'none';
            panels[key].setAttribute('aria-hidden', key === tabId ? 'false' : 'true');
        }
    });

    // Toggle tab active styles & ARIA attributes
    Object.keys(buttons).forEach(key => {
        if (buttons[key]) {
            const isActive = (key === tabId);
            buttons[key].classList.toggle('active', isActive);
            buttons[key].setAttribute('aria-selected', isActive ? 'true' : 'false');
            buttons[key].tabIndex = isActive ? 0 : -1;
        }
    });

    // Update URL hash without jarring jump
    if (history.replaceState) {
        history.replaceState(null, '', '#' + tabId);
    }
}

function updateBioCharacterCount() {
    const bio = document.getElementById('bio');
    const counter = document.getElementById('bioCharacterCounter');
    if (bio && counter) {
        counter.textContent = `${Array.from(bio.value).length} / 1000`;
    }
}

function togglePasswordVisibility(button) {
    const input = document.getElementById(button.dataset.passwordTarget);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? 'Hide' : 'Show';
    button.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
}

// Client-side image preview for avatar upload
function handleAvatarPreview(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        if (file.size > 2 * 1024 * 1024) {
            alert('File exceeds the 2MB limit. Please choose a smaller image.');
            input.value = '';
            return;
        }

        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowedTypes.includes(file.type)) {
            alert('Please select a valid JPG, PNG, or WebP image.');
            input.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            const previewBox = document.getElementById('avatarLivePreviewBox');
            if (previewBox) {
                previewBox.innerHTML = `<img src="${e.target.result}" alt="Preview" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">`;
            }
        };
        reader.readAsDataURL(file);
    }
}

// Initialize active tab from URL hash on page load
document.addEventListener('DOMContentLoaded', () => {
    const bio = document.getElementById('bio');
    bio?.addEventListener('input', updateBioCharacterCount);
    updateBioCharacterCount();

    document.querySelectorAll('.profile-tab-item').forEach((tab, index, tabs) => {
        tab.addEventListener('keydown', event => {
            const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                const target = tabs[event.key === 'Home' ? 0 : tabs.length - 1];
                target.focus();
                target.click();
                return;
            }
            if (direction === 0) return;
            event.preventDefault();
            const target = tabs[(index + direction + tabs.length) % tabs.length];
            target.focus();
            target.click();
        });
    });

    let hash = window.location.hash.replace('#', '').trim();
    if (['edit-profile', 'photo', 'password', 'activity'].includes(hash)) {
        switchProfileTab(hash);
        requestAnimationFrame(() => {
            document.getElementById(hash)?.scrollIntoView({ block: 'start' });
        });
    } else if (hash === 'settings') {
        switchProfileTab('password');
    } else {
        switchProfileTab('edit-profile');
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
